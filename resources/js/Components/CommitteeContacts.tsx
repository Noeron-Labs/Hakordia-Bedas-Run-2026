import { ChevronDown, Plus, Trash2 } from "lucide-react";
import { Field, Notice } from "./UI";

export type CommitteeContact = { name: string; whatsapp: string | null };

type Props = {
    contacts: CommitteeContact[];
    errors: Record<string, string | undefined>;
    disabled: boolean;
    onChange: (contacts: CommitteeContact[]) => void;
};

export default function CommitteeContacts({ contacts, errors, disabled, onChange }: Props) {
    const update = (index: number, field: keyof CommitteeContact, value: string) => {
        onChange(contacts.map((contact, i) =>
            i === index ? { ...contact, [field]: value } : contact,
        ));
    };

    return (
        <fieldset
            disabled={disabled}
            onInvalidCapture={(event) => {
                const item = (event.target as HTMLElement).closest("details");
                if (item) item.open = true;
            }}
        >
            <legend><h3>Kontak resmi panitia</h3></legend>
            <p className="muted">
                Setiap kontak akan tampil di beranda. Perubahan diterapkan
                setelah menekan Simpan Informasi.
            </p>
            {errors.contacts && <Notice error>{errors.contacts}</Notice>}
            {!contacts.length && <p className="empty">Belum ada kontak panitia.</p>}
            {contacts.map((contact, index) => {
                const hasError = Boolean(
                    errors[`contacts.${index}`] ||
                    errors[`contacts.${index}.name`] ||
                    errors[`contacts.${index}.whatsapp`],
                );
                return (
                    <details
                        className="faq-editor"
                        id={`contact-editor-${index}`}
                        key={index}
                        open={hasError}
                    >
                        <summary>
                            <span className="faq-editor-number">
                                {String(index + 1).padStart(2, "0")}
                            </span>
                            <span className="faq-editor-title">
                                <strong>{contact.name.trim() || "Kontak baru"}</strong>
                                {hasError && <small>Periksa isian kontak ini</small>}
                            </span>
                            <ChevronDown className="faq-editor-chevron" size={19} aria-hidden="true" />
                        </summary>
                        <div className="faq-editor-body">
                            {errors[`contacts.${index}`] && (
                                <Notice error>{errors[`contacts.${index}`]}</Notice>
                            )}
                            <Field label="Nama Panitia" error={errors[`contacts.${index}.name`]}>
                                <input
                                    value={contact.name}
                                    maxLength={1000}
                                    required
                                    onChange={(event) => update(index, "name", event.target.value)}
                                />
                            </Field>
                            <Field
                                label="No WhatsApp Panitia"
                                error={errors[`contacts.${index}.whatsapp`]}
                                hint="Gunakan nomor aktif. Format 08… atau +62… akan dirapikan otomatis."
                            >
                                <input
                                    type="tel"
                                    inputMode="tel"
                                    value={contact.whatsapp ?? ""}
                                    maxLength={32}
                                    placeholder="08… atau +62…"
                                    required
                                    onChange={(event) => update(index, "whatsapp", event.target.value)}
                                />
                            </Field>
                            <button
                                type="button"
                                className="button button-small button-outline danger"
                                aria-label={`Hapus kontak ${index + 1}`}
                                onClick={() => onChange(contacts.filter((_, i) => i !== index))}
                            >
                                <Trash2 size={15} aria-hidden="true" /> Hapus Kontak
                            </button>
                        </div>
                    </details>
                );
            })}
            <div className="button-row">
                <button
                    type="button"
                    className="button button-outline"
                    disabled={contacts.length >= 30}
                    onClick={() => {
                        const index = contacts.length;
                        onChange([...contacts, { name: "", whatsapp: "" }]);
                        requestAnimationFrame(() => {
                            const item = document.getElementById(`contact-editor-${index}`) as HTMLDetailsElement | null;
                            if (item) {
                                item.open = true;
                                item.querySelector("input")?.focus();
                            }
                        });
                    }}
                >
                    <Plus size={17} aria-hidden="true" /> Tambah Kontak
                </button>
            </div>
        </fieldset>
    );
}
