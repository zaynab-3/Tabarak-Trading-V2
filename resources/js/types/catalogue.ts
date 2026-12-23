export interface MediaItem {
    id: number;
    url: string;
    alt_text: string | null;
    width?: number | null;
    height?: number | null;
    original_name?: string;
    mime_type?: string;
    size?: number;
    original_size?: number | null;
    optimized_at?: string | null;
    sort_order?: number;
    product_images_count?: number;
    import_items_count?: number;
    category_images_count?: number;
    brand_logos_count?: number;
}

export interface TaxonomyRef {
    id: number;
    name: string;
    slug?: string;
}

export interface ProductImage {
    id: number;
    sort_order: number;
    is_primary: boolean;
    media: MediaItem;
}

export interface Product {
    id: number;
    name: string;
    slug: string;
    sku: string | null;
    short_description: string | null;
    description?: string | null;
    weight_value: string | number | null;
    weight_unit: string | null;
    pack_quantity: number | null;
    allows_open_quantity: boolean;
    stock_quantity: number | null;
    tracks_stock: boolean;
    is_available: boolean;
    unit_label: string | null;
    unit_price: string | number | null;
    currency: 'USD';
    status: 'draft' | 'published' | 'archived';
    is_featured: boolean;
    updated_at?: string;
    brand: TaxonomyRef | null;
    category: TaxonomyRef | null;
    primary_image: MediaItem | null;
    images?: ProductImage[];
    variants?: Array<Record<string, unknown>>;
}

export interface Category extends TaxonomyRef {
    description: string | null;
    parent_id?: number | null;
    parent?: TaxonomyRef | null;
    image_id?: number | null;
    image?: MediaItem | null;
    sort_order: number;
    is_active: boolean;
    products_count: number;
}

export interface Brand extends TaxonomyRef {
    description: string | null;
    logo_image_id?: number | null;
    logo?: MediaItem | null;
    is_active: boolean;
    products_count: number;
}

export interface PaginationLink { url: string | null; label: string; active: boolean; }
export interface Paginated<T> { data: T[]; links: PaginationLink[]; current_page: number; last_page: number; from: number | null; to: number | null; total: number; }

export type ImportPublishDraft = {
    id: number;
    name: string;
    brand: string;
    category_id: string | number;
    pack_quantity: string | number;
    sku: string;
    short_description: string;
    description: string;
    weight_value: string | number;
    weight_unit: string;
    unit_price: string | number;
    allows_open_quantity: boolean;
}

export interface ImportItem {
    id: number;
    import_batch_id: number;
    status: string;
    suggested_name: string | null;
    suggested_brand: string | null;
    suggested_category: string | null;
    suggested_weight: string | null;
    suggested_weight_value: number | null;
    suggested_weight_unit: string | null;
    suggested_case_quantity: number | null;
    confidence: string | null;
    warnings: string[] | null;
    suggested_metadata: Record<string, string | null> | null;
    media: MediaItem;
    approved_product_id: number | null;
    approved_product?: Pick<Product, 'id' | 'name' | 'slug' | 'unit_price' | 'status'> | null;
}

export interface ProductImageAnalyzerStatus {
    driver: string;
    enabled: boolean;
    provider: string;
    model: string | null;
}

export interface ImportConfiguration {
    upload_chunk_size: number;
    max_image_size_mb: number;
    analyzer: ProductImageAnalyzerStatus;
}

export interface ImportBatch {
    id: number;
    name: string | null;
    status: string;
    total_items: number;
    processed_items: number;
    approved_items: number;
    missing_price_count?: number;
    has_protected_items?: boolean;
    rejected_items: number;
    created_at: string;
    creator?: { id: number; name: string } | null;
    items?: ImportItem[];
}
