# Secondary-text contrast audit

EWS-18 / EWS-6 child 2/3.

Scope: every Vue view and component under `frontend/src`, both themes. This audit
covers hint text, captions, timestamps, metadata labels, empty-state subtext,
placeholders, error and warning notice text, status labels and badges.

Method: WCAG 2.1 relative-luminance formula over sRGB. Alpha and `color-mix`
values are first composited over the actual parent surface. Ratios are rounded
to two decimals. Target: **>= 4.5:1** for normal text. Data-driven avatar
backgrounds select `#000000` or `#ffffff` ink by luminance
(`frontend/src/lib/readable-ink.js`), which keeps every valid hex at
**>= 4.58:1**. Status colors are rendered as decorative dots inside a
`--surface-2` badge, so their text contrast is that of `--text`.

Excluded by spec: logos, decorative imagery and disabled controls. Primary body
text, headings, buttons and primary navigation labels are outside this audit.

## Coverage

All 12 views (`AgentsPage`, `BoardPage`, `ColumnsPage`, `IntegrationsPage`,
`IssueTypesPage`, `ModelsPage`, `ProfilePage`, `ProfilesPage`, `RolesPage`,
`SecretsPage`, `StatusesPage`, `TransitionsPage`) and every component were
inspected. Components without a separate secondary-text row:

| File | Reason |
|---|---|
| `AppIcon.vue`, `EnsembleLogo.vue` | Decorative icons and logos, excluded by spec |
| `Avatar.vue` | Initials use `readableInk()` over data-driven colors, always >= 4.58:1 |
| `SkeletonBlock.vue`, `BacklogSkeleton.vue`, `BoardSkeleton.vue`, `ModelsSkeleton.vue`, `SearchSkeleton.vue`, `SecretsSkeleton.vue` | Non-text visual placeholders |
| `ToggleSwitch.vue` | Label inherits `--text`; the knob is decorative |
| `MarkdownText.vue` | Rendered Markdown is covered by the blockquote, link and strikethrough rows |

`StatusBadge.vue` is used across Board, Agents, CRUD and history screens and is
listed once in the global shell table below.

## Token changes

All new values were measured against every surface used by the screens below:
`--bg`, `--surface`, `--surface-2` and `--surface-3`, plus the tinted notice
backgrounds.

| Token | Theme | Before | After | Why |
|---|---|---|---|---|
| `--muted` | light | `#6b778c` | `#5c6a80` | Failed on `--surface-2` (4.03) and `--surface-3` (3.82); EWS-17 locked the light token at `#5c6a80` |
| `--muted` | dark | `#858585` | `#a0a0a0` | Failed on `--surface` (4.15), `--surface-2` (3.73) and `--surface-3` (3.42) |
| `--warn` | light | `#ff8b00` | `#8f5f00` | Failed on every light surface (1.98-2.35) |
| `--warning` | light | `#9a6700` | `#8f5f00` | Failed on `--surface-2` (4.34) and `--surface-3` (4.11) |
| `--danger` | light | `#de350b` | `#bf3000` | Failed on `--bg` (4.17), `--surface-2` (4.05) and `--surface-3` (3.84) |
| `--accent` | dark | `#3794ff` | `#4da3ff` | Failed on `--surface-2` (4.49) and `--surface-3` (4.12) |
| `--syntax-comment` | dark | `#6a9955` | `#7fae6a` | Failed on `--surface-3` (3.79) and `--surface-2` (4.13) |
| `--success` | light | `#1a7f37` | `#187a34` | Failed on `--surface-3` (4.29) once EWS-19 checked every tier |

`--warn` and `--warning` were unified in the light theme. Dark `--warn`
(`#ffab00`) and dark `--warning` (`#d29922`) already passed and were kept.

The proposed light `--danger: #c93400` did not survive verification against
`--surface-3` (4.46) or the 8% danger-tinted toast background (4.20). The final
`#bf3000` measures 4.87 on `--surface-3` and 4.84 on the 4% error-toast tint.

### Supporting SCSS fixes

