import { createInertiaApp } from '@inertiajs/vue3';
import { initializeTheme } from '@/composables/useAppearance';
import AppLayout from '@/layouts/AppLayout.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import AccountLayout from '@/layouts/AccountLayout.vue';
import BuilderLayout from '@/layouts/BuilderLayout.vue';
import InstallLayout from '@/layouts/InstallLayout.vue';
import { initializeFlashToast } from '@/lib/flashToast';
import { loadLanguage } from '@/lib/i18n';
import { toast } from 'vue-sonner';

// An error message stays until it is closed: a slow reader or a screen reader must not miss it (WCAG 2.2.1).
const shortError = toast.error;
toast.error = (message, options) =>
    shortError(message, { duration: Infinity, closeButton: true, ...options });

// The build is shared by every installation, so the name comes from the page.
const appName =
    document.querySelector<HTMLMetaElement>('meta[name="app-name"]')?.content ??
    '';

const start = () =>
    createInertiaApp({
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

// The pages read their texts as they load, so those come first.
void loadLanguage(document.documentElement.lang).then(start);

// This will set light / dark mode on page load...
initializeTheme();

// This will listen for flash toast data from the server...
initializeFlashToast();
