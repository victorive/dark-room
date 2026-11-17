<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue';

const props = defineProps<{ title: string; wide?: boolean }>();
const open = defineModel<boolean>('open', { required: true });
const dialog = ref<HTMLDialogElement | null>(null);

watch(
    open,
    (isOpen) => {
        if (isOpen && !dialog.value?.open) {
            dialog.value?.showModal();
        } else if (!isOpen && dialog.value?.open) {
            dialog.value.close();
        }
    },
    { flush: 'post' },
);

function onBackdropClick(event: MouseEvent): void {
    if (event.target === dialog.value) {
        open.value = false;
    }
}

onBeforeUnmount(() => dialog.value?.close());
</script>

<template>
    <dialog
        ref="dialog"
        class="m-auto w-[calc(100%-2rem)] rounded-(--radius-card) border border-line bg-surface p-0 text-ink shadow-2xl backdrop:bg-black/50"
        :class="props.wide ? 'max-w-3xl' : 'max-w-md'"
        :aria-label="title"
        @close="open = false"
        @click="onBackdropClick"
    >
        <div v-if="open" class="grid gap-4 p-5 sm:p-6">
            <div class="flex items-start justify-between gap-4">
                <h2 class="text-lg font-semibold">{{ title }}</h2>
                <button
                    type="button"
                    class="rounded-(--radius-control) px-2 text-xl leading-none text-ink-muted hover:text-ink"
                    aria-label="Close"
                    @click="open = false"
                >
                    ×
                </button>
            </div>
            <slot />
        </div>
    </dialog>
</template>
