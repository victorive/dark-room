<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import AppLogo from '@/components/base/AppLogo.vue';
import BaseButton from '@/components/base/BaseButton.vue';
import { dashboard, login, register } from '@/routes';

const page = usePage();

const promises = [
    {
        title: 'See the price first',
        body: 'Every prompt shows an estimate and the most it can cost before you press Generate.',
    },
    {
        title: 'Pay the final price',
        body: 'We reserve the maximum while your image is made, charge the final price and return the rest.',
    },
    {
        title: 'Failures are free',
        body: 'If an image fails or can’t be made, your reserved credit comes back in full. Nothing is charged twice.',
    },
];
</script>

<template>
    <Head title="AI images with honest pricing" />

    <div class="min-h-screen bg-canvas">
        <header
            class="mx-auto flex max-w-5xl items-center justify-between px-4 py-5"
        >
            <AppLogo />
            <nav class="flex items-center gap-2">
                <BaseButton v-if="page.props.auth.user" :href="dashboard()"
                    >Open studio</BaseButton
                >
                <template v-else>
                    <BaseButton variant="ghost" :href="login()"
                        >Log in</BaseButton
                    >
                    <BaseButton :href="register()">Create account</BaseButton>
                </template>
            </nav>
        </header>

        <main class="mx-auto grid max-w-5xl gap-14 px-4 pt-14 pb-20">
            <section class="grid max-w-2xl gap-5">
                <h1 class="text-4xl font-semibold tracking-tight sm:text-5xl">
                    Generate images. Know exactly what you pay.
                </h1>
                <p class="text-lg text-ink-muted">
                    Describe an image and see the price before you start. You
                    pay the final price, to the fraction of a cent, and nothing
                    when an image fails.
                </p>
                <div class="flex flex-wrap gap-3">
                    <BaseButton
                        :href="page.props.auth.user ? dashboard() : register()"
                        >{{
                            page.props.auth.user
                                ? 'Open studio'
                                : 'Start with demo credits'
                        }}</BaseButton
                    >
                </div>
            </section>

            <section
                class="grid gap-4 sm:grid-cols-3"
                aria-label="How pricing works"
            >
                <div
                    v-for="(promise, index) in promises"
                    :key="promise.title"
                    class="rounded-(--radius-card) border border-line bg-surface p-5"
                >
                    <p class="text-sm money text-accent">0{{ index + 1 }}</p>
                    <h2 class="mt-2 font-medium">{{ promise.title }}</h2>
                    <p class="mt-1 text-sm text-ink-muted">
                        {{ promise.body }}
                    </p>
                </div>
            </section>
        </main>
    </div>
</template>
