import { useEffect, useId, useRef, useState } from "react";
import { ChevronDown, Check, Search } from "lucide-react";

export type SelectOption = { id: string; name: string };
export default function SearchSelect({
    label,
    value,
    options,
    onChange,
    disabled = false,
    required = true,
    loading = false,
    error,
    onSearch,
    onLoadMore,
    hasMore = false,
    loadingMessage = "Memuat wilayah…",
    emptyMessage = "Wilayah tidak ditemukan.",
    clearOnSearch = true,
    selectedLabel = "",
}: {
    label: string;
    value: string;
    options: SelectOption[];
    onChange: (option: SelectOption | null) => void;
    disabled?: boolean;
    required?: boolean;
    loading?: boolean;
    error?: string;
    onSearch?: (query: string) => void;
    onLoadMore?: () => void;
    hasMore?: boolean;
    loadingMessage?: string;
    emptyMessage?: string;
    clearOnSearch?: boolean;
    selectedLabel?: string;
}) {
    const id = useId();
    const input = useRef<HTMLInputElement>(null);
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState("");
    const [active, setActive] = useState(0);
    const selected = options.find((option) => option.id === value);
    const filtered = onSearch
        ? options
        : options.filter((option) =>
              option.name
                  .toLocaleLowerCase("id")
                  .includes(query.trim().toLocaleLowerCase("id")),
          );
    useEffect(() => {
        input.current?.setCustomValidity(
            required && !disabled && !value
                ? `Pilih ${label.toLowerCase()} dari daftar.`
                : "",
        );
    }, [value, required, disabled, label]);
    useEffect(() => {
        if (open && filtered[active])
            document
                .getElementById(`${id}-${filtered[active].id}`)
                ?.scrollIntoView({ block: "nearest" });
    }, [open, active, query]);
    const choose = (option: SelectOption) => {
        onChange(option);
        setOpen(false);
        setQuery("");
    };
    return (
        <div
            className="field search-select"
            onBlur={(event) => {
                if (!event.currentTarget.contains(event.relatedTarget))
                    setOpen(false);
            }}
        >
            <label htmlFor={id}>{label}</label>
            <div className="search-select-input">
                <Search size={17} aria-hidden="true" />
                <input
                    id={id}
                    ref={input}
                    role="combobox"
                    autoComplete="off"
                    aria-autocomplete="list"
                    aria-expanded={open && !disabled}
                    aria-controls={`${id}-list`}
                    aria-activedescendant={
                        open && filtered[active]
                            ? `${id}-${filtered[active].id}`
                            : undefined
                    }
                    aria-invalid={!!error}
                    aria-busy={loading}
                    aria-describedby={error ? `${id}-error` : undefined}
                    required={required}
                    disabled={disabled}
                    maxLength={onSearch ? 150 : undefined}
                    placeholder={
                        loading
                            ? loadingMessage
                            : disabled
                              ? "Pilih wilayah di atas terlebih dahulu"
                              : `Pilih atau cari ${label.toLowerCase()}…`
                    }
                    value={open ? query : selected?.name || selectedLabel}
                    onFocus={() => {
                        if (!open) {
                            setOpen(true);
                            setQuery("");
                            setActive(0);
                            onSearch?.("");
                        }
                    }}
                    onChange={(event) => {
                        setQuery(event.target.value);
                        setOpen(true);
                        setActive(0);
                        onSearch?.(event.target.value);
                        if (value && clearOnSearch) onChange(null);
                    }}
                    onKeyDown={(event) => {
                        if (event.key === "Escape") {
                            setOpen(false);
                            return;
                        }
                        if (["ArrowDown", "ArrowUp"].includes(event.key)) {
                            event.preventDefault();
                            setOpen(true);
                            setActive((index) =>
                                Math.max(
                                    0,
                                    Math.min(
                                        filtered.length - 1,
                                        index +
                                            (event.key === "ArrowDown"
                                                ? 1
                                                : -1),
                                    ),
                                ),
                            );
                        } else if (event.key === "Enter" && open) {
                            event.preventDefault();
                            if (filtered[active]) choose(filtered[active]);
                        }
                    }}
                />
                <button
                    type="button"
                    tabIndex={-1}
                    disabled={disabled}
                    aria-label={`Buka pilihan ${label.toLowerCase()}`}
                    onClick={() => {
                        input.current?.focus();
                        setOpen(!open);
                        setQuery("");
                        onSearch?.("");
                    }}
                >
                    <ChevronDown size={18} />
                </button>
            </div>
            {open && !disabled && (
                <ul
                    id={`${id}-list`}
                    role="listbox"
                    aria-label={label}
                    className="search-select-options"
                >
                    {filtered.map((option, index) => (
                        <li
                            id={`${id}-${option.id}`}
                            key={option.id}
                            role="option"
                            aria-selected={value === option.id}
                            className={index === active ? "active" : ""}
                            onMouseDown={(event) => event.preventDefault()}
                            onMouseEnter={() => setActive(index)}
                            onClick={() => choose(option)}
                        >
                            {option.name}
                            {value === option.id && (
                                <Check size={16} aria-hidden="true" />
                            )}
                        </li>
                    ))}
                    {onLoadMore && filtered.length > 0 && (
                        <li role="presentation">
                            <button
                                type="button"
                                className="text-link"
                                aria-disabled={loading || !hasMore}
                                onMouseDown={(event) => event.preventDefault()}
                                onClick={() => {
                                    if (!loading && hasMore) onLoadMore();
                                }}
                            >
                                {loading
                                    ? loadingMessage
                                    : hasMore
                                      ? "Muat lebih banyak"
                                      : "Semua hasil ditampilkan"}
                            </button>
                        </li>
                    )}
                    {!filtered.length && (
                        <li role="presentation" className="muted">
                            {loading ? loadingMessage : emptyMessage}
                        </li>
                    )}
                </ul>
            )}
            {error && (
                <small id={`${id}-error`} className="field-error" role="alert">
                    {error}
                </small>
            )}
        </div>
    );
}
