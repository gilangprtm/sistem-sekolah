import type { PreferenceValueMap } from '@/lib/preferences/preferences-config';
import type { TableSortState } from '@/lib/table-sort';
import type { Auth } from '@/types/auth';

declare module 'react' {
    // eslint-disable-next-line @typescript-eslint/no-unused-vars
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            sidebarOpen: boolean;
            preferences: PreferenceValueMap;
            tableSorts?: Record<string, TableSortState>;
            [key: string]: unknown;
        };
    }
}
