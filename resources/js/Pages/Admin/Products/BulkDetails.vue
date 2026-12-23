<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Filter, RotateCcw, Save } from '@lucide/vue';
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue';
import PageHeader from '@/Components/Admin/PageHeader.vue';
import StatusBadge from '@/Components/Admin/StatusBadge.vue';
import Pagination from '@/Components/Shared/Pagination.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import type { Paginated, Product, TaxonomyRef } from '@/types/catalogue';

type Row = Product & { revision: string };
type Fields = { weight_value: string | number; weight_unit: string; pack_quantity: string | number; unit_price: string | number };
type Changes = Partial<{ weight_value: number | null; weight_unit: string | null; pack_quantity: number | null; unit_price: number | null }>;
type Draft = { id: number; revision: string; changes: Changes };
const props = defineProps<{
    products: Paginated<Row>;
    filters: { search?: string; category?: number | string; brand?: number | string; status?: string; missing?: string; sort?: string };
    categories: TaxonomyRef[];
    brands: TaxonomyRef[];
    statuses: string[];
    weightUnits: string[];
}>();

const filters = reactive({ search: '', category: '', brand: '', status: '', missing: '', sort: 'catalogue', ...props.filters });
const selected = ref<number[]>([]);
const edits = ref<Record<number, Fields>>({});
const numericText = (value: string | number | null | undefined) => value == null || value === '' ? '' : String(Number(value));
const initial = (product: Row): Fields => ({
    weight_value: numericText(product.weight_value),
    weight_unit: product.weight_unit ?? '',
    pack_quantity: numericText(product.pack_quantity),
    unit_price: numericText(product.unit_price),
});
const resetRows = () => {
    edits.value = Object.fromEntries(props.products.data.map(product => [product.id, initial(product)]));
    selected.value = [];
};
resetRows();
watch(() => props.products.data.map(product => product.id + ':' + product.revision).join('|'), resetRows);

const toNumber = (value: string | number) => String(value).trim() === '' ? null : Number(value);
const validNumber = (value: string | number, max: number, integer = false) =>
    String(value).trim() === '' || ((integer ? /^\d+$/ : /^\d+(?:\.\d{1,2})?$/).test(String(value))
        && Number(value) >= (integer ? 1 : 0.01) && Number(value) <= max);
const changesFor = (product: Row): Changes => {
    const row = edits.value[product.id];
    const before = initial(product);
    const changes: Changes = {};
    if (!row) return changes;
    if (numericText(row.weight_value) !== numericText(before.weight_value) || row.weight_unit !== before.weight_unit) {
        changes.weight_value = toNumber(row.weight_value);
        changes.weight_unit = row.weight_unit || null;
    }
    if (numericText(row.pack_quantity) !== numericText(before.pack_quantity)) changes.pack_quantity = toNumber(row.pack_quantity);
    if (numericText(row.unit_price) !== numericText(before.unit_price)) changes.unit_price = toNumber(row.unit_price);
    return changes;
};
const errorFor = (product: Row): string | null => {
    const row = edits.value[product.id];
    if (!row) return null;
    const changes = changesFor(product);
    if ('weight_value' in changes && (!validNumber(row.weight_value, 99999999.99)
        || ((String(row.weight_value).trim() === '') !== (row.weight_unit === ''))
        || (row.weight_unit !== '' && !props.weightUnits.includes(row.weight_unit)))) return 'Enter a valid weight and unit, or clear both.';
    if ('pack_quantity' in changes && !validNumber(row.pack_quantity, 100000, true)) return 'Case quantity must be a whole number from 1 to 100,000.';
    if ('unit_price' in changes && !validNumber(row.unit_price, 9999999999.99)) return 'Price must be positive with at most two decimals.';
    return null;
};
const drafts = computed<Draft[]>(() => props.products.data.flatMap(product => {
    const changes = changesFor(product);
    return Object.keys(changes).length ? [{ id: product.id, revision: product.revision, changes }] : [];
}));
const invalid = computed(() => props.products.data.some(product => errorFor(product) !== null));
const form = useForm<{ items: Draft[] }>({ items: [] });
const allSelected = computed(() => props.products.data.length > 0 && props.products.data.every(product => selected.value.includes(product.id)));
const toggleAll = () => { selected.value = allSelected.value ? [] : props.products.data.map(product => product.id); };

const bulkField = ref<'unit_price' | 'pack_quantity' | 'weight_value'>('unit_price');
const bulkValue = ref<string | number>('');
const bulkUnit = ref('g');
const bulkValid = computed(() => selected.value.length > 0 && String(bulkValue.value).trim() !== ''
    && validNumber(bulkValue.value, bulkField.value === 'unit_price' ? 9999999999.99 : bulkField.value === 'pack_quantity' ? 100000 : 99999999.99, bulkField.value === 'pack_quantity')
    && (bulkField.value !== 'weight_value' || props.weightUnits.includes(bulkUnit.value)));
