<?php

declare(strict_types=1);

/**
 * Pins what the `spell` job relies on: the Node toolchain the workflow provisions, the npm
 * scripts it runs, and the refusals in scripts/spell.mjs. The job is the only user of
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

/**
 * Run a command, returning its exit status and combined output.
 *
 * @param  list<string>  $command
 * @return array{0: int, 1: string}
 */
function spellRun(array $command, ?string $cwd = null): array
{
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $cwd);
    if ($process === false) {
        throw new RuntimeException('Could not start: '.implode(' ', $command));
    }

    $output = (string) stream_get_contents($pipes[1]).(string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    return [proc_close($process), $output];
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

test('scripts/spell.mjs refuses a run it cannot trust', function () {
    // Starting Node outlasts the per-test limit set in tests/Pest.php on a slow Windows runner.
    set_time_limit(60);

    $script = <<<'JS'
        import { filesChecked, coverageRefusal, MINIMUM_FILES } from './scripts/spell.mjs'
        const out = {
            parsed: filesChecked('CSpell: Files checked: 123, Issues found: 0'),
            absent: filesChecked('nothing here'),
            noCount: coverageRefusal(null) !== null,
            tooFew: coverageRefusal(MINIMUM_FILES - 1) !== null,
            atFloor: coverageRefusal(MINIMUM_FILES),
            floorAboveOne: MINIMUM_FILES > 1,
        }
        console.log(JSON.stringify(out))
        JS;
    [$status, $output] = spellRun(['node', '--input-type=module', '-e', $script], spellRepoPath(''));

    expect($status)->toBe(0);
    $result = json_decode(trim($output), true, flags: JSON_THROW_ON_ERROR);
    expect($result)->toMatchArray([
        'parsed' => 123,
        'absent' => null,
        'noCount' => true,
        'tooFew' => true,
        'atFloor' => null,
        'floorAboveOne' => true,
    ]);
});