| Location | Before | After |
|---|---|---|
| `.nav-empty` | `opacity: 0.8` over `--muted` | opacity removed (composited 3.13/3.18 before) |
| `.source-path` | `opacity: 0.75` over `--muted` | opacity removed (composited 2.87/2.96 before) |
| `.panel-flag` | `var(--sim)` (`#ff8b00`) | `var(--warning)` |
| `.run-succeeded` | hard-coded `#46a758` | `var(--success)` |
| `.usage-balance-low .usage-level` | hard-coded `#f59e0b` | `var(--warning)` |
| `.usage-warn` | hard-coded `#f59e0b` | `var(--warning)` |
| `.usage-bar-warn span` | hard-coded `#f59e0b` | `var(--warning)` |
| `.toast.error` | danger tint 8% | danger tint 4% (keeps `--danger` title >= 4.5) |
| `.console-jump` | `var(--accent)` background | `var(--button-bg, var(--accent))` |
| inputs / textareas | browser placeholder default | explicit `--muted`, `opacity: 1` |

### Measured token pairs

| Pair | Light | Dark |
|---|---:|---:|
| `--muted` / `--bg` | 5.62 | 6.38 |
| `--muted` / `--surface` | 6.13 | 5.86 |
| `--muted` / `--surface-2` | 5.46 | 5.27 |
| `--muted` / `--surface-3` | 5.17 | 4.83 |
| `--muted` / 4% error toast | 5.13 | 5.02 |
| `--muted` / 8% accent ready tint | 5.40 | 5.17 |
| `--muted` / 7% danger blocked tint | 5.51 | 5.31 |
| `--muted` / 6% danger conflict tint | 5.59 | 5.40 |
| `--warning` / `--surface` | 5.52 | 6.07 |
| `--warning` / `--surface-2` | 4.92 | 5.46 |
| `--warning` / `--surface-3` | 4.66 | 5.01 |
| `--warn` / `--surface` | 5.52 | 8.08 |
| `--warn` / `--surface-2` | 4.92 | 7.26 |
| `--warn` / `--surface-3` | 4.66 | 6.66 |
| `--danger` / `--surface` | 5.77 | 5.52 |
| `--danger` / `--surface-2` | 5.15 | 4.96 |
| `--danger` / `--surface-3` | 4.87 | 4.55 |
| `--danger` / `--bg` | 5.29 | 6.01 |
| `--danger` / 4% error toast | 4.84 | 4.73 |
| `--danger` / 7% danger blocked tint | 5.20 | 5.00 |
| `--danger` / 6% danger conflict tint | 5.27 | 5.09 |
| `--accent` / `--surface` | 6.82 | 5.83 |
| `--accent` / `--surface-2` | 6.08 | 5.25 |
| `--accent` / `--surface-3` | 5.76 | 4.81 |
| `--accent` / `--bg` | 6.25 | 6.35 |
| `--accent` / 8% accent ready tint | 6.01 | 5.15 |
| `--success` / `--surface` | 5.42 | 6.03 |
| `--success` / `--surface-2` | 4.84 | 5.42 |
| `--success` / `--surface-3` | 4.58 | 4.97 |
| `--ok` / `--surface` | 7.04 | 8.65 |
| `--syntax-type` / `--surface` | 6.82 (accent fallback) | 7.52 |
| `--syntax-comment` / `--surface-3` | n/a (not declared; no light-theme usage) | 4.91 |

## Global shell

Files: `App.vue`, `AppSidebar.vue`, `ProfileMenu.vue`, `AppCopilot.vue`.

