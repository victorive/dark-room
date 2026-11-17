import { useHttp } from '@inertiajs/vue3';
import { watchDebounced } from '@vueuse/core';
import { computed } from 'vue';
import QuoteController from '@/actions/App/Http/Controllers/QuoteController';
import type { Quote } from '@/types';

export type QuotePayload = {
    prompt: string;
    size: string;
    quality: string;
    reference_images: string[];
};

export function useQuote(payload: () => QuotePayload) {
    const http = useHttp<QuotePayload, Quote>(payload());

    function refresh(): void {
        Object.assign(http, payload());
        http.post(QuoteController.url()).catch(() => undefined);
    }

    watchDebounced(() => JSON.stringify(payload()), refresh, {
        debounce: 300,
        immediate: true,
    });

    const error = computed<string | undefined>(() => {
        const errors = http.errors as Record<string, string | undefined>;
        const firstReferenceError = Object.entries(errors).find(([key]) =>
            key.startsWith('reference_images'),
        )?.[1];

        return (
            firstReferenceError ??
            errors.prompt ??
            errors.size ??
            errors.quality
        );
    });

    return {
        quote: computed(() => http.response),
        loading: computed(() => http.processing),
        error,
        refresh,
    };
}
