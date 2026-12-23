<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Services\Products\ProductPresenter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProductOrderController extends Controller
{
    public function index(Request $request, ProductPresenter $presenter): Response
    {
        Gate::authorize('viewAny', Product::class);

        $data = $request->validate(['category_id' => ['nullable', 'integer', 'min:0']]);
        $categories = Category::query()->withCount('products')
            ->orderBy('sort_order')->orderBy('name')->orderBy('id')->get(['id', 'name']);
        $categoryId = (int) ($data['category_id'] ?? $categories->first()?->id ?? 0);
        abort_if($categoryId !== 0 && ! $categories->contains('id', $categoryId), 404);

        $products = $this->products($categoryId)->with(['brand:id,name', 'category:id,name', 'primaryImage.media'])->get();

        return Inertia::render('Admin/Products/Order', [
            'categories' => $categories,
            'uncategorizedCount' => Product::query()->whereNull('category_id')->count(),
            'categoryId' => $categoryId,
            'products' => $products->map(fn (Product $product) => $presenter->summary($product))->values(),
            'revision' => $this->revision($products),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        Gate::authorize('viewAny', Product::class);

        $data = $request->validate([
            'category_id' => ['required', 'integer', 'min:0'],
            'ids' => ['required', 'array', 'list', 'min:1', 'max:5000'],
            'ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            'revision' => ['required', 'string', 'size:64'],
        ]);
        $categoryId = (int) $data['category_id'];
        $ids = array_values(array_map('intval', $data['ids']));

        DB::transaction(function () use ($categoryId, $ids, $data): void {
            if ($categoryId !== 0) {
                Category::query()->lockForUpdate()->findOrFail($categoryId);
            }
            $products = $this->products($categoryId)->lockForUpdate()->get();
            $currentIds = $products->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
            $requestedIds = collect($ids)->sort()->values()->all();

            // Require the entire category, including drafts and archived
            // products. Reject stale lists instead of losing a concurrent change.
            if ($requestedIds !== $currentIds || ! hash_equals($this->revision($products), $data['revision'])) {
                throw ValidationException::withMessages([
                    'ids' => 'The catalogue changed since you opened it. Reload the category and arrange it again.',
                ]);
            }

            foreach ($products as $product) {
                Gate::authorize('update', $product);
            }

            foreach ($ids as $index => $id) {
                DB::table('products')->where('id', $id)->update(['catalogue_sort_order' => $index + 1]);
            }
        }, 3);

        return redirect()->route('admin.products.order.index', ['category_id' => $categoryId])
            ->with('success', 'Catalogue order saved.');
    }

    private function products(int $categoryId): Builder
    {
        return Product::query()
            ->when($categoryId === 0,
                fn (Builder $query) => $query->whereNull('category_id'),
                fn (Builder $query) => $query->where('category_id', $categoryId))
            ->catalogueOrder();
    }

    private function revision(Collection $products): string
    {
        return hash('sha256', json_encode($products->map(fn (Product $product) => [
            $product->id, $product->catalogue_sort_order,
        ])->values()->all(), JSON_THROW_ON_ERROR));
    }
}
