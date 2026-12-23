<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { ArrowDown, ArrowLeft, ArrowUp, GripVertical, ListOrdered, RotateCcw, Save } from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import PageHeader from '@/Components/Admin/PageHeader.vue';
import StatusBadge from '@/Components/Admin/StatusBadge.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import type { Product, TaxonomyRef } from '@/types/catalogue';
import { productPackLabel } from '@/Utils/format';

const props = defineProps<{
    categories: (TaxonomyRef & { products_count: number })[];
    uncategorizedCount: number;
    categoryId: number;
    products: Product[];
    revision: string;
}>();

const arranged = ref<Product[]>([...props.products]);
const dragged = ref<number | null>(null);
const dirty = computed(() => arranged.value.some((product, index) => product.id !== props.products[index]?.id));
const form = useForm({ category_id: props.categoryId, ids: [] as number[], revision: props.revision });

watch(() => [props.categoryId, props.revision] as const, () => {
    arranged.value = [...props.products];
    dragged.value = null;
});

const move = (from: number, to: number) => {
    if (form.processing || from === to || from < 0 || from >= arranged.value.length || to < 0 || to >= arranged.value.length) return;
    const next = [...arranged.value];
    const [item] = next.splice(from, 1);
    if (!item) return;
    next.splice(to, 0, item);
    arranged.value = next;
};
const moveTo = (index: number, event: Event) => {
    const input = event.target as HTMLInputElement;
    const target = Number(input.value);
    if (!Number.isInteger(target) || target < 1 || target > arranged.value.length) {
        input.value = String(index + 1);
        return;
    }
    move(index, target - 1);
};
const startDrag = (event: DragEvent, id: number) => {
    if (form.processing) {
        event.preventDefault();
        return;
    }
    dragged.value = id;
    if (event.dataTransfer) {
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', String(id));
    }
};
const drop = (index: number) => {
    if (dragged.value !== null) move(arranged.value.findIndex(product => product.id === dragged.value), index);
    dragged.value = null;
};
const groupBrands = () => {
    const groups = new Map<number, Product[]>();
    const unbranded: Product[] = [];
    for (const product of arranged.value) {
        if (!product.brand) {
            unbranded.push(product);
            continue;
        }
        const group = groups.get(product.brand.id) ?? [];
        group.push(product);
        groups.set(product.brand.id, group);
    }
    arranged.value = [...Array.from(groups.values()).flat(), ...unbranded];
};
const changeCategory = (event: Event) => {
    const select = event.target as HTMLSelectElement;
    const categoryId = Number(select.value);
    if (dirty.value && !window.confirm('Discard unsaved changes to the catalogue order?')) {
        select.value = String(props.categoryId);
        return;
    }
    form.clearErrors();
    router.get(route('admin.products.order.index'), { category_id: categoryId });
};
const backToProducts = () => {
    if (dirty.value && !window.confirm('Discard unsaved changes to the catalogue order?')) return;
    router.get(route('admin.products.index'));
};
const save = () => {
    if (!dirty.value || form.processing) return;
    form.category_id = props.categoryId;
    form.ids = arranged.value.map(product => product.id);
    form.revision = props.revision;
    form.put(route('admin.products.order.update'), { preserveScroll: true });
};
const onBeforeUnload = (event: BeforeUnloadEvent) => {
    if (dirty.value && !form.processing) {
        event.preventDefault();
        event.returnValue = '';
    }
};
window.addEventListener('beforeunload', onBeforeUnload);
onBeforeUnmount(() => window.removeEventListener('beforeunload', onBeforeUnload));
</script>

