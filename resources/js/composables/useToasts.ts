import { router } from '@inertiajs/vue3';
import { readonly, ref } from 'vue';

export type ToastType = 'success' | 'info' | 'warning' | 'error';
type Toast = { id: number; type: ToastType; message: string };

const toasts = ref<Toast[]>([]);
let nextId = 1;

function push(type: ToastType, message: string): void {
    const id = nextId++;
    toasts.value.push({ id, type, message });
    window.setTimeout(() => dismiss(id), type === 'error' ? 8000 : 5000);
}

function dismiss(id: number): void {
    toasts.value = toasts.value.filter((toast) => toast.id !== id);
}

export function listenForFlashToasts(): void {
    router.on('flash', (event) => {
        const toast = (event as CustomEvent).detail?.flash?.toast as
            | { type?: ToastType; message?: string }
            | undefined;

        if (toast?.message) {
            push(toast.type ?? 'info', toast.message);
        }
    });
}

export function useToasts() {
    return { toasts: readonly(toasts), push, dismiss };
}
