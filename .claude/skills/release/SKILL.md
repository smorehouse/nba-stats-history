---
name: release
description: Analyze changes since last version tag, propose a semver bump, and create a new release tag after user approval.
disable-model-invocation: true
allowed-tools: Bash(git *), Bash(gh run list *), Bash(gh run rerun *), Read, Grep, Glob
argument-hint: "optional: force version, e.g. v1.2.0"
---

# Release — Semver Version Bump

Analyze changes since the last version tag and propose a new semver release.

## Steps

1. **Find the latest version tag:**
   ```
   git tag --sort=-v:refname | head -1
   ```
   If no tags exist, stop and tell the user to create an initial tag first.

2. **If an argument was provided** (e.g. `/release v1.2.0`), use that version directly instead of classifying (skip step 5). Still gather the changes (step 3) and check the README (step 4), then propose (step 6).

3. **Gather changes since the last tag:**
   - Run `git log <last-tag>..HEAD --oneline` to list commits
   - Run `git diff <last-tag>..HEAD --stat` to see which files changed
   - Read the actual diffs for key changed files to understand the nature of changes

   If there are no commits since the last tag, stop and tell the user there is nothing to release.

4. **Check the README is current.** Compare the changes since the last tag against
   README.md. Update it if anything it describes changed, for example:
   - the containers (Dockerfiles, base images, what runs inside them)
   - the nightly loader flow (load-and-upload.sh, loader scripts, schedule)
   - deployment (workflows, the release process, secrets, AWS setup)
   - user-facing features listed in the overview, local dev commands, repo layout

   If it needs changes, make them (don't commit yet) and show the diff as part of the proposal.
   If it doesn't, say "README: no changes needed" in the proposal.

5. **Classify the changes using these rules:**
   - **Patch** (X.Y.Z → X.Y.Z+1): bug fixes, config tweaks, minor UI adjustments, dependency updates, infra/deploy changes, documentation
   - **Minor** (X.Y.Z → X.Y+1.0): new features, new data points or stats, new UI sections or pages, new API capabilities, new loader functionality
   - **Major** (X.Y.Z → X+1.0.0): breaking database schema changes, breaking URL/route changes, major architectural rewrites, removal of existing features

6. **Propose the version bump.** Present to the user:
   - The current version
   - The proposed new version
   - A bullet-point summary of changes grouped by category
   - Your reasoning for the bump level
   - Draft release notes
   - The README result: the diff of your update, or "README: no changes needed"

   **Wait for the user to approve, adjust, or reject before proceeding.**

7. **After approval**, commit any README update, push main, then create and push the tag.
   Always push main before the tag; pushing the tag first can silently skip the workflows.
   ```
   git add README.md && git commit -m "Update README for <new-version>"   # only if README changed
   git push origin main
   git tag -a <new-version> -m "<release notes>"
   git push origin <new-version>
   ```

8. **Monitor GitHub Actions deployment:**
   - Run the following in the background to wait for workflows to finish:
     ```
     while gh run list --repo smorehouse/nba-stats-history --limit 4 | grep -q 'in_progress'; do sleep 15; done && gh run list --repo smorehouse/nba-stats-history --limit 4
     ```
   - Tell the user the tag is pushed and you're monitoring the deploy
   - When the background command completes, check the results:
     - If both Deploy Web and Deploy Loader show `success`, confirm the release is fully deployed
     - If either shows `failure`, report it immediately and offer to rerun with `gh run rerun <run-id>`

9. **Confirm** the tag was created, pushed, and deployed successfully.
