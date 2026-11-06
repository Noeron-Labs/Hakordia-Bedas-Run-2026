import { useEffect, useState } from "react";
import SearchSelect, { type SelectOption } from "./SearchSelect";

export default function InstitutionField({
    value,
    name,
    onChange,
    error,
    required = true,
    disabled = false,
    report = false,
}: {
    value: string;
    name: string;
    onChange: (option: SelectOption | null) => void;
    error?: string;
    required?: boolean;
    disabled?: boolean;
    report?: boolean;
}) {
    const [query, setQuery] = useState<string | null>(report ? null : "");
    const [page, setPage] = useState(1);
    const [items, setItems] = useState<SelectOption[]>([]);
    const [hasMore, setHasMore] = useState(false);
    const [loading, setLoading] = useState(false);
    const [failure, setFailure] = useState("");
    const [retry, setRetry] = useState(0);
    useEffect(() => {
        if (disabled || query === null) return;
        const controller = new AbortController();
        setLoading(true);
        setFailure("");
        const timer = setTimeout(
            async () => {
                try {
                    const response = await fetch(
                        `${report ? "/admin/master-instansi/pilihan" : "/instansi"}?${new URLSearchParams({ q: query, page: String(page) })}`,
                        {
                            signal: controller.signal,
                            headers: { Accept: "application/json" },
                        },
                    );
                    if (!response.ok)
                        throw new Error("Daftar instansi belum dapat dimuat.");
                    const data = (await response.json()) as {
                        options: { id: number; name: string; active?: boolean }[];
                        has_more: boolean;
                    };
                    if (controller.signal.aborted) return;
                    const options = data.options.map((option) => ({
                        ...option,
                        id: String(option.id),
                        name: option.name + (report && option.active === false ? " (Nonaktif)" : ""),
                    }));
                    setItems((previous) =>
                        page === 1
                            ? options
                            : [
                                  ...previous,
                                  ...options.filter(
                                      (option) =>
                                          !previous.some(
                                              (old) => old.id === option.id,
                                          ),
                                  ),
                              ],
                    );
                    setHasMore(data.has_more);
                } catch (error) {
                    if (!controller.signal.aborted)
                        setFailure("Daftar instansi belum dapat dimuat. Periksa koneksi lalu coba lagi.");
                } finally {
                    if (!controller.signal.aborted) setLoading(false);
                }
            },
            page === 1 ? (report ? 300 : 250) : 0,
        );
        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [query, page, retry, disabled, report]);
    const options =
        !report && value && name && !items.some((option) => option.id === value)
            ? [{ id: value, name }, ...items]
            : items;
    return (
        <div className="institution-field">
            <SearchSelect
                label="Instansi"
                value={value}
                options={report && !query ? [{ id: "", name: "Semua instansi" }, ...options] : options}
                selectedLabel={report ? value ? name : "Semua instansi" : ""}
                clearOnSearch={!report}
                onChange={onChange}
                required={required}
                disabled={disabled}
                loading={loading}
                loadingMessage="Memuat instansi…"
                emptyMessage={report ? "Instansi tidak ditemukan." : "Instansi tidak ditemukan. Hubungi panitia."}
                onSearch={(text) => {
                    if (text !== query || page !== 1) {
                        setQuery(text);
                        setPage(1);
                        setItems([]);
                        setHasMore(false);
                    }
                }}
                onLoadMore={report && !items.length ? undefined : () =>
                    failure
                        ? setRetry((number) => number + 1)
                        : setPage((number) => number + 1)
                }
                hasMore={hasMore}
                error={error || failure}
            />
            {failure && (
                <button
                    type="button"
                    className="text-link"
                    onClick={() => setRetry((number) => number + 1)}
                >
                    Coba lagi
                </button>
            )}
            {!report && !required && value && !disabled && (
                <button
                    type="button"
                    className="text-link"
                    onClick={() => onChange(null)}
                >
                    Berlaku untuk semua instansi
                </button>
            )}
        </div>
    );
}
