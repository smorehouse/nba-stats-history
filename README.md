# nba-stats-history

NBA fantasy Z-score rankings and per-player game history for the 2026-27 season, live at **https://zscore.mascasa.cc**.

- **Rankings** (`/`): every player ranked by Z-score across the 8 standard categories (FG%, FT%, 3PM, PTS, REB, AST, STL, BLK). You can filter by date range, minimum games, punted categories and position. Optional filters for the FFSNBA fantasy league show fantasy team, salary and free agents.
- **Player page** (`/player.php?id=…`): one player's game log for the selected range, with averages and a game score chart.
- **JSON API** (`/api.php`): the same rankings as JSON, with the same query parameters as the web page.

The project is built from **two containers** that share **one SQLite database** stored in S3.

```
           nightly (cron, 06:00)                          on every request
 ┌──────────────────────────────────┐            ┌─────────────────────────────┐
 │  Loader container (Python)       │            │  Web container (PHP)        │
 │  nba_api → game logs             │  upload    │  AWS Lambda + API Gateway   │
 │  Google Sheet → fantasy rosters  │ ─────────► │  zscore.mascasa.cc          │
 │  Fantrax → positions             │  S3:       │  reads the DB from S3       │
 │  writes nba.sqlite               │  nba.sqlite│                             │
 └──────────────────────────────────┘            └─────────────────────────────┘
```

## The two containers

### 1. Web container: `Dockerfile` → ECR repo `nba-stats-web`

**Purpose:** serves the website and API. It's read-only and never writes data.

- **Base image:** `php:8.4-cli`. Pages are plain PHP with no framework, served by PHP's built-in server from `public/`.
- **Lambda integration:** the [AWS Lambda Web Adapter](https://github.com/awslabs/aws-lambda-web-adapter) is copied in as a Lambda extension. It turns Lambda invocations into ordinary HTTP requests to the PHP server on port 8000, so the same PHP code runs locally and on Lambda without changes.
- **Database:** on a cold start, `public/db.php` downloads `nba.sqlite` from S3 into `/tmp` using the AWS CLI. Locally it reads `db/nba.sqlite` instead.
- **Infrastructure:** defined in `cloudformation/template.yaml` (SAM). It covers the Lambda function, the S3 bucket for the database, an HTTP API, and the `zscore.mascasa.cc` custom domain with its Route 53 record.

The Dockerfile pulls the Lambda Web Adapter from a copy in your own private ECR (`aws-lambda-adapter:1.1.0`) rather than from the public registry. A new AWS account or region needs that copy made once by hand before the first build:

```bash
docker pull public.ecr.aws/awsguru/aws-lambda-adapter:1.1.0
docker tag  public.ecr.aws/awsguru/aws-lambda-adapter:1.1.0 <registry>/aws-lambda-adapter:1.1.0
docker push <registry>/aws-lambda-adapter:1.1.0
```

### 2. Loader container: `Dockerfile.loader` → ECR repo `nba-stats-loader`

**Purpose:** rebuilds the database from scratch once a day.

- **Base image:** `public.ecr.aws/lambda/python:3.12`, with `nba_api`, `boto3`, `openpyxl` and `requests`.
- **Scripts:**
  - `loader/load_gamelog.py`: fetches every active player's season game log from stats.nba.com and computes each game's fantasy game score.
  - `loader/sync_fantasy.py`: loads fantasy league rosters and salaries from the league's Google Sheet.
  - `loader/sync_positions.py`: loads player positions from Fantrax.
- **How it runs:** a cron job on a home machine runs `load-and-upload.sh` at 06:00 each day. The script:
  1. pulls the newest loader image from ECR,
  2. runs the three scripts inside it (the two syncs are best effort, so a failure there logs a warning and doesn't stop the run),
  3. copies the finished `nba.sqlite` out of the container and adds a `loader_runs` history table (shown in the site's **Log** popup),
  4. uploads the file to S3, where the web container picks it up.

  A full run takes about 8 minutes. The machine needs Docker, the AWS CLI with credentials, and a `.env` file (gitignored) that sets `GOOGLE_SHEET_ID` and `FANTRAX_LEAGUE_ID`.

The image's default command is a Lambda handler (`load_gamelog.handler`), but no loader Lambda is deployed. In practice the loader always runs through the cron script above.

## Deployment: every release goes through `/release`

Production only changes when a version tag (`v*`) is pushed. Pushing to `main` deploys nothing. Tags are created only through the `/release` Claude Code skill (`.claude/skills/release/SKILL.md`), which serves as the human approval step before anything reaches production.

### What `/release` does

1. Finds the latest tag and gathers every commit and diff since then.
2. Classifies the changes as semver:
   - **patch:** fixes, small UI tweaks, infrastructure, docs
   - **minor:** new features, stats, pages or API capabilities
   - **major:** breaking schema or URL changes, rewrites, removed features
3. Proposes the new version, a summary of changes, its reasoning and draft release notes, then **stops and waits for explicit approval**.
4. After approval, pushes `main` first and **then** the annotated tag. Pushing the tag before the commit it points to is on GitHub can silently skip the workflows.
5. Watches GitHub Actions until both deploy workflows finish and reports success or failure. If one fails, it offers to rerun it.

### What the tag triggers

Both workflows in `.github/workflows/` run on the same tag:

| Workflow | Steps |
|---|---|
| **Deploy Web** (`deploy-web.yml`) | Build the web image with `--provenance=false --sbom=false` (Lambda rejects images with attestation manifests) → push to `nba-stats-web:<tag>` → `sam deploy` the stack with the new image |
| **Deploy Loader** (`deploy-loader.yml`) | Build the loader image → push to `nba-stats-loader:<tag>`. Nothing else is deployed: the next 06:00 cron run picks up the new image. |

Both workflows also accept a manual `workflow_dispatch` run, but normal releases go through the tag.

### AWS and GitHub setup

- **Authentication:** GitHub Actions signs in to AWS with OIDC, so the repo stores no long-lived AWS keys.
- **Repo secrets:**
  - `AWS_ROLE_ARN`: the role the workflows assume
  - `CERTIFICATE_ARN`: the ACM certificate for the custom domain
  - `HOSTED_ZONE_ID`: the Route 53 zone
- **Don't hardcode** account IDs, ARNs or zone IDs anywhere in the repo. The repo and its Actions logs are public, and the workflows mask the account ID.

## Local development

```bash
# Build the database locally (about 8 minutes; writes db/nba.sqlite)
python3 -m venv loader/.venv && loader/.venv/bin/pip install nba_api
loader/.venv/bin/python loader/load_gamelog.py

# Run the site at http://localhost:8000
./start.sh
```

Without fantasy and position data (the two sync scripts), the pages hide the FFSNBA filters and columns.

## Repository layout

```
public/            PHP site: index.php (rankings), player.php, api.php, rankings.php (shared ranking logic), db.php
loader/            Python loader scripts
cloudformation/    template.yaml (SAM stack); iam.yaml (reference for the GitHub deploy role)
.github/workflows/ deploy-web.yml, deploy-loader.yml
.claude/skills/    release skill
Dockerfile         web container
Dockerfile.loader  loader container
load-and-upload.sh nightly loader run (cron)
start.sh           local dev server
```
