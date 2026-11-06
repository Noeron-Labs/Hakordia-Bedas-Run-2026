import { useEffect, useState } from "react";
import SearchSelect, { type SelectOption } from "./SearchSelect";

export const regionLevels = [
    { field: "province", label: "Provinsi", endpoint: "provinces" },
    { field: "regency", label: "Kota/Kabupaten", endpoint: "regencies" },
    { field: "district", label: "Kecamatan", endpoint: "districts" },
    { field: "village", label: "Kelurahan/Desa", endpoint: "villages" },
] as const;
export const emptyRegions = {
    province_id: "",
    province: "",
    regency_id: "",
    regency: "",
    district_id: "",
    district: "",
    village_id: "",
    village: "",
};
export type AddressRegion = typeof emptyRegions;

function RegionSelect({
    endpoint,
    parent,
    ...props
}: Parameters<typeof SearchSelect>[0] & {
    endpoint: string;
    parent: string | null;
}) {
    const [options, setOptions] = useState<SelectOption[]>([]);
    const [loading, setLoading] = useState(false);
    const [failed, setFailed] = useState(false);
    const [attempt, setAttempt] = useState(0);
    useEffect(() => {
        const controller = new AbortController();
        setOptions([]);
        setFailed(false);
        if (parent === "") {
            setLoading(false);
            return;
        }
        setLoading(true);
        fetch(
            `/wilayah/${endpoint}${parent ? `/${encodeURIComponent(parent)}` : ""}`,
            {
                signal: controller.signal,
                headers: { Accept: "application/json" },
            },
        )
            .then(async (response) => {
                if (!response.ok) throw new Error();
                return response.json();
            })
            .then((data) => {
                if (!controller.signal.aborted) setOptions(data.data);
            })
            .catch(() => {
                if (!controller.signal.aborted) setFailed(true);
            })
            .finally(() => {
                if (!controller.signal.aborted) setLoading(false);
            });
        return () => controller.abort();
    }, [endpoint, parent, attempt]);
    const selected =
        props.value && !options.some((option) => option.id === props.value)
            ? [{ id: props.value, name: props.options[0]?.name || props.value }]
            : [];
    return (
        <div className="region-select">
            <SearchSelect
                {...props}
                options={[...options, ...selected]}
                loading={loading}
                disabled={parent === "" || loading || failed}
            />
            {loading && (
                <small role="status">Memuat {props.label.toLowerCase()}…</small>
            )}
            {failed && (
                <p className="field-error" role="alert">
                    Daftar wilayah belum dapat dimuat.{" "}
                    <button
                        type="button"
                        className="text-link"
                        onClick={() => setAttempt((value) => value + 1)}
                    >
                        Coba lagi
                    </button>
                </p>
            )}
        </div>
    );
}

export default function AddressFields({
    value,
    onChange,
    errors,
    required = true,
}: {
    value: AddressRegion;
    onChange: (change: Partial<AddressRegion>) => void;
    errors: Record<string, string>;
    required?: boolean;
}) {
    return (
        <fieldset className="address-regions">
            <legend>Wilayah alamat</legend>
            <div className="form-grid">
                {regionLevels.map((level, index) => (
                    <RegionSelect
                        key={level.field}
                        label={level.label}
                        endpoint={level.endpoint}
                        parent={
                            index
                                ? value[`${regionLevels[index - 1].field}_id`]
                                : null
                        }
                        value={value[`${level.field}_id`]}
                        options={
                            value[`${level.field}_id`]
                                ? [
                                      {
                                          id: value[`${level.field}_id`],
                                          name: value[level.field],
                                      },
                                  ]
                                : []
                        }
                        required={required}
                        error={errors[`${level.field}_id`]}
                        onChange={(option) => {
                            const change: Partial<AddressRegion> = {};
                            regionLevels.slice(index).forEach((child) => {
                                change[`${child.field}_id`] = "";
                                change[child.field] = "";
                            });
                            change[`${level.field}_id`] = option?.id || "";
                            change[level.field] = option?.name || "";
                            onChange(change);
                        }}
                    />
                ))}
            </div>
        </fieldset>
    );
}

export function GenderField({
    value,
    onChange,
    error,
    required = true, name = "gender",
}: {
    value: string;
    onChange: (value: string) => void;
    error?: string;
    required?: boolean; name?: string;
}) {
    return (
        <fieldset className="gender-field">
            <legend>Jenis kelamin{!required && " (opsional)"}</legend>
            <div className="gender-options">
                {["Laki-laki", "Perempuan"].map((gender) => (
                    <label
                        key={gender}
                        className={value === gender ? "selected" : ""}
                    >
                        <input
                            type="radio"
                            name={name}
                            value={gender}
                            checked={value === gender}
                            required={required}
                            onChange={() => onChange(gender)}
                        />
                        {gender}
                    </label>
                ))}
            </div>
            {error && (
                <small className="field-error" role="alert">
                    {error}
                </small>
            )}
        </fieldset>
    );
}
