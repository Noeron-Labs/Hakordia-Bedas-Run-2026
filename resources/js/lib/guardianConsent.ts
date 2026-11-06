// Usia dihitung pada hari acara, terlepas dari zona waktu browser.
export function guardianConsentRequired(birthDate: string, eventDate: string): boolean {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(birthDate) || !/^\d{4}-\d{2}-\d{2}$/.test(eventDate)) return false;
    return `${Number(birthDate.slice(0, 4)) + 17}${birthDate.slice(4)}` > eventDate;
}
