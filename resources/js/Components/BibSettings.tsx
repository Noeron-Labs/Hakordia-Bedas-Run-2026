import { useForm } from "@inertiajs/react";
import { Field, Notice } from "./UI";

export type BibSeries = { lane: string; prefix: string; locked: boolean };
export default function BibSettings({ series }: { series: BibSeries[] }) {
    const f = useForm({
        public: series.find((s) => s.lane === "public")?.prefix || "5",
        internal: series.find((s) => s.lane === "internal")?.prefix || "9",
        inclusive: series.find((s) => s.lane === "inclusive")?.prefix || "7",
    });
    return (
        <section className="panel">
            <h2>Prefix BIB per kelompok peserta</h2>
            <p className="muted">Disabilitas dan pendamping berbagi satu seri nomor. Kode M/F serta 5K/2K mengikuti data masing-masing peserta.</p>
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    f.put("/admin/bib-prefix");
                }}
            >
                <fieldset disabled={f.processing}>
                    <div className="form-grid">
                        {(["public", "internal", "inclusive"] as const).map((lane) => (
                            <Field
                                key={lane}
                                label={`Prefix ${lane === "public" ? "Umum" : lane === "internal" ? "Undangan" : "Disabilitas & Pendamping"}`}
                                error={f.errors[lane]}
                                hint={`Default ${lane === "public" ? "5" : lane === "internal" ? "9" : "7"} · Contoh BIB 5K laki-laki: M5 ${f.data[lane]}0001${series.find((s) => s.lane === lane)?.locked ? " · Prefix sudah dipakai dan dikunci." : ""}`}
                            >
                                <input
                                    value={f.data[lane]}
                                    inputMode="numeric"
                                    pattern="[0-9]{1,8}"
                                    maxLength={8}
                                    required
                                    readOnly={
                                        series.find((s) => s.lane === lane)
                                            ?.locked
                                    }
                                    onChange={(e) =>
                                        f.setData(lane, e.target.value)
                                    }
                                />
                            </Field>
                        ))}
                    </div>
                    {(f.errors as Record<string, string>).registration && (
                        <Notice error>
                            {(f.errors as Record<string, string>).registration}
                        </Notice>
                    )}
                    <button className="button" disabled={f.processing}>
                        {f.processing ? "Menyimpan…" : "Simpan Prefix"}
                    </button>
                </fieldset>
            </form>
        </section>
    );
}
