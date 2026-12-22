const SISI_MAKS = 1600;

/**
 * Perkecil foto kamera HP (sisi terpanjang 1600 px, JPEG) sebelum diunggah. Bila browser gagal
 * mengolahnya, file asli dikembalikan dan server yang memvalidasi.
 */
export async function perkecilFoto(file: File): Promise<File> {
    try {
        const gambar = await createImageBitmap(file, {
            imageOrientation: 'from-image',
        });
        const skala = Math.min(
            1,
            SISI_MAKS / Math.max(gambar.width, gambar.height),
        );
        const kanvas = document.createElement('canvas');
        kanvas.width = Math.round(gambar.width * skala);
        kanvas.height = Math.round(gambar.height * skala);
        const ctx = kanvas.getContext('2d');
        if (!ctx) return file;
        ctx.fillStyle = '#ffffff'; // PNG transparan → latar putih
        ctx.fillRect(0, 0, kanvas.width, kanvas.height);
        ctx.drawImage(gambar, 0, 0, kanvas.width, kanvas.height);
        gambar.close();

        const blob = await new Promise<Blob | null>((selesai) =>
            kanvas.toBlob(selesai, 'image/jpeg', 0.82),
        );
        if (!blob || blob.size >= file.size) return file;

        return new File([blob], file.name.replace(/\.\w+$/, '') + '.jpg', {
            type: 'image/jpeg',
        });
    } catch {
        return file;
    }
}
