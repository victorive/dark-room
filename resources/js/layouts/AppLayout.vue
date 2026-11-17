<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AppLogo from '@/components/base/AppLogo.vue';
import Toaster from '@/components/base/Toaster.vue';
import { dashboard, logout } from '@/routes';
import { operations, report } from '@/routes/admin';
import { index as billing } from '@/routes/billing';
import { edit as settings } from '@/routes/profile';

const page = usePage();
const menuOpen = ref(false);

const isAdmin = computed(() => page.props.auth.isAdmin);

const links = computed(() =>
    isAdmin.value
        ? [
              { label: 'Report', href: report().url },
              { label: 'Operations', href: operations().url },
          ]
        : [
              { label: 'Studio', href: dashboard().url },
              { label: 'Billing', href: billing().url },
          ],
);

function isActive(href: string): boolean {
    const path = page.url.split('?')[0];

    return path === new URL(href, window.location.origin).pathname;
}

watch(
    () => page.url,
    () => (menuOpen.value = false),
);
</script>

<template>
    <div class="min-h-screen bg-canvas">
        <a
            href="#main"
            class="sr-only focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:rounded focus:bg-surface focus:px-3 focus:py-2"
            >Skip to content</a
        >
        <header
            class="sticky top-0 z-40 border-b border-line bg-canvas/90 backdrop-blur"
        >
            <div class="mx-auto flex h-14 max-w-6xl items-center gap-6 px-4">
                <Link :href="dashboard()" aria-label="Darkroom home"
                    ><AppLogo
                /></Link>

                <nav
                    class="hidden items-center gap-1 md:flex"
                    aria-label="Main"
                >
                    <Link
                        v-for="link in links"
                        :key="link.href"
                        :href="link.href"
                        class="rounded-(--radius-control) px-3 py-1.5 text-sm"
                        :class="
                            isActive(link.href)
                                ? 'bg-surface-raised font-medium text-ink'
                                : 'text-ink-muted hover:text-ink'
                        "
                        :aria-current="isActive(link.href) ? 'page' : undefined"
                        >{{ link.label }}</Link
                    >
                </nav>

                <div class="ml-auto flex items-center gap-2">
                    <Link
                        v-if="!isAdmin"
                        :href="billing()"
                        class="rounded-full border border-line bg-surface px-3 py-1 text-sm money"
                        title="Available credit (held amounts excluded)"
                        data-test="balance-pill"
                        >{{ page.props.balance }}</Link
                    >
                    <div class="hidden items-center gap-1 md:flex">
                        <Link
                            :href="settings()"
                            class="rounded-(--radius-control) px-3 py-1.5 text-sm text-ink-muted hover:text-ink"
                            >{{ page.props.auth.user?.name }}</Link
                        >
                        <Link
                            :href="logout()"
                            as="button"
                            class="rounded-(--radius-control) px-3 py-1.5 text-sm text-ink-muted hover:text-ink"
                            >Log out</Link
                        >
                    </div>
                    <button
                        type="button"
                        class="rounded-(--radius-control) p-2 text-ink-muted md:hidden"
                        :aria-expanded="menuOpen"
                        aria-controls="mobile-menu"
                        aria-label="Menu"
                        @click="menuOpen = !menuOpen"
                    >
                        <svg
                            viewBox="0 0 24 24"
                            class="size-5"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="2"
                        >
                            <path d="M4 7h16M4 12h16M4 17h16" />
                        </svg>
                    </button>
                </div>
            </div>

            <nav
                v-if="menuOpen"
                id="mobile-menu"
                class="grid gap-1 border-t border-line px-4 py-3 md:hidden"
                aria-label="Mobile"
            >
                <Link
                    v-for="link in links"
                    :key="link.href"
                    :href="link.href"
                    class="rounded-(--radius-control) px-3 py-2 text-sm hover:bg-surface-raised"
                    >{{ link.label }}</Link
                >
                <Link
                    :href="settings()"
                    class="rounded-(--radius-control) px-3 py-2 text-sm hover:bg-surface-raised"
                    >Settings</Link
                >
                <Link
                    :href="logout()"
                    as="button"
                    class="rounded-(--radius-control) px-3 py-2 text-left text-sm hover:bg-surface-raised"
                    >Log out</Link
                >
            </nav>
        </header>

        <main id="main" class="mx-auto max-w-6xl px-4 py-8">
            <slot />
        </main>

        <footer class="mx-auto max-w-6xl px-4 pb-8 text-xs text-ink-faint">
            Credits are US dollars. Buying credits is a demo and takes no
            payment.
        </footer>

        <Toaster />
    </div>
</template>
