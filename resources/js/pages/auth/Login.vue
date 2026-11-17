<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import BaseButton from '@/components/base/BaseButton.vue';
import TextField from '@/components/base/TextField.vue';
import { register } from '@/routes';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

defineProps<{ canResetPassword: boolean; status?: string }>();
</script>

<template>
    <Head title="Log in" />

    <div class="grid gap-6">
        <div class="grid gap-1 text-center">
            <h1 class="text-xl font-semibold">Welcome back</h1>
            <p class="text-sm text-ink-muted">Log in to generate images.</p>
        </div>

        <p
            v-if="status"
            class="rounded-(--radius-control) bg-success-soft p-3 text-sm text-success"
        >
            {{ status }}
        </p>

        <Form
            v-bind="store.form()"
            :reset-on-success="['password']"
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
            <TextField
                label="Password"
                name="password"
                type="password"
                autocomplete="current-password"
                required
                :error="errors.password"
            />

            <div class="flex items-center justify-between text-sm">
                <label class="inline-flex items-center gap-2">
                    <input
                        type="checkbox"
                        name="remember"
                        class="size-4 accent-(--accent)"
                    />
                    Remember me
                </label>
                <Link
                    v-if="canResetPassword"
                    :href="request()"
                    class="text-ink-muted underline-offset-4 hover:underline"
                    >Forgot password?</Link
                >
            </div>

            <BaseButton
                type="submit"
                :loading="processing"
                class="w-full"
                data-test="login-button"
                >Log in</BaseButton
            >
        </Form>

        <p class="text-center text-sm text-ink-muted">
            New here?
            <Link
                :href="register()"
                class="font-medium text-ink underline-offset-4 hover:underline"
                >Create an account</Link
            >
        </p>
    </div>
</template>
