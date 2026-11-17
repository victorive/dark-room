<script setup lang="ts">
import { Form, Head, usePoll } from '@inertiajs/vue3';
import OperationsController from '@/actions/App/Http/Controllers/Admin/OperationsController';
import BaseButton from '@/components/base/BaseButton.vue';
import PageHeader from '@/components/base/PageHeader.vue';
import StatTile from '@/components/base/StatTile.vue';

type Snapshot = {
    in_flight: {
        id: string;
        user: string | null;
        status: string;
        age_seconds: number;
        stuck: boolean;
        attempts: number;
        next_attempt_at: string | null;
        last_error: string | null;
    }[];
    stuck_count: number;
    outcomes_24h: { succeeded: number; failed: number; rejected: number };
    webhooks_24h: {
        events: number;
        rejected: number;
        duplicate_deliveries: number;
    };
    recent_events: {
        id: string;
        type: string;
        provider_generation_id: string | null;
        received_at: string;
        deliveries: number;
    }[];
    reconciler: {
        ran_at: string;
        submitted: number;
        polled: number;
        stale: boolean;
    } | null;
    ledger: { checked_at: string; breaches: string[] } | null;
};

defineProps<{ snapshot: Snapshot }>();

usePoll(10_000, { only: ['snapshot'] });

function ago(iso: string): string {
    const seconds = Math.max(
        0,
        Math.round((Date.now() - new Date(iso).getTime()) / 1000),
    );

    return seconds < 90
        ? `${seconds}s ago`
        : `${Math.round(seconds / 60)} min ago`;
}

function duration(seconds: number): string {
    return seconds < 90 ? `${seconds}s` : `${Math.round(seconds / 60)} min`;
}
</script>

