import { useRef } from "react";
import { inspectName, type NamePolicy } from "../lib/participantName";
import { Notice } from "./UI";

export default function ParticipantNameField({
    id = "participant-name",
    value,
    confirmed,
    policy,
    error,
    confirmationError,
    onChange,
    onConfirm,
}: {
    id?: string;
    value: string;
    confirmed: boolean;
    policy: NamePolicy;
    error?: string;
    confirmationError?: string;
    onChange: (value: string) => void;
    onConfirm: (value: boolean) => void;
}) {
    const input = useRef<HTMLInputElement>(null);
    const result = inspectName(value, policy);
    const message = error || (result.titles ? policy.title_message : "");
    return (
        <>
            <div className="field">
                <span>
                    <label htmlFor={id}>
                        Nama lengkap tanpa gelar
                    </label>
                </span>
                <input
                    id={id}
                    ref={input}
                    autoComplete="name"
                    value={value}
                    maxLength={150}
                    required
                    aria-invalid={!!message}
                    aria-describedby={`${id}-hint${message ? ` ${id}-error` : ""}`}
                    placeholder="Contoh: Rifqi Muhammad Hamzah"
                    onChange={(event) => onChange(event.target.value)}
                />
                <small id={`${id}-hint`}>
                    Jangan mencantumkan gelar kehormatan, keagamaan, akademik,
                    atau profesi. Contoh: Rifqi Muhammad Hamzah.
                </small>
                {message && (
                    <small
                        id={`${id}-error`}
                        className="field-error"
                        role="alert"
                    >
                        {message}
                    </small>
                )}
            </div>
            {(result.titles || result.initial) && (
                <Notice>
                    {result.initial && !result.titles && (
                        <p>{policy.initial_message}</p>
                    )}
                    {result.suggestion && (
                        <>
                            <p>
                                Saran nama tanpa gelar:{" "}
                                <strong className="break">
                                    {result.suggestion}
                                </strong>
                                . Periksa kembali sebelum menggunakannya.
                            </p>
                            <button
                                type="button"
                                className="button button-outline button-small"
                                onClick={() => {
                                    onChange(result.suggestion);
                                    input.current?.focus();
                                }}
                            >
                                Gunakan nama ini
                            </button>
                        </>
                    )}
                </Notice>
            )}
            {result.initial && !result.titles && (
                <>
                    <label className="checkbox-label">
                        <input
                            id={`${id}-initial`}
                            type="checkbox"
                            checked={confirmed}
                            aria-invalid={!!confirmationError}
                            aria-describedby={
                                confirmationError
                                    ? `${id}-initial-error`
                                    : undefined
                            }
                            onChange={(event) =>
                                onConfirm(event.target.checked)
                            }
                        />
                        <span>
                            H. merupakan inisial nama asli saya, bukan gelar.
                        </span>
                    </label>
                    {confirmationError && (
                        <p
                            id={`${id}-initial-error`}
                            className="field-error"
                            role="alert"
                        >
                            {confirmationError}
                        </p>
                    )}
                </>
            )}
        </>
    );
}
