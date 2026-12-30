# ARCHITECTURE

## Overview

`Ensemble` is an OTAKU Application repository. Its heart is a configurable
kanban board that mirrors the agent-watcher data model (`column`, `agent`,
`worker`, `blocked`, `blocked_by`, comments, stage history) so that agents can be
pointed at it.

## Frontend (Vue SPA)

`frontend/` is a Vue 3 + Vite SPA, independent from the PHP backend and backed by
a fake JSON API (`plugin/fake-backend.js`) until each screen's real endpoints
exist. `src/App.vue` is the shell: the left `.sidebar`, the central `.content`
(topbar + `.main`), and the independent panels. The right panel is
`AppCopilot.vue` (`.copilot-panel`), a desktop-only skeleton mounted as a
sibling of `.content` and always expanded on load; `.copilot-toggle` in the top
bar and `Ctrl+Alt+B` hide or restore it without touching the other panels. It
performs no network call and keeps no conversation state. The bottom grid is
`AppConsole.vue` (`#app-console.console`), rendered inside `.content` after
`.main`: `App.vue` owns `consoleOpen`/`consoleHeight`, the `.console-toggle`
button and the `Ctrl+J`/`Cmd+J` shortcut, while the panel handles pointer and
keyboard resizing and mounts the output/input panels: `ConsoleOutput.vue`
renders `consoleStore` as a `role="log"` stream, and `ConsoleInput.vue`
forwards the typed text to `store/commands.js::runCommand` (closed catalog),
disabling input and submit while `consoleStore.state.busy` is set. `ConsoleOutput.vue`
renders the log with a 24px autoscroll anchor, a render-only actor filter and a
jump pill for unread messages; message text is always interpolated. Console
chrome labels are English (the app's default language); persisted board data
and agent messages keep their authored language until the translation layer
lands. Error toasts are sticky and copyable and `toast.error` also appends the
same text to the console history, so closing the notice does not lose it. The
header has two tabs: the unchanged
console and **Agents**, a simplified monitor (`AgentMonitor.vue`) fed by the
activity poll — running (active run, issue, stage), sleeping (active agent with
no run) and inactive. `store/console.js` owns
the message log and the 5s polling of the workspace feed
`GET /api/workspaces/{workspace}/console/feed` via the authenticated `request`
client (started with an immediate tick so the grid opens filled). The initial
load without `after` maps up to 10 recent comments (or all returned) into
`kind: 'agent'` messages in received order, normalising every timestamp to
ISO 8601 UTC and storing the response cursor. Polling uses `?after=cursor` and
appends only unseen comments, deduplicating by comment `id` with a fallback of
author + timestamp + body hash, so displayed messages are never reloaded,
reordered or truncated past 10; the cursor advances even with no new items and
polling pauses while the tab is hidden. The feed is independent of the selected
issue or board (no `boardStore` read), and opening/closing the console only
starts/stops polling without remounting the log or changing its scroll. A new
module load, login/session token or workspace resets messages, unread, dedupe
and cursor to fetch the initial feed again; reopening the panel in the same
session resumes from the saved cursor. A poll error keeps current messages and
records one error without leaking comment data. `ConsoleOutput.vue` owns the
render-only actor filter, the 24px autoscroll anchor, the unread jump pill and
English chrome labels; `/help` and `/clear` are local commands without HTTP,
and `clear()` empties only the visible messages/unread while preserving dedupe,
cursor, loaded state and polling, so cleared comments do not reappear and new
ones keep appending; `store/commands.js` executes the closed command catalog
locally against `boardStore`. The grid is proven the way the user uses it:
`tests/console.feature` is the single source of acceptance (BDD scenarios in
pt-BR with English UI labels) mapped onto `tests/console.spec.js`,
`tests/console-output.spec.js` and `tests/console-input.spec.js` (vitest) and
`cypress/e2e/console.cy.js` (real browser). The E2E
harness (`run-e2e.sh`) aborts with status 1 when the requested port is busy or
the dev server dies, so the suite never measures a foreign Vite: each
invocation selects its own port (`E2E_PORT`) and its own data file
(`E2E_DATA_FILE`, written/restored atomically; the developer's
`.data/db.json` is never touched and the ephemeral file is never removed),
and with no `DISPLAY` available it raises its own Xvfb display derived from
the port — contract tests survive `node --test` parallelism with the 5173
busy (KAN-125/144/145). Também
`cypress/support/e2e.js` fails any scenario whose page logs an error, an
unhandled rejection or `console.error`. The sidebar navigation comes from
`src/navigation.js`, a pure model: `sidebarNavigation(store, workspaceId)`
builds every leaf (boards, workflow pages, team pages, Experiences) as uniform
entries `{ entity, leaves }` (boards wrap one leaf; Experiences é um entry com
entity sintético) and
`railSections(navigation)` picks the non-empty groups, so the expanded tree and
the collapsed rail (`nav.nav.rail` in `AppSidebar.vue`) render from the same
source; with no workspace the model is empty. The collapsed rail keeps only
navigable leaves (`a.leaf.rail-leaf`, 36×36, 18px icon, `title`/`aria-label`
from the unique `railTitle`); brand, group headers, badges, edit buttons and
Sources stay outside it. O contrato de implementação do rail está publicado em
`docs/KAN-83-guide.md` (PR #139, release `v0.29.1`). O modal de nova task (`BoardPage.vue`) cria issues
pela porta da frente: o seletor de status lista apenas os `initial` do
workflow (default: o primeiro; sem `initial`, o modal bloqueia com aviso em
pt-BR) e o `POST /api/issues` valida tudo **antes** de qualquer mutação —
`boardId` inválido/ausente, status não-inicial, de outro workflow, inexistente
ou sem coluna respondem 422 `{ error, field }` (`boardId`/`statusId`), a
coluna é derivada de `column.statusIds` e um `columnId` forjado é ignorado.
`src/api/client.js` anexa `status`/`field` ao `Error`; a UI nunca faz parsing
da mensagem. Um `watch` em `initialStatuses` reaplica o primeiro `initial`
quando a lista chega com o modal já aberto (corrida do loading), preservando
a escolha válida do usuário. Contrato de aceite: `docs/KAN-94-guide.md`.

O painel de issue (`IssuePanel.vue`) apresenta o conteúdo em duas abas
acessíveis — **Comments** (padrão, com contador) e **History** — com roving
tabindex, setas ←/→ com wrap, Home/End, Enter/Espaço, foco em `nextTick`,
`v-show` em ambos os painéis e reset a Comments ao trocar de issue. A aba
History exibe o componente `IssueHistory.vue`, que ordena os eventos em
cronologia inversa sem mutar a prop, resolve nomes de status/agente no store
(com fallbacks bruto/`—`/`Unassigned`), renderiza `<time :datetime>` e um
empty state `No history yet`; um selo `Prototype` depende de
`boardStore.simulated('history')`. O seed e o fake backend fornecem os
`boardStore.simulated('history')`. O seed e o fake backend fornecem os
eventos mock (`docs/KAN-90-guide.md`, KAN-113). A cobertura E2E dessa junção
(prova teclado/ARIA, empty state, reset e selo `?sim`) está em
`cypress/e2e/issue-history.cy.js` (KAN-114, PR #140, release `v0.29.2`).

Os limites do canal dos agentes vivem em `frontend/shared/limits.js`, módulo
ESM puro sem DOM nem dependência de Vue — importável pelo bundle, pelo fake
backend e por `node:test`/vitest: `DESCRIPTION_LIMIT = 4095`,
`COMMENT_LIMIT = 1023` (code points, `Array.from` ≃ `mb_strlen`) e os helpers
`countCharacters`/`warningThreshold`/`nearLimit`/`limitExceeded`/`limitError`.
O fake backend valida `POST /issues`, `POST .../comments` e o `PATCH` ( após o
404) **antes** de qualquer mutação e responde `422 { error, field }` com a
mensagem pt-BR do contrato; nos três campos (criação, edição da descrição e
comentário), `FieldLimit.vue` rende contador `x/limite`, aviso aos 90% e
erro, e o campo liga-se por `aria-describedby`/`aria-invalid`, com
`Save`/`Create`/`Comment` desabilitados acima do limite. Conteúdo legado
(fixture `KANB-7`, só em `createSeed()`) é exibido integralmente. Contrato de
aceite: `docs/KAN-93-guide.md`. A cobertura: BDD congelado em
`tests/description-comment-limits.feature`, contrato em `node:test`
(`limits.test.mjs`, `limits-backend.test.mjs`, `client-error.test.mjs`) e UI
em vitest (`field-limit.spec.js`, `issue-limits.spec.js`) — KAN-118, PR #147,
release `v0.30.1`.

O perfil do usuário é servido pelo fake backend em `GET/PATCH /api/user` com
resposta única de quatro campos `{ login, displayName, avatar, avatarColor }`
(`avatar: null` quando sem foto). O `PATCH` é **parcial e idempotente**: campo
ausente preserva, `avatar: null` remove a foto, `displayName` mantém trim ≤ 40
(422), `avatarColor` exige hex `#[0-9a-fA-F]{6}` (422) e `avatar` aceita só
`null` ou data URL `data:image/(png|jpeg|webp);base64,` com base64 ≤ 512 KiB
(422). Toda a validação (`userChanges`) precede qualquer mutação
(`applyUserChanges`) e o boot faz backfill com `??=` (`avatar: null`,
`avatarColor = avatarColorFor(login)`), lib pura em
`frontend/src/lib/avatar-color.js` (FNV-1a sobre o login, paleta fixa de 8
cores). Contrato de aceite: `docs/KAN-126-guide.md` §3 (KAN-129). No
front-end, o estado da sessão (`store/session.js`) carrega `avatar` e
`avatarColor` e expõe `updateProfile({ displayName, avatar })` — campo
ausente preserva, `avatar: null` remove — no lugar do antigo `rename()`. A
página de perfil (`ProfilePage.vue`) edita um rascunho local `{ displayName,
avatar }` e emite **um único PATCH** de nome+foto no Save, com preview
circular via `<Avatar>` e fallback na inicial sobre `avatarColor`
(Contrato de aceite: `docs/KAN-126-guide.md` §5, KAN-131). A Fase 2 removeu o
botão voltar e pôs a guarda de saída one-shot (`composables/useDirtyGuard.js`):
navegar com pendências abre o confirm custom `Discard changes?` com foco
inicial no cancelar — fundação de diálogos/toasts da KAN-127 (`store/dialog.js`
+ `DialogHost.vue`, `store/toast.js` + `ToastHost.vue`; refundação pousada via
PR #145) — e o feedback do save e das fotos rejeitadas é por toast, sem
`alert`/`confirm` nativos (KAN-134). O E2E real-browser do §8.4 do guia
fixou o comportamento em `cypress/e2e/dialogs.cy.js` (KAN-139, PR #169,
release `v0.34.1`). A Fase 3 pinta a identidade do usuário no
`ProfileMenu` via o `Avatar` compartilhado, size `sm` (KAN-135). O E2E
(`cypress/e2e/profile-avatar.cy.js`) cobre upload, validação, remoção,
save/reload, fallback e a prova de payload — data URL enviado menor que o
arquivo original (KAN-133).

A autoria dos comentários é resolvida por `frontend/src/lib/comment-author.js`
(`resolveAuthor`, PR #150/KAN-140): agente por `id`, depois por `name`; user
por `login`/`displayName`; autor desconhecido cai na inicial da string
original com cor determinística via `avatarColorFor` (FNV-1a). O
`IssuePanel.vue` monta `commentRows` com esse mapeamento e exibe o `Avatar`
compartilhado (size `sm`, `decorative`) + nome + timestamp absoluto
`dd/mm/aaaa hh:mm` (`formatCommentTimestamp`); o `IssueCard.vue` usa o mesmo
`Avatar` no assignee, com fallback `?`/cor neutra quando o card não tem
agente. O POST de comentários envia `session.login` como `author` no lugar do
literal `'user'` (KAN-128, PR #168).

O drawer da sidebar tem duas faixas governadas por um único corte: abaixo de
768px ele ocupa a tela (`inset: 0; width: 100%`, sem `100vw`), trava o scroll
pela classe `body.drawer-locked` e expõe o botão dedicado
`button.sidebar-close`; entre 768px e 1024px permanece o drawer parcial de
200px com scrim; acima de 1024px a sidebar desktop não muda. O corte vive só no
token `$mobile-breakpoint: 768px` (exportado como `--breakpoint-mobile`) e é
consumido pelo SCSS como `max-width: $mobile-breakpoint - 1` e pelo JS via
`mediaQueryFor('--breakpoint-mobile', -1)`. O contrato é provado em três
nívels: BDD em pt-BR (`tests/mobile-drawer-fullscreen.feature`), contrato na
fonte e integração (`tests/mobile-drawer-fullscreen.test.mjs`/`.spec.js`) e
navegador real (`cypress/e2e/mobile-drawer-fullscreen.cy.js`).

Os diálogos da SPA são centralizados: `store/dialog.js` expõe a API
promise-based (`confirm` → bool, `alert` → void, uma caixa por vez) e
`DialogHost.vue` — montado no `App.vue` junto de `ToastHost.vue` — renderiza o
modal acessível (`role=dialog`/`alertdialog` em danger, `aria-modal`, foco
inicial no Cancelar, Escape/Enter/Tab, `inert` no `#app` + scroll lock e
retorno de foco ao gatilho). `store/toast.js` + `ToastHost.vue` entregam
notificações não bloqueantes (máx. 3 simultâneas, 4s/6s, `aria-live`,
`role=alert` no erro, tokens `--success`/`--warning`). Nenhum fluxo usa
`window.confirm`/`alert`/`prompt`: os quatro saves (CrudPage, AgentsPage,
IssueTypesPage, AppSidebar) chamam `dialog.confirm` danger e roteiam o erro
pelo `problem.field` do `client.js` — com campo, inline; sem campo (rede/422
genérico), `toast.error` (KAN-127, PR #138, release `v0.31.0`).

## Layers

```
public/index.php          composition root + top-level routing
        │
        ▼
Interface/Http            BoardController, WorkflowController, AgentController,
                          AuthController, ChatController, *Presenter
        │
        ▼
Application               use cases (items, workflow config, agents, chat)
        │
        ▼
Domain                    Workflow (Board, Column), Agent, Board (Item, ItemEvent),
                          Chat; contracts
        ▲
        │
Infrastructure            Sqlite/* (persistence), JsonChatRepository,
                          PasswordAuthenticator, HttpChatAgent
```

Dependencies point inward: `Interface → Application → Domain`, and
`Infrastructure → Domain` (implementing the contracts).

## Tenancy and PostgreSQL (P0)

The new product surface starts at `/api/auth`, `/api/me`, `/api/users` and
`/api/workspaces`. It is multi-tenant: `users` and `workspaces` are N:N through
`workspace_members`; a global admin is bootstrapped from environment variables;
sessions are opaque bearer tokens stored as SHA-256 hashes. Every workspace
resource is checked by `WorkspaceGuard`; a non-member receives `404`, so the
existence of another workspace is not leaked.

Persistence uses PostgreSQL through Doctrine ORM 3/DBAL 4. The domain stays
free of Doctrine: `Infrastructure/Persistence/Doctrine/Entity` holds mapped
records, mappers translate them to/from `Domain/Tenancy`, and the repositories
implement the contracts in `Domain/Contract/Tenancy` with the EntityManager,
QueryBuilder or DQL. No hand-written SQL is executed by the application.
`DoctrineEntityManagerFactory` builds the EntityManager from `DATABASE_URL`;
`bin/install` applies the schema through Doctrine's `SchemaTool` and runs the
bootstrap. Development PostgreSQL is provisioned by `docker-compose.dev.yml`
(never used in production). The legacy SQLite board remains isolated and will
be removed when the workspace workflow API and the frontend cutover land.

## Invitations (self-service bootstrap)

Until public self-service exists, an admin bootstraps a client with a
single-use invitation. `Domain/Tenancy/Invitation` stores the SHA-256 hash of
the token (never the token), the trial credit, the expiry (24h by default) and,
after use, the user and workspace it created. `DoctrineInvitationRepository`
locks the token row with `PESSIMISTIC_WRITE`, so two concurrent acceptances
cannot both succeed; a failed acceptance (for example a duplicate login) rolls
the provision back and leaves the invitation usable.

The endpoints are `POST /api/invites` (global admin only) and the public
`GET /api/invites/{token}` + `POST /api/invites/{token}/accept`. Acceptance
creates the user, the workspace with the guest as owner, the trial bonus for
`creditMicros` (`grantBonus`, 30 days) and seeds the workspace defaults, then
returns a session token so the guest lands signed in. `ProvisionWorkspace`
holds the shared creation rules for `CreateWorkspace` and the invitation flow.
The returned URL is built from `ENSEMBLE_APP_URL` (falling back to the request
host) and targets the SPA route `/app/#/invite/{token}`.

## Admin impersonation

Until a user-management panel exists, an admin can sign in as another user by
sending `<user_login>/<admin_login>` as the login and the admin password to
`POST /api/auth/login`. `ImpersonateUser` validates that the second login is an
admin and that the password matches that admin, then issues a session for the
target user. Unknown targets, non-admin impersonators and wrong passwords all
return the same `401`; a malformed value (not exactly one slash) is `422`. The
session records the admin in `sessions.impersonator_id` and expires in 8 hours;
normal logins keep their 30-day session.

## API route catalog and OpenAPI

`RouteCatalog` is the single list of HTTP routes (method, path, handler, auth,
summary, tag) for the tenancy API and the legacy board API. `bin/routes` reads it
directly, with `--json`, `--method` and `--path` filters, so discovery never
depends on a generated artifact. A contract test compares the catalog with the
actions dispatched by `TenancyRouter` and reflects every handler, which makes a
new route without a catalog entry fail the suite.

`OpenApiSpec` turns the catalog into an OpenAPI 3.1 document (bearer and legacy
board security schemes, path parameters and generic error responses).
`bin/openapi` writes `var/api/openapi.yaml` and `.json` at build time; the files
stay outside the web root. The runtime document is served only to admins at
`GET /api/docs/openapi.json`, and the SPA exposes it at `/api-reference` with
Scalar. Scalar is configured with `hiddenClients` for every stack and
`defaultHttpClient: http/http1.1`, so only the REST/HTTP example is rendered.

## Trial credit adjustments

`Workspace` trial credit remains a single bonus with one `bonusExpiresAt`.
`POST /api/workspaces/{workspace}/credits/trial` (admin only) adds to
`bonusMicros` without touching the expiry; `.../trial/remove` subtracts from the
remaining balance and rejects an over-removal with `409`. Paid workspaces and
expired trials return `409`; normal removal never reduces below zero. The
`credit_adjustments` ledger records the actor, kind (`trial_grant`, `trial_add`,
`trial_remove`), amount, optional reason and the resulting bonus snapshot in the
same transaction as the workspace update, which is locked with
`PESSIMISTIC_WRITE`. The initial grant written by `ProvisionWorkspace` is
recorded too.

## Kanban workflow model (P1)

The product workflow lives in `Domain/Kanban`: `Workflow`, `IssueType`,
`FieldDefinition` and their value objects (`Slug`, `Level`, `Position`,
`FieldType`, `FieldOptions`). A workflow belongs to a workspace and owns its
issue types; each issue type owns its field definitions. Configuration
entities have an opaque 32-hex `id` and a human-readable `key` slug unique in
their scope. The Doctrine records in `Infrastructure/Persistence/Doctrine/Entity`
map to the `workflows`, `issue_types` and `field_definitions` tables; mappers
translate to/from the domain and repositories use QueryBuilder/DQL only.

Writes (`POST`/`PATCH`/`DELETE`) require workspace owner or global admin; reads
require membership. Every lookup includes the workspace, so an id from another
workspace is `404`. Issue types do not change type through a transition:
creating tasks from an approved RFC is a future user-configured trigger.
Statuses (`Domain/Kanban/Status`) belong to a workflow and carry a fixed
kind (`initial`/`transitional`/`final`); the first status of a workflow must be
initial and there is exactly one initial per workflow. Every issue type of that
workflow shares the same statuses and transitions. Transitions
(`Domain/Kanban/Transition`) are workflow-scoped and connect statuses of the
same workflow; they carry an actor (`user`/`agent`/`both`) and an optional
outcome. Boards (`Domain/Kanban/Board`) belong to a workspace
and reference exactly one workflow; they carry issue-type/status filters and
ordered `BoardColumn`s that group statuses from that workflow. A column status
must belong to the board workflow and to only one column in that board. Issues
never carry a `boardId`; a board displays issues by status and filters. `wip`
on a column is optional. Issues (`Domain/Kanban/Issue`) use a workspace key
sequence (`PREFIX-N`), validate custom field values against the issue type's
definitions, and append status history on every move. Comments are separate
records; the issue detail returns both. `DoctrineIssueKeyGenerator` locks the
workspace sequence row before issuing the next key.

Workflows carry an explicit `priority` (lower runs first), editable in the
workflow editors. Issues carry a per-workflow `rank`, unique in
`(workflow_id, rank)`, which is only the tie-break **within the same status**:
the display and the runner order by workflow priority, `status.position`
descending, then `rank` ascending. Dragging across columns changes only the
status; dragging inside a column reorders the rank. The ordering migration
renames the old per-status `position` to `rank`, adds `workflow_id` and
backfills both preserving the previous visual order; the runner query joins the
workflow through the issue type so legacy rows still participate until the
backfill runs.

Workflow WIP (`workflows.wip_limit`) counts issues in transitional statuses and
only blocks an issue **entering** that set from initial/final; an issue already
in a transitional status can keep advancing. Status WIP
(`statuses.wip_limit`) is optional and counts the target status on entry. The
board rejects a violating move with `409`; the runner leaves the card in place,
stores `issues.pending_status_id` and retries only the transition (never the
agent) until the limit frees. Tasks in another workflow (for example hotfix
subtasks in the subtask workflow) are not counted.

## Teams, roles and profiles (P2a)

`Domain/Team` owns the team layer. A `Team` belongs to a workspace and groups
`Role`s and `Profile`s; both reference their team and workspace. A role carries
`unblock` and `interactive` only — what it can act on comes from the statuses it
owns. A profile carries the prototype fields (`name`, `style`, `tone`,
`emojiUsage`) plus an `advanced` JSON object whose shape is still provisional and
stored verbatim. Ids are opaque 32-hex values; there is no key slug.

Statuses own roles through the `status_roles` join table (`status_id`,
`role_id`), not JSON, so the runner can query the statuses of a role with DQL. `Domain/Team/RoleIds` is
the first-class collection; it deduplicates and preserves order. A status may
reference roles from any team in the workspace, which matches the product model
where the team is a grouping layer, not a permission boundary.

Persistence follows the P0/P1 pattern: `teams`, `roles`, `profiles` and
`status_roles` records, mappers, and repositories behind
`Domain/Contract/Team`. Writes require workspace owner/admin; reads require
membership. Every lookup includes the workspace, so an id from another workspace
is `404`; assigning a foreign role to a status is `422 roleIds`. A role assigned
to a status and a team that still has roles or profiles cannot be deleted
(`409`).

## Secrets and repositories (P2b-1)

`Domain/Security/WorkspaceSecret` stores a workspace-scoped name and a
libsodium ciphertext; the plaintext exists only inside the request.
`SodiumSecretCipher` (infrastructure) encrypts with
`sodium_crypto_secretbox` and `APP_ENCRYPTION_KEY` (base64 of 32 bytes); the
nonce is prepended to the ciphertext and the result is base64. The presenter
never emits the value or the ciphertext. Rotation replaces the value and keeps
the id, so repositories are not disturbed; deletion is blocked with `409` while
a repository references the secret.

`Domain/Vcs/GitRepository` is the user-facing execution target: provider
(`github`, `gitlab`, `bitbucket`), an https URL without embedded credentials, a
base branch and an optional `secretId`. Names are unique per workspace. The
endpoints are `GET/POST /secrets`, `GET/PATCH/DELETE /secrets/{id}` and
`GET/POST/PATCH/DELETE /repositories`, always scoped to
`/api/workspaces/{workspace}`. The workdir that binds an issue to a repository
is P2b-2; the API here does not touch issues yet.

## Workdirs (P2b-2)

`Domain/Kanban/Workdir` is the internal execution target. Every issue carries a
`workdirId` (persisted as `issues.workdir_id`, nullable only so pre-P2b rows can
be backfilled by `bin/install`); the workdir itself lives in the `workdirs`
table and is owned by the issue that created it. Creation rules in
`CreateIssue`: with `parentKey` the issue inherits the parent's workdir; with
`repositoryId` it gets a repository workdir on branch `agent/<issue-key>` in the
`pending` state; otherwise it gets a scratch workdir. The state machine is
`scratch → pending`, with `bound` and `conflict` reserved for the runner (P3);
`Workdir::bind` refuses to rebind a repository workdir.

`POST /issues/{key}/repository` (`AttachRepository`) binds the family workdir to
a repository: re-attaching the same repository is idempotent, a different one is
`409`. Because derived issues share the workdir, attaching on a child affects
the parent and siblings. The issue payload exposes `repositoryId` and
`parentKey`, both derived — the workdir itself is never exposed, and
`ResolveWorkdirs` batches the lookup for lists. `sources` do not exist in this
API; the execution target is a remote repository (ADR-003).

## Agents (P2c)

`Domain/Team/Agent` (distinct from the retired root-board `Domain/Agent`) is a
team member with an identity and a runtime. Identity: `whoAmI` (≤500 chars),
optional `age` (1–120), `maritalStatus` (single/married/divorced/widowed/other,
parsed case-insensitively), `avatarColor` (hex `#rrggbb`) and `portrait` ('' or
a png/jpeg/webp data URL that decodes to ≤2 MiB — the same rules the frontend
enforces when uploading). Runtime: `model`, `fallbackModel` (≤120 chars), loop
`interval` (30–86400 seconds, default 300), `active` and `language`
(`pt-BR` default, `en`, `es`; the prompt asks the agent to write user-facing
text in it).

Every agent lives inside a `teamId` and owns `roleIds` (`agent_roles` join,
same sync pattern as `status_roles`) and an optional workspace `profileId`.
`CreateAgent`/`UpdateAgent` validate that the team, roles and profile belong to
the workspace (`404` team, `422` roleIds/profileId); writes are manager-only,
reads member-visible. References are by id (`/agents/{id}`), the aggregate has
no `sourceId`: the execution target comes from the issue's workdir (P2b-2,
ADR-003) and the P3 runner starts agents there.

## The runner (P3a/P3b)

`Domain/Runner` owns the run lifecycle. A `Run` (id, workspace, agent, issue)
is claimed with a lease (`claimed → running`; `succeeded`/`failed` keep the
outcome message, `skipped` keeps a visible reason) and carries `prompt` and
`attempt`. Leases expire after 30 minutes; `reclaim` bumps the attempt and
fails the run at the ceiling of 3 attempts (`runs` table, `RunRepository`
contract, `DoctrineRunRepository`). `AgentExecutor` (contract) runs the
composed prompt in a workdir path; `Infrastructure/Runner/OpenWardenExecutor`
executes `open-warden run --model <model> --prompt-file <file>` there
(`opencode` is the embedded engine, never user-facing) so the shell that
agents spawn still resolves the repo `bin/agent` wrappers from `PATH`;
if that fails the runner retries once with `fallbackModel`; `VarWorkdirPaths` derives workdir paths from
`ENSEMBLE_WORKDIR_ROOT` (default `~/.local/share/ensemble/workdirs`, outside
the Ensemble checkout). `Application/Runner/
ExecuteSweep` is one deterministic pass: reclaim expired leases, then for every
active agent find the statuses owned by the agent's roles, find the issues in
those statuses and run those whose workdir is ready. The executable-stage rule
is enforced (ADR-003): an unbound, missing or vanished workdir produces a
`skipped` run whose reason is the visible signal, and a repeated identical
reason does not create duplicate runs; a `succeeded`/`failed` run is not
re-executed. `bin/runner` (single pass; install-schema first) and the
`GET /issues/{key}/runs` endpoint expose the history.

Since P3b the runner also owns the repository lifecycle through the
`WorkdirVcs` contract (`Infrastructure/Runner/GitWorkdirVcs` + `GitClient`):
a `pending` workdir is prepared on the sweep — `git clone --no-checkout` of the
base branch, then creates `<type>/<KEY>-<slug>` from `origin/<base>` — which
moves the workdir to `bound`, and a clone/fetch failure moves it to `conflict`
with the git error recorded on the skip run. `<type>` follows the issue type
(Task/Feat/Story/Epic → `feat`, Bug/Fix → `fix`, docs/refactor/test/chore when
named so) and the slug is the normalised summary. After a successful agent run
the runner commits everything changed in the workdir (`git add -A`, `commit`,
empty commit tolerated as nothing-to-do) with a Conventional Commit subject
scoped to the agent and issue (`feat(Kaio/KAN-19): …`) and a body carrying
`Agent`/`Role`/`Stage`/`Issue`; the commit author is the agent. It then pushes
the branch with `git push -u origin`; a push failure fails the run with the grep
of the git output. Only `implement` roles publish and open the PR; the PR title
is the commit subject and its body carries the issue description plus the agent
metadata. Agent comments (`ens comment`) are recorded with the agent name and
mirrored to the PR through the provider API, not `gh`. Interactive roles may
rewrite the description with `ens description`; the update is an issue event
whose actor is the agent. On a board merge the runner uses the latest PR, sets a
merge commit title/body with the implementer and manager, and deletes the work
branch. `GET /api/workspaces/{ws}/activity` is the real-time read model used by
the board and the console monitor (volatile issue fields, agents, active runs). Workspace secrets
decrypt into an `Authorization: Basic x-access-token:<PAT>` extra header, so
private providers authenticate without URL credentials (ADR-003 item 8 keeps
the `RepositoryProvider` upgrade path). Workdir preparation conflicts still
use `remote_wins`/`local_wins`/`merge`. A pull-request merge conflict is
different: `POST /issues/{key}/merge/resolve` runs `BranchSyncStrategy`
(`merge`, `keep_work`, `keep_base`), fetches the base branch, merges it into the
published work branch (with `-X ours`/`-X theirs` when requested), aborts the
merge on unresolvable conflicts and pushes the branch; the UI exposes those
three choices after a GitHub 405, plus a link to the PR. The `GitClient` is
exercised against a real local git binary in the tests, including the branch
sync; the https-only `RepositoryUrl` rule is unchanged.

## UI shell, brand and rich text

`frontend/index.html` titles the app **Ensemble** and loads the favicon from
`public/favicon.svg`; the inline `EnsembleLogo.vue` carries the supplied
vector mark (crop `20 10 262 190`) and the full lockup (mark + wordmark +
tagline) for the session gate, using `currentColor` so the dark/light themes
work. The sidebar brand is the mark plus **Ensemble**; the mark also serves as the
`favicon.svg` for the browser tab. The retired Multi-Agent name is gone. Console timestamps
are normalized from `createdAt`/`at` and rendered with the browser locale,
so every line uses the client timezone.

Markdown is intentionally local rather than a dependency: `lib/markdown.js`
escapes raw HTML, emits only an allowlist of tags and accepts only
`http(s)`/`mailto` links. `MarkdownText.vue` renders the safe HTML and
`MarkdownTextarea.vue` is the single multi-line editor (Write/Preview,
full-width, exposed textarea for mentions and counters). Every textarea in
`frontend/src` goes through it; the issue description/comments, agent whoAmI,
role description, profile style, custom textarea fields and CRUD tables render
through `MarkdownText`.

## Domain packages

- `Domain/Workflow` — `Board` (settings), `Column` (ordered stage with a `role`
  and its allowed `Transitions`), `ColumnId`, `Position`, `ColumnCollection` and
  `Transitions`. The workflow is data, not an enum. The `role` binds a stage to
  the agent responsible for it; `Transitions` is a first-class collection of the
  allowed target columns.
- `Domain/Agent` — `Agent` (registry entry: identity + runtime spec `profile`,
  `model`, `fallback_model`, `interval`, `workspace`) and `AgentId`.
- `Domain/Board` — `Item` (aggregate: column, agent, worker, blocked, comments,
  timestamps), `ItemEvent` (a stage transition) and `ItemId`. `item.role` is a
  manual override; the stage's role lives on the column.
- `Domain/Chat` — `Conversation`, `Message`, `MessageRole`.
- `Domain/Team` — `Team` (workspace layer), `Role` (`unblock`/`interactive`),
  `Profile` (style, tone, emoji usage and the provisional `advanced` object) and
  the `RoleIds` collection. `Domain/Kanban/Status` references it by id.
- `Domain/Security` — `WorkspaceSecret` (name + ciphertext), `SecretValue`
  (transient input), `Ciphertext` and their ids; `Domain/Contract/Security`
  holds `SecretCipher` and the secret repository.
- `Domain/Vcs` — `GitRepository` (provider, URL, base branch, optional secret),
  its value objects and `Domain/Contract/Vcs/GitRepositories`.
- `Domain/Contract` — repository and gateway interfaces.

## Persistence (SQLite)

`Infrastructure/Persistence/Sqlite/SqliteDatabase` opens the database, applies
`Schema` (DDL) and `Seed` (default board, 9 columns and 7 agents). Repositories
(`SqliteItemRepository`, `SqliteColumnRepository`, `SqliteAgentRegistry`,
`SqliteBoardSettings`, `SqliteItemEventLog`) implement the domain contracts;
mappers translate rows to entities. Columns and agents are referenced by slug,
which keeps the REST contract (`status` = column, `role` = agent) stable for the
agents. Columns also carry a nullable `role_id` (the agent that owns the stage)
and their allowed `column_transitions`; `Schema` migrates existing databases by
adding `role_id` when missing. `Seed` runs agents before columns so the seeded
roles resolve, and wires the default linear transitions.

## Data flow (move an item)

1. `BoardController::update` parses the PSR-7 request body.
2. `UpdateItem` loads the `Item`, applies `ItemChanges`, saves it and, when the
   column changed, appends an `ItemEvent` (from → to, actor, timestamp).
3. `SqliteItemRepository::save` and `SqliteItemEventLog::record` persist both.

## Advancing an item

`POST /api/items/{id}/advance` goes through `AdvanceItem`: it resolves the target
from the current column's `Transitions` (the requested `to`, or the sole target),
rejects moves the workflow does not allow (`InvalidTransitionException` → `409`),
moves the item, assigns the destination column's `role` and records the
`ItemEvent`.

## Visibility

Each `Item` exposes `entered_at` (the last stage transition). The UI compares it
to the board's `aging_hours` to flag aged cards (bottleneck signal); the full
`ItemEvent` history is returned on the item detail endpoint for per-stage
analysis.

## Authentication

A single shared secret (`BOARD_PASSWORD`). The board accepts it as a Bearer
token. `PasswordAuthenticator` implements the `Authenticator` contract.

## Model catalog, runner and usage ledger

`config/models.yaml` is the single source of truth for the public Ensemble
models. Each entry carries a display name, three prices in USD per million
tokens (cached input, input, output) and an `internal` block with the
open-warden references for the main model, its fallback and the subagents. The
`internal` block is never serialized to the API.

At boot, `Infrastructure/Model/YamlModelCatalog` parses and validates the file
into a `Domain/Model/ModelCatalog`. Agents persist only a public `modelId`; the
catalog resolves it (unknown or legacy values fall back to the default,
`ens26.1-flash`). `GET /api/models` and the board snapshot expose the public
catalog; the agents form uses it to pick a model and show its prices.

The runner resolves the selected model to the internal references and calls
`open-warden run` with `--model`, `--fallback`, `--subagents-model`,
`--subagents-fallback`, `--economy balanced` and `--report-file`. The warden
report is parsed by `Infrastructure/Runner/UsageReportParser` into one
`Domain/Runner/ModelUsage` per provider model (public alias, free/paid plan,
tokens and actual cost). `ExecuteSweep` writes a `run_usage` row per provider
model, adding the charged cost computed from the catalog price (reasoning as
output, cache write as input, cache read at the cache price).

`bin/report-user` and `bin/report-admin` read the ledger directly: the user
report filters by workspace/agent/model/period (and by user membership) and
groups by workspace, agent, model and plan; the admin report totals actual
cost, charged cost and margin overall, per plan, per workspace and per model.

Agents also carry `dailyBudgetMicros`, `requestsPerMinute` and
`tokensPerMinute` (0 = unlimited). The model catalog caps the rates, not the
budget: the daily budget is agent-owned. Before each run, `ExecuteSweep` sums
the charged cost since midnight and the requests/tokens of the last minute from
`run_usage`; reaching the daily budget or a rate creates a visible `skipped`
run (the same reason is deduplicated). Below the budget, the remaining USD is
sent to open-warden as `--budget`, so a single run cannot overshoot the daily
limit.

Each model also declares `internal.run_budget_micros`, a **provider-cost
safety quota** for one agent + issue + status + day. It is intentionally not
exposed by `/api/models` or the UI. The run budget is the minimum of the
remaining model quota, the available workspace credit converted by
`budget_factor`, and the remaining agent daily budget. The run records the
status it started in so the ledger can sum actual cost per
agent/issue/status/model/day. The workspace reservation stays on the expected
run cost (not the quota), so a large quota does not freeze the balance.

When a run stops at its model quota, the same agent escalates through the next
catalog models (up to two escalations: Lite -> Flash -> Plus) before the quota
exhausts. Only after the escalated run also stops at the model quota does the
runner block the issue, assign the unblocker and write a comment. The exhausted
quota stays scoped to that agent + issue + status + day (per issue quota epoch);
a tech-lead unblock clears only the issue `blocked` flag and leaves the quota
exhausted so another agent or the next day can pick it up. A manual unblock in
the product resets the issue quota epoch and releases the state. A budget exit
caused by the workspace balance or the agent daily budget is **not** a quota
overflow and keeps the normal retry/skip behavior.

Blocked issues are routed to an active agent with an `unblock` role. That run
receives the recent comments, leaves guidance and reports `ens unblock`; the
runner clears the issue block without changing its status. Unblocking runs are
marked as such so they are never mistaken for a completed stage; the next sweep
resumes the stage actor even when the unblocker also holds that stage role.

## Workspace defaults

`config/workspace-defaults.yaml` describes the team, roles, profiles, agents,
workflows, issue types, statuses, transitions and boards that every new
workspace receives. `config/portraits/` holds the default agent portraits; the
seeder converts them to data URLs at seed time. The defaults are defined per
workflow, while the domain stores statuses per issue type: the seeder clones
each status (and each transition) for every issue type of the workflow.

`Infrastructure/Workspace/YamlWorkspaceDefaults` implements the
`Domain/Contract/Tenancy/WorkspaceDefaults` contract. `CreateWorkspace` and the
`bin/install` bootstrap run the seed inside a `DoctrineUnitOfWork` transaction,
so a failure leaves no partial workspace. Existing workspaces are never
re-seeded; the E2E harness passes `ENSEMBLE_SKIP_WORKSPACE_DEFAULTS=1` for its
controlled fixture.

The same release adds `Role.instructions` (optional long text, included in the
prompt), `Agent.gender` (`female`, `male` or `not_informed`) and
`Board.backlogStatusIds`. A transition source can be `*`/`any`, represented by
`TransitionEndpoint`; it matches any non-final status of the target issue type
(except the target itself), which keeps `any -> canceled` as a single rule.

## Profile attributes and text styling

`Profile.advanced` is a structured JSON object with `identity`, `psychology`,
`physical`, `communication`, `personality`, `interests` and `background`.
Physical fields use closed options for skin tone, hair, eyes, voice and body
type, plus height, weight, tattoos and piercings. The default profiles use the
source characters' canon for those fields.

The task prompt contains no profile tokens. When an agent needs to answer a
question about its appearance or personal details it runs
`ens profile <section>`; the runner writes the profile JSON to
`ENS_PROFILE_FILE`, and the CLI prints only the requested section. Physical
attributes are therefore loaded only for that answer.

User-facing comments and descriptions are rewritten by a `TextStyler` after the
run, in one batch, using the profile's communication, personality and interests
(physical attributes are excluded). This keeps profile tokens out of technical
execution while preserving the agent's voice in text. The default styler uses
SiliconFlow's `ens26.1-lite` (`ENSEMBLE_STYLER_MODEL`) and falls back to the raw
text when the model/key is unavailable.

## Backlog, search and archive

A board stores `backlogStatusIds` separately from its columns. The backlog tab
fetches issues with `GET /issues?boardId=…&scope=backlog`, filtered by the
board's issue types; the columns continue to use the column statuses.

Workspace-wide search uses `GET /issues?q=…` without a board id. It matches the
issue key, summary and description and ignores the board filter, which lets a
user find an issue that is not visible on the current board. The optional
`includeArchived` flag includes archived results.

Issues carry a nullable `archived_at`. Archive/restore endpoints update it; the
board, backlog, snapshot, activity and runner ignore archived issues, while the
issue panel keeps them accessible for restore. The next release will expose the
archive action in the UI for all users with workspace membership.

## Workspace balance, usage and live board

`Workspace.creditMicros` is nullable: `null` means unlimited (the bootstrap
admin workspace), while `CreateWorkspace` starts new workspaces with
`1_000_000` micros (US$ 1). Remaining credit is `credit - SUM(charged_cost_micros)`
from `run_usage`; the runner checks it before sweeping or executing a requested
run, so exhausted workspaces make no agent/LLM calls. `GET
/workspaces/{ws}/usage` returns the balance and total/today/month usage, and the
right-grid panel polls it.

The board reconciles the snapshot only for structural changes (every 60s or when
activity reports an unknown issue), merging entities by id without replacing
the identity of existing objects or the hydrated detail (`comments`, `history`,
`runs`, `ancestors`, `children`). The activity poll (3s) applies only changed
fields per issue and ignores archived issues; comment polling inserts only new
comments; run polling runs only while an active run exists and merges runs by
id. The issue panel preserves its scroll position and queues new comments when
the reader is away from the top. SSE/LISTEN-NOTIFY is the next step for true
server-push updates.

Transitions carry an optional human `name`; the issue panel renders the allowed
transitions as status-colored action buttons, and the transitions page filters
statuses by issue type to avoid the cloned-status duplication. The Models page
is a read-only view of the public catalog; provider refs remain internal.

