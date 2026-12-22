/*
 * Pemeriksaan setelah `vite build`: React, ReactDOM, dan Inertia harus termuat tepat satu kali.
 *
 * Pernah terjadi bundel Rolldown memuat react-dom di dua chunk sehingga hook React bernilai null
 * ("Cannot read properties of null (reading 'useRef')") dan semua halaman tampil putih kosong, padahal
 * `vite build` sukses. Skrip ini menggagalkan build bila hal itu terulang.
 */
import { readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';

const folder = 'public/build/assets';
const berkas = readdirSync(folder)
    .filter((f) => f.endsWith('.js'))
    .map((f) => ({ nama: f, isi: readFileSync(join(folder, f), 'utf8') }));

const penanda = {
    React: '__CLIENT_INTERNALS_DO_NOT_USE_OR_WARN_USERS_THEY_CANNOT_UPGRADE=',
    ReactDOM: '__DOM_INTERNALS_DO_NOT_USE_OR_WARN_USERS_THEY_CANNOT_UPGRADE=',
    Inertia: 'usePage must be used within the Inertia component',
};

let gagal = false;
for (const [nama, teks] of Object.entries(penanda)) {
    const ada = berkas.filter((b) => b.isi.includes(teks)).map((b) => b.nama);
    if (ada.length !== 1) {
        gagal = true;
        console.error(
            `✗ ${nama} ada di ${ada.length} chunk (harus 1): ${ada.join(', ')}`,
        );
    }
}

if (gagal) {
    console.error(
        'Bundel tidak sah: hapus public/build lalu build ulang; bila tetap, periksa versi vite/rolldown.',
    );
    process.exit(1);
}

console.log(
    `✓ React, ReactDOM, Inertia masing-masing satu salinan (${berkas.length} chunk JS).`,
);
