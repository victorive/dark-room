<script setup lang="ts">
defineProps<{ label: string; hint?: string }>();
</script>

<template>
    <div class="rounded-(--radius-card) border border-line bg-surface p-4">
        <p class="text-sm text-ink-muted">{{ label }}</p>
        <p class="mt-1 text-2xl font-semibold money"><slot /></p>
        <p v-if="hint" class="mt-1 text-xs text-ink-faint">{{ hint }}</p>
    </div>
</template>
