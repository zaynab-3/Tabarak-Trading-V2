<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Imports\CreateImportBatch;
use App\Actions\Imports\DeleteImportItem;
use App\Enums\ImportItemStatus;
use App\Enums\ProductStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Imports\StoreImportBatchRequest;
use App\Models\ImportBatch;
use App\Models\Category;
use App\Models\Product;
use App\Services\Imports\OcrProductImageAnalyzer;
use App\Support\ProductCaseQuantity;
use App\Support\ProductNetWeight;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ImportBatchController extends Controller
{
    public function __construct(private readonly OcrProductImageAnalyzer $ocr) {}

    public function index(): Response
    {
        Gate::authorize('viewAny', ImportBatch::class);

        return Inertia::render('Admin/Imports/Index', [
            'batches' => ImportBatch::query()->with('creator:id,name')
                ->withExists(['items as has_protected_items' => fn ($query) => $query->whereIn('status', [ImportItemStatus::Pending, ImportItemStatus::Processing])])
                ->withCount(['items as missing_price_count' => fn ($query) => $query
                    ->where('status', ImportItemStatus::Approved)
                    ->whereHas('approvedProduct', fn ($product) => $product
                        ->where('status', ProductStatus::Published)->whereNull('unit_price'))])
                ->latest()->paginate(15),
            'importConfig' => $this->importConfig(),
            'missingPriceCount' => Product::query()->where('status', ProductStatus::Published)->whereNull('unit_price')->count(),
        ]);
    }

    public function store(StoreImportBatchRequest $request, CreateImportBatch $action): RedirectResponse|JsonResponse
    {
        Gate::authorize('create', ImportBatch::class);
        $batch = $action->handle(
            $request->user(),
            $request->string('name')->toString() ?: null,
            $request->file('images', []),
        );

        if ($request->expectsJson()) {
            return response()->json([
                'batch_id' => $batch->id,
                'upload_url' => route('admin.imports.images.store', $batch),
                'show_url' => route('admin.imports.show', $batch),
            ], 201);
        }

        return redirect()->route('admin.imports.show', $batch)->with('success', 'Import batch created. Images are queued for review preparation.');
    }

    public function destroyMany(Request $request, DeleteImportItem $action): RedirectResponse
    {
        Gate::authorize('viewAny', ImportBatch::class);
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:250'], 'ids.*' => ['required', 'integer', 'distinct', 'min:1']]);
        foreach (ImportBatch::query()->whereIn('id', $data['ids'])->get() as $batch) {
            Gate::authorize('delete', $batch);
        }
        $count = $action->deleteBatches(array_map('intval', $data['ids']));

        return redirect()->route('admin.imports.index')->with('success', "$count batch(es) deleted. Published products were kept.");
    }

    public function destroy(ImportBatch $importBatch, DeleteImportItem $action): RedirectResponse
    {
        Gate::authorize('delete', $importBatch);
        $action->deleteBatch($importBatch);

        return redirect()->route('admin.imports.index')->with('success', 'Import batch deleted. Published products were kept.');
    }

    public function show(ImportBatch $importBatch): Response
    {
        Gate::authorize('view', $importBatch);
        $importBatch->load(['creator:id,name', 'items.media', 'items.approvedProduct:id,name,slug,unit_price,status']);

        // These are response-only fields, shared with the publication parser.
        $importBatch->items->each(function ($item): void {
            [$value, $unit] = ProductNetWeight::parse($item->suggested_weight);
            $item->setAttribute('suggested_weight_value', $value);
            $item->setAttribute('suggested_weight_unit', $unit);
            $item->setAttribute('suggested_case_quantity', ProductCaseQuantity::parse($item->suggested_metadata['pack_quantity'] ?? null));
        });

        return Inertia::render('Admin/Imports/Show', [
            'batch' => $importBatch,
            'categories' => Category::query()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(['id', 'name']),
            'analyzer' => $this->importConfig()['analyzer'],
            'canReanalyze' => $this->importConfig()['analyzer']['enabled'] && $importBatch->items->contains(
                fn ($item) => in_array($item->status, [ImportItemStatus::Review, ImportItemStatus::Failed], true)
                    && $item->approved_product_id === null,
            ),
        ]);
    }

    /** @return array<string, mixed> */
    private function importConfig(): array
    {
        $driver = (string) config('imports.analyzer');
        $primaryEnabled = match ($driver) {
            'gemini' => filled(config('imports.gemini.api_key')),
            'openai' => filled(config('imports.openai.api_key')),
            default => false,
        };
        $ocrEnabled = $this->ocr->available();
        $enabled = $primaryEnabled || $ocrEnabled;
        $primaryProvider = match ($driver) {
            'gemini' => 'Google Gemini',
            'openai' => 'OpenAI',
            default => 'Manual review',
        };
        $provider = match (true) {
            $primaryEnabled && $ocrEnabled => $primaryProvider.' with local OCR fallback',
            $primaryEnabled => $primaryProvider,
            $ocrEnabled => 'Local OCR with manual fallback',
            default => 'Manual review',
        };
        $primaryModel = match ($driver) {
            'gemini' => (string) config('imports.gemini.model'),
            'openai' => (string) config('imports.openai.model'),
            default => null,
        };
        $model = $primaryEnabled ? $primaryModel : ($ocrEnabled ? 'Tesseract '.config('imports.ocr.language') : null);

        return [
            'upload_chunk_size' => (int) config('imports.upload_chunk_size'),
            'max_image_size_mb' => (int) config('imports.max_image_size_kb') / 1024,
            'analyzer' => [
                'driver' => $driver,
                'enabled' => $enabled,
                'provider' => $provider,
                'model' => $model,
            ],
        ];
    }
}
