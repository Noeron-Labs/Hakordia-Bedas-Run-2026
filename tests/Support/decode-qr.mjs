import {readFileSync} from 'node:fs';
import zxing from '@zxing/library';
const {RGBLuminanceSource,HybridBinarizer,BinaryBitmap,QRCodeReader,DecodeHintType}=zxing;
const [width,height,expected]=process.argv.slice(2);
let w=Number(width), h=Number(height);
let pixels=new Uint8ClampedArray(readFileSync(0));
let result;
// Deteksi pada PNG statis dapat bergantung orientasi; tetap dekode piksel asli di setiap rotasi.
for(let orientation=0;orientation<4&&!result;orientation++) {
    for(const hints of [undefined,new Map([[DecodeHintType.TRY_HARDER,true]])]) {
        try {
            result=new QRCodeReader().decode(new BinaryBitmap(new HybridBinarizer(new RGBLuminanceSource(pixels,w,h))),hints);
            break;
        } catch { /* Try the next orientation using the same image pixels. */ }
    }
    if(!result) {
        const rotated=new Uint8ClampedArray(pixels.length);
        for(let y=0;y<h;y++)for(let x=0;x<w;x++)rotated[x*h+(h-1-y)]=pixels[y*w+x];
        pixels=rotated;[w,h]=[h,w];
    }
}
if(!result)throw new Error('QR tidak dapat didekode dari gambar tiket.');
if(result.getText()!==expected)throw new Error('Token QR berbeda.');
console.log('QR cocok');
