<script setup lang="ts">
import type { Product } from '@/types/catalogue';
import { formatMoney } from '@/Utils/format';
import AddToCartButton from '@/Components/Storefront/AddToCartButton.vue';

defineProps<{ product: Product }>();
</script>

<template>
    <section v-if="product.unit_price" class="mt-8 rounded-[24px] bg-[#EFEEE9] p-5 sm:p-6"
        aria-labelledby="order-product">
        <div class="flex flex-col gap-5 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p id="order-product"
                    class="text-[10px] font-extrabold uppercase tracking-[0.16em] text-tabarak-orange">USD price</p>
                <p class="mt-1 font-display text-3xl font-bold tracking-[-0.04em] text-tabarak-ink sm:text-4xl">{{
                    formatMoney(product.unit_price) }}</p>
                <p class="mt-1 text-xs font-semibold text-slate-400">Per {{ product.unit_label || 'item' }}</p>
            </div>

            <AddToCartButton :key="product.id" :product="product" />
        </div>
        <p v-if="product.tracks_stock && product.is_available" class="mt-3 text-xs font-semibold text-slate-400">{{
            product.stock_quantity }} available</p>
    </section>
</template>
