<?php

declare(strict_types=1);

use UAMSWeb\Aether\WordPressImporter\Cleanup\Tests\Fixture;

// The lines of one job in a workflow: everything indented under its two-space key
function workflowJob(string $workflow, string $job): string
{
    $contents = Fixture::contents(dirname(__DIR__)."/.github/workflows/{$workflow}");

    if (preg_match('/^  '.preg_quote($job, '/').":\n((?:(?:    .*)?\n)+)/m", $contents, $matches) !== 1) {
        throw new RuntimeException("No job {$job} in {$workflow}");
    }

    return $matches[1];
}

test('the wiki pages are checked before they are published', function () {
    $steps = workflowJob('publish-wiki.yml', 'publish');

    $check = strpos($steps, 'check-wiki-current.mjs --require-release');
    $publish = strpos($steps, 'uses: Andrew-Chen-Wang/github-wiki-action@');

    expect($check)->toBeInt()
        ->and($publish)->toBeInt()
        ->and((int) $check)->toBeLessThan((int) $publish)
        ->and($steps)->not->toContain('continue-on-error');
});

test('the decision log order check runs in a job the CI check needs', function () {
    $steps = workflowJob('ci.yml', 'spell');

    expect($steps)->toContain('- run: node .claude/skills/decision-log/scripts/check-decision-log-order.mjs')
        ->not->toContain('continue-on-error')
        ->and(workflowJob('ci.yml', 'ci'))->toMatch('/^    needs: \[[^\]]*\bspell\b[^\]]*\]$/m');
});
