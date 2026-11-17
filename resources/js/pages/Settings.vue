<script setup lang="ts">
import { Form, Head, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import PasswordController from '@/actions/App/Http/Controllers/Settings/PasswordController';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import BaseButton from '@/components/base/BaseButton.vue';
import Card from '@/components/base/Card.vue';
import Dialog from '@/components/base/Dialog.vue';
import PageHeader from '@/components/base/PageHeader.vue';
import TextField from '@/components/base/TextField.vue';

const page = usePage();
const confirmingDeletion = ref(false);
</script>

<template>
    <Head title="Settings" />

    <div class="grid max-w-2xl gap-6">
        <PageHeader title="Settings" />

        <Card>
            <h2 class="mb-4 font-medium">Profile</h2>
            <Form
                v-bind="ProfileController.update.form()"
                class="grid gap-4"
                v-slot="{ errors, processing, recentlySuccessful }"
            >
                <TextField
                    label="Name"
                    name="name"
                    autocomplete="name"
                    required
                    :default-value="page.props.auth.user?.name"
                    :error="errors.name"
                />
                <TextField
                    label="Email"
                    name="email"
                    type="email"
                    autocomplete="email"
                    required
                    :default-value="page.props.auth.user?.email"
                    :error="errors.email"
                />
                <div class="flex items-center gap-3">
                    <BaseButton type="submit" :loading="processing"
                        >Save</BaseButton
                    >
                    <span v-if="recentlySuccessful" class="text-sm text-success"
                        >Saved.</span
                    >
                </div>
            </Form>
        </Card>

        <Card>
            <h2 class="mb-4 font-medium">Password</h2>
            <Form
                v-bind="PasswordController.update.form()"
                :reset-on-success="[
                    'current_password',
                    'password',
                    'password_confirmation',
                ]"
                :reset-on-error="['password', 'password_confirmation']"
                class="grid gap-4"
                v-slot="{ errors, processing }"
            >
                <TextField
                    label="Current password"
                    name="current_password"
                    type="password"
                    autocomplete="current-password"
                    :error="errors.current_password"
                />
                <TextField
                    label="New password"
                    name="password"
                    type="password"
                    autocomplete="new-password"
                    :error="errors.password"
                />
                <TextField
                    label="Confirm new password"
                    name="password_confirmation"
                    type="password"
                    autocomplete="new-password"
                    :error="errors.password_confirmation"
                />
                <BaseButton type="submit" :loading="processing" class="w-fit"
                    >Update password</BaseButton
                >
            </Form>
        </Card>

        <Card>
            <h2 class="font-medium text-danger">Delete account</h2>
            <p class="mt-1 mb-4 text-sm text-ink-muted">
                Your login is removed and you can no longer sign in. Billing
                records are kept, anonymised, for our accounting.
            </p>
            <BaseButton variant="danger" @click="confirmingDeletion = true"
                >Delete account…</BaseButton
            >
        </Card>

        <Dialog v-model:open="confirmingDeletion" title="Delete your account?">
            <Form
                v-bind="ProfileController.destroy.form()"
                :reset-on-error="['password']"
                class="grid gap-4"
                v-slot="{ errors, processing }"
            >
                <p class="text-sm text-ink-muted">
                    This cannot be undone. Enter your password to confirm.
                </p>
                <TextField
                    label="Password"
                    name="password"
                    type="password"
                    autocomplete="current-password"
                    required
                    :error="errors.password"
                />
                <div class="flex justify-end gap-2">
                    <BaseButton
                        variant="secondary"
                        @click="confirmingDeletion = false"
                        >Cancel</BaseButton
                    >
                    <BaseButton
                        type="submit"
                        variant="danger"
                        :loading="processing"
                        >Delete account</BaseButton
                    >
                </div>
            </Form>
        </Dialog>
    </div>
</template>
