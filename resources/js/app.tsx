import '../css/app.css';
import { createInertiaApp, router } from '@inertiajs/react';
import type { ResolvedComponent } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { toast } from 'sonner';
import { Toaster } from '@/Components/ui/sonner';
import { TooltipProvider } from '@/Components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import { layoutUntuk } from '@/lib/layout';
import { NAMA_APLIKASI } from '@/lib/utils';

initializeTheme();

// Pesan sukses/gagal dari controller Web (Inertia::flash('toast', ...)), termasuk saat halaman
// pertama dimuat (mis. dikeluarkan karena akun dinonaktifkan).
router.on('flash', (event) => {
    const pemberitahuan = event.detail.flash.toast;

    if (pemberitahuan?.jenis === 'success') {
        toast.success(pemberitahuan.pesan);
    } else if (pemberitahuan) {
        toast.error(pemberitahuan.pesan);
    }
});

void createInertiaApp({
    title: (judul) => (judul ? `${judul} - ${NAMA_APLIKASI}` : NAMA_APLIKASI),
    resolve: (nama) =>
        resolvePageComponent<ResolvedComponent>(
            `./Pages/${nama}.tsx`,
            import.meta.glob<ResolvedComponent>('./Pages/**/*.tsx', {
                import: 'default',
            }),
        ),
    layout: layoutUntuk,
    setup({ el, App, props }) {
        createRoot(el!).render(
            <StrictMode>
                <TooltipProvider delayDuration={0}>
                    <App {...props} />
                    <Toaster richColors position="top-right" />
                </TooltipProvider>
            </StrictMode>,
        );
    },
    progress: {
        color: '#4B5563',
    },
});
