<script setup lang="ts">
import { Head, router, useForm, usePage, usePoll } from '@inertiajs/vue3';
import { computed, nextTick, ref, watch } from 'vue';
import GenerationController from '@/actions/App/Http/Controllers/GenerationController';
import BaseButton from '@/components/base/BaseButton.vue';
import EmptyState from '@/components/base/EmptyState.vue';
import FieldError from '@/components/base/FieldError.vue';
import PageHeader from '@/components/base/PageHeader.vue';
import Pagination from '@/components/base/Pagination.vue';
import SegmentedControl from '@/components/base/SegmentedControl.vue';
import GenerationCard from '@/components/studio/GenerationCard.vue';
import GenerationDetail from '@/components/studio/GenerationDetail.vue';
import QuotePanel from '@/components/studio/QuotePanel.vue';
import { useQuote } from '@/composables/useQuote';
import { uuid } from '@/lib/uuid';
import { dashboard } from '@/routes';
import type { Generation, Option, Paginated } from '@/types';

const props = defineProps<{
    sizes: Option[];
    qualities: Option[];
    filter: string;
    generations: Paginated<Generation>;
    hasInFlight: boolean;
}>();

const page = usePage();
const MAX_PROMPT = 4000;
const MAX_REFERENCES = 4;

const requestId = ref(uuid());

const form = useForm({
    prompt: '',
    size: '1024x1024',
    quality: 'medium',
    reference_images: [] as string[],
});

const payload = () => ({
    prompt: form.prompt,
    size: form.size,
    quality: form.quality,
    reference_images: form.reference_images
        .map((url) => url.trim())
        .filter((url) => url !== ''),
});

const {
    quote,
    loading: quoting,
    error: quoteError,
    refresh: refreshQuote,
} = useQuote(payload);

watch(() => page.props.balance, refreshQuote);

const characters = computed(() => [...form.prompt].length);
const balanceError = computed(
    () => (form.errors as Record<string, string | undefined>).balance,
);
const canSubmit = computed(
    () =>
        form.prompt.trim() !== '' &&
        characters.value <= MAX_PROMPT &&
        !form.processing &&
        quote.value?.affordable !== false &&
        !quoteError.value,
);

const promptField = ref<HTMLTextAreaElement | null>(null);

function submit(): void {
    if (!canSubmit.value) {
        return;
    }

    form.transform(() => ({
        ...payload(),
        request_id: requestId.value,
    })).submit(GenerationController.store(), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('prompt', 'reference_images');
            requestId.value = uuid();
        },
    });
}

function onPromptKeydown(event: KeyboardEvent): void {
    if (event.key === 'Enter' && (event.metaKey || event.ctrlKey)) {
        event.preventDefault();
        submit();
    }
}

const filters = [
    { value: 'all', label: 'All' },
    { value: 'active', label: 'In progress' },
    { value: 'succeeded', label: 'Succeeded' },
    { value: 'failed', label: 'Failed' },
];
const filter = ref(props.filter);

watch(filter, (status) =>
    router.get(
        dashboard({ query: status === 'all' ? {} : { status } }).url,
        {},
        {
            preserveState: true,
            preserveScroll: true,
            only: ['generations', 'filter'],
        },
    ),
);

const { start, stop } = usePoll(
    3000,
    { only: ['generations', 'hasInFlight', 'balance'] },
    { autoStart: false },
);
watch(
    () => props.hasInFlight,
    (inFlight) => (inFlight ? start() : stop()),
    { immediate: true },
);

const announcement = ref('');
const lastSeen = new Map(
    props.generations.data.map((generation) => [
        generation.id,
        generation.display_status,
    ]),
);
watch(
    () => props.generations.data,
    (generations) => {
        for (const generation of generations) {
            const before = lastSeen.get(generation.id);
            if (before && before !== generation.display_status) {
                announcement.value = `"${generation.prompt.slice(0, 40)}" is now ${generation.display_status}.`;
            }
            lastSeen.set(generation.id, generation.display_status);
        }
    },
);

const openId = ref<string | null>(null);
const detailOpen = computed({
    get: () => openId.value !== null,
    set: (isOpen) => {
        if (!isOpen) {
            openId.value = null;
        }
    },
});
const openGeneration = computed(
    () =>
        props.generations.data.find(
            (generation) => generation.id === openId.value,
        ) ?? null,
);

async function reuse(generation: Generation): Promise<void> {
    form.prompt = generation.prompt;
    form.size = generation.size;
    form.quality = generation.quality;
    form.reference_images = [...generation.reference_images];
    openId.value = null;
    window.scrollTo({ top: 0, behavior: 'smooth' });
    await nextTick();
    promptField.value?.focus();
}
</script>

