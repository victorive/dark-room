<script setup lang="ts">
import { useToasts } from '@/composables/useToasts';

const { toasts, dismiss } = useToasts();

const tone = {
    success: 'border-success/40',
    info: 'border-info/40',
    warning: 'border-warning/40',
    error: 'border-danger/50',
} as const;
</script>

<template>
    <div
        class="pointer-events-none fixed inset-x-0 bottom-4 z-50 flex flex-col items-center gap-2 px-4 sm:items-end"
        aria-live="polite"
        role="status"
    >
        <TransitionGroup
            enter-from-class="translate-y-2 opacity-0"
            enter-active-class="transition"
            leave-to-class="opacity-0"
            leave-active-class="transition"
        >
            <div
                v-for="toast in toasts"
                :key="toast.id"
                class="pointer-events-auto flex w-full max-w-sm items-start gap-3 rounded-(--radius-card) border bg-surface-raised p-3 text-sm shadow-lg"
                :class="tone[toast.type]"
            >
                <p class="flex-1">{{ toast.message }}</p>
                <button
                    type="button"
                    class="text-ink-muted hover:text-ink"
                    aria-label="Dismiss"
                    @click="dismiss(toast.id)"
                >
                    ×
                </button>
            </div>
        </TransitionGroup>
    </div>
</template>
