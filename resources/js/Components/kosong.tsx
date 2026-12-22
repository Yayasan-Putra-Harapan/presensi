import type { ReactNode } from 'react';

export default function Kosong({
    children = 'Belum ada data.',
}: {
    children?: ReactNode;
}) {
    return (
        <div className="rounded-lg border border-dashed p-8 text-center text-sm text-muted-foreground">
            {children}
        </div>
    );
}
