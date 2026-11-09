import { useState, type InputHTMLAttributes } from "react";
import { Eye, EyeOff } from "lucide-react";

export default function PasswordInput(props: Omit<InputHTMLAttributes<HTMLInputElement>, "type">) {
    const [visible, setVisible] = useState(false);
    return (
        <div className="password-input">
            <input
                autoCapitalize="none"
                autoCorrect="off"
                spellCheck={false}
                {...props}
                type={visible ? "text" : "password"}
            />
            <button
                type="button"
                className="password-toggle"
                disabled={props.disabled}
                aria-label={visible ? "Sembunyikan kata sandi" : "Tampilkan kata sandi"}
                aria-pressed={visible}
                onClick={() => setVisible(!visible)}
            >
                {visible ? <EyeOff size={19} aria-hidden="true" /> : <Eye size={19} aria-hidden="true" />}
            </button>
        </div>
    );
}
