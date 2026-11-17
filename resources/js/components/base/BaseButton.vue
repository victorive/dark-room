<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import type { RouteDefinition } from '@/wayfinder';
import Spinner from './Spinner.vue';

type Variant = 'primary' | 'secondary' | 'ghost' | 'danger';

const props = withDefaults(
    defineProps<{
        variant?: Variant;
        size?: 'sm' | 'md';
        type?: 'button' | 'submit';
        loading?: boolean;
        disabled?: boolean;
        href?: string | RouteDefinition<'get'>;
    }>(),
    {
        variant: 'primary',
        size: 'md',
        type: 'button',
        loading: false,
        disabled: false,
        href: undefined,
    },
);

const classes = computed(() => [
    'inline-flex items-center justify-center gap-2 rounded-(--radius-control) font-medium whitespace-nowrap transition-colors disabled:cursor-not-allowed disabled:opacity-50',
    props.size === 'sm' ? 'h-8 px-3 text-sm' : 'h-10 px-4 text-sm',
    {
        primary: 'bg-accent text-accent-ink hover:bg-accent-hover',
        secondary:
            'border border-line-strong bg-surface text-ink hover:bg-surface-raised',
        ghost: 'text-ink-muted hover:bg-surface-raised hover:text-ink',
        danger: 'bg-danger text-white hover:opacity-90',
    }[props.variant],
]);
</script>

<template>
    <Link v-if="href" :href="href" :class="classes"><slot /></Link>
    <button
        v-else
        :type="type"
        :class="classes"
        :disabled="disabled || loading"
    >
        <Spinner v-if="loading" class="size-4" />
        <slot />
    </button>
</template>