const fillSelected = () => {
    if (!bulkValid.value || form.processing) return;
    for (const id of selected.value) {
        const row = edits.value[id];
        if (!row) continue;
        row[bulkField.value] = bulkValue.value;
        if (bulkField.value === 'weight_value') row.weight_unit = bulkUnit.value;
    }
};
const save = () => {
    if (!drafts.value.length || invalid.value || form.processing) return;
    form.items = drafts.value;
    form.put(route('admin.products.bulk.update'), { preserveScroll: true, onSuccess: () => { resetRows(); form.reset(); } });
};
const allowLeave = () => !drafts.value.length || window.confirm('Discard unsaved product changes?');
const applyFilters = () => {
    if (form.processing || !allowLeave()) return;
    router.get(route('admin.products.bulk.index'), { ...filters }, { replace: true });
};
const backToProducts = () => { if (allowLeave()) router.get(route('admin.products.index')); };
const discard = () => { if (allowLeave()) { resetRows(); form.clearErrors(); } };
const unload = (event: BeforeUnloadEvent) => {
    if (drafts.value.length && !form.processing) { event.preventDefault(); event.returnValue = ''; }
};
window.addEventListener('beforeunload', unload);
onBeforeUnmount(() => window.removeEventListener('beforeunload', unload));
</script>

