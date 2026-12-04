<?php

namespace App\Actions\Imports;

use App\Enums\ImportItemStatus;
use App\Models\ImportBatch;
use App\Models\ImportItem;
use App\Models\Media;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class DeleteImportItem
{
    public function __construct(private readonly RefreshImportBatchProgress $refreshProgress) {}

    public function handle(ImportItem $item): void
    {
        $this->handleMany($item->batch()->firstOrFail(), [$item->id]);
    }

    /** @param list<int> $ids */
    public function handleMany(ImportBatch $batch, array $ids): int
    {
        return $this->remove($batch, $ids);
    }

    public function deleteBatch(ImportBatch $batch): void
    {
        $this->remove($batch, null);
    }

    /** @param list<int>|null $ids Null means delete the entire unpublished batch. */
    private function remove(ImportBatch $batch, ?array $ids): int
    {
        [$count, $files] = DB::transaction(function () use ($batch, $ids): array {
            $batch = ImportBatch::query()->lockForUpdate()->findOrFail($batch->id);
            $items = $batch->items()
                ->when($ids !== null, fn ($query) => $query->whereIn('id', $ids))
                ->orderBy('id')->lockForUpdate()->get();

            if ($ids !== null && $items->count() !== count($ids)) {
                throw ValidationException::withMessages(['ids' => 'Some selected items are no longer in this batch. Refresh and try again.']);
            }

            foreach ($items as $item) {
                $allowed = $ids === null
                    ? [ImportItemStatus::Review, ImportItemStatus::Failed, ImportItemStatus::Rejected]
                    : [ImportItemStatus::Review, ImportItemStatus::Failed];
                if ($item->approved_product_id !== null || ! in_array($item->status, $allowed, true)) {
                    throw ValidationException::withMessages(['ids' => 'Published or actively processing items cannot be deleted here.']);
                }
            }

            $mediaIds = $items->pluck('media_id')->unique()->sort()->values();
            $media = Media::query()->whereIn('id', $mediaIds)->orderBy('id')->lockForUpdate()->get();
            foreach ($items as $item) {
                $item->delete();
            }

            $files = [];
            foreach ($media as $image) {
                if (! $this->isReferenced($image)) {
                    $files[] = ['disk' => $image->disk, 'path' => $image->path];
                    $image->delete();
                }
            }

            if ($ids === null) {
                $batch->delete();
            } else {
                $this->refreshProgress->handle($batch);
            }

            return [$items->count(), $files];
        }, 3);

        foreach ($files as $file) {
            try {
                Storage::disk($file['disk'])->delete($file['path']);
            } catch (Throwable $exception) {
                Log::warning('Import media file cleanup failed.', ['path' => $file['path'], 'exception' => $exception::class]);
            }
        }

        return $count;
    }

    private function isReferenced(Media $media): bool
    {
        return $media->importItems()->exists()
            || $media->productImages()->exists()
            || $media->categoryImages()->exists()
            || $media->brandLogos()->exists();
    }
}
