/**
 * Pins the refusals in scripts/spell.mjs: a run that printed no count, or checked too few files,
 * must not pass. Run by the `spell` job through `npm run test:spell`, which keeps the Node
 * process launch out of the Pest suite, where it dominated the slowest-class share on Windows.
 */
import assert from 'node:assert/strict'
import { test } from 'node:test'
import { coverageRefusal, filesChecked, MINIMUM_FILES } from './spell.mjs'

test('filesChecked reads the count from the cspell summary line', () => {
    assert.equal(filesChecked('CSpell: Files checked: 123, Issues found: 0'), 123)
})

test('filesChecked returns null when there is no summary line', () => {
    assert.equal(filesChecked('nothing here'), null)
})

test('coverageRefusal refuses a run with no count', () => {
    assert.notEqual(coverageRefusal(null), null)
})

test('coverageRefusal refuses a run one file below the floor', () => {
    assert.notEqual(coverageRefusal(MINIMUM_FILES - 1), null)
})

test('coverageRefusal accepts a run at the floor', () => {
    assert.equal(coverageRefusal(MINIMUM_FILES), null)
})

test('the floor is above one, so a glob matching one file still fails', () => {
    assert.ok(MINIMUM_FILES > 1)
})
