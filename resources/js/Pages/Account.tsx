import { useForm } from "@inertiajs/react";
import { Field, StaffLayout } from "../Components/UI";
import PasswordInput from "../Components/PasswordInput";

export default function Account({ account }: { account: { name: string; email: string } }) {
    const form = useForm({
        name: account.name,
        email: account.email,
        current_password: "",
        password: "",
        password_confirmation: "",
    });

    return (
        <StaffLayout title="Pengaturan Akun">
            <section className="panel account-settings">
                <h2>Akun saya</h2>
                <p className="muted">Perbarui identitas akun dan kata sandi untuk masuk.</p>
                <form onSubmit={(event) => {
                    event.preventDefault();
                    form.put("/akun", {
                        preserveScroll: true,
                        onFinish: () => form.reset("current_password", "password", "password_confirmation"),
                    });
                }}>
                    <fieldset disabled={form.processing}>
                        <Field label="Nama lengkap" error={form.errors.name}>
                            <input
                                value={form.data.name}
                                autoComplete="name"
                                maxLength={150}
                                required
                                onChange={(event) => form.setData("name", event.target.value)}
                            />
                        </Field>
                        <Field label="Email" error={form.errors.email}>
                            <input
                                type="email"
                                value={form.data.email}
                                autoComplete="username"
                                maxLength={254}
                                required
                                onChange={(event) => form.setData("email", event.target.value)}
                            />
                        </Field>
                        <Field label="Kata sandi baru" error={form.errors.password} hint="Kosongkan jika tetap. Minimal 12 karakter dengan huruf dan angka.">
                            <PasswordInput
                                value={form.data.password}
                                autoComplete="new-password"
                                minLength={12}
                                onChange={(event) => form.setData("password", event.target.value)}
                            />
                        </Field>
                        <Field label="Konfirmasi kata sandi baru" error={form.errors.password_confirmation}>
                            <PasswordInput
                                value={form.data.password_confirmation}
                                autoComplete="new-password"
                                required={Boolean(form.data.password)}
                                onChange={(event) => form.setData("password_confirmation", event.target.value)}
                            />
                        </Field>
                        <Field label="Kata sandi saat ini" error={form.errors.current_password} hint="Diperlukan untuk menyimpan perubahan akun.">
                            <PasswordInput
                                value={form.data.current_password}
                                autoComplete="current-password"
                                required
                                onChange={(event) => form.setData("current_password", event.target.value)}
                            />
                        </Field>
                        <button className="button" disabled={form.processing}>
                            {form.processing ? "Menyimpan…" : "Simpan Perubahan"}
                        </button>
                    </fieldset>
                </form>
            </section>
        </StaffLayout>
    );
}
