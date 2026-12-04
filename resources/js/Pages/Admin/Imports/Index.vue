<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ArrowRight, ShieldCheck, Trash2 } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import ConfirmDialog from '@/Components/Shared/ConfirmDialog.vue';
import AiAnalyzerStatus from '@/Components/Admin/AiAnalyzerStatus.vue';
import BulkImportUploader from '@/Components/Admin/BulkImportUploader.vue';
import DataTable from '@/Components/Admin/DataTable.vue';
import PageHeader from '@/Components/Admin/PageHeader.vue';
import StatusBadge from '@/Components/Admin/StatusBadge.vue';
import Pagination from '@/Components/Shared/Pagination.vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import type { ImportBatch, ImportConfiguration, Paginated } from '@/types/catalogue';
import { formatDate } from '@/Utils/format';

const props = defineProps<{ batches: Paginated<ImportBatch>; importConfig: ImportConfiguration; missingPriceCount: number }>();
const deleteForm = useForm<{ ids: number[] }>({ ids: [] });
const selected = ref<number[]>([]);
const deleting = ref<ImportBatch[]>([]);
const eligible = computed(() => props.batches.data.filter(batch => !batch.has_protected_items));
const selectedBatches = computed(() => eligible.value.filter(batch => selected.value.includes(batch.id)));
const allSelected = computed(() => eligible.value.length > 0 && selectedBatches.value.length === eligible.value.length);
const toggleAll = () => { selected.value = allSelected.value ? [] : eligible.value.map(batch => batch.id); };
watch(eligible, batches => { selected.value = selected.value.filter(id => batches.some(batch => batch.id === id)); });
const destroyBatch = () => {
    if (!deleting.value.length || deleteForm.processing) return;
    deleteForm.ids = deleting.value.map(batch => batch.id);
    deleteForm.post(route('admin.imports.destroy-many'), {
        preserveScroll: true,
        onSuccess: () => { selected.value = []; deleteForm.reset(); },
        onFinish: () => { deleting.value = []; },
    });
};
</script>

<template>
    <Head title="Bulk import" />
    <AdminLayout>
        <PageHeader
            eyebrow="AI-assisted import"
            title="Bulk product image import"
            description="Upload a large image set once, then review each AI-assisted product draft before publishing."
        />

        <AiAnalyzerStatus :analyzer="importConfig.analyzer" class="mb-5" />

        <div class="mb-7 grid gap-5 lg:grid-cols-[minmax(0,1fr)_300px]">
            <BulkImportUploader :config="importConfig" />
            <aside class="rounded-lg bg-tabarak-blue p-6 text-white shadow-[0_14px_34px_rgba(64,88,225,0.18)]">
                <span class="grid size-12 place-items-center rounded-lg bg-white/10 text-[#FFC2A5]"><ShieldCheck class="size-6" /></span>
                <h2 class="mt-5 font-display text-2xl font-bold">Human approval stays mandatory.</h2>
                <p class="mt-3 text-sm leading-6 text-white/75">Detected names and package details remain drafts. AI never publishes products automatically.</p>
            </aside>
        </div>

        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <h2 class="admin-section-title">Import history</h2>
            <div class="flex flex-wrap items-center gap-3">
                <Link :href="route('admin.imports.missing-prices.index')" class="btn-secondary !min-h-10 text-xs">All missing prices ({{ missingPriceCount }})</Link>
                <span class="text-xs font-semibold text-slate-400">{{ batches.total }} batches</span>
            </div>
        </div>
        <div class="mb-3 flex flex-wrap items-center gap-3 rounded-lg border border-tabarak-line bg-white p-3">
            <label class="inline-flex min-h-10 items-center gap-2 text-xs font-semibold">
                <input type="checkbox" class="size-5 rounded border-tabarak-line" :checked="allSelected" :indeterminate="selectedBatches.length > 0 && !allSelected" :disabled="!eligible.length || deleteForm.processing" @change="toggleAll" /> Select all on this page
            </label>
            <span class="text-xs text-slate-500">{{ selectedBatches.length }} selected</span>
            <button type="button" class="ml-auto inline-flex min-h-10 items-center gap-2 rounded-lg border border-red-200 px-3 text-xs font-bold text-red-600 hover:bg-red-50 disabled:opacity-40" :disabled="!selectedBatches.length || deleteForm.processing" @click="deleting = [...selectedBatches]"><Trash2 class="size-4" /> Delete selected ({{ selectedBatches.length }})</button>
        </div>
        <p v-if="Object.keys(deleteForm.errors).length" role="alert" class="mb-3 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">{{ Object.values(deleteForm.errors).join(' ') }}</p>
        <DataTable label="Import batches">
            <thead class="text-xs uppercase tracking-wider text-slate-500">
                <tr>
                    <th class="w-10 px-3 py-3"><span class="sr-only">Select batch</span></th>
                    <th class="px-4 py-3">Batch</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3">Progress</th>
                    <th class="hidden px-4 py-3 lg:table-cell">Created by</th>
                    <th class="hidden px-4 py-3 xl:table-cell">Created</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-tabarak-line">
                <tr v-for="batch in batches.data" :key="batch.id">
                    <td class="px-3 py-3"><input v-model="selected" type="checkbox" :value="batch.id" :aria-label="'Select batch ' + batch.id" :disabled="!!batch.has_protected_items || deleteForm.processing" class="size-5 rounded border-tabarak-line" /></td>
                    <td class="px-4 py-3 font-bold text-tabarak-ink">
                        {{ batch.name }}
                        <Link v-if="batch.missing_price_count" :href="route('admin.imports.show', { importBatch: batch.id, view: 'missing' })" class="mt-1 block text-xs font-semibold text-tabarak-orange">
                            {{ batch.missing_price_count }} missing price(s) · Add prices
                        </Link>
                    </td>
                    <td class="px-4 py-3"><StatusBadge :status="batch.status" /></td>
                    <td class="px-4 py-3 text-slate-500">{{ batch.processed_items }} / {{ batch.total_items }}</td>
                    <td class="hidden px-4 py-3 text-slate-500 lg:table-cell">{{ batch.creator?.name || 'Former admin' }}</td>
                    <td class="hidden px-4 py-3 text-slate-500 xl:table-cell">{{ formatDate(batch.created_at) }}</td>
                    <td class="px-4 py-3 text-right">
                        <Link :href="route('admin.imports.show', batch.id)" class="inline-flex min-h-10 items-center gap-1 rounded-md px-2 text-sm font-bold text-tabarak-blue hover:text-tabarak-orange">
                            Review <ArrowRight class="size-4" />
                        </Link>
                        <button type="button" class="inline-flex size-11 items-center justify-center rounded-lg border border-red-200 text-red-600 hover:bg-red-50 disabled:border-transparent disabled:text-slate-300" :disabled="!!batch.has_protected_items || deleteForm.processing" :title="batch.has_protected_items ? 'Analysis is still running' : 'Delete batch'" :aria-label="'Delete batch ' + batch.id" @click="deleting = [batch]"><Trash2 class="size-4" /></button>
                    </td>
                </tr>
            </tbody>
        </DataTable>
        <div class="mt-8"><Pagination :links="batches.links" /></div>
        <ConfirmDialog :open="deleting.length > 0" title="Delete import history?" :description="`Delete ${deleting.length} selected batch(es) and their unpublished drafts? Published products, their images and prices will stay in the catalogue. Unpriced products remain available under All missing prices. Unused images and import history are permanently removed.`" confirm-label="Delete batch history" :processing="deleteForm.processing" @cancel="deleting = []" @confirm="destroyBatch" />
    </AdminLayout>
</template>
