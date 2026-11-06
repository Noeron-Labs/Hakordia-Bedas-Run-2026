import "../css/app.css";
import { createInertiaApp } from "@inertiajs/react";
import { createRoot } from "react-dom/client";
const pages = import.meta.glob("./Pages/*.tsx");
createInertiaApp({
    title: (title) => `${title} — HAKORDIA BEDAS RUN 2026`,
    resolve: async (name) =>
        (
            (await pages[`./Pages/${name}.tsx`]()) as {
                default: React.ComponentType;
            }
        ).default,
    setup({ el, App, props }) {
        createRoot(el).render(<App {...props} />);
    },
    progress: { color: "#196b35" },
});
