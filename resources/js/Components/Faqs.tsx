import { useForm } from "@inertiajs/react";
import { Plus, Trash2 } from "lucide-react";
import { Field, Notice } from "./UI";

type Faq = { question: string; answer: string };

export default function Faqs({ faqs }: { faqs: Faq[] }) {
    const form = useForm({ faqs });
    const update = (index: number, field: keyof Faq, value: string) => {
        form.setData(
            "faqs",
            form.data.faqs.map((faq, i) =>
                i === index ? { ...faq, [field]: value } : faq,
            ),
        );
    };

    return (
        <section className="panel">
            <h2>Kelola FAQ</h2>
            <p className="muted">
                Semua pertanyaan dan jawaban di beranda dikelola di sini.
                Perubahan, termasuk penghapusan, diterapkan setelah menekan
                Simpan FAQ.
            </p>
            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    form.put("/admin/faq", { preserveScroll: true });
                }}
            >
                <fieldset disabled={form.processing}>
                    {form.errors.faqs && (
                        <Notice error>{form.errors.faqs}</Notice>
                    )}
                    {!form.data.faqs.length && (
                        <p className="empty">
                            Belum ada FAQ. Tambahkan pertanyaan dan jawaban
                            untuk ditampilkan di beranda.
                        </p>
                    )}
                    {form.data.faqs.map((faq, index) => (
                        <div className="faq-editor" key={index}>
                            <Field
                                label={`Pertanyaan ${index + 1}`}
                                error={form.errors[`faqs.${index}.question`]}
                            >
                                <input
                                    value={faq.question}
                                    maxLength={300}
                                    required
                                    onChange={(event) =>
                                        update(
                                            index,
                                            "question",
                                            event.target.value,
                                        )
                                    }
                                />
                            </Field>
                            <Field
                                label={`Jawaban ${index + 1}`}
                                error={form.errors[`faqs.${index}.answer`]}
                            >
                                <textarea
                                    value={faq.answer}
                                    maxLength={3000}
                                    required
                                    onChange={(event) =>
                                        update(
                                            index,
                                            "answer",
                                            event.target.value,
                                        )
                                    }
                                />
                            </Field>
                            {form.errors[`faqs.${index}`] && (
                                <Notice error>
                                    {form.errors[`faqs.${index}`]}
                                </Notice>
                            )}
                            <button
                                type="button"
                                aria-label={`Hapus FAQ ${index + 1}`}
                                onClick={() => {
                                    form.clearErrors();
                                    form.setData(
                                        "faqs",
                                        form.data.faqs.filter(
                                            (_, i) => i !== index,
                                        ),
                                    );
                                }}
                            >
                                <Trash2 size={15} /> Hapus FAQ
                            </button>
                        </div>
                    ))}
                    <div className="button-row">
                        <button
                            type="button"
                            className="button button-outline"
                            disabled={form.data.faqs.length >= 100}
                            onClick={() => {
                                form.clearErrors();
                                form.setData("faqs", [
                                    ...form.data.faqs,
                                    { question: "", answer: "" },
                                ]);
                            }}
                        >
                            <Plus size={17} /> Tambah FAQ
                        </button>
                        <button className="button" disabled={form.processing}>
                            {form.processing ? "Menyimpan…" : "Simpan FAQ"}
                        </button>
                    </div>
                </fieldset>
            </form>
        </section>
    );
}
