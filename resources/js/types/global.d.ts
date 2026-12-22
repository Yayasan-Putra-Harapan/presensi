import type { route as ziggyRoute } from 'ziggy-js';
import type { Referensi, User } from '@/types';

declare global {
    /** Helper rute Laravel dari Ziggy (@routes di app.blade.php). */
    var route: typeof ziggyRoute;
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        errorValueType: string;
        /** Props yang selalu ada di setiap halaman (HandleInertiaRequests). */
        sharedPageProps: {
            auth: { user: User | null };
            referensi: Referensi;
        };
        /** Inertia::flash('toast', [...]) dari controller Web. */
        flashDataType: {
            toast?: { jenis: 'success' | 'error'; pesan: string };
        };
    }
}

export {};