<template>
    <Head title="Arrange catalogue" />
    <AdminLayout>
        <PageHeader eyebrow="Catalogue" title="Arrange catalogue" description="Choose a category and arrange its products in the order customers should see them.">
            <button type="button" class="btn-secondary" :disabled="form.processing" @click="backToProducts"><ArrowLeft class="size-4" /> Products</button>
        </PageHeader>

        <section class="surface space-y-4 p-4 sm:p-5">
            <div class="flex flex-wrap items-end gap-3">
                <label class="min-w-0 flex-1 sm:min-w-64">
                    <span class="field-label">Category</span>
                    <select class="field-input" :value="categoryId" :disabled="form.processing" @change="changeCategory">
                        <option v-for="category in categories" :key="category.id" :value="category.id">{{ category.name }} ({{ category.products_count }})</option>
                        <option :value="0">Uncategorized ({{ uncategorizedCount }})</option>
                    </select>
                </label>
                <button type="button" class="btn-secondary" :disabled="form.processing || arranged.length < 2" @click="groupBrands"><ListOrdered class="size-4" /> Group by brand</button>
                <button type="button" class="btn-secondary" :disabled="form.processing || !dirty" @click="arranged = [...products]"><RotateCcw class="size-4" /> Undo</button>
                <button type="button" class="btn-primary" :disabled="form.processing || !dirty" @click="save"><Save class="size-4" /> {{ form.processing ? 'Saving…' : 'Save order' }}</button>
            </div>
            <p class="text-xs text-slate-500">Drag the handle, use the arrows, or enter a position number. Group by brand keeps the existing sequence within each brand. Nothing is saved until you press Save order.</p>
            <p v-if="form.errors.ids || form.errors.revision || form.errors.category_id" class="rounded-lg bg-red-50 p-3 text-sm font-semibold text-red-700">{{ form.errors.ids || form.errors.revision || form.errors.category_id }}</p>
            <p v-if="dirty" class="text-xs font-bold text-tabarak-orange" role="status">Unsaved changes</p>
        </section>

        <section class="surface mt-4 divide-y divide-tabarak-line overflow-hidden">
            <p v-if="!arranged.length" class="p-8 text-center text-sm text-slate-500">No products in this category.</p>
            <div v-for="(product, index) in arranged" :key="product.id" class="flex min-w-0 items-center gap-2 px-3 py-3 sm:gap-3 sm:px-5" :class="{ 'bg-tabarak-mist': dragged === product.id }" @dragover.prevent @drop.prevent="drop(index)">
                <button type="button" class="hidden cursor-grab touch-none rounded p-1 text-slate-400 active:cursor-grabbing sm:block" :draggable="!form.processing" :aria-label="'Drag ' + product.name" @dragstart="startDrag($event, product.id)" @dragend="dragged = null"><GripVertical class="size-5" /></button>
                <input type="number" inputmode="numeric" class="field-input !w-14 shrink-0 !px-1 text-center text-sm sm:!w-16" :aria-label="'Position for ' + product.name" :value="index + 1" min="1" :max="arranged.length" :disabled="form.processing" @change="moveTo(index, $event)" />
                <div class="grid size-12 shrink-0 place-items-center overflow-hidden rounded-lg bg-tabarak-mist sm:size-14">
                    <img v-if="product.primary_image" :src="product.primary_image.url" :alt="product.name" loading="lazy" class="h-full w-full object-contain" />
                </div>
                <div class="min-w-0 flex-1">
                    <p class="break-words text-sm font-bold text-tabarak-ink">{{ product.name }}</p>
                    <p class="mt-0.5 break-words text-xs text-slate-500">{{ product.brand?.name || 'No brand' }} · {{ productPackLabel(product) }}</p>
                    <div v-if="product.status !== 'published'" class="mt-1"><StatusBadge :status="product.status" /></div>
                </div>
                <div class="flex shrink-0 flex-col gap-1 sm:flex-row">
                    <button type="button" class="admin-table-action !size-11 disabled:opacity-30" :disabled="index === 0 || form.processing" :aria-label="'Move ' + product.name + ' up'" @click="move(index, index - 1)"><ArrowUp class="size-4" /></button>
                    <button type="button" class="admin-table-action !size-11 disabled:opacity-30" :disabled="index === arranged.length - 1 || form.processing" :aria-label="'Move ' + product.name + ' down'" @click="move(index, index + 1)"><ArrowDown class="size-4" /></button>
                </div>
            </div>
        </section>
        <div v-if="arranged.length" class="mt-4 flex justify-end">
            <button type="button" class="btn-primary" :disabled="form.processing || !dirty" @click="save"><Save class="size-4" /> {{ form.processing ? 'Saving…' : 'Save order' }}</button>
        </div>
    </AdminLayout>
</template>
