<script setup lang="ts">
import { computed } from 'vue';
import type { DisplayStatus } from '@/types';

const props = defineProps<{ status: DisplayStatus }>();

const style = computed(
    () =>
        ({
            queued: {
                label: 'Queued',
                classes: 'bg-info-soft text-info',
                live: true,
            },
            processing: {
                label: 'Processing',
                classes: 'bg-warning-soft text-warning',
                live: true,
            },
            succeeded: {
                label: 'Succeeded',
                classes: 'bg-success-soft text-success',
                live: false,
            },
            failed: {
                label: 'Failed',
                classes: 'bg-danger-soft text-danger',
                live: false,
            },
        })[props.status],
);
</script>

<template>
    <span
        class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium"
        :class="style.classes"
        :data-status="status"
    >
        <span
            class="size-1.5 rounded-full bg-current"
            :class="{ 'animate-pulse': style.live }"
            aria-hidden="true"
        />
        {{ style.label }}
    </span>
</template>
