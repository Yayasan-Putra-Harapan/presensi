import { Head } from '@inertiajs/react';
import AppearanceTabs from '@/Components/appearance-tabs';
import Heading from '@/Components/heading';

export default function Tampilan() {
    return (
        <div className="space-y-6">
            <Head title="Tampilan" />
            <Heading
                variant="small"
                title="Tampilan"
                description="Pilih tema terang, gelap, atau ikuti pengaturan perangkat"
            />
            <AppearanceTabs />
        </div>
    );
}
