<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { Image as ImageIcon, Minus, Plus, ShieldCheck, Trash2 } from '@lucide/vue';
import axios from 'axios';
import { computed, ref, watch } from 'vue';
import type { PageProps } from '@/types';
import type { CartItem, CartSummary } from '@/types/orders';
import { formatMoney, productPackLabel } from '@/Utils/format';
import { useStorefrontCart } from '@/Composables/useStorefrontCart';

const props = defineProps<{ item: CartItem }>();
const emit = defineEmits<{ (e: 'synced', cart: CartSummary): void }>();
const page = usePage<PageProps>();
const { queueCartMutation, pendingMutations } = useStorefrontCart();
const isAdmin = computed(() => Boolean(page.props.auth?.user?.is_admin));
const localItem = computed(() => props.item);
const quantityInput = ref<number | string>(props.item.quantity);
const customPriceInput = ref<string | number>(props.item.is_custom_price ? String(props.item.unit_price) : '');
const saveStatus = ref<'idle' | 'saving' | 'saved'>('idle');
const errorMessage = ref<string | null>(null);
const busy = computed(() => pendingMutations.value > 0);

watch(() => props.item, (item) => {
    quantityInput.value = item.quantity;
    customPriceInput.value = item.is_custom_price ? String(item.unit_price) : '';
}, { deep: true });

const maximumQuantity = computed(() => props.item.product.tracks_stock
    ? Math.min(999, Math.max(1, props.item.product.stock_quantity ?? 0)) : 999);
const catalogPrice = computed(() => String(props.item.original_unit_price || props.item.product.unit_price || '0.00'));

function restoreInputs() {
    quantityInput.value = props.item.quantity;
    customPriceInput.value = props.item.is_custom_price ? String(props.item.unit_price) : '';
}

async function syncToServer(payload: { quantity: number; custom_unit_price?: string; reset_custom_price?: boolean }) {
    if (busy.value) return;
    saveStatus.value = 'saving';
    errorMessage.value = null;
    try {
        await queueCartMutation(async () => {
            const response = await axios.patch<{ success: boolean; cart: CartSummary }>(
                route('cart.items.update', props.item.product.slug), payload, { headers: { Accept: 'application/json' } },
            );
            emit('synced', response.data.cart);
        });
        saveStatus.value = 'saved';
    } catch (err: unknown) {
        restoreInputs();
        saveStatus.value = 'idle';
        errorMessage.value = axios.isAxiosError(err)
            ? err.response?.data?.errors?.cart?.[0] || err.response?.data?.message || 'Failed to update item.'
            : 'Failed to update item.';
    }
}

function changeQuantity(newQty: number) {
    if (busy.value) return;
    if (!Number.isInteger(newQty) || newQty < 1 || newQty > maximumQuantity.value) {
        quantityInput.value = props.item.quantity;
        errorMessage.value = `Enter a quantity from 1 to ${maximumQuantity.value}.`;
        return;
    }
    if (newQty === props.item.quantity) return;
    quantityInput.value = newQty;
    void syncToServer({ quantity: newQty });
}

function onQuantityInput() {
    changeQuantity(Number(quantityInput.value));
}

function onPriceBlur() {
    if (busy.value) return;
    if (String(customPriceInput.value).trim() === '') {
        if (props.item.is_custom_price) resetPrice();
        return;
    }
    const value = Number(customPriceInput.value);
    if (!Number.isFinite(value) || value < 0.01 || value > 999999.99) {
        restoreInputs();
        errorMessage.value = 'Enter a valid unit price.';
        return;
    }
    const price = value.toFixed(2);
    customPriceInput.value = price;
    if (price === String(props.item.unit_price)) return;
    void syncToServer({ quantity: props.item.quantity, custom_unit_price: price });
}

function resetPrice() {
    if (busy.value) return;
    customPriceInput.value = '';
    void syncToServer({ quantity: props.item.quantity, reset_custom_price: true });
}

async function remove() {
    if (busy.value) return;
    errorMessage.value = null;
    try {
        await queueCartMutation(async () => {
            const response = await axios.delete<{ success: boolean; cart: CartSummary }>(
                route('cart.items.destroy', props.item.product.slug), { headers: { Accept: 'application/json' } },
            );
            emit('synced', response.data.cart);
        });
    } catch {
        errorMessage.value = 'Could not remove this item. Try again.';
    }
}
</script>