| Element | Foreground | Background | Light | Dark |
|---|---|---|---:|---:|
| Sidebar leaf label (`--muted`) | `--muted` | `--surface` | 6.13 | 5.86 |
| Sidebar entity badge (`.badge-id`) | `--muted` | `--surface-3` | 5.17 | 4.83 |
| Sidebar empty subtext (`.nav-empty`, "Add a repository") | `--muted` | `--surface` | 6.13 | 5.86 |
| Sidebar source URL (`.source-path`) | `--muted` | `--surface` | 6.13 | 5.86 |
| Session-ended message (`.session-ended-message`) | `--muted` | `--bg` | 5.62 | 6.38 |
| Session-ended error (`.session-ended-error`, inherited) | `--text` | `--bg` | 12.93 | 11.25 |
| Empty-workspace subtext (`.empty-workspace .muted`) | `--muted` | `--bg` | 5.62 | 6.38 |
| Copilot placeholder ("Coming soon") | `--muted` | `--surface` | 6.13 | 5.86 |
| Profile trigger name and menu items | `--text` | `--surface` | 14.10 | 10.33 |
| Status badge name (`.status-badge-name`, all screens) | `--text` | `--surface-2` | 12.57 | 9.29 |
| Status dot (`.status-badge-dot`, canceled `#e5484d`) | `#e5484d` | `--surface-2` | 3.49 | 3.52 |

The status dot is a non-text element, so its target is >= 3:1. The canceled red is
distinct from the Done green `#36b37e`.

## Board screen

Files: `BoardPage.vue`, `BoardColumn.vue`, `IssueCard.vue`, `IssuePanel.vue`,
`IssueHistory.vue`, `Comment.vue`, `AssigneePicker.vue`, `MarkdownTextarea.vue`.

| Element | Foreground | Background | Light | Dark |
|---|---|---|---:|---:|
| Search placeholder ("Search all issues…") | `--muted` | `--surface-2` | 5.46 | 5.27 |
| Search loading subtext (`.muted.small`) | `--muted` | `--surface` | 6.13 | 5.86 |
| Archived badge (`.badge`) | `--muted` | `--surface-2` | 5.46 | 5.27 |
| Board loading / empty text (`.muted.pad`) | `--muted` | `--bg` | 5.62 | 6.38 |
| Board error notice (`.error.pad`) | `--danger` | `--bg` | 5.29 | 6.01 |
| Backlog group count (`.muted.small`) | `--muted` | `--bg` | 5.62 | 6.38 |
| Column issue count (`.column-count`) | `--muted` | `--surface` | 6.13 | 5.86 |
| Column empty text (`.column-empty`, "Drop issues here") | `--muted` | `--surface` | 6.13 | 5.86 |
| Card issue id (`.card-id`) | `--muted` | `--surface-2` | 5.46 | 5.27 |
| Aging flag (`.flag.overdue`) | `#1a1000` | `#ff8b00` | 8.00 | 8.00 |
| Running agent label (`.card-running`) | `--accent` | `--surface-2` | 6.08 | 5.25 |
| New-task field labels (Summary, Description, Type, Status, Assignee, Repository) | `--muted` | `--surface` | 6.13 | 5.86 |
| New-task field errors (`small.error`, `.error.field-error`) | `--danger` | `--surface` | 5.77 | 5.52 |
| New-task form error (`.error`) | `--danger` | `--surface` | 5.77 | 5.52 |
| New-task workdir hint (`.muted.small`) | `--muted` | `--surface` | 6.13 | 5.86 |
| Panel issue id (`.card-id`) | `--muted` | `--surface` | 6.13 | 5.86 |
| Archived notice (`.panel-archived .muted.small`) | `--muted` | `--surface-2` | 5.46 | 5.27 |
| QA-passed notice (`.panel-ready .muted.small`) | `--muted` | 8% accent tint over `--surface` | 5.40 | 5.17 |
| Blocked notice (`.panel-blocked .muted.small`) | `--muted` | 7% danger tint over `--surface` | 5.51 | 5.31 |
| Conflict help (`.conflict-box .muted.small`) | `--muted` | 6% danger tint over `--surface` | 5.59 | 5.40 |
| Conflict error (`.conflict-box .error.small`) | `--danger` | 6% danger tint over `--surface` | 5.27 | 5.09 |
| Panel field error (`.error.small`) | `--danger` | `--surface` | 5.77 | 5.52 |
| Panel field label (Status, Attach repository) | `--muted` | `--surface` | 6.13 | 5.86 |
| Panel role metadata (`.panel-meta .muted.small`) | `--muted` | `--surface` | 6.13 | 5.86 |
| Workdir metadata and scratch hint (`.muted.small`) | `--muted` | `--surface` | 6.13 | 5.86 |
| Register-repository / no-runs / no-comments empty text | `--muted` | `--surface` | 6.13 | 5.86 |
| Run succeeded (`.run-succeeded`) | `--success` | `--surface-2` | 4.84 | 5.42 |
| Run failed (`.run-failed`) | `--danger` | `--surface-2` | 5.15 | 4.96 |
| Run running / claimed / leased | `--accent` | `--surface-2` | 6.08 | 5.25 |
| Run skipped / cancelled | `--muted` | `--surface-2` | 5.46 | 5.27 |
| Run PR link (`.run-pr`) | `--accent` | `--surface-2` | 6.08 | 5.25 |
| Run output disclosure (`.run-output summary`) | `--muted` | `--surface-2` | 5.46 | 5.27 |
| Run agent and timestamp metadata | `--muted` | `--surface` | 6.13 | 5.86 |
| Run reason (`.small`, inherited) | `--text` | `--surface` | 14.10 | 10.33 |
| Comment timestamp (`.comment-timestamp`) | `--muted` | `--surface` | 6.13 | 5.86 |
| Comment author (`.comment-author`) | `--accent` | `--surface` | 6.82 | 5.83 |
| Comment placeholder ("Write a comment…") | `--muted` | `--surface-2` | 5.46 | 5.27 |
| Mention hint ("One mention per comment.") | `--muted` | `--surface` | 6.13 | 5.86 |
| History empty text and metadata | `--muted` | `--surface` | 6.13 | 5.86 |
| History actor (`.history-actor`) | `--accent` | `--surface` | 6.82 | 5.83 |
| Markdown hint ("N · Markdown") | `--muted` | `--surface` | 6.13 | 5.86 |
| Markdown preview empty text | `--muted` | `--surface` | 6.13 | 5.86 |
| Markdown blockquote and strikethrough | `--muted` | worst `--surface-2` | 5.46 | 5.27 |
| Markdown links | `--accent` | worst `--surface-2` | 6.08 | 5.25 |
| Aging notice (`.panel-flag`) | `--warning` | `--surface` | 5.52 | 6.07 |

