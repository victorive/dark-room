<script setup lang="ts">
import type { MoneyAmount } from '@/types';

defineProps<{ amount: MoneyAmount | null; fallback?: string }>();
</script>

<template>
    <span v-if="amount" class="money" :title="`Exact: ${amount.exact}`">{{
        amount.display
    }}</span>
    <span v-else class="money text-ink-faint">{{ fallback ?? '—' }}</span>
</template>
