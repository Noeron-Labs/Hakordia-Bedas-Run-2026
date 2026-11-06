import { useEffect, useId, useRef } from "react";
import { TicketX, X } from "lucide-react";

export default function RegistrationAlert({ message, onClose, title: heading = 'Pendaftaran belum berhasil', buttonLabel = 'Perbaiki data' }: { message: string; onClose: () => void; title?: string; buttonLabel?: string }) {
    const dialog = useRef<HTMLDialogElement>(null);
    const title = useId();
    const description = useId();
    useEffect(() => {
        const element = dialog.current!;
        const overflow = document.body.style.overflow;
        element.showModal();
        document.body.style.overflow = "hidden";
        return () => {
            element.close();
            document.body.style.overflow = overflow;
        };
    }, []);
    const dismiss = () => {
        dialog.current?.close();
        onClose();
    };
    return (
        <dialog ref={dialog} className="registration-alert" role="alertdialog" aria-modal="true" aria-labelledby={title} aria-describedby={description}
            onCancel={event => { event.preventDefault(); dismiss(); }}>
            <button type="button" className="registration-alert-close" aria-label="Tutup pemberitahuan" onClick={dismiss}><X size={20}/></button>
            <img className="registration-alert-logo" src="/assets/logo.webp" alt="HAKORDIA BEDAS RUN 2026" width="720" height="200"/>
            <span className="registration-alert-icon" aria-hidden="true"><TicketX size={36}/></span>
            <h2 id={title}>{heading}</h2>
            <p id={description}>{message}</p>
            <button type="button" className="button" autoFocus onClick={dismiss}>{buttonLabel}</button>
        </dialog>
    );
}
