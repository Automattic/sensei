---
name: pull-request
description: >-
  Open a Sensei pull request when the user asks to create, open, or draft a PR.
  Creates a branch if needed, commits and pushes relevant changes, fills the PR
  template, ensures a changelog entry or the appropriate `No Changelog` label,
  and assigns the required milestone.
---

# Open a Sensei Pull Request

Assume maintainer access to `Automattic/sensei`, with `origin` pointing there.

Use this skill automatically for PR tasks. Follow the developer's instructions
and established local workflow for branches, commits, testing order, draft status,
and publishing. Reuse completed work and checks when they still
apply. The sections below provide a default workflow when those choices have
not been specified.

Always use the repository PR template, include a changelog entry or the
appropriate label, assign a milestone, and accurately report testing.
A request to open a PR authorizes preparation within the requested scope.
Follow the developer's instructions, including limits on commits or pushes.
For a preview or a preparation-only request, stop after the requested work.

## 1. Inspect the work and prepare the branch

Confirm authentication with `gh auth status`, following `AGENTS.md` if access
fails. The PR base is `trunk`. Run `git fetch origin trunk` and use `origin/trunk`
for comparisons, including when local `trunk` already contains unpushed commits.

```bash
git status --short
git log --oneline origin/trunk..HEAD
git diff origin/trunk...HEAD
git diff --cached
git diff
```

Read the full diffs and relevant untracked files. Identify the requested work;
preserve unrelated edits and staged changes, and exclude unrelated commits from
the PR without discarding local work.

If on `trunk`, run `git switch -c <branch>` before committing. This preserves
current edits and local commits. Choose a descriptive name such as
`fix/course-navigation`. Do not reset local `trunk`. Otherwise,
reuse an appropriate feature branch.

## 2. Prepare the changelog

Follow the changelog policy in `AGENTS.md`. Check the committed diff and
uncommitted work for an entry that describes the intended change.

For user-facing changes, reuse a suitable entry or create one and include it
in the commit. For example, for a backwards-compatible bug fix:

```bash
./vendor/bin/changelogger add --no-interaction --significance=patch --type=fixed --entry="<message>"
```

Choose the significance and type for the change. Use `minor` for new features
and `major` for breaking changes. See `extra.changelogger.types` in
`composer.json`. Describe the outcome in one sentence.

For internal changes with no release-note value, apply `No Changelog` when
opening the PR.

## 3. Validate and commit

Validate changes according to the testing policy in `AGENTS.md`.

Stage only relevant files or hunks, including the changelog, and review the staged
diff. Commit them without including unrelated staged work; do not use `git add .`
or `git add -A`. Skip creating a commit if the intended changes are already
committed.

Read `git diff origin/trunk...HEAD` again. This final committed diff is the basis
for the PR description. If it is empty, report that there is nothing to PR.

## 4. Write the title and body

Use a concise, imperative title without a conventional-commit prefix, for example
`Add course link to quiz page breadcrumb`.

Read `.github/PULL_REQUEST_TEMPLATE.md` when preparing the body. It is the
source of truth for sections, order, formatting, and section-specific guidance.
Fill it for the final change, removing unused placeholders and inapplicable
sections as directed by the template. Do not maintain a separate body format in
this skill.

Write numbered Testing Instructions with manual steps, required setup and
expected results. Omit the section if there are no meaningful manual checks.
Report actual validation results and limitations in chat.

Lead with the problem and resulting behavior. Cite only known
issue references; do not imply that a partial fix resolves the whole issue.
Determine required labels from `AGENTS.md`.

### Screenshots

For visual changes, use the repository's local WordPress environment and
Playwright or an available browser tool. Follow `.agents/skills/e2e-testing/SKILL.md` for setup and browser checks.

Capture **Before** from the PR base and **After** from the final PR head.
Use isolated checkouts to preserve the developer's working tree. Build the
assets for each revision and reproduce the same view with matching data,
user role, viewport, and interaction state. Check that the images show the
change and contain no private data.

For new UI with no previous view, use one **After** screenshot.
If GitHub's Artifacts tab is available, use the Screenshots section to
tell reviewers where to find the images and remove the empty table.
Otherwise, embed the images in the PR description using URLs GitHub can display.

If capture or upload is blocked, explain what is missing in chat and give the
developer the local image paths when available and steps to reproduce the view.
Remove empty placeholders from the PR body.

## 5. Publish and assign metadata

Every PR needs a milestone (`pr-validation.yml`). Use the next shipping milestone:
the lowest-versioned open release milestone. Compare versions numerically rather
than lexically. If none is available, report the missing milestone as a blocker
instead of inventing one.

### Approval

Before pushing the branch or opening the PR, show the developer the branch,
commit, change summary, validation results and limitations, proposed title
and body, and applicable metadata, including labels and milestone.

If the developer or applicable instructions require approval, wait for the
developer's explicit approval of this specific PR before pushing or opening
it. In that case, the initial request to open a PR is not approval. Otherwise,
proceed with the requested publication.

Check whether a PR already exists for this branch; update it instead of creating
a duplicate. Save the body to a temporary file with actual newlines. Push the
branch explicitly, then create the PR if needed:

```bash
git push -u origin <branch>
gh pr create --base trunk --head <branch> --title "<title>" --body-file <body-file> --assignee "@me"
```

Add `--draft` only when requested.
Capture the PR URL and number. Assign the selected milestone and any labels
identified above with `gh pr edit`.

After opening the PR, publish the labeled screenshots to the **Artifacts**
tab if available. Verify that each image renders there. If publishing fails,
use the PR description as the fallback and report the failure to the developer.

## 6. Report the result

CI follow-up applies only to this PR. The developer can request it before or
after publication. Follow the requested level of support and any stricter
approval or push restrictions. A CI request alone does not authorize opening
or merging a PR.

- **Open a PR** — Check CI status once for the current head and report it.
  If checks have yet to appear, say so. Finish without polling, rerunning
  jobs, or making fixes.
- **Monitor CI** — Wait for checks to finish, inspect failed job logs, and
  report the cause or what remains unclear. Leave reruns and fixes to the
  developer unless separately authorized.
- **Fix CI failures** — Monitor CI and fix failures caused by this PR.
  Follow the repository's validation and commit rules, push only the relevant
  fixes to the same branch, and verify the checks on the new head.

For monitoring or fixes, use `gh pr view <PR_NUMBER> --json headRefOid,statusCheckRollup`
and `gh pr checks <PR_NUMBER>`. Check at bounded intervals and inspect failures
with `gh run view <RUN_ID> --log-failed`. Track the latest attempt for each check
on the current head. Report stalled checks, missing permissions, and unrelated
failures with links to the affected runs.

For requested fixes, allow at most **two repair attempts per PR** across all
jobs and follow-up requests. Count each pushed fix or rerun as one attempt.
Rerun a clearly transient failure at most once. Stop sooner if a fix would
expand the scope, change expected behavior or test expectations, or weaken a
check. Explain the blocker and ask for direction. Report any remaining failures
after the second attempt.

Return the PR URL, current head, CI status, validation results, and any
remaining blockers in chat.

Merge only when separately requested.