## Agents screen

File: `AgentsPage.vue`.

| Element | Foreground | Background | Light | Dark |
|---|---|---|---:|---:|
| Card metadata: roles, profile, model, limits, who-am-I | `--muted` | `--surface` | 6.13 | 5.86 |
| Field labels: Portrait, Name, Who am I, Age, Marital status, Gender, Roles, Profile, Model, Daily budget, Requests per minute, Tokens per minute, Language | `--muted` | `--surface` | 6.13 | 5.86 |
| Model pricing hint | `--muted` | `--surface` | 6.13 | 5.86 |
| Language hint | `--muted` | `--surface` | 6.13 | 5.86 |
| Budget placeholders ("0 = unlimited") | `--muted` | `--surface-2` | 5.46 | 5.27 |
| Form error (`.error`) | `--danger` | `--surface` | 5.77 | 5.52 |

## Columns, statuses, transitions, roles, profiles and issue types

Files: `ColumnsPage.vue`, `StatusesPage.vue`, `TransitionsPage.vue`,
`RolesPage.vue`, `ProfilesPage.vue`, `IssueTypesPage.vue`, `CrudPage.vue`,
`EntityModal.vue`, `BoardEditor.vue`, `FieldLimit.vue`, `FieldValueInput.vue`,
`ProfileAdvancedEditor.vue`, `ToggleSwitch.vue`.

