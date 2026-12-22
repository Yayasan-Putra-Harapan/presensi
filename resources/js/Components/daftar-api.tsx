import type { ReactNode } from 'react';
import Kosong from '@/Components/kosong';
import PaginationBar from '@/Components/pagination-bar';
import type { MetaHalaman } from '@/types';

/**
 * Menampilkan daftar dari props halaman ({data, meta?} = bentuk Resource collection Laravel):
 * kosong → isi, ditambah paginasi bila ada `meta`.
 */
export default function DaftarApi<T>({
    hasil,
    kosong,
    onHalaman,
    children,
}: {
    hasil: { data: T[]; meta?: MetaHalaman };
    kosong?: ReactNode;
    onHalaman?: (halaman: number) => void;
    children: (data: T[]) => ReactNode;
}) {
    const { data, meta } = hasil;

    return (
        <>
            {data.length === 0 ? <Kosong>{kosong}</Kosong> : children(data)}
            {meta && onHalaman && (
                <PaginationBar meta={meta} onHalaman={onHalaman} />
            )}
        </>
    );
}
