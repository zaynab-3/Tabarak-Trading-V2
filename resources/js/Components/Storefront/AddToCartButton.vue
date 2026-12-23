<script setup lang="ts">
import { Check, Minus, Plus, ShoppingBag } from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import axios from 'axios';
import type { Product } from '@/types/catalogue';
import type { CartSummary } from '@/types/orders';
import { useStorefrontCart } from '@/Composables/useStorefrontCart';

const props = withDefaults(defineProps<{ product: Product; compact?: boolean }>(), {
    compact: false,
});

const { cart, syncCart, queueCartMutation } = useStorefrontCart();
const quantity = ref<number | string>(1);
const processing = ref(false);
const added = ref(false);
const error = ref('');
let resetTimer: ReturnType<typeof setTimeout> | undefined;
let alive = true;

const inCart = computed(() => cart.value.items.find(item => item.product.id === props.product.id)?.quantity ?? 0);
const maximum = computed(() => {
    const limit = props.product.tracks_stock ? Math.min(999, Math.max(0, props.product.stock_quantity ?? 0)) : 999;
    return Math.max(0, limit - inCart.value);
});
const valid = computed(() => Number.isInteger(Number(quantity.value)) && Number(quantity.value) >= 1 && Number(quantity.value) <= maximum.value);

watch(maximum, (limit) => {
    if (Number(quantity.value) > limit) quantity.value = Math.max(1, limit);
});

function changeQuantity(amount: number) {
    quantity.value = Math.max(1, Math.min(maximum.value, (Number(quantity.value) || 1) + amount));
}

async function add() {
    if (processing.value || !props.product.is_available || !valid.value) return;
    const requested = Number(quantity.value);
    const productId = props.product.id;
    const slug = props.product.slug;
    processing.value = true;
    error.value = '';
    added.value = false;

    try {
        await queueCartMutation(async () => {
            const response = await axios.post<{ success: boolean; cart: CartSummary }>(
                route('cart.items.store', slug),
                { quantity: requested },
                { headers: { Accept: 'application/json' } },
            );
            if (response.data.cart) syncCart(response.data.cart);
        });
        if (!alive || props.product.id !== productId) return;
        added.value = true;
        quantity.value = 1;
        if (resetTimer) clearTimeout(resetTimer);
        resetTimer = setTimeout(() => { added.value = false; }, 1500);
    } catch (err: unknown) {
        if (!alive || props.product.id !== productId) return;
        error.value = axios.isAxiosError(err)
            ? err.response?.data?.errors?.cart?.[0] || err.response?.data?.errors?.quantity?.[0] || err.response?.data?.message || 'Could not add this item. Try again.'
            : 'Could not add this item. Try again.';
    } finally {
        processing.value = false;
    }
}

onBeforeUnmount(() => {
    alive = false;
    if (resetTimer) clearTimeout(resetTimer);
});
</script>

<template>
    <div class="min-w-0" :class="compact ? 'w-full' : ''">
        <form v-if="product.is_available && maximum > 0" class="flex flex-wrap items-center gap-1.5" @submit.prevent="add">
            <div class="inline-flex h-11 min-w-0 items-center rounded-full bg-white ring-1 ring-inset ring-slate-200" :class="compact ? 'flex-1' : ''">
                <button v-if="!compact" type="button" class="grid size-11 shrink-0 place-items-center rounded-full disabled:opacity-30" :disabled="processing || Number(quantity) <= 1" :aria-label="`Decrease quantity for ${product.name}`" @click="changeQuantity(-1)"><Minus class="size-4" /></button>
                <input v-model.number="quantity" type="number" inputmode="numeric" min="1" :max="maximum" step="1" required :disabled="processing"
                    :aria-label="`Quantity for ${product.name}`"
                    class="h-11 min-w-0 rounded-full border-0 bg-transparent p-1 text-center text-base font-extrabold text-tabarak-ink focus:ring-2 focus:ring-tabarak-orange [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none"
                    :class="compact ? 'w-full' : 'w-12'" />
                <button v-if="!compact" type="button" class="grid size-11 shrink-0 place-items-center rounded-full disabled:opacity-30" :disabled="processing || Number(quantity) >= maximum" :aria-label="`Increase quantity for ${product.name}`" @click="changeQuantity(1)"><Plus class="size-4" /></button>
            </div>
            <button type="submit"
                class="inline-flex min-h-11 shrink-0 items-center justify-center gap-1 rounded-full bg-tabarak-ink font-extrabold text-white transition hover:bg-tabarak-orange disabled:opacity-50"
                :class="compact ? 'px-3 text-xs' : 'px-5 text-sm'"
                :disabled="processing || !valid" :aria-busy="processing" :aria-label="`Add quantity of ${product.name} to cart`">
                <Check v-if="added" class="size-4" />
                <Plus v-else-if="compact" class="size-4" />
                <ShoppingBag v-else class="size-4" />
                {{ processing ? 'Adding…' : added ? 'Added' : compact ? 'Add' : 'Add to cart' }}
            </button>
        </form>
        <p v-else class="text-xs font-bold text-slate-500">{{ !product.is_available ? 'Out of stock' : 'Maximum quantity in cart' }}</p>
        <p v-if="inCart > 0" class="mt-1.5 text-xs font-bold text-emerald-700" aria-live="polite">In cart: {{ inCart }}</p>
        <p v-if="error" class="mt-1.5 break-words text-xs font-semibold text-red-700" role="alert">{{ error }}</p>
    </div>
</template>
