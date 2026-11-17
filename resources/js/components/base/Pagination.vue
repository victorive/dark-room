<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

defineProps<{
    links: { prev: string | null; next: string | null };
    meta: { current_page: number; last_page: number };
}>();
</script>

<template>
    <nav
        v-if="meta.last_page > 1"
        class="flex items-center justify-between gap-2 text-sm"
        aria-label="Pagination"
    >
        <Link
            v-if="links.prev"
            :href="links.prev"
            preserve-scroll
            class="rounded-(--radius-control) border border-line-strong px-3 py-1.5 hover:bg-surface-raised"
            >← Newer</Link
        >
        <span v-else />
        <span class="text-ink-muted"
            >Page {{ meta.current_page }} of {{ meta.last_page }}</span
        >
        <Link
            v-if="links.next"
            :href="links.next"
            preserve-scroll
            class="rounded-(--radius-control) border border-line-strong px-3 py-1.5 hover:bg-surface-raised"
            >Older →</Link
        >
        <span v-else />
    </nav>
</template>