<template>
    <Head title="Studio" />

    <div class="grid gap-10">
        <section class="grid gap-6">
            <PageHeader
                title="Studio"
                description="Describe an image, check the price, generate. Failed images are free."
            />

            <div class="grid gap-6 lg:grid-cols-[1fr_22rem]">
                <form
                    class="grid content-start gap-5 rounded-(--radius-card) border border-line bg-surface p-5 sm:p-6"
                    @submit.prevent="submit"
                >
                    <div class="grid gap-1.5">
                        <div class="flex items-baseline justify-between">
                            <label for="prompt" class="text-sm font-medium"
                                >Prompt</label
                            >
                            <span
                                class="text-xs money"
                                :class="
                                    characters > MAX_PROMPT
                                        ? 'text-danger'
                                        : 'text-ink-faint'
                                "
                                >{{ characters }} / {{ MAX_PROMPT }}</span
                            >
                        </div>
                        <textarea
                            id="prompt"
                            ref="promptField"
                            v-model="form.prompt"
                            rows="4"
                            required
                            placeholder="A lighthouse on a cliff at dawn, oil painting"
                            class="rounded-(--radius-control) border border-line-strong bg-surface px-3 py-2 text-sm placeholder:text-ink-faint"
                            aria-describedby="prompt-hint"
                            @keydown="onPromptKeydown"
                        />
                        <p id="prompt-hint" class="text-xs text-ink-faint">
                            Tip: press Ctrl/⌘ + Enter to generate.
                        </p>
                        <FieldError :message="form.errors.prompt" />
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div class="grid gap-1.5">
                            <label for="size" class="text-sm font-medium"
                                >Size</label
                            >
                            <select
                                id="size"
                                v-model="form.size"
                                class="h-10 rounded-(--radius-control) border border-line-strong bg-surface px-3 text-sm"
                            >
                                <option
                                    v-for="size in sizes"
                                    :key="size.value"
                                    :value="size.value"
                                >
                                    {{ size.label }}
                                </option>
                            </select>
                        </div>
                        <div class="grid gap-1.5">
                            <label for="quality" class="text-sm font-medium"
                                >Quality</label
                            >
                            <select
                                id="quality"
                                v-model="form.quality"
                                class="h-10 rounded-(--radius-control) border border-line-strong bg-surface px-3 text-sm"
                            >
                                <option
                                    v-for="quality in qualities"
                                    :key="quality.value"
                                    :value="quality.value"
                                >
                                    {{ quality.label }}
                                </option>
                            </select>
                        </div>
                    </div>

                    <fieldset class="grid gap-2">
                        <legend class="mb-1 text-sm font-medium">
                            Reference images
                            <span class="font-normal text-ink-faint"
                                >optional, up to {{ MAX_REFERENCES }} URLs</span
                            >
                        </legend>
                        <div
                            v-for="(_, index) in form.reference_images"
                            :key="index"
                            class="flex gap-2"
                        >
                            <input
                                v-model="form.reference_images[index]"
                                type="url"
                                inputmode="url"
                                placeholder="https://example.com/style.png"
                                :aria-label="`Reference image ${index + 1}`"
                                class="h-10 w-full rounded-(--radius-control) border border-line-strong bg-surface px-3 text-sm placeholder:text-ink-faint"
                            />
                            <BaseButton
                                variant="ghost"
                                :aria-label="`Remove reference image ${index + 1}`"
                                @click="form.reference_images.splice(index, 1)"
                                >Remove</BaseButton
                            >
                        </div>
                        <BaseButton
                            v-if="form.reference_images.length < MAX_REFERENCES"
                            variant="secondary"
                            size="sm"
                            class="w-fit"
                            @click="form.reference_images.push('')"
                            >+ Add reference image</BaseButton
                        >
                    </fieldset>

                    <div
                        class="flex flex-wrap items-center gap-3 border-t border-line pt-5"
                    >
                        <BaseButton
                            type="submit"
                            :loading="form.processing"
                            :disabled="!canSubmit"
                            data-test="generate-button"
                            >Generate</BaseButton
                        >
                        <span v-if="quote" class="text-sm text-ink-muted"
                            >≈ {{ quote.expected_charge.display }}, at most
                            {{ quote.max_charge.display }}</span
                        >
                        <FieldError :message="balanceError" />
                    </div>
                </form>

                <QuotePanel
                    :quote="quote"
                    :loading="quoting"
                    :error="quoteError"
                    :balance="page.props.balance"
                />
            </div>
        </section>

        <section class="grid gap-5" aria-labelledby="gallery-heading">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 id="gallery-heading" class="text-lg font-semibold">
                    Your generations
                </h2>
                <SegmentedControl
                    v-model="filter"
                    :options="filters"
                    label="Filter generations"
                />
            </div>

            <p class="sr-only" aria-live="polite">{{ announcement }}</p>

            <EmptyState
                v-if="generations.data.length === 0"
                :title="filter === 'all' ? 'No images yet' : 'Nothing here'"
                :description="
                    filter === 'all'
                        ? 'Your first generation will appear here, with live status.'
                        : 'Try another filter.'
                "
            />

            <div
                v-else
                class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4"
            >
                <GenerationCard
                    v-for="generation in generations.data"
                    :key="generation.id"
                    :generation="generation"
                    @open="openId = $event"
                />
            </div>

            <Pagination :links="generations.links" :meta="generations.meta" />
        </section>

        <GenerationDetail
            v-model:open="detailOpen"
            :generation="openGeneration"
            @reuse="reuse"
        />
    </div>
</template>
