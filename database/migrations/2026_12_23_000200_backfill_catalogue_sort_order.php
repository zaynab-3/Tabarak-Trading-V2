<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Exact image paths from the reviewed December 23 catalogue, not
        // mutable media positions or filename prefixes (which follow source rows).
        $ranks = json_decode(
            file_get_contents(database_path('data/catalogue-20261223-order.json')),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );

        DB::transaction(function () use ($ranks): void {
            DB::table('product_images')
                ->join('media', 'media.id', '=', 'product_images.media_id')
                ->where('product_images.is_primary', true)
                ->where('media.disk', 'public')
                ->whereIn('media.path', array_keys($ranks))
                ->select('product_images.id as image_id', 'product_images.product_id', 'media.path')
                ->chunkById(250, function ($images) use ($ranks): void {
                    foreach ($images as $image) {
                        if (! isset($ranks[$image->path])) {
                            continue;
                        }
                        DB::table('products')->where('id', $image->product_id)
                            ->whereNull('catalogue_sort_order')
                            ->update(['catalogue_sort_order' => $ranks[$image->path]]);
                    }
                }, 'product_images.id', 'image_id');
        });
    }

    public function down(): void
    {
        // A later administrator may have changed these positions. Do not
        // overwrite them on a data-only rollback; the schema migration owns
        // removal of the column.
    }
};
