<script setup lang="ts">
import MoneyAmount from '@/components/base/MoneyAmount.vue';
import StatusPill from '@/components/base/StatusPill.vue';
import type { Generation } from '@/types';

defineProps<{ generation: Generation }>();
defineEmits<{ open: [id: string] }>();
</script>

<template>
    <article
        class="group overflow-hidden rounded-(--radius-card) border border-line bg-surface"
        :data-generation-id="generation.id"
    >
        <button
            type="button"
            class="block w-full text-left"
            :aria-label="`Open details for: ${generation.prompt}`"
            @click="$emit('open', generation.id)"
        >
            <div
                class="relative grid aspect-square place-items-center overflow-hidden bg-surface-raised"
            >
                <img
                    v-if="generation.image_url"
                    :src="generation.image_url"
                    :alt="generation.prompt"
                    loading="lazy"
                    class="size-full object-cover transition-transform group-hover:scale-[1.02]"
                />
                <p
                    v-else-if="generation.image_expired"
                    class="p-6 text-center text-sm text-ink-muted"
                >
                    This image link has expired.
                </p>
                <div
                    v-else-if="generation.in_flight"
                    class="grid place-items-center gap-3 p-6 text-center text-sm text-ink-muted"
                >
                    <span
                        class="size-8 animate-spin rounded-full border-2 border-line-strong border-t-accent"
                        aria-hidden="true"
                    />
                    {{ generation.status_detail }}
                </div>
                <p v-else class="p-6 text-center text-sm text-ink-muted">
                    {{ generation.status_detail }}
                </p>
            </div>

            <div class="grid gap-2 p-4">
                <div class="flex items-center justify-between gap-2">
                    <StatusPill :status="generation.display_status" />
                    <span class="text-xs text-ink-faint"
                        >{{ generation.size }} · {{ generation.quality }}</span
                    >
                </div>
                <p class="line-clamp-2 text-sm">{{ generation.prompt }}</p>
                <dl class="grid grid-cols-2 text-xs">
                    <dt class="text-ink-muted">Estimate</dt>
                    <dd class="text-right">
                        <MoneyAmount :amount="generation.estimated_charge" />
                    </dd>
                    <dt class="text-ink-muted">Charged</dt>
                    <dd class="text-right font-medium" data-test="charge">
                        <MoneyAmount
                            v-if="generation.charge"
                            :amount="generation.charge"
                        />
                        <span
                            v-else-if="generation.in_flight"
                            class="text-ink-muted"
                            >pending</span
                        >
                        <span v-else class="text-success">$0 · free</span>
                    </dd>
                </dl>
            </div>
        </button>
    </article>
</template>
