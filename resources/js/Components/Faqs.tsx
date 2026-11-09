import { useForm } from "@inertiajs/react";
import { ChevronDown, Plus, Trash2 } from "lucide-react";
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
                onInvalidCapture={(event) => {
                    const item = (event.target as HTMLElement).closest("details");
                    if (item) item.open = true;
                }}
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
                    {form.data.faqs.map((faq, index) => {
                        const hasError = Boolean(
                            form.errors[`faqs.${index}`] ||
                            form.errors[`faqs.${index}.question`] ||
                            form.errors[`faqs.${index}.answer`],
                        );
                        return <details
                            className="faq-editor"
                            id={`faq-editor-${index}`}
                            key={index}
                            open={hasError}
                        >
                            <summary>
                                <span className="faq-editor-number">{String(index + 1).padStart(2, "0")}</span>
                                <span className="faq-editor-title">
                                    <strong>{faq.question.trim() || "Pertanyaan baru"}</strong>
                                    {hasError && <small>Periksa isian FAQ ini</small>}
                                </span>
                                <ChevronDown className="faq-editor-chevron" size={19} aria-hidden="true" />
                            </summary>
                            <div className="faq-editor-body">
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
                        </details>;
                    })}
                    <div className="button-row">
                        <button
                            type="button"
                            className="button button-outline"
                            disabled={form.data.faqs.length >= 100}
                            onClick={() => {
                                const index = form.data.faqs.length;
                                form.clearErrors();
                                form.setData("faqs", [
                                    ...form.data.faqs,
                                    { question: "", answer: "" },
                                ]);
                                requestAnimationFrame(() => {
                                    const item = document.getElementById(`faq-editor-${index}`) as HTMLDetailsElement | null;
                                    if (item) {
                                        item.open = true;
                                        item.querySelector("input")?.focus();
                                    }
                                });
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
