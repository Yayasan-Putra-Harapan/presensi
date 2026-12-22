import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { fileURLToPath, URL } from 'node:url';
import { defineConfig } from 'vite';

export default defineConfig({
    plugins: [
        laravel({
            input: 'resources/js/app.tsx',
            refresh: true,
        }),
        react(),
        tailwindcss(),
    ],
    resolve: {
        alias: {
            '@': fileURLToPath(new URL('./resources/js', import.meta.url)),
        },
    },
    build: {
        rolldownOptions: {
            output: {
                // Pembagian chunk otomatis Rolldown tidak stabil untuk aplikasi ini: kadang react-dom dan
                // Inertia ikut tersalin ke dua chunk sehingga hook React bernilai null dan semua halaman
                // putih (dicek scripts/cek-bundel.mjs). Pustaka pihak ketiga dipatok ke chunk tetap:
                // react (React + Inertia), peta (Leaflet, hanya dimuat halaman berpeta), vendor (sisanya).
                // Grup ikut menarik dependensi modulnya, jadi react harus berprioritas tertinggi; bila
                // peta lebih dulu, React ikut masuk chunk peta dan termuat dua kali.
                codeSplitting: {
                    groups: [
                        {
                            name: 'react',
                            test: /node_modules[\\/](react|react-dom|scheduler|@inertiajs)[\\/]/,
                            priority: 30,
                        },
                        {
                            name: 'peta',
                            test: /node_modules[\\/](leaflet|react-leaflet|@react-leaflet)[\\/]/,
                            priority: 20,
                        },
                        {
                            name: 'vendor',
                            test: /node_modules[\\/]/,
                            priority: 10,
                        },
                    ],
                },
            },
        },
    },
});
