<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ReportExportController from '@/actions/App/Http/Controllers/Admin/ReportExportController';
import BaseButton from '@/components/base/BaseButton.vue';
import MoneyAmount from '@/components/base/MoneyAmount.vue';
import PageHeader from '@/components/base/PageHeader.vue';
import StatTile from '@/components/base/StatTile.vue';
import { report } from '@/routes/admin';
import type { MoneyAmount as Money } from '@/types';

type UserRow = {
    name: string;
    email: string | null;
    generations: number;
    charged: Money;
    provider_cost: Money;
    profit: Money;
};
type DayRow = {
    date: string;
    generations: number;
    charged: Money;
    recorded_cost: Money;
    pixelforge_cost: Money | null;
    pixelforge_generations: number | null;
    status: 'matches' | 'settling' | 'mismatch' | null;
    missing: number;
    difference: Money | null;
    profit: Money;
    users: UserRow[];
};

const props = defineProps<{
    from: string;
    to: string;
    today: string;
    providerAvailable: boolean;
    days: DayRow[];
    users: UserRow[];
    totals: {
        generations: number;
        charged: Money;
        recorded_cost: Money;
        profit: Money;
        margin: string | null;
    };
}>();

const from = ref(props.from);
const to = ref(props.to);
const expanded = ref<Set<string>>(new Set());

function shift(date: string, days: number): string {
    const value = new Date(`${date}T00:00:00Z`);
    value.setUTCDate(value.getUTCDate() + days);

    return value.toISOString().slice(0, 10);
}

const presets = computed(() => [
    { label: 'Today', from: props.today, to: props.today },
    { label: 'Last 7 days', from: shift(props.today, -6), to: props.today },
    { label: 'Last 30 days', from: shift(props.today, -29), to: props.today },
    {
        label: 'This month',
        from: `${props.today.slice(0, 8)}01`,
        to: props.today,
    },
]);

function load(range: { from: string; to: string }): void {
    from.value = range.from;
    to.value = range.to;
    router.get(report({ query: range }).url, {}, { preserveScroll: true });
}

function toggle(date: string): void {
    const next = new Set(expanded.value);
    if (next.has(date)) {
        next.delete(date);
    } else {
        next.add(date);
    }
    expanded.value = next;
}

const mismatches = computed(
    () => props.days.filter((day) => day.status === 'mismatch').length,
);
const settling = computed(
    () => props.days.filter((day) => day.status === 'settling').length,
);
const exportUrl = computed(() =>
    ReportExportController.url({ query: { from: props.from, to: props.to } }),
);
</script>

