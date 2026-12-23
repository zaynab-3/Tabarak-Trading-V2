import { computed, ref } from 'vue';
import { usePage } from '@inertiajs/vue3';
import type { PageProps } from '@/types';
import type { CartSummary } from '@/types/orders';

// Serialize additions across all catalogue cards so a rapid series of taps
// cannot overwrite the session cart with an older response.
let mutationQueue: Promise<void> = Promise.resolve();
const pendingMutations = ref(0);

function queueCartMutation<T>(task: () => Promise<T>): Promise<T> {
    pendingMutations.value++;
    const result = mutationQueue.then(task);
    mutationQueue = result.then(() => undefined, () => undefined);
    return result.finally(() => { pendingMutations.value--; });
}

export function useStorefrontCart() {
    const page = usePage<PageProps>();

    const syncCart = (cart: CartSummary) => {
        Object.assign(page.props.cart, cart);
    };

    return { syncCart, cart: computed(() => page.props.cart), queueCartMutation, pendingMutations };
}

