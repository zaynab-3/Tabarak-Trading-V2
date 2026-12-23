<?php

namespace Tests\Feature\Admin;

use App\Enums\ImportItemStatus;
use App\Jobs\AnalyzeImportItem;
use App\Models\Category;
use App\Models\ImportBatch;
use App\Models\ImportItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class ImportItemReviewTest extends TestCase
{
    use RefreshDatabase;

    private ?string $testMediaRoot = null;

    protected function setUp(): void
    {
        parent::setUp();

        // Keep test requests independent of a deployment URL or subdirectory.
        URL::forceRootUrl('http://localhost');
        URL::forceScheme('http');

        // Use a unique disposable disk outside the checkout. On Windows the
        // project's default fake disk may be unwritable or have mixed separators.
        $this->testMediaRoot = rtrim(sys_get_temp_dir(), '/\\\\')
            . DIRECTORY_SEPARATOR . 'tabarak-import-' . bin2hex(random_bytes(12));
        $catalogue = $this->testMediaRoot . DIRECTORY_SEPARATOR . 'catalogue'
            . DIRECTORY_SEPARATOR . now()->format('Y') . DIRECTORY_SEPARATOR . now()->format('m');
        if (! mkdir($catalogue, 0700, true) && ! is_dir($catalogue)) {
            throw new \RuntimeException('Cannot create isolated test media directory: '.$catalogue);
        }

        Storage::set('public', Storage::build([
            'driver' => 'local',
            'root' => $this->testMediaRoot,
            'throw' => true,
        ]));
    }

    protected function tearDown(): void
    {
        try {
            if ($this->testMediaRoot !== null) {
                File::deleteDirectory($this->testMediaRoot);
            }
        } finally {
            parent::tearDown();
        }
    }

    public function test_review_item_without_ai_name_can_be_published_with_manual_values(): void
    {
        Queue::fake();

        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('admin.imports.store'), [
                'name' => 'Manual review batch',
                'images' => [
                    UploadedFile::fake()->image('unknown-product.jpg'),
                ],
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonStructure(['batch_id', 'upload_url', 'show_url']);

        Queue::assertPushed(AnalyzeImportItem::class);

        $item = ImportItem::query()->firstOrFail();

        $item->update([
            'status' => ImportItemStatus::Review,
            'suggested_name' => null,
            'suggested_brand' => null,
            'suggested_category' => null,
            'confidence' => 0,
        ]);

        $this->actingAs($admin)
            ->post(
                route(
                    'admin.imports.items.publish.store',
                    [$item->import_batch_id, $item->id],
                ),
                [
                    'name' => 'Manual Cashews',
                    'brand' => 'Manual Brand',
                    'category_id' => null,
                    'pack_quantity' => 12,
                    'allows_open_quantity' => true,
                    'unit_price' => '18.75',
                ],
            )
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('products', [
            'name' => 'Manual Cashews',
            'pack_quantity' => 12,
            'allows_open_quantity' => true,
            'unit_price' => 18.75,
        ]);

        $this->assertDatabaseHas('brands', [
            'name' => 'Manual Brand',
        ]);

        $this->assertDatabaseHas('import_items', [
            'id' => $item->id,
            'status' => ImportItemStatus::Approved->value,
        ]);
    }

    public function test_review_persists_corrected_ai_fields_and_validates_price(): void
    {
        Queue::fake();

        $admin = User::factory()->admin()->create();
        $category = Category::factory()->create(['is_active' => true]);

        $this->actingAs($admin)->post(route('admin.imports.store'), [
            'name' => 'Priced review',
            'images' => [UploadedFile::fake()->image('peach.jpg')],
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonStructure(['batch_id', 'upload_url', 'show_url']);

        $item = ImportItem::query()->firstOrFail();
        $item->update([
            'status' => ImportItemStatus::Review,
            'suggested_name' => 'Peach Candy',
            'suggested_weight' => '75g',
            'suggested_metadata' => ['description' => 'Candy', 'detected_text' => 'Peach', 'sku' => 'OLD-SKU'],
        ]);

        $url = route('admin.imports.items.publish.store', [$item->import_batch_id, $item->id]);
        $data = [
            'name' => 'Peach Ice Cream',
            'category_id' => $category->id,
            'brand' => null,
            'pack_quantity' => 12,
            'allows_open_quantity' => true,
            'sku' => 'PEACH-NEW',
            'short_description' => 'Peach flavored ice cream',
            'description' => 'Corrected package text',
            'weight_value' => 80,
            'weight_unit' => 'g',
            'unit_price' => '12.50',
        ];

        foreach (['-1', '0', '12.345'] as $invalid) {
            $this->actingAs($admin)->post($url, array_replace($data, ['unit_price' => $invalid]))
                ->assertSessionHasErrors('unit_price');
        }

        $this->assertDatabaseCount('products', 0);

        $this->actingAs($admin)->post($url, $data)->assertSessionHasNoErrors();

        $this->assertDatabaseHas('products', [
            'name' => 'Peach Ice Cream',
            'category_id' => $category->id,
            'sku' => 'PEACH-NEW',
            'short_description' => 'Peach flavored ice cream',
            'description' => 'Corrected package text',
            'weight_value' => 80,
            'weight_unit' => 'g',
            'unit_price' => 12.50,
            'pack_quantity' => 12,
        ]);

        $this->assertSame(ImportItemStatus::Approved, $item->fresh()->status);
    }

    public function test_import_review_and_automatic_publication_share_net_weight_and_case_parsing(): void
    {
        Queue::fake();
        $admin = User::factory()->admin()->create();
        $response = $this->actingAs($admin)->post(route('admin.imports.store'), [
            'name' => 'Net weight test',
            'images' => [UploadedFile::fake()->image('beverage.jpg')],
        ], ['Accept' => 'application/json'])->assertCreated();

        $batch = ImportBatch::query()->findOrFail($response->json('batch_id'));
        $item = $batch->items()->firstOrFail();
        $item->update([
            'status' => ImportItemStatus::Review,
            'suggested_name' => 'Beverage',
            'suggested_weight' => '12 fl oz',
            'suggested_metadata' => ['pack_quantity' => '24 count'],
        ]);

        $this->actingAs($admin)->get(route('admin.imports.show', $batch))
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
                ->component('Admin/Imports/Show')
                ->where('batch.items.0.suggested_weight_value', 12)
                ->where('batch.items.0.suggested_weight_unit', 'fl oz')
                ->where('batch.items.0.suggested_case_quantity', 24));

        $url = route('admin.imports.items.publish.store', [$batch->id, $item->id]);
        $payload = ['name' => 'Beverage', 'allows_open_quantity' => true];
        $this->actingAs($admin)->post($url, $payload + ['weight_value' => 12])->assertSessionHasErrors('weight_unit');
        $this->actingAs($admin)->post($url, $payload)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('products', [
            'name' => 'Beverage', 'weight_value' => 12, 'weight_unit' => 'fl oz',
            'pack_quantity' => 24, 'allows_open_quantity' => true,
        ]);
    }

    public function test_priced_batch_publishes_individual_prices_and_leaves_unpriced_items(): void
    {
        Queue::fake();
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->post(route('admin.imports.store'), [
            'name' => '100 item batch',
            'images' => [UploadedFile::fake()->image('bulk.jpg')],
        ], ['Accept' => 'application/json'])->assertCreated();

        $batch = ImportBatch::query()->findOrFail($response->json('batch_id'));
        $first = $batch->items()->firstOrFail();
        $first->update(['status' => ImportItemStatus::Review, 'suggested_name' => 'Product 1']);
        $drafts = [];
        for ($i = 1; $i <= 100; $i++) {
            $item = $i === 1 ? $first : $batch->items()->create([
                'media_id' => $first->media_id,
                'status' => ImportItemStatus::Review,
                'suggested_name' => 'Product '.$i,
            ]);
            if ($i !== 100) {
                $drafts[] = [
                    'id' => $item->id,
                    'name' => 'Corrected product '.$i,
                    'sku' => null,
                    'unit_price' => number_format($i + 0.25, 2, '.', ''),
                    'allows_open_quantity' => $i === 2,
                ];
            }
        }

        $otherBatch = ImportBatch::query()->create(['created_by' => $admin->id, 'name' => 'Other batch']);
        $foreign = $otherBatch->items()->create([
            'media_id' => $first->media_id,
            'status' => ImportItemStatus::Review,
            'suggested_name' => 'Other product',
        ]);
        $url = route('admin.imports.publish.store', $batch);

        $bad = $drafts;
        $bad[1]['unit_price'] = '-1';
        $this->actingAs($admin)->postJson($url, ['items' => $bad])
            ->assertUnprocessable()->assertJsonValidationErrors('items.1.unit_price');
        $bad = $drafts;
        $bad[1]['id'] = $foreign->id;
        $this->actingAs($admin)->postJson($url, ['items' => $bad])
            ->assertUnprocessable()->assertJsonValidationErrors('items.1.id');
        $this->assertDatabaseCount('products', 0);

        $this->actingAs($admin)->postJson($url, ['items' => $drafts])->assertRedirect();
        $this->assertDatabaseCount('products', 99);
        $this->assertDatabaseHas('products', ['name' => 'Corrected product 1', 'unit_price' => 1.25]);
        $this->assertDatabaseHas('products', ['name' => 'Corrected product 2', 'unit_price' => 2.25, 'allows_open_quantity' => true]);
        $this->assertDatabaseHas('products', ['name' => 'Corrected product 99', 'unit_price' => 99.25]);
        $this->assertSame(1, $batch->items()->where('status', ImportItemStatus::Review)->count());
        $this->assertSame(99, $batch->fresh()->approved_items);
        $this->assertSame(ImportItemStatus::Review, $foreign->fresh()->status);
    }

    public function test_publish_without_prices_and_fill_them_later_in_bulk(): void
    {
        Queue::fake();
        $admin = User::factory()->admin()->create();
        $response = $this->actingAs($admin)->post(route('admin.imports.store'), [
            'name' => 'Missing prices',
            'images' => [UploadedFile::fake()->image('missing-price.jpg')],
        ], ['Accept' => 'application/json'])->assertCreated();
        $batch = ImportBatch::query()->findOrFail($response->json('batch_id'));
        $first = $batch->items()->firstOrFail();
        $first->update(['status' => ImportItemStatus::Review, 'suggested_name' => 'Product 1']);
        $drafts = [];
        for ($i = 1; $i <= 100; $i++) {
            $item = $i === 1 ? $first : $batch->items()->create([
                'media_id' => $first->media_id,
                'status' => ImportItemStatus::Review,
                'suggested_name' => 'Product '.$i,
            ]);
            $drafts[] = [
                'id' => $item->id,
                'name' => 'Product '.$i,
                'unit_price' => null,
                'allows_open_quantity' => false,
            ];
        }

        // The individual and bulk paths both permit missing prices.
        $single = array_shift($drafts);
        $this->actingAs($admin)->post(route('admin.imports.items.publish.store', [$batch->id, $single['id']]), $single)
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($admin)->postJson(route('admin.imports.publish.store', $batch), ['items' => $drafts])
            ->assertRedirect();
        $this->assertDatabaseCount('products', 100);
        $this->assertSame(100, \App\Models\Product::query()->whereNull('unit_price')->count());

        $url = route('admin.imports.prices.update', $batch);
        $items = $batch->items()->orderBy('id')->get();
        $prices = $items->map(fn ($item, $index) => [
            'id' => $item->id,
            'unit_price' => number_format($index + 1.25, 2, '.', ''),
        ])->all();
        $otherBatch = ImportBatch::query()->create(['created_by' => $admin->id, 'name' => 'Other batch']);
        $foreign = $otherBatch->items()->create([
            'media_id' => $first->media_id,
            'status' => ImportItemStatus::Review,
            'suggested_name' => 'Other product',
        ]);
        $bad = $prices;
        $bad[1]['id'] = $foreign->id;
        $this->actingAs($admin)->patchJson($url, ['items' => $bad])
            ->assertUnprocessable()->assertJsonValidationErrors('items.1.id');
        $bad = $prices;
        $bad[1]['unit_price'] = '0';
        $this->actingAs($admin)->patchJson($url, ['items' => $bad])
            ->assertUnprocessable()->assertJsonValidationErrors('items.1.unit_price');
        $this->assertSame(100, \App\Models\Product::query()->whereNull('unit_price')->count());

        $this->actingAs($admin)->patchJson($url, ['items' => $prices])->assertRedirect();
        $this->assertDatabaseCount('products', 100);
        $this->assertDatabaseHas('products', ['name' => 'Product 1', 'unit_price' => 1.25]);
        $this->assertDatabaseHas('products', ['name' => 'Product 100', 'unit_price' => 100.25]);
        $this->assertSame(0, \App\Models\Product::query()->whereNull('unit_price')->count());
        $this->actingAs($admin)->patchJson($url, ['items' => [['id' => $first->id, 'unit_price' => '9.99']]])
            ->assertUnprocessable()->assertJsonValidationErrors('items.0.id');
        $this->assertDatabaseHas('products', ['name' => 'Product 1', 'unit_price' => 1.25]);
    }

    public function test_unapproved_import_item_can_be_deleted_with_orphaned_media(): void
    {
        Queue::fake();

        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('admin.imports.store'), [
                'name' => 'Delete review batch',
                'images' => [
                    UploadedFile::fake()->image('bad-import.jpg'),
                ],
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonStructure(['batch_id', 'upload_url', 'show_url']);

        $item = ImportItem::query()
            ->with('media')
            ->firstOrFail();

        $item->update([
            'status' => ImportItemStatus::Review,
        ]);

        $batchId = $item->import_batch_id;
        $mediaId = $item->media_id;
        $path = $item->media->path;

        $this->assertTrue(
            Storage::disk('public')->exists($path),
        );

        $this->actingAs($admin)
            ->delete(
                route(
                    'admin.imports.items.destroy',
                    [$batchId, $item->id],
                ),
            )
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('import_items', [
            'id' => $item->id,
        ]);

        $this->assertDatabaseMissing('media', [
            'id' => $mediaId,
        ]);

        $this->assertDatabaseHas('import_batches', [
            'id' => $batchId,
            'total_items' => 0,
            'processed_items' => 0,
        ]);

        $this->assertFalse(
            Storage::disk('public')->exists($path),
        );
    }

    public function test_bulk_deletion_is_scoped_to_batch_and_preserves_shared_media(): void
    {
        Queue::fake();
        $admin = User::factory()->admin()->create();
        $response = $this->actingAs($admin)->post(route('admin.imports.store'), [
            'name' => 'Bulk delete',
            'images' => [
                UploadedFile::fake()->image('delete-one.jpg', 80, 80),
                UploadedFile::fake()->image('delete-two.jpg', 96, 96),
            ],
        ], ['Accept' => 'application/json'])->assertCreated();
        $batch = ImportBatch::query()->findOrFail($response->json('batch_id'));
        $items = $batch->items()->orderBy('id')->get();
        $batch->items()->update(['status' => ImportItemStatus::Review->value]);

        // Distinct image bytes are required because StoreMedia deduplicates by checksum.
        $this->assertNotSame($items[0]->media_id, $items[1]->media_id);
        $sharedPath = $items[0]->media->path;
        $orphanPath = $items[1]->media->path;

        $other = ImportBatch::query()->create(['created_by' => $admin->id, 'name' => 'Keep shared image']);
        $foreign = $other->items()->create([
            'media_id' => $items[0]->media_id,
            'status' => ImportItemStatus::Review,
        ]);
        $url = route('admin.imports.items.destroy-many', $batch);

        $this->actingAs($admin)->postJson($url, ['ids' => [$items[0]->id, $foreign->id]])
            ->assertUnprocessable();
        $this->assertSame(2, $batch->items()->count());

        $this->actingAs($admin)->post($url, ['ids' => $items->pluck('id')->all()])
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(0, $batch->items()->count());
        $this->assertSame(0, $batch->fresh()->total_items);
        $this->assertSame(0, $batch->fresh()->processed_items);
        $this->assertDatabaseHas('import_items', ['id' => $foreign->id]);
        $this->assertDatabaseHas('media', ['id' => $items[0]->media_id]);
        $this->assertDatabaseMissing('media', ['id' => $items[1]->media_id]);
        $this->assertTrue(Storage::disk('public')->exists($sharedPath));
        $this->assertFalse(Storage::disk('public')->exists($orphanPath));

        $this->actingAs($admin)->delete(route('admin.imports.destroy', $batch))
            ->assertRedirect(route('admin.imports.index'))->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('import_batches', ['id' => $batch->id]);
    }

    public function test_batch_delete_protects_pending_items_but_keeps_published_products(): void
    {
        Queue::fake();
        $admin = User::factory()->admin()->create();
        $response = $this->actingAs($admin)->post(route('admin.imports.store'), [
            'name' => 'Protected batch',
            'images' => [UploadedFile::fake()->image('protected.jpg')],
        ], ['Accept' => 'application/json'])->assertCreated();
        $batch = ImportBatch::query()->findOrFail($response->json('batch_id'));
        $item = $batch->items()->firstOrFail();
        $url = route('admin.imports.destroy', $batch);

        $this->actingAs($admin)->deleteJson($url)->assertUnprocessable();
        $this->assertDatabaseHas('import_items', ['id' => $item->id]);

        $item->update(['status' => ImportItemStatus::Review, 'suggested_name' => 'Protected product']);
        $this->actingAs($admin)->post(route('admin.imports.items.publish.store', [$batch->id, $item->id]), [
            'name' => 'Protected product',
            'unit_price' => '10.00',
            'allows_open_quantity' => false,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->actingAs($admin)->postJson(route('admin.imports.items.destroy-many', $batch), ['ids' => [$item->id]])
            ->assertUnprocessable();
        $media = $item->media;
        $productId = $item->fresh()->approved_product_id;
        $this->actingAs($admin)->delete($url)->assertRedirect(route('admin.imports.index'));
        $this->assertDatabaseHas('products', ['id' => $productId, 'name' => 'Protected product']);
        $this->assertDatabaseHas('product_images', ['product_id' => $productId, 'media_id' => $media->id]);
        $this->assertTrue(Storage::disk('public')->exists($media->path));
        $this->assertDatabaseMissing('import_items', ['id' => $item->id]);
        $this->assertDatabaseMissing('import_batches', ['id' => $batch->id]);
    }

    public function test_bulk_batch_deletion_is_atomic_and_preserves_unpriced_products(): void
    {
        Queue::fake();
        $admin = User::factory()->admin()->create();
        $first = ImportBatch::query()->findOrFail($this->actingAs($admin)->post(route('admin.imports.store'), [
            'name' => 'Published batch',
            'images' => [UploadedFile::fake()->image('bulk-price.jpg', 90, 90)],
        ], ['Accept' => 'application/json'])->assertCreated()->json('batch_id'));
        $item = $first->items()->firstOrFail();
        $item->update(['status' => ImportItemStatus::Review, 'suggested_name' => 'Unpriced product']);
        $this->actingAs($admin)->post(route('admin.imports.items.publish.store', [$first->id, $item->id]), [
            'name' => 'Unpriced product', 'allows_open_quantity' => false,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $productId = $item->fresh()->approved_product_id;
        $second = ImportBatch::query()->findOrFail($this->actingAs($admin)->post(route('admin.imports.store'), [
            'name' => 'Processing batch',
            'images' => [UploadedFile::fake()->image('pending-batch.jpg', 110, 110)],
        ], ['Accept' => 'application/json'])->assertCreated()->json('batch_id'));
        $url = route('admin.imports.destroy-many');
        $ids = [$first->id, $second->id];
        $this->actingAs($admin)->postJson($url, ['ids' => $ids])->assertUnprocessable();
        $this->assertDatabaseHas('import_batches', ['id' => $first->id]);
        $second->items()->update(['status' => ImportItemStatus::Review->value]);
        $this->actingAs($admin)->post($url, ['ids' => $ids])->assertRedirect(route('admin.imports.index'))->assertSessionHasNoErrors();
        foreach ($ids as $id) $this->assertDatabaseMissing('import_batches', ['id' => $id]);
        $this->assertDatabaseHas('products', ['id' => $productId, 'unit_price' => null]);
        $this->actingAs($admin)->patch(route('admin.imports.missing-prices.update'), [
            'items' => [['id' => $productId, 'unit_price' => '12.50']],
        ])->assertRedirect(route('admin.imports.missing-prices.index'))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('products', ['id' => $productId, 'unit_price' => 12.50]);
        $this->actingAs($admin)->patchJson(route('admin.imports.missing-prices.update'), [
            'items' => [['id' => $productId, 'unit_price' => '15.00']],
        ])->assertUnprocessable();
        $this->assertDatabaseHas('products', ['id' => $productId, 'unit_price' => 12.50]);
    }

    public function test_consecutive_item_deletes_and_unpublished_batch_removal(): void
    {
        Queue::fake();
        $admin = User::factory()->admin()->create();
        $response = $this->actingAs($admin)->post(route('admin.imports.store'), [
            'name' => 'Consecutive deletion',
            'images' => [
                UploadedFile::fake()->image('one.jpg'),
                UploadedFile::fake()->image('two.jpg'),
                UploadedFile::fake()->image('three.jpg'),
            ],
        ], ['Accept' => 'application/json'])->assertCreated();
        $batch = ImportBatch::query()->findOrFail($response->json('batch_id'));
        $items = $batch->items()->orderBy('id')->get();
        $batch->items()->update(['status' => ImportItemStatus::Review->value]);

        foreach ($items->take(2) as $item) {
            $this->actingAs($admin)->delete(route('admin.imports.items.destroy', [$batch->id, $item->id]))
                ->assertRedirect()->assertSessionHasNoErrors();
        }

        $this->assertSame(1, $batch->fresh()->total_items);
        $this->assertSame(1, $batch->fresh()->processed_items);
        $this->actingAs($admin)->delete(route('admin.imports.destroy', $batch))
            ->assertRedirect(route('admin.imports.index'))->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('import_batches', ['id' => $batch->id]);
        $this->assertDatabaseMissing('media', ['id' => $items[2]->media_id]);
    }

    public function test_import_uses_clean_short_description_without_publishing_raw_package_text(): void
    {
        Queue::fake();
        $admin = User::factory()->admin()->create();
        $response = $this->actingAs($admin)->post(route('admin.imports.store'), [
            'name' => 'Clean description',
            'images' => [UploadedFile::fake()->image('mango.jpg')],
        ], ['Accept' => 'application/json'])->assertCreated();
        $batch = ImportBatch::query()->findOrFail($response->json('batch_id'));
        $item = $batch->items()->firstOrFail();
        $item->update([
            'status' => ImportItemStatus::Review,
            'suggested_name' => 'Mango Ice Cream',
            'suggested_metadata' => [
                'description' => 'Mango-shaped ice cream.',
                'detected_text' => '芒果口味冰淇淋 净含量:75g',
            ],
        ]);

        $this->actingAs($admin)->post(route('admin.imports.items.publish.store', [$batch->id, $item->id]), [
            'name' => 'Mango Ice Cream',
            'allows_open_quantity' => false,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('products', [
            'name' => 'Mango Ice Cream',
            'short_description' => 'Mango-shaped ice cream.',
            'description' => null,
        ]);
        $this->assertSame('芒果口味冰淇淋 净含量:75g', $item->fresh()->suggested_metadata['detected_text']);
    }
}
