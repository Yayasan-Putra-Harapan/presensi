/**
 * API mengirim waktu dalam zona waktu sekolah (Asia/Jakarta):
 *   tanggal       -> 'YYYY-MM-DD'
 *   tanggal & jam -> ISO 8601 dengan offset, mis. '2026-11-25T08:00:00+07:00'
 * Fungsi di sini memformat bagian tanggal/jam apa adanya (tanpa konversi ke zona waktu
 * browser), sehingga jam yang tampil selalu jam sekolah.
 */

const BULAN = [
    'Jan',
    'Feb',
    'Mar',
    'Apr',
    'Mei',
    'Jun',
    'Jul',
    'Agu',
    'Sep',
    'Okt',
    'Nov',
    'Des',
];

export function formatTanggal(nilai: string | null | undefined): string {
    if (!nilai) {
        return '-';
    }

    const [tahun, bulan, hari] = nilai.slice(0, 10).split('-');

    return `${Number(hari)} ${BULAN[Number(bulan) - 1]} ${tahun}`;
}

export function formatJam(nilai: string | null | undefined): string {
    if (!nilai || nilai.length < 16) {
        return '-';
    }

    return nilai.slice(11, 16).replace(':', '.');
}

export function formatWaktu(nilai: string | null | undefined): string {
    if (!nilai) {
        return '-';
    }

    return `${formatTanggal(nilai)}, ${formatJam(nilai)}`;
}

/** Nilai waktu dari API -> isian <input type="datetime-local"> ('YYYY-MM-DDTHH:mm'). */
export function keInputWaktu(nilai: string | null | undefined): string {
    return nilai ? nilai.slice(0, 16) : '';
}

function duaDigit(n: number): string {
    return n.toString().padStart(2, '0');
}

/** Nilai untuk <input type="date"> berdasarkan jam perangkat. */
export function hariIni(): string {
    const d = new Date();

    return `${d.getFullYear()}-${duaDigit(d.getMonth() + 1)}-${duaDigit(d.getDate())}`;
}

/** Besok pukul 06.00 untuk <input type="datetime-local"> (bawaan akhir izin sakit). */
export function besokPagi(): string {
    const d = new Date(Date.now() + 86_400_000);

    return `${d.getFullYear()}-${duaDigit(d.getMonth() + 1)}-${duaDigit(d.getDate())}T06:00`;
}

/** Nilai untuk <input type="datetime-local">, opsional digeser beberapa jam. */
export function sekarang(tambahJam = 0): string {
    const d = new Date(Date.now() + tambahJam * 3_600_000);

    return `${d.getFullYear()}-${duaDigit(d.getMonth() + 1)}-${duaDigit(d.getDate())}T${duaDigit(d.getHours())}:${duaDigit(d.getMinutes())}`;
}

export function jenisKelaminLabel(jk: string | null | undefined): string {
    if (jk === 'L') {
        return 'Laki-laki';
    }

    if (jk === 'P') {
        return 'Perempuan';
    }

    return '-';
}
