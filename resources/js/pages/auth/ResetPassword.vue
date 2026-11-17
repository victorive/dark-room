<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import BaseButton from '@/components/base/BaseButton.vue';
import TextField from '@/components/base/TextField.vue';
import { update } from '@/routes/password';

const props = defineProps<{
    token: string;
    email: string;
}>();
</script>

<template>
    <Head title="Choose a new password" />

    <div class="grid gap-6">
        <h1 class="text-center text-xl font-semibold">Choose a new password</h1>

        <Form
            v-bind="update.form()"
            :transform="(data) => ({ ...data, token: props.token })"
            :reset-on-success="['password', 'password_confirmation']"
            class="grid gap-4"
            v-slot="{ errors, processing }"
        >
            <TextField
                label="Email"
                name="email"
                type="email"
                :default-value="email"
                autocomplete="email"
                required
                :error="errors.email"
            />
            <TextField
                label="New password"
                name="password"
                type="password"
                autocomplete="new-password"
                required
                autofocus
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
            <BaseButton type="submit" :loading="processing" class="w-full"
                >Reset password</BaseButton
            >
        </Form>
    </div>
</template>
