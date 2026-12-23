<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Archive, ArrowLeft, Pencil } from '@lucide/vue';
import { ref } from 'vue';
import PageHeader from '@/Components/Admin/PageHeader.vue';
import StatusBadge from '@/Components/Admin/StatusBadge.vue';
import ConfirmDialog from '@/Components/Shared/ConfirmDialog.vue';
import Pagination from '@/Components/Shared/Pagination.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import type { Paginated, Product } from '@/types/catalogue';
import { formatMoney, productPackLabel } from '@/Utils/format';

defineProps<{ candidates: Paginated<{ reason: string; first: Product; second: Product }> }>();
const pending = ref<Product | null>(null);
const processing = ref(false);
const archive = () => {
    if (!pending.value || processing.value) return;
    processing.value = true;
    router.patch(route('admin.products.archive', pending.value.slug), {}, {
        preserveScroll: true,
        onFinish: () => { processing.value = false; pending.value = null; },
    });
};
</script>

<template>
    <Head title="Potential duplicates" />
    <AdminLayout>
        <PageHeader eyebrow="Catalogue" title="Potential duplicates" :description="`${candidates.total} candidate pairs. Compare the actual packaging, exact weight, case count and SKU before archiving anything.`">
            <Link :href="route('admin.products.index')" class="btn-secondary"><ArrowLeft class="size-4" /> Products</Link>
        </PageHeader>

        <p class="mb-5 text-sm leading-6 text-slate-600">Matching names and compatible measurements are review signals, not proof of a duplicate. Different recorded weights, case counts or SKUs are kept separate. No products are removed automatically.</p>

        <div v-if="!candidates.data.length" class="surface p-8 text-center text-sm text-slate-500">No matching duplicate candidates on this page.</div>
        <section v-for="pair in candidates.data" :key="pair.first.id + ':' + pair.second.id" class="surface mb-4 overflow-hidden">
            <div class="border-b border-tabarak-line px-4 py-3 text-xs font-bold text-slate-600">{{ pair.reason }}</div>
            <div class="grid gap-0 divide-y divide-tabarak-line sm:grid-cols-2 sm:divide-x sm:divide-y-0">
                <article v-for="product in [pair.first, pair.second]" :key="product.id" class="flex min-w-0 flex-col gap-3 p-4">
                    <div class="grid h-40 place-items-center overflow-hidden rounded-lg bg-tabarak-mist sm:h-52"><img v-if="product.primary_image" :src="product.primary_image.url" :alt="product.name" loading="lazy" class="max-h-full max-w-full object-contain" /></div>
                    <div class="min-w-0 flex-1">
                        <h2 class="break-words font-bold text-tabarak-ink">{{ product.name }}</h2>
                        <p class="mt-1 text-xs text-slate-500">{{ [product.brand?.name, product.category?.name].filter(Boolean).join(' · ') }}</p>
                        <p class="mt-1 text-sm font-semibold">{{ productPackLabel(product) }}</p>
                        <p class="text-xs text-slate-500">{{ product.sku ? 'SKU: ' + product.sku : 'SKU not recorded' }} · {{ product.unit_price ? formatMoney(product.unit_price) : 'Unpriced' }}</p>
                        <div class="mt-2"><StatusBadge :status="product.status" /></div>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <Link :href="route('admin.products.edit', product.slug)" class="btn-secondary flex-1"><Pencil class="size-4" /> Edit</Link>
                        <button type="button" class="btn-secondary flex-1" :disabled="processing" @click="pending = product"><Archive class="size-4" /> Archive</button>
                    </div>
                </article>
            </div>
        </section>
        <Pagination :links="candidates.links" />
        <ConfirmDialog :open="pending !== null" title="Archive this product?" :description="`${pending?.name ?? 'This product'} will be hidden from the shop but kept in the catalogue archive. Only confirm if you have reviewed the actual product.`" confirm-label="Archive product" tone="warning" :processing="processing" @cancel="pending = null" @confirm="archive" />
    </AdminLayout>
</template>
