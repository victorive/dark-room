<script setup lang="ts">
import BaseButton from '@/components/base/BaseButton.vue';
import Dialog from '@/components/base/Dialog.vue';
import MoneyAmount from '@/components/base/MoneyAmount.vue';
import StatusPill from '@/components/base/StatusPill.vue';
import type { Generation } from '@/types';

defineProps<{ generation: Generation | null }>();
const open = defineModel<boolean>('open', { required: true });
const emit = defineEmits<{ reuse: [generation: Generation] }>();

function time(iso: string): string {
    return new Date(iso).toLocaleString(undefined, {
        dateStyle: 'medium',
        timeStyle: 'medium',
    });
}
</script>

<template>
    <Dialog v-model:open="open" title="Generation details" wide>
        <div v-if="generation" class="grid gap-6 md:grid-cols-2">
            <div class="grid content-start gap-3">
                <div
                    class="grid aspect-square place-items-center overflow-hidden rounded-(--radius-card) bg-surface-raised"
                >
                    <img
                        v-if="generation.image_url"
                        :src="generation.image_url"
                        :alt="generation.prompt"
                        class="size-full object-contain"
                    />
                    <p v-else class="p-6 text-center text-sm text-ink-muted">
                        {{
                            generation.image_expired
                                ? 'This image link has expired.'
                                : generation.status_detail
                        }}
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <a
                        v-if="generation.image_url"
                        :href="generation.image_url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex h-8 items-center rounded-(--radius-control) border border-line-strong px-3 text-sm hover:bg-surface-raised"
                        >Open full size ↗</a
                    >
                    <BaseButton
                        variant="secondary"
                        size="sm"
                        @click="emit('reuse', generation)"
                        >Use this prompt again</BaseButton
                    >
                </div>
            </div>

            <div class="grid content-start gap-5">
                <div class="grid gap-2">
                    <StatusPill :status="generation.display_status" />
                    <p class="text-sm">{{ generation.prompt }}</p>
                    <p class="text-xs text-ink-muted">
                        {{ generation.size }} · {{ generation.quality }} quality
                        <template v-if="generation.reference_images.length">
                            · {{ generation.reference_images.length }} reference
                            image(s)</template
                        >
                    </p>
                    <p class="text-sm text-ink-muted">
                        {{ generation.status_detail }}
                    </p>
                </div>

                <div class="grid gap-2">
                    <h3 class="text-sm font-medium">Cost</h3>
                    <dl class="grid grid-cols-2 gap-y-1 text-sm">
                        <dt class="text-ink-muted">Estimate</dt>
                        <dd class="text-right">
                            <MoneyAmount
                                :amount="generation.estimated_charge"
                            />
                        </dd>
                        <dt class="text-ink-muted">
                            {{
                                generation.in_flight
                                    ? 'Reserved (at most)'
                                    : 'You paid'
                            }}
                        </dt>
                        <dd class="text-right">
                            <MoneyAmount
                                v-if="generation.in_flight"
                                :amount="generation.max_charge"
                            />
                            <MoneyAmount
                                v-else-if="generation.charge"
                                :amount="generation.charge"
                            />
                            <span v-else class="text-success">$0 · free</span>
                        </dd>
                    </dl>
                    <p
                        v-if="generation.estimate_delta"
                        class="text-xs text-ink-muted"
                    >
                        Estimate was
                        <MoneyAmount :amount="generation.estimated_charge" />
                        ({{ generation.estimate_delta }}).
                    </p>
                </div>

                <div class="grid gap-2">
                    <h3 class="text-sm font-medium">Timeline</h3>
                    <ol class="grid gap-2 border-l border-line pl-4 text-sm">
                        <li
                            v-for="step in generation.timeline"
                            :key="step.label"
                            class="relative"
                        >
                            <span
                                class="absolute top-1.5 -left-[1.3rem] size-2 rounded-full bg-accent"
                                aria-hidden="true"
                            />
                            {{ step.label }}
                            <span class="block text-xs text-ink-muted">{{
                                time(step.at)
                            }}</span>
                        </li>
                    </ol>
                </div>
            </div>
        </div>
    </Dialog>
</template>
