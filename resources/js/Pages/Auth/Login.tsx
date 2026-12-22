import { Head, useForm, usePage } from '@inertiajs/react';
import { CircleAlert, CircleCheck, LogIn } from 'lucide-react';
import PasswordInput from '@/Components/password-input';
import { Alert, AlertDescription } from '@/Components/ui/alert';
import { Button } from '@/Components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardFooter,
    CardHeader,
    CardTitle,
} from '@/Components/ui/card';
import { Checkbox } from '@/Components/ui/checkbox';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import AuthLayout from '@/Layouts/auth-layout';
import { endpoint } from '@/lib/endpoint';
import { ke } from '@/lib/rute';
import { cn } from '@/lib/utils';

interface Props {
    /** Portal SSO yayasan sudah dikonfigurasi (config/sso.php). */
    sso: boolean;
    /** Pesan sesudah keluar dari portal SSO. */
    status?: string | null;
}

/**
 * Dua cara masuk:
 *  - "Masuk dengan Akun Yayasan" (SSO): halaman penuh ke portal SSO, kembali ke /auth/callback.
 *    Kegagalannya dikirim server sebagai `errors.sso`.
 *  - Form kata sandi: akun admin lokal diperiksa di aplikasi ini; akun pegawai (guru & karyawan) ke Master Data.
 * "Ingat saya" berlaku untuk keduanya.
 */
export default function Login({ sso, status }: Props) {
    const form = useForm({ login: '', password: '', ingat: false });
    const galatSso = usePage().props.errors?.sso;

    const kirim = (e: React.FormEvent) => {
        e.preventDefault();
        form.submit(endpoint.auth.login(), {
            onFinish: () => form.reset('password'),
        });
    };

    const alamatSso = ke('sso.masuk') + (form.data.ingat ? '?ingat=1' : '');
    const galat = 'border-destructive focus-visible:ring-destructive';

    return (
        <AuthLayout>
            <Head title="Masuk" />

            <Card className="shadow-xs">
                <CardHeader className="space-y-1">
                    <CardTitle className="text-xl font-semibold tracking-tight">
                        Masuk ke Akun
                    </CardTitle>
                    <CardDescription>
                        {sso
                            ? 'Untuk guru & karyawan Yayasan Putra Harapan. Gunakan akun yayasan, satu akun untuk semua aplikasi.'
                            : 'Untuk guru & karyawan Yayasan Putra Harapan. Gunakan akun Master Data: NIP/NUPTK atau email.'}
                    </CardDescription>
                </CardHeader>

                <form onSubmit={kirim}>
                    <CardContent className="space-y-4">
                        {status && (
                            <Alert>
                                <CircleCheck />
                                <AlertDescription>{status}</AlertDescription>
                            </Alert>
                        )}

                        {galatSso && (
                            <Alert variant="destructive">
                                <CircleAlert />
                                <AlertDescription className="text-destructive">
                                    {galatSso}
                                </AlertDescription>
                            </Alert>
                        )}

                        {sso && (
                            <>
                                {/* Bukan <Link>: portal SSO di domain lain, harus pindah halaman penuh. */}
                                <Button asChild className="w-full">
                                    <a href={alamatSso}>
                                        <LogIn />
                                        Masuk dengan Akun Yayasan
                                    </a>
                                </Button>

                                <div className="flex items-center gap-3 text-xs text-muted-foreground">
                                    <span className="h-px flex-1 bg-border" />
                                    atau dengan kata sandi
                                    <span className="h-px flex-1 bg-border" />
                                </div>
                            </>
                        )}

                        <div className="space-y-2">
                            <Label htmlFor="login">NIP / Email</Label>
                            <Input
                                id="login"
                                type="text"
                                required
                                autoComplete="username"
                                autoCapitalize="none"
                                spellCheck={false}
                                placeholder="nama@putraharapan.sch.id atau 0091234501"
                                value={form.data.login}
                                onChange={(e) =>
                                    form.setData('login', e.target.value)
                                }
                                className={cn(form.errors.login && galat)}
                            />
                            {form.errors.login && (
                                <p className="text-xs font-medium text-destructive">
                                    {form.errors.login}
                                </p>
                            )}
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="password">Kata Sandi</Label>
                            <PasswordInput
                                id="password"
                                required
                                autoComplete="current-password"
                                placeholder="••••••••"
                                value={form.data.password}
                                onChange={(e) =>
                                    form.setData('password', e.target.value)
                                }
                                className={cn(form.errors.password && galat)}
                            />
                            {form.errors.password && (
                                <p className="text-xs font-medium text-destructive">
                                    {form.errors.password}
                                </p>
                            )}
                        </div>

                        <div className="flex items-center space-x-2 pt-1">
                            <Checkbox
                                id="ingat"
                                checked={form.data.ingat}
                                onCheckedChange={(v) =>
                                    form.setData('ingat', v === true)
                                }
                            />
                            <Label
                                htmlFor="ingat"
                                className="cursor-pointer text-xs font-normal text-muted-foreground"
                            >
                                Ingat saya di perangkat ini
                            </Label>
                        </div>
                    </CardContent>

                    <CardFooter className="flex flex-col space-y-3 pt-6">
                        <Button
                            type="submit"
                            variant={sso ? 'outline' : 'default'}
                            className="w-full cursor-pointer"
                            disabled={form.processing}
                        >
                            {form.processing
                                ? 'Memproses...'
                                : sso
                                  ? 'Masuk dengan Kata Sandi'
                                  : 'Masuk Sekarang'}
                        </Button>

                        <p className="text-center text-xs text-muted-foreground">
                            Lupa kata sandi? Akun dikelola Master Data yayasan,
                            hubungi admin yayasan.
                        </p>
                    </CardFooter>
                </form>
            </Card>
        </AuthLayout>
    );
}
