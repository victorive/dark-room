<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import BaseButton from '@/components/base/BaseButton.vue';
import TextField from '@/components/base/TextField.vue';
import { login } from '@/routes';
import { store } from '@/routes/register';

defineProps<{ strongPasswords: boolean }>();
</script>

<template>
    <Head title="Create account" />

    <div class="grid gap-6">
        <div class="grid gap-1 text-center">
            <h1 class="text-xl font-semibold">Create your account</h1>
            <p class="text-sm text-ink-muted">
                Then buy demo credits and start generating. No real payment is
                taken.
            </p>
        </div>

        <Form
            v-bind="store.form()"
            :reset-on-success="['password', 'password_confirmation']"
            class="grid gap-4"
            v-slot="{ errors, processing }"
        >
            <TextField
                label="Name"
                name="name"
                autocomplete="name"
                required
                autofocus
                :error="errors.name"
            />
            <TextField
                label="Email"
                name="email"
                type="email"
                autocomplete="email"
                required
                :error="errors.email"
            />
            <TextField
                label="Password"
                name="password"
                type="password"
                autocomplete="new-password"
                required
                :hint="
                    strongPasswords
                        ? 'At least 12 characters with upper and lower case, a number and a symbol.'
                        : undefined
                "
                :error="errors.password"
            />
            <TextField
                label="Confirm password"
                name="password_confirmation"
                type="password"
                autocomplete="new-password"
                required
                :error="errors.password_confirmation"
            />
            <BaseButton
                type="submit"
                :loading="processing"
                class="w-full"
                data-test="register-button"
                >Create account</BaseButton
            >
        </Form>

        <p class="text-center text-sm text-ink-muted">
            Already have an account?
            <Link
                :href="login()"
                class="font-medium text-ink underline-offset-4 hover:underline"
                >Log in</Link
            >
        </p>
    </div>
</template>
