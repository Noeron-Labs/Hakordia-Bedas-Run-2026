import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import ts from 'typescript';

const source = await readFile(new URL('../../resources/js/lib/downloadTicketImage.ts', import.meta.url), 'utf8');
const compiled = ts.transpileModule(source, {compilerOptions:{target:ts.ScriptTarget.ES2022,module:ts.ModuleKind.ESNext}}).outputText;
const {downloadTicketImage} = await import(`data:text/javascript;base64,${Buffer.from(compiled).toString('base64')}`);

function fixture({context=true, blob=true, clickFails=false}={}) {
    const calls=[],timers=[],revoked=[],created=[];
    const image={complete:true,naturalWidth:1000,naturalHeight:1800,width:320,height:576};
    const canvas={width:0,height:0,
        getContext(type){assert.equal(type,'2d');return context?{drawImage(...args){calls.push({args,width:canvas.width,height:canvas.height});}}:null;},
        toBlob(callback,type){assert.equal(type,'image/png');callback(blob?new Blob(['image'],{type}):null);}};
    const link={click(){if(clickFails)throw new Error('download gagal');link.clicked=true;},remove(){link.removed=true;}};
    globalThis.document={createElement:type=>{assert.ok(['canvas','a'].includes(type));return type==='canvas'?canvas:link;},body:{append:element=>{assert.equal(element,link);link.attached=true;}}};
    globalThis.window={setTimeout:(callback,delay)=>{assert.equal(delay,1000);timers.push(callback);}};
    URL.createObjectURL=value=>{created.push(value);return 'blob:synthetic-ticket';};
    URL.revokeObjectURL=value=>revoked.push(value);
    globalThis.fetch=()=>{throw new Error('Unduhan harus memakai gambar yang sudah tampil');};
    return {image,canvas,link,calls,timers,revoked,created};
}

test('PNG unduhan memakai gambar yang terlihat pada resolusi asli tanpa rendering ulang server',async()=>{
    const t=fixture();
    await downloadTicketImage(t.image,'tiket-M5-50001.png');
    assert.deepEqual(t.calls,[{args:[t.image,0,0],width:1000,height:1800}]);
    assert.equal(t.link.href,'blob:synthetic-ticket');
    assert.equal(t.link.download,'tiket-M5-50001.png');
    assert.equal(t.link.clicked,true);
    assert.equal(t.link.removed,true);
    assert.equal(t.canvas.width,0);
    assert.equal(t.canvas.height,0);
    assert.equal(t.created[0].type,'image/png');
    t.timers.forEach(callback=>callback());
    assert.deepEqual(t.revoked,['blob:synthetic-ticket']);
});

test('gambar belum siap, canvas gagal dan hasil kosong menolak unduhan tanpa membuat file kosong',async()=>{
    const pending=fixture();pending.image.complete=false;
    await assert.rejects(downloadTicketImage(pending.image,'tiket.png'),/belum selesai/);
    assert.equal(pending.created.length,0);
    for(const options of [{context:false},{blob:false}]){
        const t=fixture(options);
        await assert.rejects(downloadTicketImage(t.image,'tiket.png'),/belum dapat disimpan/);
        assert.equal(t.created.length,0);
        assert.equal(t.link.clicked,undefined);
    }
});

test('kegagalan klik tetap membersihkan tautan sementara dan URL blob',async()=>{
    const t=fixture({clickFails:true});
    await assert.rejects(downloadTicketImage(t.image,'tiket.png'),/download gagal/);
    assert.equal(t.link.removed,true);
    t.timers.forEach(callback=>callback());
    assert.deepEqual(t.revoked,['blob:synthetic-ticket']);
});