<template>
    <article class="grid grid-cols-[84px_minmax(0,1fr)] gap-3 rounded-[22px] bg-white p-3 sm:grid-cols-[96px_minmax(0,1fr)] sm:gap-4 sm:p-4">
        <div class="grid size-[84px] place-items-center self-start overflow-hidden rounded-[18px] bg-[#F2F1EC] p-2.5 sm:size-24">
            <img v-if="localItem.product.primary_image" :src="localItem.product.primary_image.url" :alt="localItem.product.primary_image.alt_text || localItem.product.name" class="max-h-full max-w-full object-contain" />
            <ImageIcon v-else class="size-6 text-slate-300" />
        </div>

        <div class="min-w-0">
            <p class="truncate text-[9px] font-extrabold uppercase tracking-[0.14em] text-tabarak-orange sm:text-[10px]">
                {{ localItem.product.category?.name || localItem.product.brand?.name || 'Catalogue' }}
            </p>

            <div class="mt-1 flex items-start justify-between gap-2">
                <h2 class="min-w-0 flex-1 font-display text-[15px] font-bold leading-[1.25] tracking-[-0.02em] text-tabarak-ink sm:text-lg">
                    {{ localItem.product.name }}
                </h2>
                <button
                    type="button"
                    class="-mr-1 -mt-1 grid size-9 shrink-0 place-items-center rounded-full text-slate-400 transition hover:bg-red-50 hover:text-red-600 disabled:opacity-50"
                    :disabled="busy"
                    aria-label="Remove item"
                    @click="remove"
                >
                    <Trash2 class="size-4" />
                </button>
            </div>

            <p class="mt-1 text-[11px] font-semibold text-slate-400 sm:text-xs">{{ productPackLabel(localItem.product) }}</p>

            <div v-if="isAdmin" class="mt-3 rounded-[16px] bg-[#FFF4DF] px-3 py-2.5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="flex items-center gap-1.5 text-[9px] font-extrabold uppercase tracking-[0.12em] text-amber-900"><ShieldCheck class="size-3.5" /> Admin price</span>
                    <button v-if="localItem.is_custom_price" type="button" class="text-[10px] font-bold text-amber-900 underline underline-offset-2" :disabled="busy" @click="resetPrice">Reset ${{ catalogPrice }}</button>
                </div>
                <div class="mt-2 flex items-center gap-2">
                    <div class="relative w-28">
                        <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-xs font-bold text-slate-400">$</span>
                        <input v-model="customPriceInput" class="field-input h-11 min-h-11 py-1 pl-7 text-base font-bold" type="number" inputmode="decimal" :aria-label="`Custom unit price for ${localItem.product.name}`" step="0.01" min="0.01" max="999999.99" :placeholder="catalogPrice" :disabled="busy" @input="saveStatus = 'idle'" @blur="onPriceBlur" @keydown.enter.prevent="onPriceBlur" />
                    </div>
                    <span v-if="saveStatus === 'saving'" class="text-[10px] font-semibold text-slate-500">Saving…</span>
                    <span v-else-if="saveStatus === 'saved'" class="text-[10px] font-bold text-emerald-700">Saved</span>
                </div>
            </div>

            <div class="mt-3 flex flex-wrap items-end justify-between gap-3">
                <div class="inline-flex h-11 items-center rounded-full bg-[#F0EFEA] px-0.5">
                    <button type="button" class="grid size-10 place-items-center rounded-full text-slate-500 transition hover:bg-white hover:text-tabarak-ink disabled:opacity-30" :disabled="busy || localItem.quantity <= 1" aria-label="Decrease quantity" @click="changeQuantity(localItem.quantity - 1)"><Minus class="size-3.5" /></button>
                    <input v-model.number="quantityInput" :disabled="busy" inputmode="numeric" :aria-label="`Quantity for ${localItem.product.name}`" class="h-10 w-10 border-0 bg-transparent p-0 text-center text-sm font-extrabold text-tabarak-ink focus:ring-0 [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:m-0 [&::-webkit-outer-spin-button]:m-0" type="number" min="1" :max="maximumQuantity" @change="onQuantityInput" @keydown.enter.prevent="onQuantityInput" />
                    <button type="button" class="grid size-10 place-items-center rounded-full text-slate-500 transition hover:bg-white hover:text-tabarak-ink disabled:opacity-30" :disabled="busy || localItem.quantity >= maximumQuantity" aria-label="Increase quantity" @click="changeQuantity(localItem.quantity + 1)"><Plus class="size-3.5" /></button>
                </div>

                <div class="min-w-0 text-right">
                    <p class="font-display text-lg font-bold tracking-[-0.03em] text-tabarak-ink sm:text-xl">{{ formatMoney(localItem.line_total) }}</p>
                    <p v-if="localItem.quantity > 1" class="mt-0.5 text-[10px] font-semibold text-slate-400">{{ formatMoney(localItem.unit_price) }} each</p>
                </div>
            </div>

            <p v-if="!isAdmin && saveStatus === 'saving'" class="mt-2 text-xs font-semibold text-slate-500" aria-live="polite">Saving quantity…</p>
            <p v-if="localItem.product.tracks_stock" class="mt-2 text-[10px] font-semibold text-slate-400">{{ localItem.product.stock_quantity }} available</p>
            <p v-if="errorMessage" class="mt-2 text-xs font-bold text-red-600" role="alert">{{ errorMessage }}</p>
        </div>
    </article>
</template>
