import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import ts from 'typescript';

const source = await readFile(new URL('../../resources/js/lib/allocationRows.ts', import.meta.url), 'utf8');
const compiled = ts.transpileModule(source, { compilerOptions: { target: ts.ScriptTarget.ES2022, module: ts.ModuleKind.ESNext } }).outputText;
const { default: rows, defaultAllocationFilters: defaults } = await import(`data:text/javascript;base64,${Buffer.from(compiled).toString('base64')}`);
const batches = [{ id: 1, name: 'Batch 1' }, { id: 2, name: 'Batch 2' }, { id: 10, name: 'Batch 10' }];
const activities = [{ id: 1, name: 'Fun Run 5K' }, { id: 2, name: 'Inclusive Walk 2K' }, { id: 3, name: 'Integrity Parade' }];
const allocations = Object.freeze([
    Object.freeze({ id: 1, batch_id: 2, activity_id: 2, lane: 'internal', quota: 30, issued: 5, held: 1, pending: 1 }),
    Object.freeze({ id: 2, batch_id: 1, activity_id: 1, lane: 'public', quota: 10, issued: 8, held: 1, pending: 2 }),
    Object.freeze({ id: 3, batch_id: 10, activity_id: 3, lane: 'internal', quota: 20, issued: 1, held: 2, pending: 3 }),
    Object.freeze({ id: 4, batch_id: 2, activity_id: 1, lane: 'public', quota: 5, issued: 0, held: 0, pending: 1 }),
]);
const ids = (filter = {}) => rows(allocations, batches, activities, { ...defaults, ...filter }).map(row => row.id);

test('urutan batch memakai angka alami, kategori menjadi penentu kedua, dan props tidak dimutasi', () => {
    assert.deepEqual(ids(), [2, 4, 1, 3]);
    assert.deepEqual(ids({ direction: 'desc' }), [3, 1, 4, 2]);
    assert.deepEqual(allocations.map(row => row.id), [1, 2, 3, 4]);
    assert.equal(rows(allocations, batches, activities, defaults)[0], allocations[1]);
});
test('batch, kategori dan jalur dapat dikombinasikan dan hasil kosong tetap aman', () => {
    assert.deepEqual(ids({ batch: '2', activity: '1', lane: 'public' }), [4]);
    assert.deepEqual(ids({ lane: 'internal' }), [1, 3]);
    assert.deepEqual(ids({ batch: '99' }), []);
    assert.deepEqual(rows([], batches, activities, defaults), []);
});
test('kategori, label jalur, kuota dan sisa tersedia dapat diurutkan naik atau turun', () => {
    assert.deepEqual(ids({ sort: 'activity', direction: 'desc' }), [3, 1, 4, 2]);
    assert.deepEqual(ids({ sort: 'lane' }), [2, 4, 1, 3]);
    assert.deepEqual(ids({ sort: 'quota' }), [4, 2, 3, 1]);
    assert.deepEqual(ids({ sort: 'quota', direction: 'desc' }), [1, 3, 2, 4]);
    assert.deepEqual(ids({ sort: 'available' }), [2, 4, 3, 1]);
    assert.deepEqual(ids({ sort: 'available', direction: 'desc' }), [1, 3, 4, 2]);
});
