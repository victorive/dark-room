<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import BaseButton from '@/components/base/BaseButton.vue';
import TextField from '@/components/base/TextField.vue';
import { login } from '@/routes';
import { email } from '@/routes/password';

defineProps<{ status?: string }>();
</script>

<template>
    <Head title="Reset password" />

    <div class="grid gap-6">
        <div class="grid gap-1 text-center">
            <h1 class="text-xl font-semibold">Reset your password</h1>
            <p class="text-sm text-ink-muted">
                We will email you a link to choose a new one.
            </p>
        </div>

        <p
            v-if="status"
            class="rounded-(--radius-control) bg-success-soft p-3 text-sm text-success"
        >
            {{ status }}
        </p>

        <Form
            v-bind="email.form()"
            class="grid gap-4"
            v-slot="{ errors, processing }"
        >
            <TextField
                label="Email"
                name="email"
                type="email"
                autocomplete="email"
                required
                autofocus
                :error="errors.email"
            />
            <BaseButton type="submit" :loading="processing" class="w-full"
                >Email reset link</BaseButton
            >
        </Form>

        <p class="text-center text-sm text-ink-muted">
            <Link :href="login()" class="underline-offset-4 hover:underline"
                >Back to log in</Link
            >
        </p>
    </div>
</template>
