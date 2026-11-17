<script setup lang="ts">
import { Form, Head, router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import BillingController from '@/actions/App/Http/Controllers/BillingController';
import BaseButton from '@/components/base/BaseButton.vue';
import EmptyState from '@/components/base/EmptyState.vue';
import MoneyAmount from '@/components/base/MoneyAmount.vue';
import PageHeader from '@/components/base/PageHeader.vue';
import Pagination from '@/components/base/Pagination.vue';
import StatTile from '@/components/base/StatTile.vue';
import { index as billing } from '@/routes/billing';
import type {
    LedgerEntry,
    MoneyAmount as Money,
    Option,
    Paginated,
} from '@/types';

const props = defineProps<{
    summary: { available: string; held: Money; spent: Money };
    packs: { amount_cents: number; label: string }[];
    idempotencyKey: string;
    type: string | null;
    types: Option[];
    entries: Paginated<LedgerEntry>;
}>();

const type = ref(props.type ?? '');
watch(type, (value) =>
    router.get(
        billing({ query: value ? { type: value } : {} }).url,
        {},
        {
            preserveState: true,
            preserveScroll: true,
            only: ['entries', 'type'],
        },
    ),
);

function time(iso: string): string {
    return new Date(iso).toLocaleString(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
    });
}
</script>

<template>
    <Head title="Billing" />

    <div class="grid gap-8">
        <PageHeader
            title="Billing"
            description="Credits are US dollars. This is a demo: buying credits adds them instantly and takes no payment."
        />

        <div class="grid gap-4 sm:grid-cols-3">
            <StatTile label="Available" hint="What you can spend right now">
                <span data-test="billing-available">{{
                    summary.available
                }}</span>
            </StatTile>
            <StatTile
                label="Held"
                hint="Reserved for generations in progress; unused amounts come back"
            >
                <MoneyAmount :amount="summary.held" />
            </StatTile>
            <StatTile
                label="Spent"
                hint="Total charged for finished generations"
            >
                <MoneyAmount :amount="summary.spent" />
            </StatTile>
        </div>

        <section
            class="grid gap-3 rounded-(--radius-card) border border-line bg-surface p-5 sm:p-6"
            aria-labelledby="buy-heading"
        >
            <h2 id="buy-heading" class="font-medium">Buy credits</h2>
            <div class="flex flex-wrap gap-3">
                <Form
                    v-for="pack in packs"
                    :key="pack.amount_cents"
                    v-bind="BillingController.topUp.form()"
                    :transform="
                        (data) => ({
                            ...data,
                            amount_cents: pack.amount_cents,
                            idempotency_key: idempotencyKey,
                        })
                    "
                    v-slot="{ processing }"
                >
                    <BaseButton
                        type="submit"
                        variant="secondary"
                        :loading="processing"
                        :data-test="`buy-${pack.amount_cents}`"
                        >Add {{ pack.label }}</BaseButton
                    >
                </Form>
            </div>
            <p class="text-xs text-ink-faint">
                Each page load gets one purchase key, so a double click never
                credits you twice.
            </p>
        </section>

        <section class="grid gap-4" aria-labelledby="ledger-heading">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 id="ledger-heading" class="text-lg font-semibold">
                    Ledger
                </h2>
                <label class="flex items-center gap-2 text-sm">
                    <span class="text-ink-muted">Show</span>
                    <select
                        v-model="type"
                        class="h-9 rounded-(--radius-control) border border-line-strong bg-surface px-2"
                    >
                        <option value="">All entries</option>
                        <option
                            v-for="option in types"
                            :key="option.value"
                            :value="option.value"
                        >
                            {{ option.label }}
                        </option>
                    </select>
                </label>
            </div>

            <EmptyState
                v-if="entries.data.length === 0"
                title="No entries yet"
                description="Buy credits to get started."
            />

            <div
                v-else
                class="overflow-x-auto rounded-(--radius-card) border border-line bg-surface"
            >
                <table class="w-full text-sm">
                    <thead
                        class="bg-surface-raised text-left text-xs text-ink-muted"
                    >
                        <tr>
                            <th class="px-4 py-2.5 font-medium">When</th>
                            <th class="px-4 py-2.5 font-medium">Entry</th>
                            <th class="px-4 py-2.5 font-medium">Generation</th>
                            <th class="px-4 py-2.5 text-right font-medium">
                                Amount
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="entry in entries.data"
                            :key="entry.id"
                            class="border-t border-line"
                        >
                            <td
                                class="px-4 py-2.5 whitespace-nowrap text-ink-muted"
                            >
                                {{ time(entry.created_at) }}
                            </td>
                            <td class="px-4 py-2.5">{{ entry.label }}</td>
                            <td
                                class="max-w-xs truncate px-4 py-2.5 text-ink-muted"
                            >
                                {{ entry.generation_prompt ?? '—' }}
                            </td>
                            <td
                                class="px-4 py-2.5 text-right"
                                :class="entry.is_credit ? 'text-success' : ''"
                            >
                                {{ entry.is_credit ? '+' : ''
                                }}<MoneyAmount :amount="entry.amount" />
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <Pagination :links="entries.links" :meta="entries.meta" />
        </section>
    </div>
</template>
