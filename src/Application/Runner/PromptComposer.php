<?php

declare(strict_types=1);

namespace App\Application\Runner;

use App\Domain\Kanban\Issue;
use App\Domain\Kanban\Status;
use App\Domain\Team\Agent;
use App\Domain\Team\Role;
use App\Domain\Team\RoleCapabilities;
use App\Domain\Tenancy\WorkspaceId;

final readonly class PromptComposer
{
    /** @param list<string> $childTypes */
    public function compose(
        WorkspaceId $_workspaceId,
        Agent $agent,
        Issue $issue,
        Status $status,
        Role $role,
        RoleCapabilities $capabilities,
        array $childTypes = [],
        string $feedback = '',
        bool $unblocking = false,
    ): string {
        return rtrim(implode("\n", array_filter([
            '# ' . $issue->key()->value() . ' — ' . $issue->summary(),
            $issue->description(),
            $agent->whoAmI(),
            $this->whoBlock($agent),
            'Always write user-facing comments, notes and messages in ' . $agent->language() . '.',
            'Install dependencies with dist/offline modes (for example composer install --prefer-dist and npm ci) and do not leave vendor, node_modules or build artifacts behind; the runner reclaims them after the run.',
            'For questions about your appearance or personal details, run `ens profile physical` (or `communication`, `personality`, `interests`). Do not load your profile for technical work; user-facing comments and descriptions are stylized by the platform.',
            $this->stageBlock($issue, $status, $role, $capabilities, $childTypes, $feedback, $unblocking),
        ])));
    }

    /** @param list<string> $childTypes */
    private function stageBlock(
        Issue $issue,
        Status $status,
        Role $role,
        RoleCapabilities $capabilities,
        array $childTypes,
        string $feedback,
        bool $unblocking,
    ): string
    {
        $lines = [
            '## Your stage',
            'Status: ' . $status->name(),
            'Role: ' . $role->name(),
        ];
        if ($role->description() !== '') {
            $lines[] = $role->description();
        }
        if ($role->instructions() !== '') {
            $lines[] = $role->instructions();
        }

        if ($unblocking) {
            $lines[] = 'The issue is blocked. Review the recent context, explain what must change to avoid the problem and unblock only this issue.';
            $lines[] = 'Do not edit repository files, commit, push, merge, deploy or change the status.';
            if ($feedback !== '') {
                $lines[] = '## Unblock context';
                $lines[] = $feedback;
            }
            $lines[] = 'Record the guidance and clear the block with `ens unblock --reason "..."`.';
            $lines[] = 'The execution failure count remains; another eligible agent or the next day can pick the issue up.';

            return implode("\n", $lines);
        }

        if ($capabilities->implement()) {
            $plan = '.ens/plans/' . $issue->key()->value() . '.md';
            $lines[] = 'You may edit repository files and run commands. The runner commits, pushes and opens the pull request; do not merge, deploy or create a PR yourself.';
            $lines[] = 'Before exploring, read `' . $plan . '` if it exists; it is the pre-analysis for this issue.';
            $lines[] = 'Do not re-read a file you already read in this run; use `grep -n`/`rg` and `sed -n \'1,40p\'` to load only the needed region.';
            $lines[] = 'Run the relevant tests before you finish; the definition of done includes passing checks.';
            $lines[] = 'Keep the diff minimal: change only what the issue requires and do not reformat or rewrite unrelated code.';
            if ($feedback !== '') {
                $lines[] = '## Recent feedback';
                $lines[] = $feedback;
            }
            $lines[] = 'Definition of done: the requested change is implemented and the relevant checks pass.';
        } elseif ($capabilities->review()) {
            $lines[] = 'Review the current branch/PR. You may read the diff and run read-only commands. Do not edit files, commit, push, merge or deploy.';
            $lines[] = 'Record the decision with `ens review approve` or `ens review request-changes --reason "..."`.';
            $lines[] = 'Definition of done: an explicit review decision is recorded.';
        } elseif ($capabilities->test()) {
            $lines[] = 'Test the current branch at its HEAD. You may read files and run tests. Do not edit files, commit, push, merge or deploy.';
            $lines[] = 'Record the result with `ens test pass` or `ens test fail --reason "..."`; add one `--finding "..."` per defect/checklist item.';
            $lines[] = 'Definition of done: an explicit pass/fail result is recorded.';
        } else {
            $lines[] = 'You work on the issue definition. Do not edit repository files, commit, push, merge or deploy.';
            $lines[] = 'Definition of done: the issue/specification you own is updated or clarified.';
        }

        if ($status->decomposes() && $childTypes !== []) {
            $lines[] = 'This stage must decompose the issue into child issues of the next level. Create at least one child with `ens issue create --type <' . implode('|', $childTypes) . '> --summary "..." --description "..."`; add `--field key=value` for required fields. The runner creates them when the run succeeds.';
        }
        $lines[] = 'To leave a note or refinement on the issue, run `ens comment --body "..."`. Do not use the board API or act as an administrator.';
        if ($capabilities->interactive()) {
            $lines[] = 'To update the issue description, run `ens description --body "..."`; the history records you.';
        }
        $lines[] = 'If you are blocked, run `ens block --reason "..."`. Do not move the issue to another status yourself.';

        return implode("\n", $lines);
    }

    private function whoBlock(Agent $agent): string
    {
        $topic = 'You are ' . $agent->name();
        $topic .= $agent->age() === null ? '' : ', ' . $agent->age() . ' years old';
        $topic .= ', working as an autonomous agent.';

        return $topic;
    }
}
