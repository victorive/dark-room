<script setup lang="ts">
defineProps<{ options: { value: string; label: string }[]; label: string }>();
const model = defineModel<string>({ required: true });
</script>

<template>
    <div
        role="radiogroup"
        :aria-label="label"
        class="inline-flex rounded-(--radius-control) border border-line bg-surface p-0.5"
    >
        <button
            v-for="option in options"
            :key="option.value"
            type="button"
            role="radio"
            :aria-checked="model === option.value"
            class="rounded-[calc(var(--radius-control)-2px)] px-3 py-1.5 text-sm transition-colors"
            :class="
                model === option.value
                    ? 'bg-surface-raised font-medium text-ink shadow-sm'
                    : 'text-ink-muted hover:text-ink'
            "
            @click="model = option.value"
        >
            {{ option.label }}
        </button>
    </div>
</template>