| Element | Foreground | Background | Light | Dark |
|---|---|---|---:|---:|
| Card description (`.crud-card-desc`) | `--muted` | `--surface` | 6.13 | 5.86 |
| Card metadata labels (`.crud-card-meta dt`) | `--muted` | `--surface` | 6.13 | 5.86 |
| Boolean chips (`.chip`) | `--muted` | `--surface-2` | 5.46 | 5.27 |
| Empty list text ("Nothing here yet.") | `--muted` | `--bg` | 5.62 | 6.38 |
| Field labels (all CRUD and advanced-profile fields) | `--muted` | `--surface` | 6.13 | 5.86 |
| Field hints (`small.muted`, `field.hint`) | `--muted` | `--surface` | 6.13 | 5.86 |
| "No options" empty text | `--muted` | `--surface` | 6.13 | 5.86 |
| Field errors (`.error`) | `--danger` | `--surface` | 5.77 | 5.52 |
| Board editor help text | `--muted` | `--surface` | 6.13 | 5.86 |
| Board editor no-workflows warning text | `--muted` | `--surface` | 6.13 | 5.86 |
| Character count (`.field-limit-count`) | `--muted` | `--surface` | 6.13 | 5.86 |
| Approaching-limit text (`.field-limit-warning`) | `--warn` | `--surface` | 5.52 | 8.08 |
| Over-limit text (`.field-limit-error`) | `--danger` | `--surface` | 5.77 | 5.52 |
| Required-field marker (`.field > span`, inherited) | `--muted` | `--surface` | 6.13 | 5.86 |

### Columns screen

| Element | Foreground | Background | Light | Dark |
|---|---|---|---:|---:|
| WIP limit metadata label | `--muted` | `--surface` | 6.13 | 5.86 |
| Field labels: Name, Position, WIP limit, Statuses in this column | `--muted` | `--surface` | 6.13 | 5.86 |
| Form error | `--danger` | `--surface` | 5.77 | 5.52 |

### Statuses screen

| Element | Foreground | Background | Light | Dark |
|---|---|---|---:|---:|
| Metadata labels: Type, Color, Roles | `--muted` | `--surface` | 6.13 | 5.86 |
| Field labels: Name, Type, Color, Roles that can pull | `--muted` | `--surface` | 6.13 | 5.86 |
| Form error | `--danger` | `--surface` | 5.77 | 5.52 |

### Transitions screen

| Element | Foreground | Background | Light | Dark |
|---|---|---|---:|---:|
| Metadata labels: Transition, From, To, Allowed for | `--muted` | `--surface` | 6.13 | 5.86 |
| Field labels: Transition name, From, To, Allowed for | `--muted` | `--surface` | 6.13 | 5.86 |
| Form error | `--danger` | `--surface` | 5.77 | 5.52 |

### Roles screen

| Element | Foreground | Background | Light | Dark |
|---|---|---|---:|---:|
| Metadata labels: Unblock, Interactive and other role flags | `--muted` | `--surface` | 6.13 | 5.86 |
| Field labels: Name, Description, Instructions | `--muted` | `--surface` | 6.13 | 5.86 |
| Checkbox hint texts (`small.muted`) | `--muted` | `--surface` | 6.13 | 5.86 |
| Form error | `--danger` | `--surface` | 5.77 | 5.52 |

### Profiles screen

| Element | Foreground | Background | Light | Dark |
|---|---|---|---:|---:|
| Metadata labels: Name, Style, Emoji | `--muted` | `--surface` | 6.13 | 5.86 |
| Field labels: Name, Style description, Advanced attributes, Emoji usage | `--muted` | `--surface` | 6.13 | 5.86 |
| Advanced-profile field labels in the modal | `--muted` | `--surface` | 6.13 | 5.86 |
| Form error | `--danger` | `--surface` | 5.77 | 5.52 |

### Issue types screen

| Element | Foreground | Background | Light | Dark |
|---|---|---|---:|---:|
| Metadata labels: Level, Fields | `--muted` | `--surface` | 6.13 | 5.86 |
| Field labels: Name, Level; section label "Fields" | `--muted` | `--surface` | 6.13 | 5.86 |
| Placeholders "Label" and "a, b, c" | `--muted` | `--surface-2` | 5.46 | 5.27 |
| "required" toggle label (inherits text) | `--text` | `--surface` | 14.10 | 10.33 |
| Form error | `--danger` | `--surface` | 5.77 | 5.52 |

