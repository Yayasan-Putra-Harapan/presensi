import { Head } from '@inertiajs/react';
import FormField from '@/Components/form-field';
import Heading from '@/Components/heading';
import KartuProfilMaster from '@/Components/profil-master';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import { Spinner } from '@/Components/ui/spinner';
import { useAkun, useReferensi } from '@/hooks/use-auth';
import { useForm } from '@/hooks/use-form';
import { endpoint } from '@/lib/endpoint';
import type { ProfilMaster } from '@/types';

/** Akun Master Data: semua identitas dikelola Master Data, jadi hanya ditampilkan. */
function ProfilAkunMaster({ master }: { master: ProfilMaster | undefined }) {
    const user = useAkun();
    const webMaster = useReferensi()?.masterData.webUrl;

    return (
        <div className="space-y-6">
            <Heading
                variant="small"
                title="Informasi profil"
                description="Data identitas Anda berasal dari Master Data yayasan"
            />

            <dl className="grid gap-x-6 gap-y-3 rounded-md border p-4 text-sm sm:grid-cols-2">
                <div>
                    <dt className="text-muted-foreground">Nama</dt>
                    <dd className="font-medium">{user.name}</dd>
                </div>
                <div>
                    <dt className="text-muted-foreground">Nomor induk</dt>
                    <dd>{user.nomor_induk ?? '-'}</dd>
                </div>
                <div>
                    <dt className="text-muted-foreground">Unit</dt>
                    <dd>
                        {user.unit
                            ? `${user.unit.nama} (${user.unit.kode})`
                            : '-'}
                    </dd>
                </div>
                <div>
                    <dt className="text-muted-foreground">
                        Peran di aplikasi ini
                    </dt>
                    <dd>{user.peran_label.join(', ') || '-'}</dd>
                </div>
            </dl>

            <KartuProfilMaster master={master} />

            <p className="text-xs text-muted-foreground">
                Identitas, kontak, dan kata sandi dikelola Master Data. Bila ada
                yang salah, hubungi admin yayasan
                {webMaster && (
                    <>
                        {' '}
                        (
                        <a
                            href={webMaster}
                            target="_blank"
                            rel="noreferrer"
                            className="underline"
                        >
                            Master Data
                        </a>
                        )
                    </>
                )}
                . Hak SDM & penyetuju diatur admin aplikasi ini.
            </p>
        </div>
    );
}

/** Akun lokal (admin): nama dan email bisa diubah sendiri. */
function ProfilAkunLokal() {
    const user = useAkun();
    const form = useForm({
        name: user.name,
        email: user.email ?? '',
    });

    return (
        <div className="space-y-6">
            <Heading
                variant="small"
                title="Informasi profil"
                description="Perbarui nama dan email Anda"
            />

            <form
                className="space-y-6"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.submit(endpoint.auth.profil());
                }}
            >
                <FormField label="Nama" htmlFor="name" error={form.errors.name}>
                    <Input
                        id="name"
                        required
                        autoComplete="name"
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                    />
                </FormField>

                <FormField
                    label="Email"
                    htmlFor="email"
                    error={form.errors.email}
                >
                    <Input
                        id="email"
                        type="email"
                        required
                        autoComplete="username"
                        value={form.data.email}
                        onChange={(e) => form.setData('email', e.target.value)}
                    />
                </FormField>

                <div className="grid gap-1 rounded-md border p-3 text-sm">
                    <span className="text-muted-foreground">
                        Peran:{' '}
                        <strong>{user.peran_label.join(', ') || '-'}</strong>
                    </span>
                    <span className="text-xs text-muted-foreground">
                        Akun lokal dipakai admin IT yayasan; tidak presensi.
                    </span>
                </div>

                <Button disabled={form.processing}>
                    {form.processing && <Spinner />}
                    Simpan
                </Button>
            </form>
        </div>
    );
}

export default function Profil({ master }: { master?: ProfilMaster }) {
    const user = useAkun();

    return (
        <>
            <Head title="Profil" />
            {user.sumber === 'master' ? (
                <ProfilAkunMaster master={master} />
            ) : (
                <ProfilAkunLokal />
            )}
        </>
    );
}