<template>
    <Head title="Report" />

    <div class="grid gap-8">
        <PageHeader
            title="Spend, cost and profit"
            description="Days are the UTC day a generation completed, which is how Pixelforge bills, so each day compares one-to-one with GET /v1/usage."
        >
            <a
                :href="exportUrl"
                class="inline-flex h-10 items-center rounded-(--radius-control) border border-line-strong px-4 text-sm hover:bg-surface-raised"
                data-test="export-csv"
                >Export CSV</a
            >
        </PageHeader>

        <div class="flex flex-wrap items-end gap-3">
            <div class="flex flex-wrap gap-1">
                <BaseButton
                    v-for="preset in presets"
                    :key="preset.label"
                    size="sm"
                    :variant="
                        preset.from === from && preset.to === to
                            ? 'primary'
                            : 'secondary'
                    "
                    @click="load(preset)"
                    >{{ preset.label }}</BaseButton
                >
            </div>
            <form
                class="flex flex-wrap items-end gap-2"
                @submit.prevent="load({ from, to })"
            >
                <label class="grid gap-1 text-xs text-ink-muted"
                    >From (UTC)<input
                        v-model="from"
                        type="date"
                        class="h-8 rounded-(--radius-control) border border-line-strong bg-surface px-2 text-sm text-ink"
                /></label>
                <label class="grid gap-1 text-xs text-ink-muted"
                    >To (UTC)<input
                        v-model="to"
                        type="date"
                        class="h-8 rounded-(--radius-control) border border-line-strong bg-surface px-2 text-sm text-ink"
                /></label>
                <BaseButton type="submit" size="sm" variant="secondary"
                    >Apply</BaseButton
                >
            </form>
        </div>

        <p
            v-if="!providerAvailable"
            class="rounded-(--radius-control) border border-warning/40 bg-warning-soft p-3 text-sm text-warning"
            role="status"
        >
            Pixelforge's usage report could not be reached. Costs below are what
            we recorded and are not yet confirmed by Pixelforge.
        </p>
        <p
            v-else-if="mismatches > 0"
            class="rounded-(--radius-control) border border-danger/40 bg-danger-soft p-3 text-sm text-danger"
            role="alert"
        >
            {{ mismatches }} day(s) do not match Pixelforge's records and are
            not explained by images still in progress. Check Operations.
        </p>
        <p
            v-else-if="settling > 0"
            class="rounded-(--radius-control) border border-warning/40 bg-warning-soft p-3 text-sm text-warning"
            role="status"
        >
            Some images have finished at Pixelforge and are still being recorded
            here. This settles within a minute or two.
        </p>
        <p
            v-else
            class="rounded-(--radius-control) border border-success/30 bg-success-soft p-3 text-sm text-success"
            role="status"
        >
            Every day in this range matches Pixelforge's usage report exactly.
        </p>

        <div
            class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5"
            data-test="totals"
        >
            <StatTile label="Generations billed">{{
                totals.generations
            }}</StatTile>
            <StatTile label="Charged to users"
                ><MoneyAmount :amount="totals.charged"
            /></StatTile>
            <StatTile label="Provider cost"
                ><MoneyAmount :amount="totals.recorded_cost"
            /></StatTile>
            <StatTile label="Profit"
                ><MoneyAmount :amount="totals.profit"
            /></StatTile>
            <StatTile label="Margin">{{ totals.margin ?? '—' }}</StatTile>
        </div>

        <section class="grid gap-3" aria-labelledby="daily-heading">
            <h2 id="daily-heading" class="text-lg font-semibold">By day</h2>
            <div
                class="overflow-x-auto rounded-(--radius-card) border border-line bg-surface"
            >
                <table class="w-full text-sm">
                    <thead
                        class="bg-surface-raised text-left text-xs text-ink-muted"
                    >
                        <tr>
                            <th class="px-4 py-2.5 font-medium">Day</th>
                            <th class="px-4 py-2.5 text-right font-medium">
                                Billed
                            </th>
                            <th class="px-4 py-2.5 text-right font-medium">
                                Charged
                            </th>
                            <th class="px-4 py-2.5 text-right font-medium">
                                Provider cost
                            </th>
                            <th class="px-4 py-2.5 text-right font-medium">
                                Profit
                            </th>
                            <th class="px-4 py-2.5 text-right font-medium">
                                Pixelforge reports
                            </th>
                            <th class="px-4 py-2.5 font-medium">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template v-for="day in days" :key="day.date">
                            <tr
                                class="border-t border-line"
                                :data-day="day.date"
                            >
                                <td class="px-4 py-2.5">
                                    <button
                                        v-if="day.users.length"
                                        type="button"
                                        class="inline-flex items-center gap-1 font-medium hover:text-accent"
                                        :aria-expanded="expanded.has(day.date)"
                                        @click="toggle(day.date)"
                                    >
                                        <span aria-hidden="true">{{
                                            expanded.has(day.date) ? '▾' : '▸'
                                        }}</span
                                        >{{ day.date }}
                                    </button>
                                    <span v-else class="text-ink-muted">{{
                                        day.date
                                    }}</span>
                                </td>
                                <td class="px-4 py-2.5 text-right money">
                                    {{ day.generations }}
                                </td>
                                <td class="px-4 py-2.5 text-right">
                                    <MoneyAmount :amount="day.charged" />
                                </td>
                                <td class="px-4 py-2.5 text-right">
                                    <MoneyAmount :amount="day.recorded_cost" />
                                </td>
                                <td class="px-4 py-2.5 text-right font-medium">
                                    <MoneyAmount :amount="day.profit" />
                                </td>
                                <td class="px-4 py-2.5 text-right">
                                    <MoneyAmount
                                        :amount="day.pixelforge_cost"
                                    />
                                </td>
                                <td class="px-4 py-2.5">
                                    <span
                                        v-if="day.status === 'matches'"
                                        class="text-success"
                                        >✓ Matches</span
                                    >
                                    <span
                                        v-else-if="day.status === 'settling'"
                                        class="text-warning"
                                        >Settling · {{ day.missing }} image(s)
                                        finishing</span
                                    >
                                    <span
                                        v-else-if="day.status === 'mismatch'"
                                        class="text-danger"
                                    >
                                        ✗ Off by
                                        <MoneyAmount :amount="day.difference" />
                                        · {{ day.generations }} vs
                                        {{ day.pixelforge_generations }} billed
                                    </span>
                                    <span v-else class="text-ink-faint">—</span>
                                </td>
                            </tr>
                            <template v-if="expanded.has(day.date)">
                                <tr
                                    v-for="user in day.users"
                                    :key="`${day.date}-${user.email}`"
                                    class="bg-surface-raised/50 text-ink-muted"
                                >
                                    <td class="py-2 pr-4 pl-10">
                                        {{ user.name }}
                                        <span class="text-xs">{{
                                            user.email
                                        }}</span>
                                    </td>
                                    <td class="px-4 py-2 text-right money">
                                        {{ user.generations }}
                                    </td>
                                    <td class="px-4 py-2 text-right">
                                        <MoneyAmount :amount="user.charged" />
                                    </td>
                                    <td class="px-4 py-2 text-right">
                                        <MoneyAmount
                                            :amount="user.provider_cost"
                                        />
                                    </td>
                                    <td class="px-4 py-2 text-right">
                                        <MoneyAmount :amount="user.profit" />
                                    </td>
                                    <td class="px-4 py-2" />
                                    <td class="px-4 py-2" />
                                </tr>
                            </template>
                        </template>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="grid gap-3" aria-labelledby="users-heading">
            <h2 id="users-heading" class="text-lg font-semibold">
                By user, whole range
            </h2>
            <p class="text-sm text-ink-muted">
                Per-user cost is what we recorded per generation; Pixelforge
                reports usage per API key, not per user.
            </p>
            <div
                class="overflow-x-auto rounded-(--radius-card) border border-line bg-surface"
            >
                <table class="w-full text-sm">
                    <thead
                        class="bg-surface-raised text-left text-xs text-ink-muted"
                    >
                        <tr>
                            <th class="px-4 py-2.5 font-medium">User</th>
                            <th class="px-4 py-2.5 text-right font-medium">
                                Billed
                            </th>
                            <th class="px-4 py-2.5 text-right font-medium">
                                Charged
                            </th>
                            <th class="px-4 py-2.5 text-right font-medium">
                                Pixelforge cost
                            </th>
                            <th class="px-4 py-2.5 text-right font-medium">
                                Profit
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="users.length === 0">
                            <td
                                colspan="5"
                                class="px-4 py-6 text-center text-ink-muted"
                            >
                                No billed generations in this range.
                            </td>
                        </tr>
                        <tr
                            v-for="user in users"
                            :key="user.email ?? 'deleted'"
                            class="border-t border-line"
                        >
                            <td class="px-4 py-2.5">
                                {{ user.name }}
                                <span class="block text-xs text-ink-muted">{{
                                    user.email
                                }}</span>
                            </td>
                            <td class="px-4 py-2.5 text-right money">
                                {{ user.generations }}
                            </td>
                            <td class="px-4 py-2.5 text-right">
                                <MoneyAmount :amount="user.charged" />
                            </td>
                            <td class="px-4 py-2.5 text-right">
                                <MoneyAmount :amount="user.provider_cost" />
                            </td>
                            <td class="px-4 py-2.5 text-right font-medium">
                                <MoneyAmount :amount="user.profit" />
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>
