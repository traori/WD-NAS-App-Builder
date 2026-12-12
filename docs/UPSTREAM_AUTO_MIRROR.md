# Automatic upstream mirroring (Paul Norman)

## Goal

Keep the latest **source code** from `paul-norman/WD-NAS-App-Builder` available in our fork **without touching** the working EX4100 test branch or changing the installed NAS app.

## Branch layout

- `main`: our fork's default branch and GitHub Actions configuration; untouched by automatic updates.
- `fix/ex4100-cgroup-v1`: EX4100 experimental/validated app implementation; **never automatically overwritten**.
- `mirror/paul-main`: automatically maintained mirror of Paul's upstream `main`. This is a **machine-managed branch: do not make manual commits on it**.

Workflow: [`mirror-paul-main.yml`](../.github/workflows/mirror-paul-main.yml).

Runs daily at **04:17 UTC** and can also be started manually with **Actions → Mirror upstream Paul main → Run workflow**. Only this branch is updated. No auto-merge, no app build, no NAS deployment.

## Enable and verify

1. Ensure **GitHub Actions** are enabled for the fork. GitHub may keep scheduled workflows disabled on forks until manually enabled.
2. In repository **Settings → Actions → General → Workflow permissions**, ensure the workflow's `GITHUB_TOKEN` is permitted to write repository contents (the job itself requests `contents: write`). Repository or organization policies may still restrict this.
3. On the fork's **Actions** page, select **Mirror upstream Paul main** and click **Run workflow**.
4. Verify the run succeeded and the `mirror/paul-main` branch appeared. Until then, the workflow has only been committed; syncing is **not confirmed operational**.
5. For comparison, create a GitHub Compare view between `mirror/paul-main` and `fix/ex4100-cgroup-v1`. Changes from Paul must be reviewed and manually cherry-picked/merged as appropriate after hardware safety checks.

## Safety

The workflow **only fetches** Paul's Git repository; it **does not execute** scripts from upstream. Its force-update targets only the dedicated `mirror/paul-main` branch, to keep it a faithful upstream mirror even if upstream rewrites history. Do not select or use this branch for WD package releases intended for the NAS without validation.

Mirroring upstream code does **not** automatically install the newest WD App package and does **not** verify that a release/build artifact is available. Preserve and test the working EX4100 app separately.

If a run fails with `403` or `Resource not accessible by integration`, inspect GitHub Actions settings and branch rules before re-running. Never use a personal access token unless the standard `GITHUB_TOKEN` is demonstrably insufficient.
