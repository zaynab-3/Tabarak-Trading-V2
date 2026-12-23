<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ProductStatus;
use App\Enums\WeightUnit;
use App\Http\Controllers\Controller;
use App\Http\Requests\Products\BulkProductIndexRequest;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Services\Products\ProductPresenter;
use App\Services\Products\ProductQueryService;
use App\Support\ProductDetailsRevision;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class BulkProductDetailsController extends Controller
{
    public function index(BulkProductIndexRequest $request, ProductQueryService $queries, ProductPresenter $presenter): Response
    {
        Gate::authorize('viewAny', Product::class);
        $filters = $request->validated();
        $filters['sort'] = $filters['sort'] ?? 'catalogue';
        $query = $queries->admin($filters);
        $missing = $filters['missing'] ?? null;
        $units = array_column(WeightUnit::cases(), 'value');

        if ($missing) {
            $query->where(function (Builder $query) use ($missing, $units): void {
                if (in_array($missing, ['any', 'weight'], true)) {
                    $query->where(function (Builder $weight) use ($units): void {
                        $weight->whereNull('weight_value')->orWhere('weight_value', '<=', 0)
                            ->orWhereNull('weight_unit')->orWhereNotIn('weight_unit', $units);
                    });
                }
                if (in_array($missing, ['any', 'case'], true)) {
                    $query->orWhere(fn (Builder $case) => $case->whereNull('pack_quantity')->orWhere('pack_quantity', '<=', 0));
                }
                if (in_array($missing, ['any', 'price'], true)) {
                    $query->orWhere(fn (Builder $price) => $price->whereNull('unit_price')->orWhere('unit_price', '<=', 0));
                }
            });
        }

        return Inertia::render('Admin/Products/BulkDetails', [
            'products' => $queries->sort($query, $filters['sort'], admin: true)->paginate(50)->withQueryString()
                ->through(fn (Product $product) => [
                    ...$presenter->summary($product),
                    'revision' => ProductDetailsRevision::for($product),
                ]),
            'filters' => $filters,
            'categories' => Category::query()->orderBy('sort_order')->orderBy('name')->get(['id', 'name']),
            'brands' => Brand::query()->orderBy('name')->get(['id', 'name']),
            'statuses' => array_column(ProductStatus::cases(), 'value'),
            'weightUnits' => $units,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        Gate::authorize('viewAny', Product::class);
        $data = $request->validate([
            'items' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'items.*' => ['required', 'array:id,revision,changes'],
            'items.*.id' => ['required', 'integer', 'min:1', 'distinct'],
            'items.*.revision' => ['required', 'string', 'size:64'],
            'items.*.changes' => ['required', 'array:weight_value,weight_unit,pack_quantity,unit_price', 'min:1'],
            'items.*.changes.weight_value' => ['nullable', 'numeric', 'min:0.01', 'max:99999999.99', 'decimal:0,2'],
            'items.*.changes.weight_unit' => ['nullable', Rule::enum(WeightUnit::class)],
            'items.*.changes.pack_quantity' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'items.*.changes.unit_price' => ['nullable', 'numeric', 'min:0.01', 'max:9999999999.99', 'decimal:0,2'],
        ]);

        foreach ($data['items'] as $index => $item) {
            $changes = $item['changes'];
            $hasValue = array_key_exists('weight_value', $changes);
            $hasUnit = array_key_exists('weight_unit', $changes);
            if ($hasValue !== $hasUnit || ($hasValue && (($changes['weight_value'] === null) !== ($changes['weight_unit'] === null)))) {
                throw ValidationException::withMessages(["items.{$index}.changes.weight_value" => 'Specify a complete net weight and unit, or clear both together.']);
            }
        }

        DB::transaction(function () use ($data): void {
            $products = Product::query()->whereIn('id', array_column($data['items'], 'id'))
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            foreach ($data['items'] as $index => $item) {
                $product = $products->get($item['id']);
                if (! $product || ! hash_equals(ProductDetailsRevision::for($product), $item['revision'])) {
                    throw ValidationException::withMessages(["items.{$index}.id" => 'A product changed since you opened this page. Reload before saving. No changes have been saved.']);
                }
                Gate::authorize('update', $product);
            }

            foreach ($data['items'] as $item) {
                $products->get($item['id'])->update($item['changes']);
            }
        }, 3);

        return back()->with('success', count($data['items']).' product(s) updated. Publication, category and catalogue positions were preserved.');
    }
}