<template>
    <Head title="Bulk product details" />
    <AdminLayout>
        <PageHeader eyebrow="Catalogue" title="Bulk product details" :description="`${products.total} matching products. Edit prices, net weights and wholesale case counts without republishing products.`">
            <button type="button" class="btn-secondary" :disabled="form.processing" @click="backToProducts"><ArrowLeft class="size-4" /> Products</button>
        </PageHeader>

        <form class="surface mb-4 grid gap-3 p-4 sm:grid-cols-2 xl:grid-cols-5" @submit.prevent="applyFilters">
            <label><span class="field-label">Search</span><input v-model="filters.search" class="field-input" placeholder="Product name or SKU" /></label>
            <label><span class="field-label">Category</span><select v-model="filters.category" class="field-input"><option value="">All categories</option><option v-for="category in categories" :key="category.id" :value="category.id">{{ category.name }}</option></select></label>
            <label><span class="field-label">Brand</span><select v-model="filters.brand" class="field-input"><option value="">All brands</option><option v-for="brand in brands" :key="brand.id" :value="brand.id">{{ brand.name }}</option></select></label>
            <label><span class="field-label">Status</span><select v-model="filters.status" class="field-input"><option value="">All statuses</option><option v-for="status in statuses" :key="status" :value="status">{{ status }}</option></select></label>
            <label><span class="field-label">Missing details</span><select v-model="filters.missing" class="field-input"><option value="">All products</option><option value="any">Any missing detail</option><option value="weight">Net weight</option><option value="case">Units per case</option><option value="price">USD price</option></select></label>
            <div class="flex flex-wrap gap-2 sm:col-span-2 xl:col-span-5"><button type="submit" class="btn-secondary" :disabled="form.processing"><Filter class="size-4" /> Apply filters</button></div>
        </form>

        <section class="surface mb-4 space-y-3 p-4">
            <div class="flex flex-wrap items-end gap-3">
                <label class="flex min-h-11 shrink-0 items-center gap-2 text-sm font-bold"><input type="checkbox" class="size-5 rounded border-tabarak-line" :checked="allSelected" :disabled="form.processing" @change="toggleAll" /> Select page ({{ selected.length }})</label>
                <label class="min-w-36 flex-1"><span class="field-label">Fill selected products</span><select v-model="bulkField" class="field-input"><option value="unit_price">USD price</option><option value="weight_value">Net weight</option><option value="pack_quantity">Units per case</option></select></label>
                <label class="w-32"><span class="field-label">Value</span><input v-model="bulkValue" class="field-input" type="number" inputmode="decimal" :min="bulkField === 'pack_quantity' ? 1 : 0.01" :step="bulkField === 'pack_quantity' ? 1 : 0.01" /></label>
                <label v-if="bulkField === 'weight_value'" class="w-24"><span class="field-label">Unit</span><select v-model="bulkUnit" class="field-input"><option v-for="unit in weightUnits" :key="unit" :value="unit">{{ unit }}</option></select></label>
                <button class="btn-secondary" type="button" :disabled="!bulkValid || form.processing" @click="fillSelected">Apply value</button>
            </div>
            <div class="flex flex-wrap items-center justify-between gap-2 border-t border-tabarak-line pt-3">
                <p class="text-xs text-slate-500">Values are only applied to selected products on this page. Review changes before saving.</p>
                <div class="flex flex-wrap gap-2">
                    <button type="button" class="btn-secondary" :disabled="!drafts.length || form.processing" @click="discard"><RotateCcw class="size-4" /> Undo changes</button>
                    <button type="button" class="btn-primary" :disabled="!drafts.length || invalid || form.processing" @click="save"><Save class="size-4" /> {{ form.processing ? 'Saving…' : 'Save changes (' + drafts.length + ')' }}</button>
                </div>
            </div>
            <p v-if="Object.keys(form.errors).length" role="alert" class="rounded-lg bg-red-50 p-3 text-sm font-semibold text-red-700">{{ Object.values(form.errors).join(' ') }}</p>
        </section>

        <section class="surface divide-y divide-tabarak-line overflow-hidden">
            <p v-if="!products.data.length" class="p-8 text-center text-sm text-slate-500">No matching products.</p>
            <article v-for="product in products.data" :key="product.id" class="grid grid-cols-2 items-center gap-3 p-3 sm:p-4 lg:grid-cols-[minmax(180px,1.5fr)_minmax(155px,1fr)_minmax(80px,.6fr)_minmax(100px,.6fr)]" :class="{ 'bg-orange-50/40': Object.keys(changesFor(product)).length }">
                <div class="col-span-2 flex min-w-0 items-center gap-3 lg:col-span-1">
                    <input v-model="selected" type="checkbox" :value="product.id" :disabled="form.processing" :aria-label="'Select ' + product.name" class="size-5 shrink-0 rounded border-tabarak-line" />
                    <div class="grid size-14 shrink-0 place-items-center overflow-hidden rounded-lg bg-tabarak-mist"><img v-if="product.primary_image" :src="product.primary_image.url" :alt="product.name" loading="lazy" class="h-full w-full object-contain" /></div>
                    <div class="min-w-0 flex-1">
                        <a :href="route('admin.products.edit', product.slug)" target="_blank" rel="noopener" class="break-words text-sm font-bold hover:text-tabarak-orange">{{ product.name }}</a>
                        <p class="text-xs text-slate-500">{{ [product.brand?.name, product.category?.name, product.sku].filter(Boolean).join(' · ') }}</p>
                        <div v-if="product.status !== 'published'" class="mt-1"><StatusBadge :status="product.status" /></div>
                    </div>
                </div>
                <div v-if="edits[product.id]" class="col-span-2 grid grid-cols-[1fr_5rem] gap-1 lg:col-span-1">
                    <label class="min-w-0"><span class="field-label">Net weight</span><input v-model="edits[product.id].weight_value" class="field-input" type="number" inputmode="decimal" min="0.01" max="99999999.99" step="0.01" placeholder="Unknown" :disabled="form.processing" :aria-label="'Net weight for ' + product.name" /></label>
                    <label><span class="field-label">Unit</span><select v-model="edits[product.id].weight_unit" class="field-input !px-1.5" :disabled="form.processing" :aria-label="'Weight unit for ' + product.name"><option value="">—</option><option v-if="edits[product.id].weight_unit && !weightUnits.includes(edits[product.id].weight_unit)" :value="edits[product.id].weight_unit">{{ edits[product.id].weight_unit }}</option><option v-for="unit in weightUnits" :key="unit" :value="unit">{{ unit }}</option></select></label>
                </div>
                <label v-if="edits[product.id]"><span class="field-label">Units per case</span><input v-model="edits[product.id].pack_quantity" class="field-input" type="number" inputmode="numeric" min="1" max="100000" step="1" placeholder="Unknown" :disabled="form.processing" :aria-label="'Case quantity for ' + product.name" /></label>
                <label v-if="edits[product.id]"><span class="field-label">USD price</span><input v-model="edits[product.id].unit_price" class="field-input" type="number" inputmode="decimal" min="0.01" max="9999999999.99" step="0.01" placeholder="Unpriced" :disabled="form.processing" :aria-label="'USD price for ' + product.name" /></label>
                <p v-if="errorFor(product)" class="col-span-2 text-xs font-semibold text-red-700 lg:col-span-4">{{ errorFor(product) }}</p>
            </article>
        </section>
        <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
            <div v-if="!drafts.length && !form.processing"><Pagination :links="products.links" /></div>
            <p v-else class="text-sm text-slate-500">Save or undo changes before moving to another page.</p>
            <button type="button" class="btn-primary" :disabled="!drafts.length || invalid || form.processing" @click="save"><Save class="size-4" /> {{ form.processing ? 'Saving…' : 'Save changes (' + drafts.length + ')' }}</button>
        </div>
    </AdminLayout>
</template>
