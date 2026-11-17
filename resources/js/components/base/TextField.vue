<script setup lang="ts">
import { useId } from 'vue';
import FieldError from './FieldError.vue';

defineProps<{
    label: string;
    name: string;
    type?: string;
    error?: string | null;
    hint?: string;
    autocomplete?: string;
    required?: boolean;
    placeholder?: string;
    defaultValue?: string;
    autofocus?: boolean;
}>();

const model = defineModel<string>();
const id = useId();
</script>

<template>
    <div class="grid gap-1.5">
        <label :for="id" class="text-sm font-medium">{{ label }}</label>
        <input
            :id="id"
            :value="model ?? defaultValue"
            :name="name"
            :type="type ?? 'text'"
            :autocomplete="autocomplete"
            :required="required"
            :placeholder="placeholder"
            :autofocus="autofocus"
            :aria-invalid="error ? 'true' : undefined"
            :aria-describedby="
                error ? `${id}-error` : hint ? `${id}-hint` : undefined
            "
            @input="model = ($event.target as HTMLInputElement).value"
            class="h-10 rounded-(--radius-control) border border-line-strong bg-surface px-3 text-sm placeholder:text-ink-faint aria-invalid:border-danger"
        />
        <p
            v-if="hint && !error"
            :id="`${id}-hint`"
            class="text-xs text-ink-muted"
        >
            {{ hint }}
        </p>
        <FieldError :id="`${id}-error`" :message="error" />
    </div>
</template>
