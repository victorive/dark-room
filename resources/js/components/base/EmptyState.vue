<script setup lang="ts">
defineProps<{ title: string; description?: string }>();
</script>

<template>
    <div
        class="rounded-(--radius-card) border border-dashed border-line-strong p-10 text-center"
    >
        <p class="font-medium">{{ title }}</p>
        <p v-if="description" class="mt-1 text-sm text-ink-muted">
            {{ description }}
        </p>
        <div class="mt-4 flex justify-center"><slot /></div>
    </div>
</template>
