import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { inspectName } from '../../resources/js/lib/participantName.ts';

const policy = JSON.parse(execFileSync('php', ['-r', 'require "app/Services/ParticipantName.php"; echo json_encode(App\\Services\\ParticipantName::policy(), JSON_THROW_ON_ERROR);'], { encoding: 'utf8' }));
const cases = JSON.parse(readFileSync(new URL('./participant-names.json', import.meta.url), 'utf8'));
for (const { name, ...expected } of cases) {
    test(`nama: ${name}`, () => assert.deepEqual(inspectName(name, policy), expected));
}
