import { useForm } from "@inertiajs/react";
import { PublicLayout, Field, Notice } from "../Components/UI";
import PasswordInput from "../Components/PasswordInput";
export default function Login() {
    const f = useForm({ email: "", password: "" });
    return (
        <PublicLayout title="Masuk Petugas">
            <section className="auth-card">
                <div className="eyebrow">RUANG PANITIA</div>
                <h1>Selamat bertugas.</h1>
                <p>Masuk dengan akun yang diberikan administrator.</p>
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        f.post("/masuk", {
                            onFinish: () => f.reset("password"),
                        });
                    }}
                >
                    <Field label="Email" error={f.errors.email}>
                        <input
                            type="email"
                            autoComplete="username"
                            value={f.data.email}
                            onChange={(e) => f.setData("email", e.target.value)}
                            required
                        />
                    </Field>
                    <Field label="Kata sandi" error={f.errors.password}>
                        <PasswordInput
                            autoComplete="current-password"
                            value={f.data.password}
                            onChange={(e) =>
                                f.setData("password", e.target.value)
                            }
                            required
                        />
                    </Field>
                    <button className="button" disabled={f.processing}>
                        {f.processing ? "Memeriksa…" : "Masuk Petugas"}
                    </button>
                </form>
                {/* <Notice>
                    Akses terbatas untuk panitia. Peserta tidak memerlukan akun.
                </Notice> */}
            </section>
        </PublicLayout>
    );
}
