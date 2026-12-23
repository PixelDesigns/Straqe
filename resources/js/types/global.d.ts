import type { Directive } from 'vue';
import type { Auth } from '@/types/auth';
import type { NavGroup } from '@/types/navigation';
import type { SiteFormats } from '@/types/ui';

// Extend ImportMeta interface for Vite...
declare module 'vite/client' {
    interface ImportMetaEnv {
        [key: string]: string | boolean | undefined;
    }

    interface ImportMeta {
        readonly env: ImportMetaEnv;
        readonly glob: {
            <T>(pattern: string): Record<string, () => Promise<T>>;
            <T>(
                pattern: string,
                options: { eager: true; import?: string; query?: string },
            ): Record<string, T>;
        };
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            navigation: NavGroup[];
            formats: SiteFormats;
            sidebarOpen: boolean;
            adminIcon: string;
            sessionMinutes: number;
            /** The sign-in pages in the site's look (M11.5); null when signed in. */
            brand: {
                name: string;
                logo: string;
                color: string | null;
                text: string;
            } | null;
            [key: string]: unknown;
        };
    }
}

declare module 'vue' {
    interface GlobalDirectives {
        vFocus: Directive<HTMLElement, boolean | undefined>;
    }

    interface ComponentCustomProperties {
        $inertia: typeof Router;
        $page: Page;
        $headManager: ReturnType<typeof createHeadManager>;
    }
}