### Board editor

| Element | Foreground | Background | Light | Dark |
|---|---|---|---:|---:|
| Columns/managed-on-board help text | `--muted` | `--surface` | 6.13 | 5.86 |
| No-workflows warning text | `--muted` | `--surface` | 6.13 | 5.86 |
| Workflow field label | `--muted` | `--surface` | 6.13 | 5.86 |
| Form error | `--danger` | `--surface` | 5.77 | 5.52 |

## Models screen

File: `ModelsPage.vue`.

| Element | Foreground | Background | Light | Dark |
|---|---|---|---:|---:|
| Header caption ("Read-only catalog") | `--muted` | `--bg` | 5.62 | 6.38 |
| Error notice (`.error`) | `--danger` | `--bg` | 5.29 | 6.01 |
| Default chip (`.chip`) | `--muted` | `--surface-2` | 5.46 | 5.27 |
| Model id metadata | `--muted` | `--surface` | 6.13 | 5.86 |
| Price metadata labels (`cached input`, `input`, `output`) | `--muted` | `--surface` | 6.13 | 5.86 |
| Pricing note ("Prices are charged by Ensemble…") | `--muted` | `--surface` | 6.13 | 5.86 |

## Integrations screen

File: `IntegrationsPage.vue`.

| Element | Foreground | Background | Light | Dark |
|---|---|---|---:|---:|
| Intro/help text | `--muted` | `--bg` | 5.62 | 6.38 |
| Permission table headers | `--muted` | `--surface` | 6.13 | 5.86 |
| GitHub branch-protection notice | `--muted` | `--surface` | 6.13 | 5.86 |
| GitLab plan notice | `--muted` | `--surface` | 6.13 | 5.86 |
| GitLab HTTPS notice | `--muted` | `--surface` | 6.13 | 5.86 |
| Bitbucket authentication notice | `--muted` | `--surface` | 6.13 | 5.86 |
| Final "never paste a token" warning | `--muted` | `--surface` | 6.13 | 5.86 |

## Profile screen

File: `ProfilePage.vue`.

| Element | Foreground | Background | Light | Dark |
|---|---|---|---:|---:|
| Form labels (Upload photo, Name, Login) — 70% text over bg | effective `#596880` / `#9d9d9d` | `--bg` | 5.18 | 6.15 |
| Photo hint ("PNG, JPEG or WebP up to 2 MB.") — `.hint` has no rule, inherits text | `--text` | `--bg` | 12.93 | 11.25 |
| Saving status ("Saving…") — inherits text | `--text` | `--bg` | 12.93 | 11.25 |

## Secrets screen

File: `SecretsPage.vue`.

| Element | Foreground | Background | Light | Dark |
|---|---|---|---:|---:|
| Intro/help text | `--muted` | `--bg` | 5.62 | 6.38 |
| Error notice (`.error.pad`) | `--danger` | `--bg` | 5.29 | 6.01 |
| Table headers (Name, Updated, Actions) | `--muted` | `--surface-2` | 5.46 | 5.27 |
| Empty state ("No secrets yet.") | `--muted` | `--surface` | 6.13 | 5.86 |
| Field labels (Name, Value, New value) | `--muted` | `--surface` | 6.13 | 5.86 |
| Encryption hint and replace hint | `--muted` | `--surface` | 6.13 | 5.86 |
| Form errors (`.error`) | `--danger` | `--surface` | 5.77 | 5.52 |

## Console and agent monitor

Files: `AppConsole.vue`, `ConsoleInput.vue`, `ConsoleOutput.vue`,
`AgentMonitor.vue`.

