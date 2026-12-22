import { Head } from '@inertiajs/react';
import FormField from '@/Components/form-field';
import Heading from '@/Components/heading';
import PasswordInput from '@/Components/password-input';
import { Button } from '@/Components/ui/button';
import { Spinner } from '@/Components/ui/spinner';
import { useAkun } from '@/hooks/use-auth';
import { useForm } from '@/hooks/use-form';
import { endpoint } from '@/lib/endpoint';

export default function KataSandi() {
    const user = useAkun();
    const form = useForm({
        kata_sandi_lama: '',
        password: '',
        password_confirmation: '',
    });

    // Akun Master Data masuk lewat Master Data; kata sandinya tidak disimpan di aplikasi ini.
    if (user.sumber === 'master') {
        return (
            <div className="space-y-6">
                <Head title="Kata sandi" />
                <Heading
                    variant="small"
                    title="Kata sandi"
                    description="Kata sandi akun Anda dikelola Master Data yayasan"
                />
                <div className="space-y-2 rounded-md border p-4 text-sm">
                    <p>
                        Anda masuk dengan akun Master Data
                        {user.nomor_induk && (
                            <>
                                {' '}
                                (nomor induk <strong>{user.nomor_induk}</strong>
                                )
                            </>
                        )}
                        . Akun yang sama dipakai di aplikasi yayasan lainnya,
                        jadi kata sandinya tidak bisa diganti dari aplikasi ini.
                    </p>
                    <p className="text-muted-foreground">
                        Untuk mengganti atau me-reset kata sandi, hubungi admin
                        Master Data yayasan.
                    </p>
                </div>
            </div>
        );
    }

    return (
        <div className="space-y-6">
            <Head title="Kata sandi" />
            <Heading
                variant="small"
                title="Ganti kata sandi"
                description="Gunakan kata sandi yang panjang dan tidak mudah ditebak. Perangkat lain yang masih masuk akan dikeluarkan."
            />

            <form
                className="space-y-6"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.submit(endpoint.auth.password(), {
                        onSuccess: () => form.reset(),
                    });
                }}
            >
                <FormField
                    label="Kata sandi lama"
                    htmlFor="kata_sandi_lama"
                    error={form.errors.kata_sandi_lama}
                >
                    <PasswordInput
                        id="kata_sandi_lama"
                        required
                        autoComplete="current-password"
                        value={form.data.kata_sandi_lama}
                        onChange={(e) =>
                            form.setData('kata_sandi_lama', e.target.value)
                        }
                    />
                </FormField>

                <FormField
                    label="Kata sandi baru"
                    htmlFor="password"
                    error={form.errors.password}
                >
                    <PasswordInput
                        id="password"
                        required
                        autoComplete="new-password"
                        value={form.data.password}
                        onChange={(e) =>
                            form.setData('password', e.target.value)
                        }
                    />
                </FormField>

                <FormField
                    label="Ulangi kata sandi baru"
                    htmlFor="password_confirmation"
                    error={form.errors.password_confirmation}
                >
                    <PasswordInput
                        id="password_confirmation"
                        required
                        autoComplete="new-password"
                        value={form.data.password_confirmation}
                        onChange={(e) =>
                            form.setData(
                                'password_confirmation',
                                e.target.value,
                            )
                        }
                    />
                </FormField>

                <Button disabled={form.processing}>
                    {form.processing && <Spinner />}
                    Simpan kata sandi
                </Button>
            </form>
        </div>
    );
}
