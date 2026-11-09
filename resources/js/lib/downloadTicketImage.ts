export async function downloadTicketImage(image: HTMLImageElement, filename: string): Promise<void> {
    if (!image.complete || !image.naturalWidth || !image.naturalHeight) {
        throw new Error("Gambar tiket belum selesai dimuat.");
    }
    const canvas = document.createElement("canvas");
    canvas.width = image.naturalWidth;
    canvas.height = image.naturalHeight;
    const context = canvas.getContext("2d");
    if (!context) throw new Error("Gambar tiket belum dapat disimpan.");
    context.drawImage(image, 0, 0);
    const blob = await new Promise<Blob>((resolve, reject) => {
        canvas.toBlob(value => {
            if (value) resolve(value);
            else reject(new Error("Gambar tiket belum dapat disimpan."));
        }, "image/png");
    });
    canvas.width = 0;
    canvas.height = 0;
    const url = URL.createObjectURL(blob);
    const link = document.createElement("a");
    link.href = url;
    link.download = filename;
    document.body.append(link);
    try {
        link.click();
    } finally {
        link.remove();
        window.setTimeout(() => URL.revokeObjectURL(url), 1000);
    }
}
