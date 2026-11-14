import assert from 'node:assert/strict';
import test from 'node:test';
import vm from 'node:vm';
import fs from 'node:fs/promises';
const html=await fs.readFile(new URL('../../public/waiting-room.html',import.meta.url),'utf8');
const script=html.match(/<script>([\s\S]*?)<\/script>/)[1];
function setup(hidden=false) {
 const listeners={},calls=[];let now=0,tick;
 const seconds={},retry={disabled:true,addEventListener:(event,fn)=>listeners[event]=fn};
 const document={hidden,getElementById:id=>id==='seconds'?seconds:retry,addEventListener:(event,fn)=>listeners[event]=fn};
 vm.runInNewContext(script,{document,location:{replace:path=>calls.push(path)},Date:{now:()=>now},Math:{random:()=>0,floor:Math.floor,max:Math.max,ceil:Math.ceil},setInterval:fn=>tick=fn});
 return {calls,seconds,retry,document,listeners,advance:value=>{now=value;tick();}};
}
test('halaman tunggu tidak meminta slot dan hanya mencoba setelah jeda, sekali saja',()=>{
 const t=setup();assert.equal(t.seconds.textContent,'8');assert.equal(t.retry.disabled,true);assert.deepEqual(t.calls,[]);
 t.advance(7999);assert.deepEqual(t.calls,[]);
 t.advance(8000);assert.deepEqual(t.calls,['/daftar']);assert.equal(t.retry.disabled,false);
 t.advance(9000);t.listeners.click();assert.deepEqual(t.calls,['/daftar']);
 assert.match(html,/belum memesan slot atau menjamin kuota/);
});
test('tab tersembunyi tidak mencoba masuk sampai pengunjung kembali',()=>{
 const t=setup(true);t.advance(20000);assert.deepEqual(t.calls,[]);
 t.document.hidden=false;t.listeners.visibilitychange();assert.deepEqual(t.calls,['/daftar']);
});
