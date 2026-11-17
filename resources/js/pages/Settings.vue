<script setup lang="ts">
import { Form, Head, usePage } from '@inertiajs/vue3';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import BaseButton from '@/components/base/BaseButton.vue';
import Card from '@/components/base/Card.vue';
import PageHeader from '@/components/base/PageHeader.vue';
import TextField from '@/components/base/TextField.vue';

const page = usePage();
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
    </div>
</template>
