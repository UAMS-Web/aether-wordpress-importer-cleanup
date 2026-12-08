<?php

declare(strict_types=1);

/**
 * Pins what the `spell` job relies on: the Node toolchain the workflow provisions, the npm
 * scripts it runs, and where the scripts/spell.mjs refusals are pinned (scripts/spell.test.mjs). The job is the only user of
 * `actions/setup-node`, so a bump of that action or a change to the job is judged against
 * these assertions as well as against the job running green.
 */

/** Absolute path of a file under the repository root. */
function spellRepoPath(string $relative): string
{
    return dirname(__DIR__, 2).'/'.$relative;
}

/** The text of the `spell` job in the CI workflow, from its key to the next job key. */
function spellJobBlock(): string
{
    $workflow = (string) file_get_contents(spellRepoPath('.github/workflows/ci.yml'));
    if (preg_match('/^  spell:\n(.*?)(?=^  [a-z][\w-]*:\n)/ms', $workflow, $matches) !== 1) {
        throw new RuntimeException('The spell job was not found in .github/workflows/ci.yml.');
    }

    return $matches[1];
}

test('the spell job provisions Node 22 with the npm cache', function () {
    $job = spellJobBlock();

    expect($job)
        ->toContain('uses: actions/setup-node@')
        ->toContain('node-version: 22')
        ->toContain('cache: npm');
});

test('the spell job installs from the lock file before it runs the check', function () {
    $job = spellJobBlock();

    expect($job)->toContain('run: npm ci')->toContain('run: npm run spell');
    expect((int) strpos($job, 'run: npm ci'))->toBeLessThan((int) strpos($job, 'run: npm run spell'));
});

test('the CI aggregate waits for the spell job', function () {
    $workflow = (string) file_get_contents(spellRepoPath('.github/workflows/ci.yml'));

    expect(preg_match('/^  ci:\n.*?^    needs: \[([^\]]*)\]/ms', $workflow, $matches))->toBe(1);
    expect(array_map('trim', explode(',', $matches[1] ?? '')))->toContain('spell');
});

test('package.json runs scripts/spell.mjs and depends on cspell, and the lock agrees', function () {
    $package = json_decode((string) file_get_contents(spellRepoPath('package.json')), true, flags: JSON_THROW_ON_ERROR);
    $lock = json_decode((string) file_get_contents(spellRepoPath('package-lock.json')), true, flags: JSON_THROW_ON_ERROR);

    expect($package)
        ->toHaveKey('scripts.spell', 'node scripts/spell.mjs')
        ->toHaveKey('devDependencies.cspell');
    expect($lock)
        ->toHaveKey('packages..devDependencies.cspell')
        ->toHaveKey('packages.node_modules/cspell');
});

test('the spell job runs the spell.mjs refusal tests through an npm script, after the install', function () {
    $package = json_decode((string) file_get_contents(spellRepoPath('package.json')), true, flags: JSON_THROW_ON_ERROR);
    $job = spellJobBlock();

    // The refusals are pinned by scripts/spell.test.mjs under node:test, outside Pest, so a Node launch
    // does not count toward the slowest-class share of the Windows band (#142).
    expect($package)->toHaveKey('scripts.test:spell', 'node --test scripts/spell.test.mjs');
    expect($job)->toContain('run: npm run test:spell');
    expect((int) strpos($job, 'run: npm run test:spell'))->toBeGreaterThan((int) strpos($job, 'run: npm ci'));
    expect(file_exists(spellRepoPath('scripts/spell.test.mjs')))->toBeTrue();
});
