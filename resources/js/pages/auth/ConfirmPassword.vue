<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import BaseButton from '@/components/base/BaseButton.vue';
import TextField from '@/components/base/TextField.vue';
import { store } from '@/routes/password/confirm';
</script>

<template>
    <Head title="Confirm password" />

    <div class="grid gap-6">
        <div class="grid gap-1 text-center">
            <h1 class="text-xl font-semibold">Confirm your password</h1>
            <p class="text-sm text-ink-muted">
                This is a sensitive area. Please confirm it is you.
            </p>
        </div>

        <Form
            v-bind="store.form()"
            :reset-on-success="['password']"
            class="grid gap-4"
            v-slot="{ errors, processing }"
        >
            <TextField
                label="Password"
                name="password"
                type="password"
                autocomplete="current-password"
                required
                autofocus
                :error="errors.password"
            />
            <BaseButton type="submit" :loading="processing" class="w-full"
                >Confirm</BaseButton
            >
        </Form>
    </div>
</template>