<template>
    <Head title="Operations" />

    <div class="grid gap-8">
        <PageHeader
            title="Operations"
            description="Is the money pipeline healthy right now? Refreshes every 10 seconds."
        />

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <StatTile
                label="In flight"
                :hint="
                    snapshot.stuck_count
                        ? `${snapshot.stuck_count} stuck for 10+ min`
                        : 'None stuck'
                "
            >
                <span :class="snapshot.stuck_count ? 'text-danger' : ''">{{
                    snapshot.in_flight.length
                }}</span>
            </StatTile>
            <StatTile
                label="Last 24h"
                :hint="`${snapshot.outcomes_24h.failed} failed · ${snapshot.outcomes_24h.rejected} not accepted`"
            >
                {{ snapshot.outcomes_24h.succeeded }} succeeded
            </StatTile>
            <StatTile
                label="Webhooks, 24h"
                :hint="
                    snapshot.webhooks_24h.rejected > 0
                        ? `${snapshot.webhooks_24h.rejected} rejected: check the signing secret`
                        : 'Duplicate deliveries are counted, never applied twice'
                "
            >
                {{ snapshot.webhooks_24h.events }}
                <span class="text-sm font-normal text-ink-muted"
                    >+{{ snapshot.webhooks_24h.duplicate_deliveries }} dup</span
                >
            </StatTile>
            <StatTile
                label="Reconciler"
                :hint="
                    snapshot.reconciler
                        ? `${snapshot.reconciler.submitted} sent · ${snapshot.reconciler.polled} polled`
                        : 'Has not run yet'
                "
            >
                <span
                    :class="
                        !snapshot.reconciler || snapshot.reconciler.stale
                            ? 'text-danger'
                            : 'text-success'
                    "
                >
                    {{
                        snapshot.reconciler
                            ? ago(snapshot.reconciler.ran_at)
                            : 'Never'
                    }}
                </span>
            </StatTile>
        </div>

        <section
            class="grid gap-3 rounded-(--radius-card) border border-line bg-surface p-5 sm:p-6"
            aria-labelledby="ledger-heading"
        >
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 id="ledger-heading" class="font-medium">
                        Ledger verification
                    </h2>
                    <p class="text-sm text-ink-muted">
                        Balances equal the ledger, every success is charged
                        exactly once at cost × markup, every finished hold is
                        released, failures are never charged.
                    </p>
                </div>
                <Form
                    v-bind="OperationsController.verifyLedger.form()"
                    v-slot="{ processing }"
                >
                    <BaseButton
                        type="submit"
                        variant="secondary"
                        :loading="processing"
                        data-test="verify-ledger"
                        >Verify now</BaseButton
                    >
                </Form>
            </div>
            <p v-if="!snapshot.ledger" class="text-sm text-ink-muted">
                Not run yet. It also runs daily at 03:00 UTC.
            </p>
            <p
                v-else-if="snapshot.ledger.breaches.length === 0"
                class="text-sm text-success"
            >
                ✓ Consistent · checked {{ ago(snapshot.ledger.checked_at) }}
            </p>
            <ul v-else class="grid gap-1 text-sm text-danger" role="alert">
                <li v-for="breach in snapshot.ledger.breaches" :key="breach">
                    ✗ {{ breach }}
                </li>
            </ul>
        </section>

        <section class="grid gap-3" aria-labelledby="inflight-heading">
            <h2 id="inflight-heading" class="text-lg font-semibold">
                In flight
            </h2>
            <div
                class="overflow-x-auto rounded-(--radius-card) border border-line bg-surface"
            >
                <table class="w-full text-sm">
                    <thead
                        class="bg-surface-raised text-left text-xs text-ink-muted"
                    >
                        <tr>
                            <th class="px-4 py-2.5 font-medium">Generation</th>
                            <th class="px-4 py-2.5 font-medium">User</th>
                            <th class="px-4 py-2.5 font-medium">Status</th>
                            <th class="px-4 py-2.5 font-medium">Age</th>
                            <th class="px-4 py-2.5 font-medium">
                                Send attempts
                            </th>
                            <th class="px-4 py-2.5 font-medium">Last error</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="snapshot.in_flight.length === 0">
                            <td
                                colspan="6"
                                class="px-4 py-6 text-center text-ink-muted"
                            >
                                Nothing in flight.
                            </td>
                        </tr>
                        <tr
                            v-for="row in snapshot.in_flight"
                            :key="row.id"
                            class="border-t border-line"
                            :class="row.stuck ? 'bg-danger-soft' : ''"
                        >
                            <td class="px-4 py-2.5 text-xs money">
                                {{ row.id }}
                            </td>
                            <td class="px-4 py-2.5">{{ row.user ?? '—' }}</td>
                            <td class="px-4 py-2.5">{{ row.status }}</td>
                            <td class="px-4 py-2.5">
                                {{ duration(row.age_seconds) }}
                            </td>
                            <td class="px-4 py-2.5">
                                {{ row.attempts
                                }}<span
                                    v-if="row.next_attempt_at"
                                    class="text-ink-muted"
                                >
                                    · next
                                    {{
                                        new Date(
                                            row.next_attempt_at,
                                        ).toLocaleTimeString()
                                    }}</span
                                >
                            </td>
                            <td class="px-4 py-2.5 text-ink-muted">
                                {{ row.last_error ?? '—' }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="grid gap-3" aria-labelledby="events-heading">
            <h2 id="events-heading" class="text-lg font-semibold">
                Recent webhook events
            </h2>
            <div
                class="overflow-x-auto rounded-(--radius-card) border border-line bg-surface"
            >
                <table class="w-full text-sm">
                    <thead
                        class="bg-surface-raised text-left text-xs text-ink-muted"
                    >
                        <tr>
                            <th class="px-4 py-2.5 font-medium">Received</th>
                            <th class="px-4 py-2.5 font-medium">Event</th>
                            <th class="px-4 py-2.5 font-medium">Type</th>
                            <th class="px-4 py-2.5 font-medium">Generation</th>
                            <th class="px-4 py-2.5 text-right font-medium">
                                Deliveries
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="snapshot.recent_events.length === 0">
                            <td
                                colspan="5"
                                class="px-4 py-6 text-center text-ink-muted"
                            >
                                No webhooks received yet.
                            </td>
                        </tr>
                        <tr
                            v-for="event in snapshot.recent_events"
                            :key="event.id"
                            class="border-t border-line"
                        >
                            <td
                                class="px-4 py-2.5 whitespace-nowrap text-ink-muted"
                            >
                                {{ ago(event.received_at) }}
                            </td>
                            <td class="px-4 py-2.5 text-xs money">
                                {{ event.id }}
                            </td>
                            <td class="px-4 py-2.5">{{ event.type }}</td>
                            <td
                                class="px-4 py-2.5 text-xs money text-ink-muted"
                            >
                                {{ event.provider_generation_id ?? '—' }}
                            </td>
                            <td
                                class="px-4 py-2.5 text-right money"
                                :class="
                                    event.deliveries > 1 ? 'text-warning' : ''
                                "
                            >
                                {{ event.deliveries
                                }}<span v-if="event.deliveries > 1">
                                    (deduped)</span
                                >
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>
