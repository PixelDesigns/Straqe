import { createInertiaApp } from '@inertiajs/vue3';
import { initializeTheme } from '@/composables/useAppearance';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import AccountLayout from '@/layouts/AccountLayout.vue';
import BuilderLayout from '@/layouts/BuilderLayout.vue';
import InstallLayout from '@/layouts/InstallLayout.vue';
import { initializeFlashToast } from '@/lib/flashToast';

// The build is shared by every installation, so the name comes from the page.
const appName =
    document.querySelector<HTMLMetaElement>('meta[name="app-name"]')?.content ??
    '';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('install/'):
                return InstallLayout;
            case name.startsWith('builder/'):
                return BuilderLayout;
            case name.startsWith('account/'):
                return [AppLayout, AccountLayout];
            default:
                return AppLayout;
        }
    },
    withApp: (app) => {
        app.directive('focus', {
            mounted: (el: HTMLElement, shouldFocus) => {
                if (shouldFocus.value !== false) {
                    el.focus();
                }
            },
        });
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on page load...
initializeTheme();

// This will listen for flash toast data from the server...
initializeFlashToast();
