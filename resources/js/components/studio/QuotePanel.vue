<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import MoneyAmount from '@/components/base/MoneyAmount.vue';
import { index as billing } from '@/routes/billing';
import type { Quote } from '@/types';

defineProps<{
    quote: Quote | null;
    loading: boolean;
    error?: string;
    balance: string | null;
}>();
</script>

<template>
    <aside
        class="grid content-start gap-4 rounded-(--radius-card) border border-line bg-surface-raised p-5"
        aria-live="polite"
        data-test="quote"
    >
        <h2 class="font-medium">What it will cost</h2>

        <p v-if="error" class="text-sm text-danger" role="alert">{{ error }}</p>

        <template v-else-if="quote">
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <p class="text-xs text-ink-muted">Estimate</p>
                    <p
                        class="text-2xl font-semibold"
                        data-test="quote-expected"
                    >
                        <MoneyAmount :amount="quote.expected_charge" />
                    </p>
                </div>
                <div>
                    <p class="text-xs text-ink-muted">At most</p>
                    <p
                        class="text-2xl font-semibold text-ink-muted"
                        data-test="quote-max"
                    >
                        <MoneyAmount :amount="quote.max_charge" />
                    </p>
                </div>
            </div>

            <p class="text-xs text-ink-muted">
                The final price is known when your image is ready. We reserve
                the maximum while it’s made, charge the final price and return
                the rest. If an image fails, it’s free.
            </p>
        </template>

        <p v-else-if="loading" class="text-sm text-ink-muted">Calculating…</p>

        <div class="mt-auto border-t border-line pt-3 text-sm">
            <div class="flex items-center justify-between">
                <span class="text-ink-muted">Available credit</span>
                <span class="font-medium money" data-test="balance">{{
                    balance
                }}</span>
            </div>
            <p
                v-if="quote && !quote.affordable"
                class="mt-2 text-danger"
                data-test="insufficient"
            >
                Not enough credit to cover the maximum.
                <Link :href="billing()" class="font-medium underline"
                    >Buy credits</Link
                >
            </p>
        </div>
    </aside>
</template>
