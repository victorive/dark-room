import { createInertiaApp } from '@inertiajs/vue3';
import { listenForFlashToasts } from '@/composables/useToasts';
import AppLayout from '@/layouts/AppLayout.vue';
import GuestLayout from '@/layouts/GuestLayout.vue';

const appName = import.meta.env.VITE_APP_NAME || 'Darkroom';

void createInertiaApp({
    title: (title) => (title ? `${title} · ${appName}` : appName),
    layout: (name) => {
        if (name === 'Landing') {
            return null;
        }

        return name.startsWith('auth/') ? GuestLayout : AppLayout;
    },
    progress: { color: 'oklch(0.62 0.17 45)' },
});

listenForFlashToasts();
