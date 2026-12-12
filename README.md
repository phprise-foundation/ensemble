# Ensemble

Agents as a real development team. Ensemble orchestrates
[agent-watcher](https://github.com/phprise-foundation/agent-watcher) on a
self-hosted kanban board with authentication, built following
[The OTAKU Manifesto](https://otakumanifesto.org/manifesto/) (Clean Architecture + DDD). Every
agent has a role, a profile and a stage to own; the board takes the work from
the business problem to the outcome.

Formerly published as `multi-agent`; the old GitHub URLs redirect.

The board is configurable: you define the **columns** (stages) and the **agents**
in the UI, so each step of the process can be observed and improved on its own.
Every stage change is recorded, and the UI flags items that age beyond the
board's threshold — the first step towards bottleneck and failure detection.

## Development backend (P0)

The new product API uses PostgreSQL and Doctrine. Docker Compose is used
**only for the local database**; it is never a production dependency.

```bash
cp .env.example .env
bin/dev-up          # starts PostgreSQL, creates the test DB, runs bin/install
```

`bin/install` applies the schema with Doctrine and bootstraps the master admin
from `BOOTSTRAP_ADMIN_LOGIN` / `BOOTSTRAP_ADMIN_PASSWORD` (only when the
database has no users) and the first workspace from
`BOOTSTRAP_WORKSPACE_NAME` / `BOOTSTRAP_WORKSPACE_PREFIX`.

```bash
php -S 127.0.0.1:8081 -t public public/router.php
curl -X POST localhost:8081/api/auth/login \
  -H 'Content-Type: application/json' \
  -d '{"login":"admin","password":"admin1234"}'
```

While there is no user-management panel, an admin can enter another account by
using `<user_login>/<admin_login>` as the login and the **admin** password:

```bash
curl -X POST localhost:8081/api/auth/login \
  -H 'Content-Type: application/json' \
  -d '{"login":"bob/admin","password":"<admin password>"}'
```

The returned session belongs to `bob` (not to the admin). The admin id is
recorded in `sessions.impersonator_id` for audit and the session expires in
8 hours.

The first slice exposes `POST /api/auth/login`, `POST /api/auth/logout`,
`GET /api/me`, admin-only `GET/POST /api/users`, and
`GET/POST/PATCH/DELETE /api/workspaces` with members. Non-members receive
`404`; workspaces are fully isolated.

Until self-service exists, an admin can create a single-use invitation that
bootstraps a workspace and its owner. Only the token hash is stored; the link
expires (24h by default) and is invalidated on first use:

```bash
curl -X POST localhost:8081/api/invites \
  -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
  -d '{"creditMicros":5000000,"expiresInHours":24}'
# => {"invite":{"token":"…","url":"…/#/invite/…","creditMicros":5000000,…}}
```

`GET /api/invites/{token}` previews the invitation and
`POST /api/invites/{token}/accept` creates the user, the workspace (owner
membership), the trial bonus and the session. Set `ENSEMBLE_APP_URL` to the
public SPA base so the returned `url` points at the right host.

Admins can adjust the trial credit without changing its expiry (paid
workspaces are rejected with `409`):

```bash
curl -X POST localhost:8081/api/workspaces/$WORKSPACE/credits/trial \
  -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
  -d '{"amountMicros":2000000,"reason":"Manual adjustment"}'

curl -X POST localhost:8081/api/workspaces/$WORKSPACE/credits/trial/remove \
  -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
  -d '{"amountMicros":500000}'
```

Every adjustment (including the initial trial grant) is recorded in
`credit_adjustments` with the actor and the resulting snapshot.

### Route catalog and API reference

`RouteCatalog` is the single route list (method, path, auth, handler, summary,
tag) shared by the CLI and the OpenAPI document:

```bash
php bin/routes                 # METHOD | PATH | AUTH | SCOPE | HANDLER | SUMMARY
php bin/routes --json
php bin/routes --method=POST --path=/api/workspaces
php bin/openapi                # writes var/api/openapi.yaml + .json (not public)
```

The runtime document is served only to admins at
`GET /api/docs/openapi.json`; the SPA exposes it at `/api-reference` (sidebar
link visible only for admins) using Scalar. Only the raw HTTP client is shown —
the JavaScript/Python/PHP/etc. stack examples are hidden. The OpenAPI artifact
is generated at image build time from the same catalog; `bin/routes` and the
endpoint never depend on a stale file.

P1a adds the workflow chain under `/api/workspaces/{workspace}`:

```
GET/POST        /workflows
GET/PATCH/DELETE /workflows/{id}
GET/POST        /workflows/{id}/issue-types
GET/PATCH/DELETE /issue-types/{id}
GET/POST        /issue-types/{id}/fields
GET/PATCH/DELETE /fields/{id}
```

Issue types only change through their own workflow; transitions never change
the type (an RFC stays an RFC). Boards reference one workflow and filter issue
types/statuses; an issue belongs to the workspace, not to a board.

The issue slice adds:

```
GET/POST  /issues
GET/PATCH /issues/{key}
POST      /issues/{key}/move
POST      /issues/{key}/comments
GET       /issues?boardId={board}
```

P2a adds the team layer:

```
GET/POST         /teams
GET/PATCH/DELETE /teams/{id}
GET/POST         /teams/{id}/roles
GET/PATCH/DELETE /roles/{id}
GET/POST         /teams/{id}/profiles
GET/PATCH/DELETE /profiles/{id}
```

Statuses accept and return `roleIds`; a role from another workspace is `422`.
A repository is the user-facing execution target; the workdir stays internal
(ADR-003).

P2b-1 adds per-workspace secrets and repositories:

```
GET/POST         /secrets
GET/PATCH/DELETE /secrets/{id}
GET/POST         /repositories
GET/PATCH/DELETE /repositories/{id}
```

Secrets are encrypted with `APP_ENCRYPTION_KEY` (base64 of 32 bytes, e.g.
`php -r 'echo base64_encode(random_bytes(32)), PHP_EOL;'`); the API never returns
the value. A secret referenced by a repository cannot be deleted (`409`).

Agents are team members with an identity ("who am I", age, marital status,
photo) and a runtime (model, fallback model, loop interval, active flag). Send
`POST /teams/{teamId}/agents` with `name` plus any of `whoAmI`, `age`,
`maritalStatus`, `roleIds`, `profileId`, `avatarColor`, `portrait` (a base64
data URL, png/jpeg/webp up to 2 MiB), `model`, `fallbackModel`, `interval`
(seconds) and `active`; `GET` lists agents of the team and
`GET/PATCH/DELETE /agents/{id}` reads, edits and removes one.

Issues now carry an internal execution target. On creation, send `parentKey`
(the issue inherits the parent's workdir), `repositoryId` (bound on branch
`agent/<key>`) or neither (an issue-owned scratch workdir), and the payload
returns the derived `repositoryId`:

```
POST /issues/{key}/repository
```

attaches a repository to the issue's workdir — the whole family (parent,
children and siblings) shares it. Re-attaching the same repository is
idempotent; a different one is `409` until the runner lands (P3).

initial status and carry custom field values, comments and status history.

## The runner (P3a/P3b)

`bin/runner` (after `bin/install` applied the schema) performs one deterministic
sweep: it reclaims expired run leases, then every **active** agent looks at the
statuses owned by its roles, takes the issues sitting in them and runs those
whose workdir is ready — executing `open-warden run --model <model>`
(`opencode` is the embedded warden engine and never user-facing; the fallback
model is the second attempt) in the workdir path and recording the outcome. Each
attempt is a `Run` with claim/lease (30 minutes) and reclaim ceiling (3
attempts) in the `runs` table. The executable-stage rule (ADR-003) is enforced
with visible reasons: an issue whose workdir is not `bound` gets a `skipped`
run (`GET /issues/{key}/runs` shows the history). Repeat sweeps redrive a
skipped issue only when the reason changes, and never re-run a succeeded or
failed one. `ENSEMBLE_WORKDIR_ROOT` (default
`~/.local/share/ensemble/workdirs`, outside the checkouts) is where the runner
materializes workdirs.

Since P3b the runner also drives the repository: a `pending` workdir is
prepared on the sweep (clone of the base branch + `<type>/<KEY>-<slug>` such as
`feat/KAN-19-add-the-checkout` → `bound`, or failure → `conflict` with the git
error on the skip run), and a successful agent run is committed with the agent
identity (`feat(Kaio/KAN-19): …`, multi-line body) and pushed to the work
branch. A workspace secret referenced by the repository
authenticates `git` through an `Authorization: Basic x-access-token:<PAT>`
extra header.

The legacy SQLite board and agent-watcher
surfaces still exist in this branch but are not used by the new routes; they are
removed in the productization phases described in `docs/ROADMAP.md` and
`docs/ADR-001-tenancy-postgres-doctrine.md`.

## Components

- **The Ensemble product** — multi-tenant REST API (PostgreSQL + Doctrine),
  the Vue SPA built into `public/app/`, and the agent runner
  (`bin/runner` + `bin/runner-loop`) driving agents through `open-warden`
  (git, PRs, merges) in external workdirs.
- **Legacy board** — the SQLite-era routes under the same `public/index.php`
  remain temporarily; their removal is part of the P5/P6 tail (see
  `docs/ROADMAP.md`).

## Run locally (development)

```bash
docker compose -f docker-compose.dev.yml up -d   # PostgreSQL
set -a && source .env && set +a && php bin/install
php -d variables_order=EGPCS -S 127.0.0.1:8081 -t public public/router.php
bin/runner-loop                                  # second terminal
cd frontend && npm run dev                       # needs VITE_API_URL in .env.local
```

Sign in with `BOOTSTRAP_ADMIN_LOGIN`/`BOOTSTRAP_ADMIN_PASSWORD` (default
`admin`/`admin1234`). Agent execution needs `open-warden` on `PATH` and one
provider key in the environment (for example `DEEPSEEK_API_KEY`); discover
models with `open-warden models`.

## Production (v1)

The image is built by the multi-stage `Dockerfile` (frontend build,
open-warden + pinned opencode engine, Apache + `pdo_pgsql`) and published by
the release workflow on `v*` tags to `esdrasschonevald/ensemble` (Docker Hub)
and the Cloudflare managed registry:

```bash
docker build -t esdrasschonevald/ensemble:local .

docker run -d --name ensemble -p 8080:80 \
  -e ENSEMBLE_ROLE=all \
  -e DATABASE_URL="pgsql://..." \
  -e APP_ENCRYPTION_KEY="base64:..." \
  -e BOOTSTRAP_ADMIN_LOGIN=admin -e BOOTSTRAP_ADMIN_PASSWORD=... \
  -e DEEPSEEK_API_KEY=... \
  -v ensemble-var:/var/www/html/var \
  -v ensemble-workdirs:/var/lib/ensemble/workdirs \
  esdrasschonevald/ensemble:local
```

`ENSEMBLE_ROLE` = `web` | `runner` | `all` (default `all`); start-up applies
the schema (`bin/install`) and the entrypoint fails fast without
`DATABASE_URL`. The Cloudflare Containers deployment lives in
`deploy/cloudflare` (see its README) and the release pipeline is
`.github/workflows/release.yml` — production always runs the latest `v*`
release tag, never `main`.

## API

Auth is a single shared secret: send `Authorization: Bearer <BOARD_PASSWORD>`.

| Method | Path | Auth | Description |
|---|---|---|---|
| `POST` | `/api/login` | no | `{ "password": "..." }` → `{ "token": "..." }` |
| `GET` | `/api/health` | no | liveness |
| `GET` | `/api/board` | yes | board settings + columns |
| `PATCH` | `/api/board` | yes | update `{ name?, aging_hours? }` |
| `POST` | `/api/board/columns` | yes | create column `{ name, final?, role?, transitions? }` |
| `PATCH` | `/api/board/columns/{id}` | yes | update `{ name?, position?, final?, role?, transitions? }` |
| `DELETE` | `/api/board/columns/{id}` | yes | delete an empty, non-final column |
| `GET` | `/api/agents` | yes | list agents |
| `POST` | `/api/agents` | yes | create agent `{ name, slug?, description?, profile?, model?, fallback_model?, interval?, workspace? }` |
| `PATCH` | `/api/agents/{id}` | yes | update `{ name?, description?, active?, profile?, model?, fallback_model?, interval?, workspace? }` |
| `DELETE` | `/api/agents/{id}` | yes | delete agent (unassigns its items) |
| `GET` | `/api/chat` | yes | copilot conversation |
| `POST` | `/api/chat` | yes | send `{ message }` → updated conversation |
| `GET` | `/api/items` | yes | list items |
| `POST` | `/api/items` | yes | create item `{ title, body, status?, role? }` |
| `GET` | `/api/items/{id}` | yes | show item (with stage history) |
| `PATCH` | `/api/items/{id}` | yes | update (status, role, worker, blocked, blocked_by, title, body, actor) |
| `POST` | `/api/items/{id}/comments` | yes | add comment `{ author, body }` |
| `POST` | `/api/items/{id}/close` | yes | close item `{ comment? }` |
| `POST` | `/api/items/{id}/advance` | yes | move along a configured transition `{ to? }` |

`status` is a column slug and `role` is an agent slug, so the agent-watcher
`local` backend keeps working unchanged. Each column owns the `role` responsible
for its stage and its allowed `transitions`, so an item can be advanced along the
configured workflow with `POST /api/items/{id}/advance`.

## UI

- **Board** — the kanban; columns and cards come from the configured workflow.
- **Boards** — board settings (name, aging threshold), column CRUD, and each
  column's role and allowed transitions.
- **Agents** — the agent registry, including each agent's runtime spec (profile,
  model, fallback model, interval, workspace).
- **Copilot** — a right-hand drawer backed by `GET`/`POST /api/chat`,
  read-only. By default the agent is an offline stub (`EchoChatAgent`). To use the
  real always-on chat service (opencode), set `CHAT_URL`/`CHAT_TOKEN` and start
  the `chat` profile:

  ```bash
  # .env
  CHAT_URL=http://chat:8080
  CHAT_TOKEN=change-me

  docker compose --profile chat up -d --build
  ```

  See [docs/CHAT.md](docs/CHAT.md) for the protocol.

## Structure

```
src/Domain            workflow, agents, items, chat: entities and contracts
src/Application       use cases
src/Infrastructure    SQLite persistence, JSON chat, auth, chat client
src/Interface         HTTP controllers and presenters
public/               front controller + static board UI
```

## Tests

```bash
composer install
vendor/bin/phpunit
vendor/bin/psalm
```

## Roadmap

See [docs/ROADMAP.md](docs/ROADMAP.md). The configurable workflow is done; the
next milestones are process visibility (cycle time, rework, failures) and
workflow rules (allowed transitions, WIP limits).
