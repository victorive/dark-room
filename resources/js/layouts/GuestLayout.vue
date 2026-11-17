<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AppLogo from '@/components/base/AppLogo.vue';
import Toaster from '@/components/base/Toaster.vue';
import { home } from '@/routes';
</script>

<template>
    <div class="grid min-h-screen place-items-center bg-canvas px-4 py-10">
        <div class="w-full max-w-sm">
            <Link :href="home()" class="mb-8 flex justify-center"
                ><AppLogo
            /></Link>
            <main
                class="rounded-(--radius-card) border border-line bg-surface p-6 shadow-sm"
            >
                <slot />
            </main>
        </div>
        <Toaster />
    </div>
</template>
