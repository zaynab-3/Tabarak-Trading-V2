<?php

namespace App\Models;

use App\Enums\ProductStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Product extends Model
{
    use HasFactory;

    protected $fillable = [
        'category_id', 'brand_id', 'name', 'slug', 'normalized_name', 'sku',
        'description', 'short_description', 'weight_value', 'weight_unit', 'catalogue_sort_order',
        'pack_quantity', 'allows_open_quantity', 'stock_quantity', 'unit_label', 'unit_price', 'status', 'is_featured', 'published_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => ProductStatus::class,
            'weight_value' => 'decimal:2',
            'catalogue_sort_order' => 'integer',
            'unit_price' => 'decimal:2',
            'allows_open_quantity' => 'boolean',
            'stock_quantity' => 'integer',
            'is_featured' => 'boolean',
            'published_at' => 'datetime',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderByDesc('is_primary')->orderBy('sort_order');
    }

    public function primaryImage(): HasOne
    {
        return $this->hasOne(ProductImage::class)->where('is_primary', true);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', ProductStatus::Published)->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    public function scopeCatalogueOrder(Builder $query): Builder
    {
        // All catalogue surfaces share this stable order. Uncategorized and
        // not-yet-positioned items follow the explicitly arranged products.
        return $query
            ->orderByRaw('CASE WHEN products.category_id IS NULL THEN 1 ELSE 0 END')
            ->orderBy(Category::query()->select('sort_order')->whereColumn('categories.id', 'products.category_id'))
            ->orderBy(Category::query()->select('name')->whereColumn('categories.id', 'products.category_id'))
            ->orderBy('products.category_id')
            ->orderByRaw('CASE WHEN products.catalogue_sort_order IS NULL THEN 1 ELSE 0 END')
            ->orderBy('products.catalogue_sort_order')
            ->orderByRaw('CASE WHEN products.brand_id IS NULL THEN 1 ELSE 0 END')
            ->orderBy(Brand::query()->select('name')->whereColumn('brands.id', 'products.brand_id'))
            ->orderBy('products.name')
            ->orderBy('products.id');
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}

