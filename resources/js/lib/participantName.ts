export type NamePolicy = { prefix: string; initial: string; suffix: string; title_message: string; initial_message: string };

export function inspectName(name: string, policy: NamePolicy) {
    let suggestion = name.trim();
    let titles = false;
    let initial = false;
    let before: string;
    do {
        before = suggestion;
        for (const part of ['prefix', 'initial', 'suffix'] as const) {
            const pattern = new RegExp(policy[part], 'iu');
            if (pattern.test(suggestion)) {
                if (part === 'initial') initial = true;
                else titles = true;
                suggestion = suggestion.replace(pattern, '').replace(/^[\s,;]+|[\s,;]+$/gu, '');
            }
        }
    } while (before !== suggestion);
    return { titles, initial, suggestion };
}