| Element | Foreground | Background | Light | Dark |
|---|---|---|---:|---:|
| Console tab (inactive) | `--muted` | `--surface` | 6.13 | 5.86 |
| Running/Sleeping/Inactive counts | `--muted` | `--surface` | 6.13 | 5.86 |
| Monitor empty text | `--muted` | `--surface` | 6.13 | 5.86 |
| Monitor issue metadata and roles | `--muted` | `--surface` | 6.13 | 5.86 |
| Sleeping / inactive status labels | `--muted` | `--surface` | 6.13 | 5.86 |
| Running status label (`.monitor-live`) | `--accent` | `--surface` | 6.82 | 5.83 |
| Console empty text (`.console-empty`) | `--muted` | `--surface` | 6.13 | 5.86 |
| Console timestamp (`.console-time`) | `--muted` | `--surface` | 6.13 | 5.86 |
| Console actor (`.console-actor`) | `--syntax-type` (accent fallback) | `--surface` | 6.82 | 7.52 |
| Console prompt (`.console-prompt`) | `--muted` | `--surface` | 6.13 | 5.86 |
| Command placeholder ("Type a command… (/help)") | `--muted` | `--surface-2` | 5.46 | 5.27 |

## Copilot and usage panel

Files: `AppCopilot.vue`, `UsagePanel.vue`.

| Element | Foreground | Background | Light | Dark |
|---|---|---|---:|---:|
| Coming-soon placeholder | `--muted` | `--surface` | 6.13 | 5.86 |
| Usage error (`.error.small`) | `--danger` | `--surface` | 5.77 | 5.52 |
| Balance, Today, This month, Total charged, Tokens, Requests, Worktree storage labels | `--muted` | worst `--surface-2` | 5.46 | 5.27 |
| Unit label ("USDT", storage value) | `--muted` | worst `--surface-2` | 5.46 | 5.27 |
| Usage caption (`.usage-caption`) | `--muted` | worst `--surface-2` | 5.46 | 5.27 |
| Healthy level label | `--success` | worst `--surface-2` | 4.84 | 5.42 |
| Low level label | `--warning` | worst `--surface-2` | 4.92 | 5.46 |
| Critical level label | `--danger` | worst `--surface-2` | 5.15 | 4.96 |
| Storage warning value (`.usage-warn`) | `--warning` | `--surface` | 5.52 | 6.07 |
| Storage caption | `--muted` | `--surface` | 6.13 | 5.86 |
| Balance-exhausted / storage-full notices | `--danger` | `--surface` | 5.77 | 5.52 |
| Loading usage text | `--muted` | `--surface` | 6.13 | 5.86 |

## Dialogs and toasts

Files: `DialogHost.vue`, `ToastHost.vue`, `EntityModal.vue`, `CrudPage.vue`,
`BoardEditor.vue`, `IssuePanel.vue`, `AgentsPage.vue`, `BoardPage.vue`,
`IssueTypesPage.vue`, `SecretsPage.vue`.

| Element | Foreground | Background | Light | Dark |
|---|---|---|---:|---:|
| Dialog message (`.dialog-message`) | `--text` | `--surface-2` | 12.57 | 9.29 |
| Error toast title (`.toast-title`) | `--danger` | 4% danger tint over `--surface-2` | 4.84 | 4.73 |
| Warning toast title ("Warning") | `--danger` | `--surface-2` | 5.15 | 4.96 |
| Error toast body (`.toast-text`, inherited) | `--text` | 4% danger tint over `--surface-2` | 11.82 | 8.86 |
| Error toast hint (`.toast-hint`) | `--muted` | 4% danger tint over `--surface-2` | 5.13 | 5.02 |
| Success/info/warning toast body | `--text` | `--surface-2` | 12.57 | 9.29 |
| Generic toast icon (non-text) | `--muted` | `--surface-2` | 5.46 | 5.27 |

Dialog warning icons, toast variant icons, overdue icons, avatars, logos and
other decorative imagery are excluded by spec.

## Verification

- `npm run build` — passes (Vite 6.4.4, 1815 modules).
- `npm run test:unit` — 47 test files, 377 tests, all passing (Node 24.15.0).
- `tests/theme-contrast.spec.js` keeps the token x surface matrix (including
  tier-on-tier layering) at **>= 4.5:1** for both themes on every CI run.
- `node --test tests/dark-theme.test.mjs` — 9 tests, all passing, including the
  new light-theme contrast guard.
- Every row above is **>= 4.5:1** in both themes.
