<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Save } from '@lucide/vue';
import { computed, reactive, watch } from 'vue';
import Pagination from '@/Components/Shared/Pagination.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import type { Paginated, Product } from '@/types/catalogue';

const props = defineProps<{ products: Paginated<Product> }>();
const prices = reactive<Record<number, string | number>>({});
const form = useForm<{ items: { id: number; unit_price: string | number }[] }>({ items: [] });
const valid = (value: string | number | undefined) => /^\d+(?:\.\d{1,2})?$/.test(String(value ?? '')) && Number(value) >= 0.01 && Number(value) <= 9999999999.99;
const drafts = computed(() => props.products.data.filter(product => valid(prices[product.id])).map(product => ({ id: product.id, unit_price: prices[product.id] })));
const invalid = computed(() => props.products.data.some(product => String(prices[product.id] ?? '').trim() !== '' && !valid(prices[product.id])));
watch(() => props.products.data, products => {
    const live = new Set(products.map(product => product.id));
    for (const id of Object.keys(prices).map(Number)) if (!live.has(id)) delete prices[id];
});
const save = () => {
    if (form.processing || invalid.value || !drafts.value.length) return;
    form.items = drafts.value;
    const ids = form.items.map(item => item.id);
    form.patch(route('admin.imports.missing-prices.update'), {
        preserveScroll: true,
        onSuccess: () => { ids.forEach(id => delete prices[id]); form.reset(); },
    });
};
const next = (event: KeyboardEvent) => {
    const inputs = Array.from(document.querySelectorAll<HTMLInputElement>('[data-global-price]'));
    const index = inputs.indexOf(event.currentTarget as HTMLInputElement);
    if (index >= 0 && index < inputs.length - 1) inputs[index + 1].focus();
};
</script>

<template>
    <Head title="All missing prices" />
    <AdminLayout>
        <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="eyebrow">Catalogue pricing</p>
                <h1 class="mt-1 font-display text-2xl font-bold">All missing prices</h1>
                <p class="mt-1 text-sm text-slate-500">{{ products.total }} published products without prices, including products from deleted import batches.</p>
            </div>
            <Link :href="route('admin.imports.index')" class="btn-secondary"><ArrowLeft class="size-4" /> Import history</Link>
        </div>
        <section class="overflow-hidden rounded-xl border border-tabarak-line bg-white">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-tabarak-line p-4">
                <p class="text-xs text-slate-500">Fill prices on this page and save together. Blank fields stay unchanged. Save before moving to another page.</p>
                <button type="button" class="btn-primary" :disabled="form.processing || invalid || !drafts.length" @click="save"><Save class="size-4" /> {{ form.processing ? 'Saving…' : 'Save prices (' + drafts.length + ')' }}</button>
            </div>
            <div v-if="Object.keys(form.errors).length" role="alert" class="bg-red-50 px-4 py-3 text-sm text-red-700">{{ Object.values(form.errors).join(' ') }}</div>
            <div v-for="product in products.data" :key="product.id" class="flex flex-wrap items-center gap-3 border-b border-tabarak-line p-3">
                <img v-if="product.primary_image" :src="product.primary_image.url" :alt="product.name" loading="lazy" class="size-14 rounded-lg bg-tabarak-mist object-contain" />
                <div v-else class="size-14 rounded-lg bg-tabarak-mist"></div>
                <div class="min-w-0 flex-1">
                    <Link :href="route('admin.products.edit', product.slug)" class="break-words text-sm font-bold hover:text-tabarak-orange">{{ product.name }}</Link>
                    <p class="text-xs text-slate-500">{{ [product.sku, product.brand?.name, product.category?.name].filter(Boolean).join(' · ') }}</p>
                </div>
                <label class="w-32">
                    <span class="sr-only">Price for {{ product.name }}</span>
                    <div class="flex items-center gap-1 rounded-lg border border-tabarak-line px-2">
                        <span class="text-xs text-slate-500">$</span>
                        <input v-model="prices[product.id]" data-global-price type="number" inputmode="decimal" min="0.01" max="9999999999.99" step="0.01" placeholder="Price" class="min-h-11 w-full min-w-0 border-0 bg-transparent px-0 text-base focus:ring-0" :disabled="form.processing" @keydown.enter.prevent="next" />
                    </div>
                    <span v-if="String(prices[product.id] ?? '').trim() && !valid(prices[product.id])" class="text-xs text-red-600">Invalid price</span>
                </label>
            </div>
            <p v-if="!products.data.length" class="p-8 text-center text-sm text-slate-500">No products without prices on this page.</p>
        </section>
        <div v-if="!form.processing" class="mt-6"><Pagination :links="products.links" /></div>
    </AdminLayout>
</template>
