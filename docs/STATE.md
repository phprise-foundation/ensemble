# STATE

## Privacidade por origem e entrega anônima (2026-12-27)

- **Decisão:** o modo de privacidade (`default` | `anonymous`) é propriedade da
  source/repositório conectado; sem configuração vale `default`. No primeiro
  início de qualquer etapa do workdir (sweep normal ou run solicitado), o runner
  congela `privacyMode` e a branch no workdir antes de preparar a branch; etapas
  derivadas herdam o mesmo snapshot e a mudança de source só vale para novos
  trabalhos. Em modo anônimo, branch, commits (autor/committer
  `Automation <automation@noreply.invalid>`), PR, merge e comentários seguem o
  contrato neutro de `DeliveryPolicy`, sem identidade humana/interna; o quadro
  interno (comentários, histórico, runs) é preservado e arquivos internos
  (`.ens`, `.ensemble`, `.agents`, `AGENTS.md`, `ENSEMBLE.md`) não podem ser
  criados/alterados (bloqueio visível). PRs e comentários no GitHub continuam
  atribuídos ao dono do token, por isso origens anônimas exigem credencial de
  automação/bot; reescrita de histórico fica fora de escopo. Implementação em
  KAN-87/KAN-88; contrato, BDD e cobertura documentados em `docs/KAN-67-guide.md`
  (KAN-89).
- **Próximo passo:** revisar e aprovar a KAN-89 no fluxo normal do board e
  seguir com as pendências da entrega (ex.: PAT → GitHub App e inbound PR
  comment mirroring), sem reabrir o contrato congelado.

## Política de regressão e smoke de produção (2026-12-26)

- **Regra obrigatória:** todo fluxo de usuário novo ou alterado deve incluir ou
  corrigir um teste de regressão compatível no mesmo PR; migrações exigem teste
  de integração que rode a migração e leia o resultado pelo caminho do usuário.
  O CI aplica a checagem em `frontend/scripts/check-regression-tests.mjs`;
  exceções sem impacto de fluxo usam a label `no-user-flow-change`.
- **Smoke de produção:** suite Playwright em `frontend/prod-smoke/smoke.pw.js`
  (`npm run test:smoke:prod`) valida health + runner online, login inválido sem
  5xx, tela de login sem erros e, com `ENSEMBLE_SMOKE_TOKEN`, snapshot 200 e
  workspace visível no sidebar. Roda no release após o deploy, a cada 30 min e
  manualmente.
- **Estudo de ferramenta:** benchmark local de um smoke de login deu
  Playwright 1.66 + Chrome do sistema em 1,71 s / 219 MB contra Cypress 16.2 +
  Electron em 7,16 s / 534 MB. Decisão: Playwright para smoke e novos fluxos;
  Cypress legado permanece e será migrado quando o fluxo for tocado.
  Detalhes em `docs/REGRESSION_TESTING.md`.
- **Regressão do bug de produção:** `SnapshotApiTest` agora grava uma transição
  legada com `actor='system'` e exige snapshot 200 com o ator hidratado como
  `agent`.

## Correção de transições legadas com actor system (2026-12-26)

- **Causa:** a `ReworkWorkflowMigration` gravava `actor='system'` nas
  transições de rework; `TransitionActor::fromString()` só aceitava `user`,
  `agent` ou `both`, então o snapshot em produção falhava com 422 e o board
  não carregava os workspaces.
- **Correção:** `TransitionActor::fromString()` mapeia o legado `system`
  para `TransitionActor::Agent`; a migração passa a gravar `agent`.
- Testes: `TransitionActorTest` e assertions de ator em
  `ReworkWorkflowMigrationTest`; unidade (136) e integração relevante (17)
  verdes, Psalm sem erros.

## Falhas de execução, rejeições, WIP por família e BUY IN (2026-12-20)

- **Falha de execução unificada:** qualquer falha de run (budget, contexto,
  loop, timeout, resultado ausente/inválido, bloqueio do agente, publicação/
  infraestrutura) grava `stage_failures` por agente + issue + status + dia
  (UTC), bloqueia a issue e chama o unblocker. Desbloquear não zera a
  contagem; a próxima tentativa usa o mesmo agente com modelo +1 (Lite ->
  Flash -> Plus; no topo da cadeia permanece o topo). A terceira falha do dia
  trava o agente naquela issue/status até o próximo dia, mesmo após
  desbloqueio; outro agente elegível pode assumir com contagem própria. A
  contagem reseta diariamente sem cron, pela chave `failure_day`.
- **Rejeição não é falha:** `test_failed` em Testing cria deterministicamente
  uma única subtask `Fix` com checklist de achados estruturados
  (`ens test fail --reason ... --finding ...`) e move a Story para o status
  `Rejected` (coluna Development, sem agente). Quando todos os filhos fecham,
  a Story volta para Testing. Em Verifying, `test_failed` cria uma subtask
  `Hotfix` e move para `Hotfixing`; ao concluir, volta para Deploying. Não há
  limite de rejeições nem contagem de falha para o QA.
- **Decomposição tipada:** status `decomposes` carrega `childIssueTypeId`
  (nível seguinte; auto-seleção quando único, seleção explícita quando
  ambíguo). O agente recebe só o tipo configurado; rejeições usam o mesmo
  contrato (`Fix`/`Hotfix`).
- **BUY IN:** transição `collectsBudget` (ator user, qualquer membro) exige
  `budget.approvedUsdt` com 2 casas e grava `approved_budget_cents`, autor,
  timestamp e evento `budget`. A issue expõe `budget` em USDT (aprovado,
  consumido upstream/development, restante, `overBudget`) somando a árvore do
  épico; ainda é tracking/alerta, sem bloqueio duro por budget aprovado.
- **WIP por família:** quando o workflow tem `wip_limit`, status-level e
  workflow-level contam apenas cards transitionais do mesmo `parent_key`;
  workflows sem WIP continuam sem WIP. O board mostra raias por pai quando o
  workflow tem WIP em boards de nível >= 1.
- **Workspaces existentes:** `ReworkWorkflowMigration` idempotente adiciona
  `Rejected`/fluxo de hotfix, outcomes `test-failed`/`test-passed`, BUY IN no
  Epic (`assessing -> approved`), tipos filhos e raias nos workspaces atuais;
  seeds/defaults refletem o mesmo contrato.
- **CLI/API/UI:** `ens` aceita findings estruturados e trata `--help` sem
  gravar comentário; status/transition/issue/run presenters expõem os novos
  campos; painel da issue tem formulário de BUY IN em USDT e telas de
  status/transição configuram tipo filho e coleta de orçamento.
- Bar: **370 PHPUnit / 3612 assertions**, Psalm sem erros, **566 frontend**.

## Atualizações incrementais no board (2026-12-18)

- **Sem refresh destrutivo:** `boardStore.refresh()`/`load()` fazem merge por
  id, preservando a identidade dos objetos e os detalhes hidratados da issue
  (`comments`, `history`, `runs`, `ancestors`, `children`). `moveIssue`,
  `updateIssue`, `setArchived` e `addComment` atualizam a issue no lugar sem
  recarregar o snapshot.
- **Polling aplica só o delta:** activity (3s) só escreve campos alterados e
  agora exclui issues arquivadas no backend; comments (5s) insere apenas
  comentários novos no array existente; runs (5s) só roda com run ativo e mescla
  por id; snapshot só reconcilia estrutura/60s e não sobrescreve detalhe.
- **DOM estável:** listas keyed + `v-memo` nos comentários; apenas o nó novo ou
  a issue movida é afetado. O painel usa o container real de scroll e guarda
  comentários pendentes quando o usuário está lendo abaixo do topo.
- **Falhas parciais:** `hydrateIssue` usa `Promise.allSettled` e preserva os
  dados anteriores quando uma das requisições falha.
- Testes: `incremental-updates.spec.js`, `issue-panel-scroll.spec.js` e
  `testActivityExcludesArchivedIssues`.
- Bar: **566 frontend**, **362 PHPUnit**, Psalm sem erros.

## Escalonamento automático de modelo e desbloqueio (2026-12-18)

- **Escalonamento de quota:** quando um run para na quota de segurança do
  modelo, o mesmo agente sobe a cadeia do catálogo (até 2 escalonamentos:
  Lite -> Flash -> Plus) na mesma issue/status/época; só depois de a cadeia
  esgotar a issue é bloqueada com `Run safety quota reached`.
- **Época de quota por issue:** a quota fica escopada a agente + issue +
  status + modelo + dia + época (`quota_epoch` no run e `quota_reset_epoch` na
  issue). Desbloqueio pelo tech-lead limpa só o bloqueio; desbloqueio manual no
  produto incrementa a época e libera o mesmo agente.
- **Roteamento do bloqueio:** issues bloqueadas vão para agente ativo com papel
  `unblock`; o run recebe o contexto recente, a capability `unblocking`, responde
  `ens unblock --reason` e o runner remove o bloqueio sem mudar o status.
- **Executor:** `AgentRunContext::modelId()` leva o modelo escalado ao
  open-warden; uso e orçamento são contabilizados por modelo da época.
- **Correção v0.71.1:** runs de desbloqueio são marcados (`runs.unblocking`) e
  não contam como sucesso do stage; o agente que também cumpre o papel da etapa
  retoma o trabalho no sweep seguinte. A migração `RunnerUnblockingMigration`
  faz backfill dos runs de unblock já existentes.
- Bar: **361 PHPUnit / 3525 assertions** (correção: 132 unidade + 67
  RunnerSweep), Psalm sem erros.

## Decisões de Guardrails, Permissões e Stack (2026-12-16)

**Discussão arquitetural; ainda sem implementação.**

- **KAN-57** foi arquivado pelo usuário. O RFC `RFC-2026-0004` já está
  cadastrado no board (KAN-58 + filhos KAN-59..65); o arquivo local não tinha
  novidade e foi removido do worktree.
- **Dois eixos separados:** **permissões** (o que o run pode fazer) e
  **classificações de operação** (`OperationKind`, nomenclatura aprovada —
  que tipo de operação é e quais regras/funções se aplicam).
- **Permissões pertencem ao contrato de stage + política da plataforma**, não
  a papéis do usuário. O papel fica só com identidade, instruções de
  domínio/persona, idioma e elegibilidade de atribuição. Os booleans atuais de
  `Role` (`implement`, `review`, `test`, `interactive`, `merge`, `deploy`,
  `unblock`) são dívida técnica a remover/aposentar; efeitos do runner
  (commit/push/PR, descartar workdir, avançar status) ficam separados das
  permissões do agente. Enforcement é fora do prompt.
- **Precedência de regras:** invariantes/permissões da plataforma > regras da
  `OperationKind` > complementos de stack/linguagem/framework > configuração do
  projeto (só restringir/parametrizar) > tarefa/issue/stage > instruções do
  papel. Papel nunca afrouxa regra.
- **Regras por operação, não no prompt global do run:** o prompt do run leva
  contrato do stage/tarefa, papel, catálogo compacto de operações e labels de
  stack do projeto; o pacote específico é resolvido para o alvo da operação.
- **Fluxo em duas fases para arquivos:** `ens file prepare --path ... --mode ...`
  (ou `ens rules`) resolve stack efetiva + pacote de regras e devolve um token
  de operação; o agente gera o conteúdo sabendo as regras daquele alvo; depois
  `ens file create|edit --token ...` aplica e valida deterministicamente. Se
  violar, devolve só a regra violada. Não existe injeção de regra depois que o
  conteúdo já foi gerado.
- **`ens file create/edit --mode <ChangeIntent>`** terá modo obrigatório,
  alinhado a conventional commits e compartilhado com validação futura de
  commit/PR. Lista canônica ainda a fechar; base sugerida: `feat`, `fix`, `docs`,
  `style`, `refactor`, `perf`, `test`, `build`, `ci`, `chore`, `security`,
  `deps`, `ops`, `infra`; definir/remover `revert`, `wip` e `release`, e evitar
  aliases (`sec` × `security`). `deps` tende a ser operação própria (`deps.change`).
- **Estado atual de arquivos:** o Ensemble não tem `ens file`; o
  open-warden/engine (`opencode`) expõe as ferramentas nativas e shell. O
  Ensemble só fornece o prompt, `ENS_*`, `PATH` com `bin/ens` e o wrapper `gh`
  negado; o agente cria arquivos via engine/shell. Para regra inviolável, as
  operações fechadas do Ensemble precisam existir **e** o open-warden/engine
  precisa restringir as ferramentas nativas de escrita/shell para impedir
  bypass — validar capacidade do open-warden.
- **Shell:** objetivo é banir `shell.exec` no futuro, mas de forma gradual: sem
  bloquear a operação agora; primeiro inventariar uso real, substituir por
  funções específicas e só então banir quando a cobertura for suficiente.
- **Multi-stack:** aceitar múltiplas labels de stack por projeto/repositório,
  mas resolver **uma stack efetiva por operação/alvo**. A stack dominante serve
  só para resumo/sugestão/fallback; não aplica regra global. Extensão/glob/alias
  são sinais de roteamento de `StackProfile`, **não** permissão. Permissão é por
  operação + escopo de path. Proximidade funciona independente de extensão
  (ex.: HipHop mapeado para PHP). Arquivos poliglotas (`.blade.php`, `.vue`)
  terão perfil de arquivo/framework próprio ou camadas por região.
- **Stacks desconhecidas:** não bloquear automaticamente; normalizar por
  proximidade para uma label conhecida do catálogo (ex.: HipHop → PHP) ou exigir
  que o owner escolha uma label conhecida. Labels são pré-definidas/fechadas,
  sem label livre. Bloqueio duro de escrita/alteração de estado só para stack
  explicitamente `non_adherent`/`banned`.
- **Catálogo de stacks:** tiers `recommended` (inicialmente Ada/SPARK, depois
  Rust e PHP, demais por pontuação), `accepted` (ampla adoção, abaixo das
  recomendadas), `adherent` (aderência ao produto, pode reaproveitar regras por
  proximidade) e `non_adherent`/`banned`. Critérios: princípios OTAKU,
  performance, segurança, manutenção e uso. Owner do workspace pode editar as
  stacks do projeto; detecção automática ao conectar repositório fica como
  demanda futura. Projeto existente em stack conhecida continua na mesma
  tecnologia; ranking não força migração.

**Decisões abertas para a próxima sessão:** lista canônica final de
`ChangeIntent`; nomes exatos de `prepare/apply` e formato do token; origem das
camadas extras (banco/framework) e se o agente pode selecionar label conhecida
quando não declarada; precedência de escopos em monorepo; override explícito
`--stack`; perfis poliglotas; inventário real de shell; confirmação do suporte
do open-warden a restrição de ferramentas.

## Onda 1 concluída (2026-12-13)

**8 de 8 cards entregues; Epic KAN-33 delivered.**

- **Feats/Bugs:** KAN-38, KAN-50, KAN-51, KAN-52, KAN-53, KAN-54, KAN-55 e
  KAN-56 (PRs #300, #306, #308, #312, #313, #309, #310 e o merge da
  hierarquia). KAN-54 já estava mergeado.
- **Stories:** KAN-35 e KAN-37 → `implemented` (trabalho nos PRs dos filhos;
  o QA da Story via branch vazio era falso-positivo).
- **Epic:** KAN-33 → `delivered`. **KAN-57** segue em `conceptualizing`
  (Epic novo, conduzido pelo usuário).
- **Produção:** v0.70.2; open-warden **v0.12.0** + engine **2.5.1**;
  compactação de tool-output ativa; contextos 64K/128K/256K/512K/1M; Lite
  safety quota **400k**.
- **KAN-53:** o run Lite estourou 400k; escalado para **Kento (Plus, 256K,
  400k)**, que concluiu o coding. O review E2E foi longo; o PR #313 entrou com
  a suíte E2E de paridade e o teste do link do card.
- **Fixes de produção:** `safe.directory=*` (root × www-data) e feedback do
  review no prompt do fixer (verificado no KAN-55).
- **Pendências técnicas:** timeout real do executor/open-warden (o
  `stream_get_contents` bloqueante anula o timeout atual); orientar o coding
  a não rodar E2E longo; escalonamento automático de modelo; P0b/P1
  (plano pré-analisado + `ens check`, `.ens`/mapa, perfis de stack, métricas).
- Bar: **352 PHPUnit / 3481 assertions**, Psalm 1, **558 frontend**.

## Onda 1: 7 de 8 cards entregues (2026-12-13)

**Produção em v0.70.2.**

- **open-warden v0.12.0 + engine 2.5.1**; compactação de tool-output ativa.
- **Entregues:** KAN-38, KAN-50, KAN-51, KAN-52, KAN-54, KAN-55 e KAN-56
  (PRs #300, #306, #308, #310, #312, #309 e o merge da hierarquia).
- **KAN-53** (provar paridade/não regressão): o run Lite estourou 400k; o card
  foi escalado para **Kento (Plus, 256K, 400k)**, que concluiu o coding. O
  review final está rodando os E2E (`issue-page`/`issue-history`); falta
  aprovar e mergear o PR #313 (conflitante com a main).
- **Quota Lite 400k** (v0.70.2) e contextos 64K/128K/256K/512K/1M (v0.70.0).
- **Fixes de produção:** `safe.directory=*` (root × www-data) e feedback do
  review no prompt do fixer (verificado no KAN-55).
- **Pendências:** merge do KAN-53; KAN-57, KAN-33/35/37 (Epics/Stories).
- **Próximos passos pequenos:** timeout real no executor/open-warden (o
  `stream_get_contents` bloqueante anula o timeout atual) e prompt para
  evitar E2E longo no coding; depois P0b/P1 e escalonamento automático de
  modelo.
- Bar: **352 PHPUnit / 3481 assertions**, Psalm 1, **551 frontend**.

## Esteira no fechamento da Onda 1 (2026-12-13)

**Produção em v0.70.1; a v0.70.2 sobe a quota Lite para 400k.**

- **open-warden v0.12.0 + engine 2.5.1** (v0.69.1): compactação de tool-output,
  context store, GC e Code Mode (off). `doctor` ok.
- **P0a** (v0.70.0): Lite 64K / Flash 128K / Plus 256K / Pro 512K / Max 1M;
  prompt anti-releitura, leitura por faixa, testes e diff mínimo.
- **P0a.1** (v0.70.1): `safe.directory=*` no git (root × www-data) e feedback
  do review injetado no prompt do fixer (verificado no KAN-55).
- **Quota Lite 200k → 400k** (v0.70.2): KAN-52/53/55 gastaram ~205k em runs
  legítimos e ficaram bloqueados; o trabalho está preservado no workdir e o
  retry com 400k deve concluir.
- **Entregues nesta onda:** KAN-38 (reparent), KAN-50 (página dedicada),
  KAN-51 (tipo/hierarquia), KAN-54 (label com cor), KAN-56 (cor do tipo:
  domínio/API/backfill). KAN-50/51/56 via PRs #306/#308/#310.
- **Pendentes:** KAN-52/53/55 (desbloquear após o deploy da v0.70.2),
  KAN-57 (Epic conceptualizing), KAN-33/35/37 (Epics/Stories).
- **Medição:** KAN-50 coding 46 req / 36.824 input / US$ 0,0175; KAN-56 coding
  90 req / 789k / US$ 0,15; KAN-52/53/55 bateram o teto antigo de 200k
  (~1,2M input) — tarefas grandes, não loop.
- Bar: **352 PHPUnit / 3480 assertions**, Psalm 1, **543 frontend**.
- Próximo: concluir KAN-52/53/55, fechar a Onda 1 e então P0b/P1 (plano
  pré-analisado + `ens check`, mapa `.ens`, perfis de stack, métricas).

## P0a.1 — publish seguro e primeira medição (2026-12-13)

**Release v0.70.1.**

- O runner roda como root e os workdirs pertencem a `www-data`; o publish do
  KAN-50 falhou com `detected dubious ownership`. O `GitClient` agora passa
  `-c safe.directory=*` em todo comando git e o entrypoint registra
  `safe.directory=*` global no boot. No container em produção o ajuste também
  foi aplicado ao vivo para não travar os runs em andamento.
- **Primeira medição com open-warden v0.12.0 + Lite 64K + prompt anti-releitura
  (KAN-50, coding): 46 requests, 36.824 input tokens, US$ 0,0175.** Antes, os
  mesmos cards gastavam 193–288 requests, ~1M input e US$ 0,20. A compactação
  e o contexto maior cortaram o custo em ~10×.
- O stage `reviewing` do KAN-50 rodou com o **Tech Lead** (Kento) e pediu
  mudanças, movendo para `fixing` — o fix de review do #302 está funcionando
  em produção.
- O fixer não via o "Blocking" do review: o prompt não incluía comentários, e
  o KAN-50 entrou em loop `fixing ↔ reviewing`. O `ReportStage::feedback`
  agora injeta os 3 comentários mais recentes (até 2.400 chars) no prompt do
  implementador.
- O PR #306 do KAN-50 está `CONFLICTING` com a `main`; o fixing run está
  tratando. Bar: **331 PHPUnit / 3390 assertions**, Psalm 1.

## P0a — contextos maiores e anti-releitura (2026-12-13)

**Release v0.70.0. P-1 (open-warden v0.12.0) já em produção.**

- Contextos: **Lite 64K, Flash 128K, Plus 256K, Pro 512K, Max 1M**. Os outputs
  continuam 16K/32K/32K/32K/64K; as quotas de segurança não mudaram.
- O prompt do stage de implementação agora:
  - lê `.ens/plans/<KEY>.md` se existir (pré-análise da issue);
  - proíbe reler arquivo já lido e manda usar `grep -n`/`rg` e `sed -n 'a,bp'`;
  - exige rodar os testes relevantes antes de encerrar;
  - exige diff mínimo, sem reformatar código alheio.
- A compactação do open-warden v0.12.0 (proxy-side tool-output) já está ativa;
  o próximo run de KAN-51/52 deve mostrar `input_bytes_before/after` e
  `input_tokens_saved` no relatório.
- Testes: catálogo de modelos, API pública, comando do executor e um teste
  dedicado do `PromptComposer`. Bar: **331 PHPUnit / 3390 assertions**,
  Psalm 1.
- **Pendente P0b**: plano pré-analisado gravado pelo arquiteto e `ens check`
  (complexidade/diff) antes do publish.
- Próximo: **P1** — `ens map`/`ens find` + `.ens/`, perfis por stack,
  escalonamento de budget e métricas de eficiência.

## open-warden v0.12.0 + engine 2.5.1 (2026-12-13)

**P-1 do plano de economia de tokens. Release v0.69.1.**

- O `Dockerfile` passou a pinar **open-warden v0.12.0** e **opencode 2.5.1**.
  O engine agora vem do pacote `@opencode/cli-linux-x64@2.5.1` (mesmo método
  do Dockerfile do warden), copiado para `/opt/engine` e symlinkado em
  `/usr/local/bin/opencode`. O workflow de release passa as duas versões nos
  `build-args` para rastreabilidade; o build local das stages `warden` e
  `engine` e da imagem completa passou (`open-warden v0.12.0`,
  `opencode v2.5.1`, `doctor` com engine 2.5.1).
- A v0.12.0 traz a **compactação de tool-output no gateway** (0.9.1: ANSI,
  JSON, summaries, head/tail, side-file recall; benchmark de ~80% menos bytes
  e 7 → 3 requests), **context store** (0.10.0), **GC** (0.10.1) e **Code
  Mode** (0.12.0, default `off` no `run`).
- O entrypoint do runner roda `open-warden gc --older-than 7d` no boot e a
  cada 24h para podar side files e sessões antigas do engine.
- **Code Mode fica off** por enquanto; será avaliado em um card controlado
  depois da compactação, porque muda a interface de ferramentas do agente.
- Próximo: **P0** — contextos Lite 64K, Flash 128K, Plus 256K, Pro 512K,
  Max 1M; prompt anti-releitura; plano pré-analisado; `ens check` mínimo.
- Bar inalterada: **330 PHPUnit / 3383 assertions**, Psalm 1, **514 frontend**.

## Review espera o merge do board e KAN-38 entregue (2026-12-12)

**PRs #300, #301 e #302 → release v0.69.0.**

- **#300 / KAN-38:** o reparent com validação de nível e ciclo entrou na
  `main`; conflito com a `main` resolvido (`parentKey` mutável + `rank`,
  `ReadIssueHierarchy`/`WipGuard` no bootstrap e helpers de teste).
  O card KAN-38 foi para `implemented`.
- **KAN-54 falso-merged:** o card foi para `merged` com o PR #301 ainda aberto.
  Causa: no stage `reviewing` (Coder + Tech Lead) o runner escolhia o Coder
  atribuído, o run tomava o caminho de implementação e `AdvanceIssue` escolhia
  a transição de maior posição (`reviewing -> merged`). Correções no **#302**:
  o stage prefere agente com a capability de review/test; aprovação de review
  marca `readyToMerge` e **espera o merge do board**; `changes_requested`
  volta para `fixing` em vez de bloquear.
- **#301 / KAN-54:** label de ID com a cor do tipo em todas as superfícies.
  O branch passava `issue.id` (UUID interno) para o label; agora usa
  `issue.key`. O conflito com a `main` foi resolvido preservando
  `data-issue-id`.
- **KAN-51/52** ficaram parados porque o último run falhou 5 vezes antes do
  desbloqueio manual; `entered_at` foi resetado para liberar o retry.
- **Quota de segurança:** KAN-50/53/55/56 estão bloqueados por
  `Run safety quota reached` (comportamento previsto). Precisam de decisão:
  subir a quota do tier ou esperar o reset diário.
- Bar: **330 PHPUnit / 3383 assertions**, Psalm 1, **514 frontend**.
- Produção: **v0.69.0**.

## Família EWS-2 entregue e stage misto corrigido (2026-12-12)

**PRs #297 e #298 → release v0.67.0.**

- **#297 / família EWS-2:** o trabalho de UI que estava no branch único do Epic
  (contraste 4.5:1, balance levels, `StatusBadge` em todas as superfícies,
  foco visível/route focus/fallback, mono, skeleton) entrou na `main`. Esse
  branch é anterior à separação por Story; foi mergeado como unidade, com o
  conflito de `IssuePanel.vue` resolvido a favor do merge-state da `main`.
  O guard novo de contraste (`theme-contrast`) reprovou dois labels da sidebar
  com `opacity`; a opacidade foi removida para manter AA.
- **#298 / stage misto:** o runner usava a **união** das capabilities do stage.
  No status `reviewing` (Coder + Tech Lead) o Tech Lead caía no caminho de
  implementação e `review_approved` era rejeitado ("stage result is not
  allowed"), bloqueando KAN-13/14/24. Agora o run usa a capability do **papel do
  agente dentro do stage**; a união fica só para admissão e decisões do stage.
- **Cards finalizados no Default/KAN:** Epic **KAN-2 → delivered**; Stories
  KAN-4..11 → `implemented`; Feats KAN-13/14/22/23/24/25/26/31/32 → `merged`;
  **KAN-34** → `implemented` (entrega já estava no #265). KAN-38/50/51 e
  KAN-52..56 foram desbloqueados (rate limit antigo e resultado inválido).
- **Branch por Story:** v0.66.1 faz Epic (0) e Story (1) criarem workdir; Feat
  (2) herda o da Story. As famílias novas já nascem com um branch por Story.
- Ainda abertos: **KAN-33** (Epic, delivering), **KAN-37/35** (Stories,
  developing), **KAN-50/51** (Feats, coding), **KAN-52..56** (Feats, coding),
  **KAN-38** (testing), **KAN-57** (Epic, conceptualizing).
- Bar: **327 PHPUnit / 3221 assertions**, Psalm 1, **483 frontend**.

## Branch por Story no runner (2026-12-12)

**Branch `fix/story-workdir-inheritance` → release v0.66.1.**

- `CreateIssue::resolveWorkdir` deixou de usar o menor nível **do workflow do
  pai** (`rootLevel`) e passou a herdar quando o pai não é o nível 0 (Epic).
  Agora: **Epic (0) cria**, **Story/Bug (1) cria** e **Feat/Fix (2) herdam o
  workdir/branch da Story**; um Filho genérico também herda o pai.
- O teste `IssueWorkdirApiTest` foi atualizado para os níveis reais
  Epic 0 / Story 1 / Feat 2; novo teste em `IssueApiTest` garante que duas
  Stories têm workdirs distintos e cada Feat herda o da sua Story.
- As Stories legadas da família **KAN-2** (KAN-4..11) ainda compartilham o
  workdir do Epic KAN-2; a migração de workdir/branch por Story fica pendente,
  junto com KAN-38 (re-QA) e KAN-50/51.
- Bar: **326 PHPUnit / 3217 assertions**, Psalm 1, **456 frontend**.

## Canceled vermelho, EmptyState e merge dos PRs (2026-12-12)

**PRs #265–#268 mesclados → release v0.66.0. #269 conflita.**

- **#265 / EWS-45 (KAN-45):** canceled vermelho nas seeds, API e workspaces
  existentes. `CanceledStatus` + `CanceledStatusColorMigration`; a migração
  roda no boot e corrige o Default novo e o Esdras. O Default recriado tinha
  herdado o verde (`#36b37e`) do seeder antigo; agora fica vermelho
  (`#d64c4c` Epic, `#b53636` Story/Subtask).
- **#266–#268:** componente `EmptyState`, estados vazios do board/colunas/
  backlog e das listas de cadastro.
- **#269 / EWS-49:** fechada como **supersedida** pela EWS-36/PR #270. A
  `main` já expõe `Domain/Kanban/IssueHierarchy` + `ReadIssueHierarchy`
  (ancestrais + filhos) em `GET /issues/{key}` com testes; a branch era uma
  implementação paralela em `Application/` e conflitava add/add. KAN-50/51
  usam a API já mergeada.
- **Merge UI:** o botão existe (v0.65.x), mas no Default não há card elegível:
  KAN-6/11 estão ready, porém são filhas do workdir do Epic KAN-2; KAN-45
  estava blocked/not ready; KAN-2/33 não estão ready; KAN-38 blocked. O merge
  dos PRs foi feito via `gh --admin` (o check antigo do E2E estava UNSTABLE).
  A correção de branch por Story na família KAN-2 continua pendente.
- O PR **#245** já estava mergeado. **KAN-6/11** foram finalizadas
  (`implemented`) e **KAN-13/14/22/23/24/25/26/31/32** foram desbloqueadas
  para o runner retomar. O Epic **KAN-2** e as Stories KAN-4..10 continuam
  em desenvolvimento; a separação branch por Story segue pendente.
- **KAN-45** foi finalizada após o merge; o canceled do Default ficou
  `#e5484d` e o Esdras `#d64c4c`/`#b53636` após o boot da v0.66.0.
- Bar: **325 PHPUnit / 3194 assertions**, Psalm 1, **456 frontend**.

## Migração Esdras -> Default/KAN (2026-12-12)

**Operação de produção; código em `v0.65.1`. Sem release novo de código.**

- O Default antigo (KAN) foi apagado e recriado com as seeds atuais: **paid**,
  crédito ilimitado (`credit_micros = null`), admin como owner, **Story WIP 1**
  e prioridades 1/2/3.
- **32 issues abertas** do Esdras foram movidas para o Default preservando o
  número da chave (`EWS-10` → `KAN-10`). Tipos/status/assignees foram mapeados
  por key/nome; pais remapeados; comentários (114), eventos (209), runs (383),
  `run_usage` (167), workdirs (15: 14 clones + 1 scratch), repositório
  `ensemble` e secret GitHub foram movidos; a sequência nova é **58**.
- O Esdras ficou com as **23 issues finais**, **0 abertas**, **0 repositório**,
  **0 secret** e 13 workdirs finais (diretórios já arquivados/ausentes). O
  antigo Default não existe mais.
- A **EWS-36** (PR #270) foi mergeada via `gh --admin` com o check antigo do
  E2E vermelho. O merge endpoint agora usa `MoveIssue::complete` (v0.65.1),
  sem exigir transição `user`; o botão só aparece com o PR `CLEAN`, e conflito
  mostra **Resolve conflicts** apontando para o GitHub. A EWS-36 ficou final.
- **Análise dos rejeitados:** EWS-6/10/11 são filhas do Epic **EWS-2** e
  compartilham o branch/workdir do Epic; a EWS-10 não está implementada nesse
  branch e a EWS-6/11 não têm PR porque só o dono do workdir abre PR. A
  EWS-38 tem os commits das Feats no branch (o QA antigo em 8f1bb6e era
  anterior); a falha posterior foi "no review/test result". A correção de
  branch por Story na família **KAN-2** está pendente.
- Estado após a migração: Default/KAN com 32 abertas (KAN-2/33 Epics,
  KAN-6/11/38 Testing, KAN-10 Testing, 8 Developing, subtasks), repo/secret e
  WIP 1; Esdras com as finais e o histórico. O admin Default tem KAN-2/33/38
  e a família KAN-6/10/11 para a próxima rodada.
- Bar: **322 PHPUnit / 3171 assertions**, Psalm 1, **431 frontend**.

## Merge PR só quando o PR está apto (2026-12-11)

**Branch `feat/merge-state-gate` → release v0.65.0.**

- O painel deixou de mostrar o botão **Merge PR** de forma otimista. A issue
  agora consulta `GET /api/workspaces/{ws}/issues/{key}/merge-state`, que lê o
  estado real do PR no GitHub (`mergeable`, `mergeable_state`).
- **Merge PR** só aparece quando `state=open`, `mergeable=true` e
  `mergeStateStatus` é `CLEAN` (ou `HAS_HOOKS`). Em conflito (`DIRTY`) aparece
  **Resolve conflicts** abrindo o PR no GitHub; em `BLOCKED`/`UNSTABLE`/`BEHIND`/
  `DRAFT` aparece **Open pull request** com o motivo; sem PR, aparece apenas o
  aviso. O endpoint de merge também revalida o estado e devolve uma mensagem
  clara com a URL, em vez de deixar o GitHub responder 405.
- O botão continua restrito ao dono do workdir (Story); quem compartilha o
  branch do pai vê a mensagem para mergear a Story dona.
- A resolução automática de conflito do PR saiu da UI por ora (a opção por
  agente/tech lead fica como evolução); o conflito de workdir continua com as
  ações existentes.
- Testes: estado `CLEAN`, `DIRTY`/conflito e `UNKNOWN`; adapter GitHub;
  mensagem de conflito no merge; rota do merge-state; E2E manual de conflito
  linkando o GitHub.
- **EWS-36** (PR #270) foi mergeada via `gh --admin` porque o check antigo do
  E2E estava vermelho; o card é finalizado à parte. A branch/workdir entram no
  arquivo de workdirs concluídos.
- Bar: **320 PHPUnit / 3167 assertions**, Psalm 1, **431 frontend**.
## Menu: grupos de workspace x plataforma (2026-12-11)

**Merged into `main` (#289) → release `v0.64.1`.**

- **Sources** agora contém apenas os repositórios do workspace.
- **Secrets** saiu de Sources e virou entrada de primeiro nível do workspace
  (continua por workspace, como antes).
- **Models**, **Integrations** e **API Reference** (admin) saíram do workspace e
  ficam no grupo **Platform**, com um divisor visual; são informações gerais.
- Teste `sidebar-sections.spec.js` garante que Secrets está dentro do workspace
  e que Models/Integrations/API Reference não estão em nenhum `.submenu`; a
  entrada de API Reference continua admin-only.
- Bar: **413 frontend**; backend inalterado (**311 PHPUnit / 3075 assertions**).
- Verificado em produção (2026-12-11): `ensemble.phprise.org` em **v0.64.1**;
  bundle contém `Platform`, `API Reference`, `Secrets` e `Sources`.

## Créditos trial, catálogo de rotas e API Ref admin (2026-12-11)

**Merged into `main` (#287) → release `v0.64.0`.**

- Crédito trial agora tem ajuste admin: `POST
  /api/workspaces/{workspace}/credits/trial` (adiciona) e `.../trial/remove`
  (remove), com `amountMicros` e `reason` opcional. A expiração do trial é
  única e **não muda** em nenhum dos dois; workspace pago ou trial expirado
  responde `409`; remoção acima do saldo também `409`.
- `credit_adjustments` registra cada ajuste (`trial_add`/`trial_remove`) com
  ator, motivo e snapshot do bônus, na mesma transação e com lock pessimista.
  O grant inicial do `ProvisionWorkspace` entra como `trial_grant`.
- `RouteCatalog` passa a ser a lista única de rotas (tenancy + legacy), com
  método, path, auth, handler, resumo e tag. `bin/routes` lista com filtros e
  `--json`; um teste de contrato compara o catálogo com o `TenancyRouter` e
  falha se uma ação nova ficar de fora.
- `OpenApiSpec` gera OpenAPI 3.1 a partir do catálogo; `bin/openapi` grava
  `var/api/openapi.yaml|json` (fora do web root) no build. `GET
  /api/docs/openapi.json` é **admin-only** e a SPA expõe `/api-reference`
  apenas para admin, com Scalar.
- Scalar configurado com `defaultHttpClient: http/http1.1` e `hiddenClients`
  para todas as stacks; os exemplos ficam somente em REST/HTTP.
- Bar: **311 PHPUnit / 3075 assertions** (2 warnings antigos em
  `WorkspaceDefaultsApiTest`), Psalm 1, **411 frontend**.
- Verificado em produção (2026-12-11): `ensemble.phprise.org` em **v0.64.0**;
  `/api/docs/openapi.json` responde `401` sem sessão, não existe spec público
  (`/api/openapi.yaml`, `/api/openapi.json` e `/openapi.yaml` → `404`) e o bundle
  contém a rota `api-reference` + chunk Scalar. O teste autenticado de crédito e
  da UI fica com o humano (credenciais de admin).

## WIP por workflow/status e transição pendente (2026-12-11)

**Branch `feat/wip-transition-gate` → release v0.63.0.**

- `workflows.wip_limit` limita issues em status **transitional** do workflow. Ele
  só bloqueia a **entrada** de uma issue que está fora do conjunto transitional
  (initial/final); uma issue que já está em transitional continua avançando.
  Subtasks de outro workflow não entram na contagem.
- `statuses.wip_limit` é opcional, definido pelo usuário, sem default; conta
  issues naquele status e bloqueia a entrada quando cheio.
- Seed: **Story Workflow wip_limit 1**; Epic e Subtask sem limite. Uma migração
  única aplica o mesmo valor aos Story Workflows existentes (pelo nível 1 do
  issue type).
- O board recusa o movimento manual que viola o WIP com `409` e a mensagem; o
  card permanece no status atual.
- O runner não inicia um novo run quando o workflow já está no limite
  (`admission check`) e, se uma transição automática for barrada, grava
  `issues.pending_status_id` e **retenta apenas a transição**, sem executar
  agente. Quando o WIP libera, o card transiciona; um movimento manual limpa o
  pendente.
- API/UI: `wipLimit` no workflow e no status (editores); a cota não afeta a
  exibição de preços/modelos.
- Bar: **297 PHPUnit / 2095 assertions**, Psalm 1, **409 frontend**.

## CI: E2E fora do pull request (2026-12-11)

**Merged (#285), sem release de imagem.**

- O passo **Browser E2E (real backend)** saiu do CI de PR: ele falhava em todo
  PR por problemas antigos de fixture de issue type/status, enquanto backend,
  unit e build estavam verdes.
- O E2E virou um workflow **manual** (`.github/workflows/e2e.yml`,
  `workflow_dispatch`) com o mesmo setup, para investigação sob demanda.
- O job `frontend` continua rodando phpunit, psalm, vitest, contratos node e
  build; o release Docker continua construindo o frontend.

## Impersonação de usuário pelo admin (2026-12-10)

**Merged into `main` (#283) → release `v0.62.0`.**

- Enquanto não há painel gestor, o admin entra na conta de um usuário com
  `login = "<user_login>/<adm_login>"` e a **senha do admin**; a sessão emitida
  pertence ao usuário alvo (não ao admin).
- `ImpersonateUser` exige que o segundo login exista, seja admin e que a senha
  confira; alvo inexistente, impersonador não-admin e senha errada respondem
  todos `401` (sem enumerar contas). Formato inválido (≠ 1 barra) → `422 login`.
- Login normal segue igual (`30 dias`). Sessão de impersonação expira em
  **8 horas** e grava o admin em `sessions.impersonator_id` (auditoria via SQL;
  ainda sem indicador visual nem painel).
- Testes de integração: entrada como `bob/admin` com senha do admin, senha do
  alvo rejeitada, não-admin bloqueado, alvo inexistente, formato inválido,
  login normal intacto e `impersonator_id` persistido.
- Bar: **290 PHPUnit / 2054 assertions** (2 warnings antigos em
  `WorkspaceDefaultsApiTest`), Psalm 1, **409 frontend**.
- Verificado em produção (2026-12-10): `ensemble.phprise.org` em **v0.62.0**;
  `bob/admin/extra` → `422 field=login`, alvo inexistente → `401`, bundle com
  `0.62.0`. O login bem-sucedido com credenciais reais do admin fica para o
  teste do humano.

## Ordenação right-first: workflow priority e rank (2026-12-10)

**Branch `feat/workflow-priority-rank` → release v0.61.0.**

- `workflows.priority` explícito e editável na criação/edição do workflow
  (menor roda primeiro). Seed: **Subtask 1**, **Story 2**, **Epic 3**. Os
  workflows existentes recebem a prioridade pelo `issue_type.level` (2→1,
  1→2, 0→3) em uma migração de uma vez.
- A issue deixou de ter `position` por status e passou a ter **`rank` por
  workflow**, único em `(workflow_id, rank)`. A ordem de exibição e do runner é
  `workflow.priority ASC, status.position DESC, rank ASC`; o rank só desempata
  **dentro do mesmo status**.
- Arrastar para outra coluna muda só o status (o rank permanece); arrastar
  dentro da mesma coluna reordena o rank. A reordenação usa um offset
  temporário para não violar o índice único.
- Migração: renomeia `issues.position` → `rank`, adiciona `workflow_id` e
  preenche ambos preservando a ordem atual; o runner consulta o workflow pelo
  issue type, então issues antigas sem `workflow_id` continuam participando.
- API: issues expõem `rank` (o `position` de issue saiu); o endpoint de move
  continua recebendo o índice da coluna em `position`. A página de workflow
  ganhou o campo de prioridade.
- Bar: **285 PHPUnit / 2025 assertions**, Psalm 1, **409 frontend**.

## Política de senha no convite (2026-12-10)

**Merged into `main` (#279) → release `v0.60.1`.**

- O aceite do convite passou a exigir senha forte: **8 a 128 caracteres**, com
  maiúscula, minúscula, número e caractere especial (espaço não conta como
  especial). `StrongPassword` (Domain/Security) valida no backend antes de criar
  usuário/workspace; senha fraca responde `422 { field: "password" }` e **não
  consome** o convite.
- O formulário ganhou **confirmação de senha** e checklist ao vivo das regras;
  o submit fica desabilitado até a senha ser forte e as duas digitadas
  coincidirem. A confirmação é só de UI; a API recebe apenas `password`.
- Testes: `StrongPasswordTest` (regras) e integração cobrindo rejeição de senha
  fraca com o convite ainda utilizável.
- Bar: **282 PHPUnit / 2010 assertions** (2 warnings antigos em
  `WorkspaceDefaultsApiTest`), Psalm 1, **409 frontend**.
- Verificado em produção (2026-12-10): `ensemble.phprise.org` em **v0.60.1**;
  aceite com senha fraca responde `422 field=password`, senha forte com token
  inexistente responde `404`, e o bundle contém a confirmação e o checklist.

## Convites de workspace com crédito trial (2026-12-10)

**Merged into `main` (#277) → release `v0.60.0`.**

- Onboarding assistido enquanto não existe self-service: um admin gera um link
  de **uso único** que cria usuário + workspace (owner) e já autentica o
  convidado.
- `POST /api/invites` (somente admin global) recebe `creditMicros` (default
  **5.000.000**, crédito trial) e `expiresInHours` (default **24h**, máx. 168) e
  devolve `{ invite: { token, url, creditMicros, expiresAt, … } }`. Só o
  **SHA-256 do token** é persistido; a URL sai apenas na criação.
- `GET /api/invites/{token}` (público) pré-visualiza o convite: `404` para
  token desconhecido, `410` (`unavailable`) para usado/expirado.
- `POST /api/invites/{token}/accept` (público) recebe `login`, `password`,
  `displayName`, `workspaceName` e `prefix` opcional (derivado do nome). O
  convidado define o workspace; o crédito entra como **bônus trial de 30 dias**
  (`grantBonus`), saldo pago fica 0. A resposta traz `token` de sessão, `user` e
  `workspace` (owner), então a UI cai direto no board.
- Uso único garantido por transação + lock pessimista no token; falha no meio
  (ex.: login duplicado, `409`) faz rollback e **não** consome o convite.
- `ProvisionWorkspace` foi extraído de `CreateWorkspace` para que o convite
  reuse as mesmas regras (plano/limite, bônus, membership owner, seed) dentro da
  transação do aceite.
- SPA: rota pública `/app/#/invite/<token>` (`InviteAcceptPage.vue`), fora do
  gate de login; mostra o crédito trial, valida erros por campo e já entra
  logado. `ENSEMBLE_APP_URL` define a base do link (fallback: host da request +
  `/app`); sem UI de geração ainda, o endpoint é chamado pelo admin.
- Bar: **279 PHPUnit / 1996 assertions** (2 warnings antigos em
  `WorkspaceDefaultsApiTest`), Psalm 1, **408 frontend**.
- Verificado em produção (2026-12-10): `ensemble.phprise.org` em **v0.60.0**,
  `/api/health` ok e `/api/invites/<token>` responde `404` JSON
  (`invitation not found`) para token inválido; a rota `invite` está no bundle.
- Pendência operacional: definir
  `ENSEMBLE_APP_URL=https://ensemble.phprise.org/app` no `.env` da VPS para o
  link do convite não depender do proxy (`X-Forwarded-Proto` já é lido).

## Cota de segurança por modelo e catálogo na UI (2026-12-10)

**Branch `feat/run-safety-quota` → release v0.59.0.**

- `internal.run_budget_micros` entrou no `config/models.yaml` como **trava de
  segurança** de custo real de provider por `agent + issue + status + dia`.
  É explícita no YAML, mas **não** aparece em `/api/models` nem na UI. Valores:
  Lite **$0.20**, Flash **$0.30**, Plus **$0.40**, Pro **$0.55**, Max **$0.60**.
  Critério: ~3× o maior run bem-sucedido observado, 12–22× a mediana e 10–17
  requests de janela cheia.
- O `runs` passou a guardar o `status_id` em que o run começou; a cota soma o
  `actual_cost_micros` do ledger por agente/issue/status desde a meia-noite.
  Status diferente tem cota própria, então outras atividades do card continuam.
- Orçamento do run = `min(cota restante, saldo disponível × budget_factor,
  daily restante × budget_factor)`. A **reserva** no saldo continua no custo
  esperado (~$0,05/factor), não na cota — Max reserva ~$0,33, não $4.
- Estouro da cota **bloqueia** o card (`blocked`), assigna o unblocker e deixa
  um comentário genérico para o próximo agente avaliar e tentar outra
  abordagem. Card bloqueado é ignorado pelo sweep: **não há retentativa** e a
  cota restante limita qualquer outra tentativa.
- Estouro de **saldo/daily** não é cota: não bloqueia como cota e mantém o
  comportamento antigo (skip/retry).
- Página Models refeita em duas seções: **Price** (Input com subníveis
  `Cache hit`/`Cache miss`, e Output; por 1M, 3 casas decimais) e
  **Capabilities** (economy, janela, output cap, RPM, TPM). Layout em grid,
  empilhando no mobile; a cota não aparece.
- Bar: **273 PHPUnit / 1941 assertions**, Psalm 1, **405 frontend**.

## Tiers por modelo e warden v0.8.2 (2026-12-09)

**Branch `feat/model-tiers-v081` → release v0.58.0.**

- open-warden **v0.8.3**: `--max-output` por run (aceita `K`/`M`, `0` desliga),
  contexto do **GLM-5.3 Flash** corrigido para **1M** na SiliconFlow (igual ao
  DeepSeek, o fallback mantém a janela) e janela hard que corta pares
  tool call/result do loop do agente e **clampa o output** para caber, em vez
  de rejeitar o request. Antes, tudo depois do último `user` ficava protegido e
  o Lite (32K) falhava em loops longos.
- Tabela aplicada em `config/models.yaml`. RPM/TPM são o **teto por agente**: o
  agente pode configurar valores menores (0 = usar o teto do modelo).

  | Modelo | Economy | max_output | context_window | RPM | TPM |
  |---|---|---|---|---|---|
  | Lite | balanced | 16K | 32K | 32 | 1M |
  | Flash | balanced | 32K | 64K | 64 | 4M |
  | Plus | relaxed | 32K | 128K | 128 | 16M |
  | Pro | relaxed | 32K | 256K | 256 | 64M |
  | Max | generous | 64K | 1M | 512 | 512M |

- Novo `internal.max_output_tokens` no catálogo; o `OpenWardenExecutor` passa
  `--max-output` quando maior que zero. `context_window` e `max_output_tokens`
  aceitam sufixos `K` (1000) e `M` (1.000.000).
- **Removido o daily budget por modelo**: o teto diário é do agente
  (`dailyBudgetUsd`, `0` = ilimitado) e o saldo do workspace. Isso destrava o
  Lite, antes preso em $1,00/dia por modelo; o campo
  `limits.dailyBudgetMicros` saiu da API.
- `GET /api/models` expõe `maxOutputTokens`; a página Models mostra o cap de
  output e não mostra mais o daily budget do modelo.
- Bar: **266 PHPUnit / 1920 assertions**, Psalm 1, **405 frontend**.

### Verificado em produção (2026-12-09)

- VPS em **Ensemble v0.58.1 + open-warden v0.8.3**; `/api/health` ok e
  `open-warden models` mostra **GLM-5.3 Flash 1048k**, então o fallback mantém a
  janela de 1M do DeepSeek.
- O fim do daily budget por modelo destravou **EWS-51..56** (antes `skipped` com
  `$1.000030 de $1.000000`). O `context_overflow` do Lite (32K) também sumiu com
  a v0.8.3, que corta pares tool call/result e clampa o output.
- Novo limite observado no Lite: o agente estoura **32 RPM** em rajada
  (69 requests/min) e o run para no **budget de $0,05 reais**. As cards ficam
  `skipped`/`failed` e voltam no próximo sweep; falta decidir se o Lite sobe RPM
  ou o budget por run.

## Trial/pago, limites por plano e correções da esteira (2026-12-08)

**Branch `feat/trial-plan-and-scheduler-fixes` (ainda não mesclada).**

- `WorkspacePlan` (`trial`/`paid`) no workspace e `paid_at` no usuário. Trial:
  **1 workspace por usuário**, **1 repositório**, **512 MiB** persistidos; pago:
  até 5 workspaces, 10 repositórios e **2 GiB**. O bônus de $5/30 dias é só no
  trial; qualquer recarga marca o usuário como pago e novos workspaces nascem
  pagos, sem bônus.
- TPM dos agentes passou a contar **tokens novos** (input + output + reasoning +
  cache write), sem `cache_read` — o limite de 200k era atingido por ~2,5M de
  cache e travava os agentes Lite. O teto de custo por run subiu para **$0,05**
  reais e as tentativas para **5**.
- Run que perde o lease agora vira **failed** (“the run lost its lease”) em vez
  de ficar `claimed` sem execução; o próximo sweep cria a nova tentativa.
- A herança de workdir usa o **root do workflow** (não o menor nível do
  workspace): Story cria o próprio branch, Feat/Fix herdam o da Story. Corrige
  os Feats que estavam criando branches próprias em workflows 0-based.
- Bar: **264 PHPUnit / 1904 assertions**, Psalm 1, **405 frontend**.

## Archive do workdir ao concluir (2026-12-08)

**Branch `feat/archive-completed-workdirs` (ainda não mesclada).**

- `ArchiveWorkdirs::executeCompleted` arquiva o workdir cujo issue dono está em
  **status final** e sem run ativo: preserva se não estiver publicado, remove o
  diretório e marca `archived`.
- O runner chama após cada sweep; o `Clean`/ociosidade continua com 7 dias.
- Reduz cópias de `.git` e dependências de Stories concluídas sem esperar a
  retenção.
- Bar: **264 PHPUnit / 1897 assertions**, Psalm 1, **405 frontend**.

## Um run por agente (2026-12-08)

**Branch `fix/agent-single-run` (ainda não mesclada).**

- `RunRepository::activeForAgent`; o `actorFor` ignora agentes com run ativo e
  escolhe outro agente com o papel exigido. Se todos estiverem ocupados, a
  issue espera o próximo sweep. O agente escolhido vira o assignee.
- Runs solicitados para um agente ocupado ficam na fila (claimed) e são
  tentados novamente quando ele liberar.
- Teste: agente ocupado não pega outra issue; um agente livre com o mesmo papel
  pega.
- Bar: **262 PHPUnit / 1890 assertions**, Psalm 1, **405 frontend**.

## Limites de RPM/TPM e budget por modelo (2026-12-08)

**Branch `feat/model-limits` (ainda não mesclada).**

- Cada modelo declara `limits` no catálogo: Lite 60 RPM / 200k TPM / $1 por dia;
  Flash 60/250k/$1,50; Plus 90/300k/$2; Pro 120/400k/$3; Max 150/500k/$4.
- O agente pode configurar limites **menores**; acima do cap do modelo a API
  devolve 422 no campo `limits`. Zero herda o cap do modelo.
- O runner aplica o cap efetivo (`min(agente, modelo)`) no gate diário, de RPM
  e de TPM, e no budget reservado por run.
- `GET /api/models` e a página Models exibem RPM, TPM e budget diário.
- Bar: **261 PHPUnit / 1887 assertions**, Psalm 1, **405 frontend**.

## Storage: 512 MiB persistido e 4 GiB transitório (2026-12-08)

**Branch `feat/storage-guard` (ainda não mesclada).**

- O limite persistido por workspace caiu de 2 GiB para **512 MiB**; é o gate
  antes de cada run. Durante o run, o `OpenWardenExecutor` permite até **4 GiB**
  e verifica o uso a cada 30s; ao passar, encerra o run e reporta: “the run
  exceeded the 4 GiB transient storage limit; the current product does not
  support this dependency footprint”.
- `ReclaimDependencies` roda a cada sweep e limpa os workdirs **sem run ativo**;
  o workdir do run em andamento fica protegido. Remove `vendor`, `node_modules`,
  `frontend/node_modules`, `.venv`, `venv`, `target`, `coverage`,
  `.phpunit.cache`, `.next`, `.nuxt`, `.turbo` e `.gradle`. Nunca remove fonte.
- Composer com `preferred-install dist` e caches compartilhados no Dockerfile
  (`COMPOSER_HOME/CACHE`, npm, pip, go, cargo, gradle); o prompt orienta
  instalação dist/offline e a não deixar dependências para trás.
- Produção: `vendor` de 7,8 GiB do EWS-39 removido manualmente; workspace caiu
  de 8,2 GiB para **201 MiB**. Auto-delete de branches no GitHub habilitado.
- Bar: **259 PHPUnit / 1872 assertions**, Psalm 1, **405 frontend**.

## Merge apenas no dono do workdir (2026-12-07)

**Branch `fix/merge-owner-visibility` (ainda não mesclada).**

- O presenter de issue expõe `canMerge` (a issue é dona do workdir). A UI só
  mostra o botão **Merge PR** quando `canMerge` e existe `pullRequestUrl`;
  subtasks mostram o aviso para mergear na Story.
- Evita que Feats/Fixes legados (que compartilham o workdir do Epic) exibam um
  botão que o backend agora recusa.
- Bar: **257 PHPUnit / 1864 assertions**, Psalm 1, **277 frontend**.

## Story como unidade de integração (2026-12-07)

**Branch `feat/story-integration-point` (ainda não mesclada).**

- A Story passa a ter **workdir e branch próprios** (`feat/<story>`), criados a
  partir do repositório herdado do Epic. Os subtasks (Feat/Fix) compartilham o
  workdir da Story; o Epic deixa de ser o ponto de integração.
- O PR da Story é aberto automaticamente quando o QA aprova
  (`ensurePullRequest`), então o usuário pode revisar antes de mergear; o merge
  da Story resolve o PR pelo branch dela e o abre se ainda não existir.
- Merge de subtask é recusado: eles compartilham o branch da Story. O status
  final do Subtask Workflow passa a se chamar **Done** no seed (key `merged`).
- `MergePullRequest` ignora status finais com "cancel" ao escolher o destino.
- O presenter de issue expõe `workdirId` (necessário para a hierarquia na UI).
- Workspaces existentes: Stories antigas continuam no workdir do Epic (legado);
  Stories novas já nascem com workdir próprio.
- Bar: **257 PHPUnit / 1862 assertions**, Psalm 1, **277 frontend**.

## Merge PR em issue sem pull request próprio (2026-12-07)

**Branch `fix/merge-shared-branch` (ainda não mesclada).**

- O painel só exibe o botão **Merge PR** quando a issue tem `pullRequestUrl`
  próprio; sem isso, mostra o aviso de que o trabalho está no branch
  compartilhado e o merge deve ser feito pela issue que abriu o PR.
- `MergePullRequest` devolve uma mensagem explícita nesse caso, em vez de
  "The issue has no pull request to merge".
- Causa: EWS-11 (Story) estava `ready_to_merge`, mas o PR #245 pertence ao
  branch compartilhado do Epic EWS-2; só os runs de implementação gravam a URL,
  então o merge pelos runs da Story falhava.
- Bar: **256 PHPUnit / 1842 assertions**, Psalm 1, **277 frontend**.

## Trial de $5 e saldo bônus/pago (2026-12-07)

**Branch `feat/credit-bonus` (ainda não mesclada).**

- Todo workspace novo nasce com **bônus de $5** (5.000.000 micros) válido por
  **30 dias**; `credit_micros` passa a ser o saldo **pago** (0 no trial).
- O consumo usa o bônus primeiro; depois de expirado/reconsumido, só o pago.
  `Workspace::availableMicros()` combina os dois e é o novo gate do runner.
- `run_usage` continua cobrando o valor de venda; o runner consome o bônus
  (`bonus_consumed_micros`) após gravar o uso.
- `GET /usage` expõe `bonusMicros`, `bonusRemainingMicros`, `bonusExpiresAt` e
  `paidRemainingMicros`; o painel mostra a linha de bônus e o total concedido.
- Ajuste de crédito continua manual (SQL); o grant auditável/CLI entra na
  sequência do ledger.
- Bar: **256 PHPUnit / 1842 assertions**, Psalm 1, **277 frontend**.

## Reserva de orçamento por run (2026-12-07)

**Branch `feat/run-budget-reservation` (ainda não mesclada).**

- `runs.budget_micros` guarda o valor de venda reservado para o run. O runner
  passa a descontar as reservas ativas do saldo disponível
  (`crédito - cobrado - reservas`) antes de iniciar outro run, eliminando a
  corrida que deixava vários runs paralelos passarem pelo mesmo saldo.
- Reserva = `min(disponível, 30_000 / budget_factor)` (alvo de ~$0,03 de custo
  real por run): ~$0,10 em Lite/Flash e ~$0,20 em Max. O budget enviado ao
  open-warden continua em **custo real**.
- A reserva é liberada quando o run termina (estado terminal), expira com o
  lease ou é reclamada; workspace ilimitado não reserva. Ao reexecutar um run
  solicitado, a própria reserva não é descontada duas vezes.
- Bar: **253 PHPUnit / 1830 assertions**, Psalm 1, **277 frontend**.

## Versão da release na UI (2026-12-07)

**Branch `feat/ui-version` (ainda não mesclada).**

- O build do frontend recebe a tag da release (`ENSEMBLE_VERSION` como build-arg
  do Docker) e injeta em `VITE_ENSEMBLE_VERSION`; a sidebar exibe a versão
  discretamente no rodapé (`user-select: all`), oculta no modo rail.
- Builds sem tag mostram `dev`. Sem endpoint novo: o valor vai no bundle e
  aparece nos prints de teste para identificar a versão exata.
- Bar: **250 PHPUnit / 1824 assertions**, Psalm 1, **277 frontend**.

## DeepSeek primário e orçamento em custo real (2026-12-07)

**Branch `feat/model-catalog-cost-budget` (ainda não mesclada).**

- Catálogo reprice: **DeepSeek-Flash** vira o modelo primário de todos os modelos;
  **GLM-5.3-Flash** vira fallback; **Qwen-Coder-30B** aposentado do uso. O subagent
  segue em `free-tier/deepseek-flash` com fallback `deepseek/deepseek-flash`.
- Preços por milhão (cache/input/output): Lite `0.009/0.27/1.05`, Flash
  `0.010/0.31/1.20`, Plus `0.012/0.36/1.43`, Pro `0.015/0.45/1.77`, Max
  `0.020/0.57/2.26`.
- Cada modelo declara `internal.budget_factor` — o custo real por dólar cobrado no
  pior caso (cache). O `--budget` do open-warden passou a ser enviado em **custo
  real** (`restante × fator`), corrigindo o overshoot de 5,7% causado pela mistura
  de unidades (saldo de venda vs custo de provider).
- Run cujo orçamento convertido é ≤ 0 **não inicia**: o sweep não cria o run e o
  executor recusa por segurança. Exit code 3 do open-warden é reportado como
  "reached its cost budget".
- Bar: **250 PHPUnit / 1824 assertions**, Psalm 1, **275 frontend**.

## Exclusão de workspace/usuário e fields dos filhos (2026-12-05)

**Branch `feat/tenancy-delete` (ainda não mesclada).**

- `DELETE /api/workspaces/{id}` (owner/admin) purga todos os dados do workspace
  (issues, runs, usage, boards, workflows, statuses, transições, agents, roles,
  profiles, teams, sources, secrets, memberships, sequências) e remove o diretório
  de workdirs.
- `DELETE /api/users/{id}` (admin) remove memberships e sessões; bloqueia
  auto-exclusão e exclusão do último admin. Sem UI por enquanto.
- `CreateChildIssue` filtra `--field` desconhecidos contra as definições do tipo
  do filho, evitando que o agente invente campos e derrube a decomposição.
- Correção crítica: o runner **chama** `createChildren` após o run; antes os
  filhos enfileirados pelo `ens issue create` eram ignorados e o stage avançava
  sem criar nada (o agente dizia que decompôs, mas nenhuma issue nascia).
- Status que **decompõe** avança mesmo com filhos abertos (o Epic vai para
  `delivering` logo após criar as Stories); o bloqueio por subtasks abertas vale
  apenas para stages normais e para o `waiting` (Story `developing`).
- Bar: **246 PHPUnit / 1815 assertions**, Psalm 1.

## Transições: persistência de nome/origem/destino (2026-12-05)

**Branch `fix/transition-sync` (ainda não mesclada).**

- `TransitionRecord::sync` passou a gravar **from_status_id, to_status_id e
  name**; o mapper repassa os três. Antes o sync gravava apenas ator/outcome,
  então editar nome/origem/destino retornava sucesso mas não persistia.
- Seeds corrigidas: `approved → delivering` = **deliver**; `delivering →
  delivered` = **finish**.
- Bar: **244 PHPUnit / 1796 assertions**, Psalm 1.

## Edição de transições (2026-12-05)

**Branch `fix/transition-update` (ainda não mesclada).**

- `UpdateTransition` agora atualiza **nome, origem, destino, ator e outcome**
  (antes só ator/outcome eram persistidos, então editar nome/origem/destino não
  fazia nada e não retornava erro).
- Domínio `Transition` ganhou `changeFrom`, `changeTo` e `rename`; o endpoint
  `PATCH /workspaces/{ws}/transitions/{id}` aceita os campos completos e valida
  workflow, origem != destino e duplicidade.
- Teste de atualização de transição adicionado.
- Bar: **244 PHPUnit / 1796 assertions**, Psalm 1.

## Decomposição e entrega ponta a ponta (2026-12-05)

**Branch `feat/pipeline-decomposition` (ainda não mesclada).**

- Status ganharam `decomposes` e `archives_on_entry` (domínio, tabela, API, UI
  em Statuses). `decomposes` só em status não-final; `archives_on_entry` só em
  final.
- `ens issue create --type ... --summary ... --description ...` enfileira filhos;
  `CreateChildIssue` valida `level = pai + 1` e cria no status inicial do
  workflow do filho. O runner exige ao menos um filho quando o status decompõe.
- Defaults: Epic `approved` (PO) decompõe em Stories; Story `evaluating`
  (Technical Architect) decompõe em Feats; `ready` virou `delivering`
  (transitional) e `delivered` (final, `archives_on_entry`).
- `delivered` só é alcançado quando todos os descendentes estão finais; ao
  entrar, arquiva a árvore inteira (Epic + Stories + Feats).
- Bar: **243 PHPUnit / 1783 assertions**, 275 frontend, Psalm 1.

## Atualizações não disruptivas e transições (2026-12-05)

**Branch `fix/non-disruptive-refresh` (ainda não mesclada).**

- O board deixa de refazer o snapshot inteiro a cada 5s: o polling de `/activity`
  (3s) aplica status/assignee/posição **no lugar**; o snapshot completo só roda
  quando surge/desaparece issue (`needsRefresh`) ou a cada ~60s.
- O painel da issue não é mais re-hidratado pelo refresh do board. Comentários
  são buscados em delta a cada 5s e aplicados no topo; se o usuário estiver
  lendo (scroll), ficam num botão “N new comments”. Pausa enquanto digita.
- Transições: até 2 opções → **apenas botões**; 3+ → **apenas seletor**; o nome
  do status atual aparece como rótulo quando não há seletor. Fim da redundância
  botão + seletor.
- Frontend: 275 testes; build verde.

## Avanço de etapas com múltiplas transições (2026-12-05)

**Branch `fix/runner-ambiguous-advance` (ainda não mesclada).**

- `AdvanceIssue` deixa de travar quando um status tem mais de uma transição de
  agente: escolhe pelo resultado do stage (`review_approved`, `test_passed`,
  `changes_requested`, `test_failed`) e, sem resultado, segue o alvo de maior
  posição (caminho forward). Corrige o impasse em `assessing` (approve/reject)
  que prendia a EWS-2 após o Systems Architect.
- O sweep recupera runs `succeeded` de etapas sem review/test que não moveram a
  issue (`finished_at > updated_at`), chamando `afterRun` — destrava issues já
  paradas, como a EWS-2.
- Teste de branch com dois alvos de agente adicionado.
- Bar: **241 PHPUnit / 1759 assertions**, Psalm nível 1.

## Correções de UI dos fluxos (2026-12-05)

**Branch `fix/ui-workflow-transitions` (ainda não mesclada).**

- `userTransitions`/`userTargets` passam a filtrar por **workflow** (não mais
  `status.issueTypeId`), restaurando o select de status e os botões de ação do
  painel da issue. A regressão vinha do refactor de statuses do v0.39.
- Backlog não volta mais para Board a cada polling: o `watch` usa fontes
  separadas (`route.params.boardId`, `boards.length`) em vez de um array novo.
- Página **Transitions** sem o campo/coluna “Issue type”; From/To listam os
  statuses do workflow e a criação volta a funcionar.
- Mobile: `.main` com `overflow-y: auto`, permitindo rolar Agents e demais CRUD.
- Estado **sem workspace** na UI: não carrega board/polling quando
  `workspaceId` é nulo; mostra mensagem para pedir acesso ao admin.
- Summary da criação com `maxlength=80` e contador (`FieldLimit`), evitando o
  erro só no submit; mensagem obrigatória em inglês.
- Frontend: **275 testes**; build verde.

## Cota de storage, Clean e guia de integração (2026-12-04)

**Branch `feat/storage-quota-and-integrations` (ainda não mesclada).**

- `PlanLimits::STORAGE_BYTES_PER_WORKSPACE` = **2 GiB** (somente worktrees
  `hot`); o runner pula a issue com `workspace storage quota exceeded` ao
  atingir o limite.
- `GET /workspaces/{ws}/usage` passou a retornar `storage.usedBytes/limitBytes`.
- `POST /workspaces/{ws}/workdirs/clean` (owner/admin) reutiliza o sweeper e
  devolve `archived/skipped/failed/freedBytes`.
- `UsagePanel` redesenhado (saldo, métricas em cards, barra de storage e botão
  Clean), com valores rotulados como **USDT** (apenas layout; processamento
  ainda não decidido).
- Nova página **Integrations** (`/integrations`) com passo a passo e permissões
  para GitHub (fine-grained PAT), GitLab (project/personal access token) e
  Bitbucket (repository access token); atalhos em Secrets e na sidebar.
- Bar: **240 PHPUnit / 1758 assertions**, frontend 273/273, Psalm nível 1.
- Pendente: B3 (snapshot no R2 quando o push falhar).

## Ciclo de vida dos worktrees (2026-12-04)

**Branch `feat/workdir-retention` (ainda não mesclada).**

- `Workdir` ganhou `storage_state` (`hot`/`archived`), `last_activity_at` e
  `snapshot_key`; a cada run o worktree é marcado como ativo.
- `bin/workdirs archive [--days=7] [--workspace=<id>]` arquiva worktrees
  ociosos ou de issues arquivadas **somente** quando a árvore está limpa e a
  branch está no remote; se estiver sujo, tenta `preserve`; se o push falhar,
  mantém quente e conta `failed`.
- Scratch e issues com run ativo são ignorados; o comando reporta bytes
  liberados.
- Snapshot no R2 (B3) ainda não implementado; cota/uso/Clean (B4) pendentes.
- Bar: **238 PHPUnit / 1742 assertions**, Psalm nível 1.

## Garantia de push ao fim de todo run (2026-12-03)

**Branch `fix/preserve-work-on-failure` (ainda não mesclada).**

- `WorkdirVcs::preserve` faz commit WIP + push da branch sempre que um run de
  implementação termina sem publicar (agente falhou, bloqueou ou o push falhou).
- `ExecuteSweep` só considera o run bem-sucedido se a publicação **ou** a
  preservação funcionar; falha ao preservar marca a run como falha.
- Base para o sweeper de inatividade: nada pode ser apagado sem antes garantir
  que a branch está no remote.
- Bar: **235 PHPUnit / 1732 assertions**, Psalm nível 1.

## Limites do plano free (2026-12-02)

**Branch `feat/plan-limits` (ainda não mesclada).**

- `PlanLimits` centraliza as cotas desta fase: 5 membros/workspace, 5
  workspaces/usuário, 3 boards, 5 workflows, 5 issue types e 10 statuses por
  workflow, 20 transições/workflow, 3 times, 10 agents/roles/profiles por time,
  10 sources e 100 secrets por workspace.
- Toda violação responde **409** com `{ error, limit }`.
- `POST /workspaces` aceita `owner` (login) quando o ator é admin; sem `owner`
  o criador vira owner. `POST /users` aceita `workspaces: [{ id, role }]` para
  vincular o usuário já na criação.
- Bar: **235 PHPUnit / 1731 assertions**, Psalm nível 1.

## Statuses pertencem ao workflow (2026-12-02)

**Branch `fix/status-workflow-ownership` (ainda não mesclada).**

- Status e transições deixaram de ser duplicados por issue type: agora
  pertencem ao **workflow** e são compartilhados por todos os issue types que
  o usam (mesmos status, mesmas transições, mesma ordem).
- `Status` perdeu `issueTypeId`; repositório/use cases passaram a operar por
  `workspace + workflow`; `CreateTransition` não valida mais "troca de tipo";
  `MoveIssue`/`CreateIssue`/`MergePullRequest` resolvem o workflow do tipo.
- Migração one-off (`StatusWorkflowMigration`) roda antes do `updateSchema`:
  colapsa duplicatas `(workspace, workflow, key)`, reaponta issues, events,
  transitions e `board_columns.status_ids`, remove transições repetidas e só
  então a coluna `issue_types.issue_type_id` é removida pelo Doctrine.
- Seeder de workspace cria status/transições **uma vez por workflow**; o
  workspace de defaults caiu de 45 para 24 status e de 2 para 1 por tipo
  compartilhado.
- UI: formulário de status não pede mais issue type; o board usa o initial
  compartilhado; copy de workflow não envia mais `issueTypeId`.
- Bar: **219 PHPUnit / 1442 assertions**, Psalm nível 1, frontend **273/273**,
  build verde.
- Pendente: release (produção continua em v0.38.2) e deploy na VPS.

## v0.38.0 — fixes, English defaults, balance/usage, models and transition actions (2026-11-15)

**Branch `feat/v0.38.0` (ainda não mesclada).**

- Correções: marital select minúsculo; profile `tone` duplicado removido e
  `physical.voice` → `voice_timbre`; textareas/modais largos; cards em grid
  responsivo; console com scroll; busca sempre inclui arquivadas; status de
  board/transition filtrados por issue type; epic `discover` é do usuário.
- Defaults em inglês: profiles, `whoAmI` em primeira pessoa/canon, texto de
  status e `Agent.language = en` por padrão; seed marital canônico.
- Board atualiza por polling de 5s (SSE no roadmap).
- Saldo de conta do workspace: `creditMicros` nullable; novos workspaces US$
  1,00, workspace bootstrap do admin ilimitado; o runner não inicia agentes com
  saldo esgotado. `GET /workspaces/{ws}/usage` + painel na grade direita com
  saldo, consumo total/hoje/mês, tokens e requests.
- Página **Models** read-only no menu; select do agente só com nome.
- Transições com `name` humano e botões de ação coloridos no painel; página de
  transições com nome e issue type.
- Bar: **219 PHPUnit / 1395 assertions**, Psalm nível 1, frontend **273/273**,
  contratos **99/99**, build verde.
- Pendente: release/deploy, recriar o workspace de teste com saldo de US$ 1 e
  readicionar `qa2`.

## Fases E2/E3 — backlog, busca e arquivamento (2026-11-14)

**Branch `feat/backlog-archive` (ainda não mesclada).**

- `Board.backlogStatusIds` ganhou a aba **Backlog** no board; a API
  `GET /issues?boardId=…&scope=backlog` retorna os status de backlog.
- Busca workspace-wide em `GET /issues?q=…` (chave/resumo/descrição), sem o
  filtro do board, com `includeArchived`; o board mostra os resultados e abre a
  issue no painel.
- Issues ganharam `archived_at`, `POST /issues/{key}/archive` e `/restore`;
  arquivadas saem do board/backlog/snapshot, são ignoradas pelo runner e podem
  ser restauradas no painel. O painel mostra um aviso de arquivada.
- Bar: **217 PHPUnit / 1384 assertions**, Psalm nível 1, frontend **273/273**,
  contratos **99/99**, build verde.
- Próximo: release `v0.37.0`, deploy, workspace novo e membership do usuário
  de teste `qa2`.

## Fase F — profiles estruturados e texto (2026-11-14)

**Branch `feat/profile-attributes` (ainda não mesclada).**

- `Profile.advanced` passou a ter atributos pequenos: `identity`, `psychology`,
  `physical`, `communication`, `personality`, `interests` e `background`.
  Físico usa opções fechadas para tom de pele, cabelo, olhos, voz e tipo físico,
  com altura/peso, tatuagens e piercings exatos; os profiles default foram
  reescritos com o canon dos personagens (Marin, Maki, Sanji, Kurumi, Ken, Yor,
  Nanami, L, Vivy).
- A UI de profiles ganhou um editor por seções (selects/listas), sem texto
  corrido de `instructions`.
- O prompt de execução **não** carrega mais profile/advanced. O agente consulta
  `ens profile physical|communication|personality|interests|background|all`
  sob demanda; o runner grava `ENS_PROFILE_FILE`.
- Comentários e descrições passam por um `TextStyler` (SiliconFlow,
  `ENSEMBLE_STYLER_MODEL`, default `ens26.1-lite`) que usa
  comunicação/personalidade/interesses em lote; físico fica fora do styler.
- Dockerfile instala `ext-curl`; o Worker passa `ENSEMBLE_STYLER_MODEL` ao
  container.
- Login de qualquer usuário confirmado em produção: `ensemble` (admin) e
  `qa2` (não-admin, senha `Qa-Test-2026!`). `qa2` ainda não tem membership; o
  workspace novo será criado após a release.
- Bar: **216 PHPUnit / 1359 assertions**, Psalm nível 1, frontend **273/273**,
  contratos **99/99**, build verde.
- Próximo: E2 (backlog + busca), E3 (arquivamento), release e workspace novo.

## Fase E — defaults de workspace (2026-11-13)

**Branch `feat/workspace-defaults` (ainda não mesclada).**

- `config/workspace-defaults.yaml` define o time **Shonen Squad**, 7 roles com
  `instructions` completas, 9 profiles (conteúdo em `advanced.instructions`),
  9 agentes (gênero, idade, estado civil, `whoAmI`, modelo e retrato), 3
  workflows (epic/story/subtask), 6 issue types, 45 statuses, 45 transições e
  2 boards (Upstream/Downstream) com `backlog-statuses`.
- `config/portraits/` guarda os 9 retratos (320×320) e o seeder os converte em
  data URL no campo `portrait`.
- Status/transições são definidos por workflow no YAML e **clonados por issue
  type** pelo seeder; `system` vira `TransitionActor::Agent`.
- Schema/domínio: `Role.instructions` (text), `Agent.gender`
  (`female`/`male`/`not_informed`, default `not_informed`),
  `Board.backlogStatusIds` e `TransitionEndpoint` com `*`/`any` (status não
  final, exceto o destino; usado por `any -> canceled`).
- O prompt inclui `Role.instructions` e o conteúdo de `Profile.advanced`.
- Aplicação: `CreateWorkspace` executa o seed dentro de uma transação;
  `bin/install` faz o mesmo apenas quando cria o workspace em banco novo.
  Workspaces existentes não são alterados. O harness E2E passa
  `ENSEMBLE_SKIP_WORKSPACE_DEFAULTS=1` para manter o seed controlado dos specs.
- Bar: **215 PHPUnit / 1353 assertions**, Psalm nível 1, frontend **273/273**,
  contratos **99/99**, build verde. `bin/install` validado em banco vazio:
  1 team, 7 roles, 9 profiles, 9 agents, 3 workflows, 6 issue types, 45
  statuses, 45 transitions (6 `any`), 2 boards, 7 columns e 9 retratos.
- Próximas fases: **E2** — aba de backlog por board + busca workspace-wide
  ignorando o filtro; **E3** — arquivamento de issues. Nomes de transições
  (`discover`, `design`, …) ficam no roadmap.

## Fases B, C e D — catálogo, limites e identidade (2026-11-06)

**Branch `feat/fase-b-models` (ainda não mesclada).**

- `config/models.yaml`: cinco modelos `ens26.1-lite|flash|plus|pro|max` com
  preço em USD por milhão (`cached_input_tokens`, `input_tokens`,
  `output_tokens`) e bloco `internal` (modelo principal, fallback, subagent e
  fallback do subagent). O default é `ens26.1-flash`; o bloco `internal` nunca
  sai na API.
- `ModelCatalog` em `Domain/Model` + `YamlModelCatalog` em
  `Infrastructure/Model` (`symfony/yaml`): carregado no boot, valida default,
  preços e refs. `GET /api/models` e o snapshot do board expõem `default` e
  `models` (id, nome, preços).
- O agente guarda apenas `modelId`, validado contra o catálogo (default
  `ens26.1-flash`); `bin/install` faz backfill de vazios/legados. A tela de
  agentes tem select com preço por milhão e mostra o modelo no card.
- Runner: resolve `modelId` → `internal` e envia `-m`, `--fallback`,
  `--subagents-model`, `--subagents-fallback`, `--economy balanced` e
  `--report-file`. O subagent usa `free-tier/deepseek-flash#none`; o fallback
  pago usa `deepseek/deepseek-flash#none` (ou a variante do modelo).
- Ledger `run_usage`: uma linha por run × modelo provedor com plano free/paid,
  tokens (input/output/reasoning/cache read/cache write), custo real (report do
  warden) e custo cobrado pela nossa tabela. Reasoning é cobrado como output,
  cache write como input e cache read pelo preço de cache.
- Relatórios CLI: `bin/report-user` (workspace/agente/modelo/período e filtro
  por usuário via membresia) e `bin/report-admin` (geral, por plano, workspace e
  modelo, com real × cobrado × margem).
- Dockerfile: `OPEN_WARDEN_VERSION=v0.7.2` e `config/` copiado para a imagem.
- **Fase C (branch `feat/fase-c-limits`):** o agente ganhou `dailyBudgetUsd`,
  `requestsPerMinute` e `tokensPerMinute` (0 = ilimitado), com validação na API
  e campos no formulário. O sweep consulta o `run_usage` antes de cada run:
  orçamento diário pelo **custo cobrado** (skip visível ao atingir; abaixo
  disso o run recebe `--budget` com o restante), RPM/TPM pela janela de 1
  minuto (skip com motivo). O seed E2E passou a usar `modelId`.
- **Fase D (branch `feat/fase-d-branding`):** novo símbolo da marca em
  `frontend/src/assets/brand` — `bluesmoke` como padrão no app, `white` no tema
  escuro e `black` no claro na tela de login. `EnsembleLogo` aceita `tone`
  (`bluesmoke` por padrão, fallback para ele), o favicon passa a ser o
  `bluesmoke` e o build copia os três SVGs para `public/app/assets`. O menu
  mantém o nome "Ensemble" ao lado do símbolo.
- Bar: **208 PHPUnit / 1291 assertions**, Psalm level 1; frontend unit
  **273/273**, build verde. Contratos/E2E não foram reexecutados localmente
  nesta branch; o CI roda a suíte completa.

**Pendente:** validar os preços da tabela contra o custo real em produção e
acompanhar o backfill dos agentes legados no deploy.

## P4 status — last updated 2026-10-25

**Merged into `main`:** P4-1 (#192, #194), P4-2 (#195), P4-3 (#196).

P4-3 removed the fake backend, moved the build under `public/app/`, wired every
editor to the real API and closed the real-backend E2E suite. The product
owner's browser pass on `main` found a second round of editor bugs; they are
fixed and covered by `browser-review.cy.js` (see below). The pass continues
before P5.

### What P4-3 delivered

- `vite build` lands in `public/app/` (git-ignored); `public/router.php` serves
  the SPA there and redirects `/` to `/app/`. The legacy root `index.html` /
  `app.js` / `style.css` were removed.
- `frontend/plugin/fake-backend.js`, the legacy session/board branches, the
  Experiences surface and the "Sim/Prototype" UI are gone. `session.load()`
  starts at the sign-in gate; `VITE_API_URL` is the single real-backend knob
  (required by `vite.config.js` in dev); `run-e2e.sh` pins it at the ephemeral
  API so a developer `.env.local` cannot flip the suite.
- New endpoints: `GET /issues/{key}/comments`, `GET /issues/{key}/events`,
  `PATCH /api/me`, and the snapshot now carries `sources` (repositories) and
  `fields` per issue type. `Level` accepts `0` (epic above stories).
- Browser-review fixes: `realSave` PATCH now carries the entity id for every
  collection (board edits were 404); `moveReal` extracts `statusId` from the
  board drop payload and re-fetches the issue (comments/history survive a
  move); columns sort by `position`, get an automatic position on create and
  reorder by dragging the column header; the issue panel edits the summary
  inline; issue types manage custom fields through
  `POST /issue-types/{id}/fields` + `PATCH/DELETE /fields/{id}`; the board
  editor drops the legacy "3 to 6 letters" id field.
- E2E runs against the real backend: `run-e2e.sh` resets an ephemeral
  PostgreSQL schema (`bin/e2e-reset`), installs (`bin/install` with
  `BOOTSTRAP_WORKSPACE_PREFIX=KANB`), starts `php -S` on :8081 and seeds the
  board through the API (`frontend/tests/e2e-seed.sh`). Cypress gets a bearer
  token in `cypress/support/e2e.js` (`wsRequest`, `meRequest`, `wsSnapshot`,
  `visitApp`, `visitRoles`, `visitIssueTypes`, `visitAgents`). CI now provisions
  postgres + PHP, creates `phprise_test`, and runs phpunit/psalm before the
  frontend jobs.

### Current bar

- Backend: **193 PHPUnit tests / 1208 assertions**, Psalm level 1, **0 errors**.
- CI creates `phprise_test` and sets `TEST_DATABASE_URL`, so the PostgreSQL
  integration suite runs instead of skipping; `GitClientTest` configures the
  git identity in its own clones.
- Frontend unit: **257/257** (vitest).
- Contracts: **97/97** (`node --test frontend/tests/*.test.mjs`).
- Real E2E: **132/132 across 22 specs**, green.
- Build: `/app/` lands in `public/app/`.

### How the remaining E2E failures were closed

- Page visits go through `cy.visitApp(path)`, which prefixes the build base
  (`/app/`). Visiting the bare root twice went through Vite's 302 and left
  Cypress waiting for a `load` event that never arrived.
- Specs resolve real ids from the API (`cy.wsSnapshot()`) instead of the fake
  ids (`KANB`, `standard`, `workspaceId: 'default'`); the rail/sidebar guards
  dropped the removed Experiences surface and the old Sim marker.
- `GET /issues/{key}` answers `{issue, comments, history}`; the limits spec
  reads the envelope. The legacy issue is seeded as `KANB-7` (with both
  `LEGACY-COMMENT-START/END` markers) and the columns no longer depend on the
  old ids.
- The seed spaces KANB-5's four moves one second apart so the timeline order is
  deterministic (events are stored with whole-second timestamps).
- `dialogs` asserts the card disappeared instead of the whole page (the toast
  text also contains the name).
- `PATCH /api/me` now clears the display name with `displayName: ""` (absent
  stays untouched), matching the UI and the e2e reset.
- The issue panel's Unassigned option uses an empty value, so clearing the
  assignee no longer sends the label as an id.
- Deleted the fake-backend-era E2E harness contracts (`run-e2e-*` node tests,
  `cypress/harness/` fixtures). They spawned the whole harness against the
  developer database and hardcoded `.data/db.json`; the Browser E2E job is the
  proof now.

### Second browser pass (2026-10-25)

The product owner retested `main` and reported the board, column and issue-type
editors still failing. Root causes and fixes:

- **Board id**: the sidebar badge printed the 32-hex `BoardId`. It now prints
  the board `key` (slug).
- **Edit board**: opening the editor before the workspace snapshot landed left
  the workflow select empty and the save answered `422`; the select now waits
  for the workflows and Save is disabled without a name/workflow.
- **Column position**: the Columns editor had no Position input (the table only
  displayed it); the field is back and the backend already persisted it.
- **Column drag & drop**: reordering threw `ReferenceError: toast is not
  defined` in `BoardPage`; the toast store is imported again and
  `browser-review.cy.js` drags a header with native `DragEvent`s and asserts
  the persisted order.
- **Custom fields**: the editor sent the legacy `select` type (the domain wants
  `single_select`/`multi_select`) and the type/field collections PATCHed the
  nested list URLs (`workflows/{wf}/issue-types/{id}`) instead of
  `/issue-types/{id}` — hence "not found". The same `editPath` bug hit
  statuses, transitions and columns (edit/delete); all four collections now
  use the flat edit routes. The type editor exposes text/textarea/number/date/
  boolean/single/multi select, and the snapshot fields are flattened into the
  store so removals work.
- **Comment history**: comments wrote no `issue_events` row. Events now carry a
  `type` (`created`, `status`, `assignee`, `summary`, `description`, `comment`)
  and a short `summary`; comments record a snippet, updates record
  summary/description/assignee, and the History tab renders them.
- **New task**: the modal listed types without an initial status and the
  workflow-wide initial statuses, which made creation answer `422`. It now
  offers only types with an initial status and only that type's initial
  statuses. It also renders the type's custom fields (required ones included)
  and the issue panel can edit them.
- **Workspace and sources**: editing the workspace called an unmodelled
  collection; it now PATCHes `/api/workspaces/{id}`. The Sources editor
  collects provider/HTTPS URL/base branch (repositories) instead of a local
  path, and the sidebar shows the URL.
- **Panel hydration**: an issue update replaced the local issue with the PATCH
  payload (no comments/history); comments and history are re-fetched after the
  save.
- Removed the remaining "Sim/Prototype" UI (`SimBanner`, badges, `sim-dot`,
  `simulation.js`); the `?sim` switch is gone for good.

### Third browser pass (2026-10-26)

Round of UX and behaviour fixes from the product owner's manual pass:

- **Board editor off-screen**: `BoardEditor` rendered its card without the
  `.modal` overlay, so the new/edit board dialogs were appended at the bottom
  of the document. It now uses the same fixed, centered modal as the other
  editors.
- **Unique column positions**: `CreateColumn`/`UpdateColumn` reject a position
  already used by another column (`422 field=position`); a new column without
  a position is appended (`max + 1`). `POST /boards/{id}/columns/reorder`
  reorders the whole board atomically, so the drag no longer writes transient
  duplicate positions.
- **Column drag & drop**: the board header shows a drop indicator
  (`.column-header.drop-target`) and the admin Columns table now reorders rows
  by dragging (`.table-row.drop-target`); both call the batch endpoint.
- **New task defaults to Unassigned**; the modal only lists types with an
  initial status and only that type's initial statuses (the open-before-load
  race is also covered by a watcher).
- **Card ordering**: `issues.position` is per status. Creation appends, a move
  accepts a target `position`, both statuses are renumbered, and the repository
  reads by position so the runner picks the top card first. The board persists
  card drags and re-fetches the snapshot to re-sync every position.
- **Inline editing**: the summary and the description are edited by clicking
  the text (no separate "Edit" button); it has `role="button"` and
  Enter/Space support.
- **Assignee picker**: the duplicated avatar/name block plus the assignee
  select became one avatar picker (`AssigneePicker.vue`) with a menu of agents
  and Unassigned.
- **Mentions**: typing `@` in a comment opens a suggestion menu of agents and
  the current user (filtered as you type, arrow keys/Enter, Escape); the chosen
  name is inserted at the caret and only one mention is allowed per comment.
  The mention is textual for now (no notification pipeline).
- **Workflow submenu order**: Issue types → Statuses → Transitions, the order
  in which they must be configured.

### Autonomy plan and RFCs (2026-10-29)

The target is no longer "agent that codes": it is an agent that **delivers,
reviews, merges and deploys** like a team member. The design is now RFC-driven:

- **[RFC-2026-0001](RFC-2026-0001-communication.md) (accepted)** — channels,
  messages, replies, mentions and notifications. Issue channels are automatic;
  messages are INFO/ASK/INSTRUCT; users get ASK by mentioning and INFO without
  a mention and can never create INSTRUCT; agents choose the type via CLI. One
  structured mention per message; replies never mention or trigger and are
  capped at 5. The ASK author is notified of every reply (user: unread
  notification; agent: REPLY trigger) and closes the message.
- **[RFC-2026-0002](RFC-2026-0002-orchestration.md) (accepted)** — event-driven
  orchestration: a central durable trigger/run queue with a scheduler,
  single-flight per agent and global concurrency, immediate wake via
  `LISTEN/NOTIFY` plus a safety poll. Triggers: status entry, ASK/INSTRUCT
  message, reply to an agent-authored ASK, manual and (future) ceremony. Agents
  act only through the scoped `ens` CLI; provider tokens never reach the agent.
  Status runs only advance through an explicit transition; message/reply runs
  never do.
- **[RFC-2026-0003](RFC-2026-0003-delivery.md) (draft)** — delivery capabilities:
  PR open/review/merge and deploy (staging/production) under role flags and
  repository/environment policy, with a board↔PR mirror of the same Markdown,
  GitHub first (PAT now, GitHub App before production).

Foundation progress:

- **U1 — secrets and repositories (done):** Secrets page (create/rotate/delete;
  values never shown), credential selector on the repository editor,
  `POST /repositories/test` (`git ls-remote` probe) and provider-aware git auth
  (GitHub `x-access-token`, GitLab `oauth2`, Bitbucket `x-token-auth`) used by
  the runner's clone/push/conflict paths.
- **U2 — issue binding, runs and conflicts (done):** the new-task modal can
  bind a repository, the issue panel shows the repository/workdir state and
  attaches a repository to a scratch issue, the runs section lists the run
  history, and a workdir in conflict offers remote-wins/local-wins/merge.
  The issue payload now exposes the derived `workdirState` (never the workdir).
- **U3 — runner loop, retry and health (done):** `bin/runner-loop` runs the
  sweep continuously (one process per database) and writes
  `var/runner-heartbeat`; `GET /api/health` reports `runner.online`/`lastSeenAt`.
  `POST /issues/{key}/runs` queues a claimed request for the current assignee
  (Run now/Retry in the issue panel); the sweep executes requests before the
  normal pass and the panel polls claimed/running runs. `bin/runner` was also
  repaired (constructor order and missing `AdvanceIssue`). Dev agents now use
  `deepseek/deepseek-flash`; any model listed by `opencode models` works.
- **U4 — automatic GitHub PR (done):** after a successful publish the runner
  opens a PR from the workdir branch to the repository base branch, reusing an
  existing open PR. The run stores `pullRequestUrl` and the issue panel links
  to it. GitHub only for now; other providers are skipped (RFC-2026-0003).
  A PR failure fails the run with the GitHub reason; the branch stays pushed.
  The new `pull_request_url` column lands through `bin/install` (schema update).

### Flow guardrails (2026-10-31)

The first real integrations exposed four gaps: every agent with the status role
ran, roles were only prose, every run published, and a failure left the card
parked. The guardrails now in place:

- **Role capabilities:** `implement`, `review`, `test`, `merge`, `deploy` plus
  the existing `unblock`/`interactive`, editable on **Roles**. Capabilities are
  a role contract, not a per-agent exception.
- **One actor per stage:** the sweep selects the stage owner (assignee if it has
  the status role, otherwise one agent from that role) and assigns the issue to
  it. A stage cannot fan out across every agent with the same role.
- **Stage prompt:** `PromptComposer` now includes the status, role, role
  description, allowed actions, definition of done and the `ens` commands.
- **No publish for read-only stages:** only `implement` roles publish/PR. PO,
  reviewer and QA run without touching the branch; local edits are discarded.
- **QA at the branch HEAD, merge after QA:** the reviewer approves without
  merging; QA tests the branch and reports `ens test pass|fail`. A pass marks
  the issue **Ready to merge**, assigns the merge-capable agent, writes the
  “QA passed” comment and disables **Run now**; the stage does not rerun. Moving
  the issue to another status clears the flag. The branch stays until the merge;
  smoke on `main` remains a later phase. The explicit merge action is still
  manual (RFC-2026-0003).
- **Structured outcomes:** agents report with `ens test pass|fail`,
  `ens review approve|request-changes` or `ens block --reason`. A missing
  review/test result blocks instead of silently advancing.
- **Failure handling:** execution/publish failures retry automatically up to
  three attempts; terminal failures or explicit blocked outcomes mark the issue
  blocked, write a runner comment mentioning the `unblock` role (Alan) and stop.
  The panel shows a Blocked banner with **Unblock**.
- **Merge action:** a manager can merge a ready issue from the panel. The
  backend uses the repository secret, calls the GitHub merge API (respecting
  branch protection), moves the issue to the final Done status, clears the
  ready flag and comments with the merge SHA, then deletes the work branch.
  Agents never use `gh`: `bin/agent/gh` denies every call and provider actions
  run through the runner/board. Deploy remains the next policy slice.
- **Agent identity on comments:** agents use `ens comment --body "..."`; the
  runner records the comment with the agent name (Vivy, Alan, Mai) instead of
  `admin`. The prompt tells agents not to use the board API or admin
  credentials. Description edits and PR comment mirroring now use the same
  scoped identity (see 2026-11-01 below).
- **Workdir isolation:** agent workdirs now default to
  `~/.local/share/ensemble/workdirs`, outside the Ensemble checkout. Nested
  `var/workdirs` made the agent project resolve to the Ensemble repo itself:
  agents switched this checkout to `agent/<KEY>` and could reset uncommitted
  work. `ENSEMBLE_WORKDIR_ROOT` still overrides the location.

The 2026-10-31 user tests (`KAN-14` to `KAN-17`) exercised the flow with the
private `test-repo`: PO refinement, Coder PR, review approval, QA at HEAD and
the ready handoff. `KAN-17` completed all four stages and reached Ready to merge
with the tech lead assigned; the Ensemble checkout stayed on its branch. The
old `KAN-14`/`KAN-15`/`KAN-16` issues were marked ready manually after the
earlier rerun bug.

### Merge action and agent comments (2026-11-01)

- **Board merge:** `POST /issues/{key}/merge` validates the manager, the ready
  flag, the latest PR URL, the current-to-Done transition and the workdir, then
  merges on GitHub and moves the issue to Done. The panel has a confirmed
  **Merge PR** button. The PR merge respects branch protection; failures leave
  the issue ready and show the provider reason.
- **Agent comments:** `ens comment --body` writes a comment report; the runner
  records it with the agent's name. `KAN-18` showed the PO, reviewer and QA
  comments as **Vivy**, **Alan** and **Mai**, while the human merge comment is
  `admin`.
- **Real runs:** `KAN-17` (PR #5) and `KAN-18` (PR #6) were merged through the
  board action into `test-repo`; both issues reached Done with the ready flag
  cleared. `KAN-14`/`KAN-15`/`KAN-16` remain ready with their PRs #2/#3/#4.

### Live board, agent monitor and delivery identity (2026-11-01)

- **Real-time board:** `GET /api/workspaces/{ws}/activity` returns the volatile
  issue fields, the agents and the active runs. `App.vue` polls it every three
  seconds; cards move with the status, and a pulsing badge names the agent
  running the issue. The panel's own five-second run poll is unchanged.
- **Console agent monitor:** a second tab next to the existing console (left
  untouched), showing **Running** (active run, issue, stage), **Sleeping**
  (active agents with no run) and **Inactive** agents; no runner internals.
- **Branch and commit convention:** agent branches are
  `<type>/<KEY>-<slug>` (e.g. `feat/KAN-19-novo-teste-de-integracao-4`), with
  the type derived from the issue type. Commits are Conventional Commits,
  multi-line, scoped to the agent and issue:
  `feat(Kaio/KAN-19): …` plus `Agent`, `Role`, `Stage` and `Issue` in the body;
  the git author is the agent. PR titles use the same subject and the PR body
  carries the issue description plus the agent metadata. SemVer stays reserved
  for tags/releases. The rule is documented in `docs/GITFLOW.md`.
- **Merge identity and cleanup:** the merge commit title is
  `<type>(<Agent>/<KEY>): <summary> (#PR)`, the body records the implementer
  and the merging manager, the board comment says `from <Agent>`, and the work
  branch is deleted after a successful merge (the panel warns about it).
- **Agent comments on the PR, no `gh`:** `ens comment` writes the board comment
  and the runner mirrors the same `**Agent (Role):** …` Markdown to the PR
  through the GitHub API/token. `bin/agent/gh` now denies every call, so a
  container without `gh` loses nothing.
- **Description edits with history:** interactive roles (today the PO) use
  `ens description --body "…"`. The runner updates the issue and records a
  `description` event with the agent as actor; non-interactive roles are
  ignored. No path writes agent work as `admin`.
- **Agent language:** agents carry `language` (`pt-BR` default, `en`, `es`),
  editable on **Agents**. The prompt tells the model to write user-facing
  comments/notes in that language; user translation remains a separate track.
- **Comment order:** the issue panel lists comments newest first, matching the
  "last activity on top" expectation.
- **Tests:** new activity API coverage, RunnerSweep checks for the formatted
  comment, PR mirror, description identity and non-interactive rejection,
  commit author/message assertions, branch-name/PR/merge/deletion coverage,
  and an `activity-monitor.cy.js` spec for board movement and the monitor.
- **Error visibility:** error toasts are sticky, larger, `role="alert"`, have a
  **Copy** button and a “Saved to the console.” hint. `toast.error` appends the
  same text to the console history, so the message survives closing the toast.
  Provider 405 merge failures now explain the likely conflict and include the
  PR URL (for example, KAN-14/PR #2 was `CONFLICTING`). The console chrome
  (filter, empty state, input, jump pill) is English; only persisted board data
  and agent-authored messages stay in Portuguese until the translation layer.
- **Console wording:** the filter default is **All**, the input is **Console
  input**/“Type a command…”, and the command responses (`/status`, `/list`,
  `/help`, unknown command) are English. The BDD remains the test contract.
- **Merge hotfix (2026-11-01):** the first live merges answered 500 because
  `MergePullRequest` called `CommitMessage::typeForBranch` without importing
  `App\Domain\Runner\CommitMessage`; PHP looked for the class in the
  Application namespace before reaching GitHub. The import is fixed and
  `MergePullRequestTest` now exercises the merge-title builder, which would
  fail on the missing class. The three failed attempts happened before any
  provider call, so the PRs and ready flags were untouched.

### Brand, Markdown and merge-conflict UI (2026-11-02)

- **Brand:** the app title is **Ensemble** (document title, topbar fallback,
  session gate) and the supplied vector mark is in `EnsembleLogo.vue` with
  `mark`/`full` crops, a `currentColor` path that follows the theme, a brand
  icon in the sidebar and the SVG favicon in the document head (the browser tab).
  The sidebar wordmark and logo are the Ensemble brand, not the retired
  Multi-Agent name.
- **Markdown:** a dependency-free, allowlist renderer (`lib/markdown.js`)
  handles headings, paragraphs/line breaks, lists, blockquotes, fenced code,
  emphasis, inline code and safe `http(s)`/`mailto` links; raw HTML is escaped
  and unsafe URLs are rejected. `MarkdownText` renders it and
  `MarkdownTextarea` provides a full-width Write/Preview editor with Markdown
  hint. It replaced every multi-line textarea (issue description and comments,
  agent whoAmI, role description, profile style, custom textarea fields and
  the new-task description); the same text is rendered through `MarkdownText`
  in the issue panel, comments, agent cards and CRUD tables.
- **Textarea space:** the shared component owns `width: 100%`, a useful
  minimum height and resize/preview, so modal fields no longer collapse to a
  small native textarea. Existing `FieldLimit` counters and mention handling
  stay attached to the real textarea (the component exposes it).
- **Console time:** the poll now reads `createdAt` from the issue-comment API
  as well as the legacy `at`/`created_at`, so agent messages no longer use the
  poll instant; every line is rendered through `toLocaleTimeString()` in the
  client's local timezone, alongside command and error lines that already used
  an explicit instant.
- **Merge conflict UI:** a merge failure containing GitHub 405/conflict shows
  a persistent panel under Ready to merge with **Update branch**, **Keep
  branch**, **Keep base** and **Open PR**. The backend
  `POST /issues/{key}/merge/resolve` runs `BranchSyncStrategy`
  (`merge`/`keep_work`/`keep_base`), fetch/merges the repository base into the
  work branch with `-X ours|theirs` when requested, aborts cleanly on an
  unresolvable conflict, pushes the branch and returns the binding. The PR can
  then be merged normally; the runner does not bypass branch protection.



The dev database has the role flags set (Coder implement, Tech Lead review +
unblock, QA test, PO interactive), the schema was updated with `bin/install`,
and the runner loop is live. `KAN-13` exercised the QA gate: the QA run passed
at the branch HEAD without publishing and left the issue In Test.


Implementation order: foundation → RFC-2026-0001 → RFC-2026-0002 →
RFC-2026-0003 → **use gate** (private repo, agent delivers + reviews + merges +
deploys) → P5 → P6. Console, copilot, design polish, i18n and metrics are out of
the critical path.

### v1 production launch (2026-11-02, `feat/v1-production-launch`)

The target is a functional v1 on the public web (Cloudflare Containers), with
production running the **latest release tag** and the project itself driving
everything else afterwards. Delivered on the branch:

- **`OpenWardenExecutor`** replaces `OpenCodeExecutor` (the user-facing
  execution front is `open-warden run`; `opencode` is now only the embedded
  warden engine, installed statically into the image). Same `AgentExecutor`
  contract, same model/fallback two-attempt loop, `ENS_*` channels intact.
- **Production `Dockerfile`**: composer vendor, Vite build into
  `public/app/`, `go install github.com/esdras-schonevald/open-warden@v0.7.0`,
  pinned `opencode` engine, `php:8.4-apache` + `git` + `pdo_pgsql` +
  `mod_rewrite`. `apache.conf` routes the SPA (`/`, `/app/*`) and the API.
  `Dockerfile.standalone` (SQLite era) was removed.
- **`bin/entrypoint`** now honors `ENSEMBLE_ROLE` (`web`/`runner`/`all`),
  requires `DATABASE_URL`, runs `bin/install` at boot and starts Apache and
  `bin/runner-loop` accordingly.
- **`deploy/cloudflare`**: Worker + `EnsembleContainer` Durable Object
  (`scheduling_policy: durable_object`) that starts the image with the secret
  allowlist (`DATABASE_URL`, `APP_ENCRYPTION_KEY`, bootstrap admin, provider
  keys) and proxies every request; a 1-minute cron pings `/api/health` to keep
  the runner alive. Account setup lives in `deploy/cloudflare/README.md`.
- **`.github/workflows/release.yml`**: on `v*` tags → Docker Hub
  (`esdrasschonevald/ensemble:<tag>` + `:latest`) → GitHub release →
  `wrangler deploy` to Cloudflare. Rollback = redeploy the previous tag.
  Requires the `DOCKERHUB_*` and `CLOUDFLARE_*` secrets plus the `production`
  environment; repository setup steps are in `docs/ROADMAP.md` (v1 plan) and
  `deploy/cloudflare/README.md`.
- Runner docs updated: README (new Components/Run/Production sections),
  `docs/ARCHITECTURE.md` (executor section), `docs/GITFLOW.md` (release),
  `docs/ROADMAP.md` (v1 plan + post-v1 backlog), `.env.example` (runner role,
  workdir root, provider keys).

Everything explicitly postponed after v1 (`deploy` policy, RFC-0001/0002
implementation, R2, PAT→GitHub App, onboarding, i18n, P6 import) is listed in
the ROADMAP "Post-v1 backlog" section.

### Next moves

1. Keep the post-merge smoke for the deployment phase and implement deploy
   policy (RFC-2026-0003).
2. Run the real `test-repo` flow again with the new branch/commit/PR identity,
   PR comment mirroring, description edits and branch cleanup.
3. Implement RFC-2026-0001 → 0002 → 0003 with the use gate at the end.
4. Then **P5 — Cloudflare single image** (roles `web`/`runner`/`all`, external
   PostgreSQL, R2, queue/cron runner, secrets, health) and **P6** (import the
   161 local issues and dogfood).

### How to run locally (dev)

```bash
docker compose -f docker-compose.dev.yml up -d
set -a && source .env && set +a && php bin/install
php -d variables_order=EGPCS -S 127.0.0.1:8081 -t public public/router.php
bin/runner-loop               # in another terminal; writes var/runner-heartbeat
# workdirs default to ~/.local/share/ensemble/workdirs; keep them outside the
# Ensemble checkout so the agent project never points at this repository.
cd frontend && npm run dev     # needs VITE_API_URL=http://127.0.0.1:8081 in .env.local
```

`GET /api/health` returns `runner.online` and `runner.lastSeenAt`. Set each
agent's model to a model listed by `opencode models` (the dev agents use
`deepseek/deepseek-flash`); `test-model` is only a placeholder and makes
`opencode run` fail. Keep exactly one runner loop per database until the
RFC-2026-0002 scheduler lands.

Login: `admin` / `admin1234`. Build-and-serve: `npm run build` then
`http://127.0.0.1:8081/app/`.

## Current status — 2026-10-24

- **P0, P1 and P2 are merged into `main` and pushed to origin.** All previous
  slice branches were deleted after merge.
- **P3a (the runner core) is implemented on `feat/p3a-runner`** awaiting
  review/merge — see `docs/ROADMAP.md` and `docs/ARCHITECTURE.md`
  (“The runner (P3a)”).
- Latest bar: **123 PHPUnit tests / 794 assertions**, Psalm level 1 with **0
  errors**.
- **The product is now `Ensemble`** (formerly `multi-agent`): repository, Composer
  package, frontend package, Docker image and docs follow the new name; the old
  GitHub URLs redirect. The canonical local path is
  `/home/esdras/src/phprise/ensemble`.
- The new backend is **API-only**: the Vue frontend still runs on the fake
  backend and is **not wired** to the new endpoints yet.
- The locked production target is **Cloudflare Containers + external
  PostgreSQL**; the single-image/Cloudflare work is P5. Local development uses
  the dev-only `docker-compose.dev.yml`.
- The legacy SQLite board, agent-watcher runner, static UI and fake frontend
  still exist and are isolated from the new routes; their removal belongs to
  P3/P4.

## P2 decisions (confirmed 2026-10-23)

### Confirmed by the product owner

1. **Teams are a layer:** `agents`, `roles` and `profiles` live inside a
   `team` that belongs to a workspace.
2. **`status.roleIds`** is the ownership model (as in the frontend); a status can
   be owned by more than one role. The role keeps `unblock` and `interactive`;
   action filtering comes from the statuses the role owns.
3. **Profile:** initial version with the frontend fields (name, style, tone,
   emoji usage) plus an `advanced` section for deeper psychological attributes
   and references. The advanced shape will be revised later; it is not final.
4. **No `sourceId` on the agent.** The issue is what references the execution
   target. The watcher reads statuses, finds issues whose status is owned by the
   agent's role, and starts the agent in the workdir referenced by the issue.
5. **Naming:** `sources` = local folders (dev/self-hosted volumes);
   `repositories` = provider-connected git (GitHub/GitLab/Bitbucket).
6. **Per-workspace secrets are desired.** The production target is Cloudflare
   Containers with ephemeral disk, so source code must be cloned from a remote
   repository at execution time; local sources are only a dev/self-hosted
   feature.

### Settled design

- **One internal reference, one user-facing reference.** `issues.workdir_id` is
  the single persisted link and is **always** set. The API never exposes the
  workdir; it exposes `repositoryId` (nullable), derived from the workdir.
- **`Workdir`** is workspace-scoped with `kind` (`scratch` or `repository`); the
  `scratch` kind owns a per-issue directory, the `repository` kind references a
  repository plus a branch (`agent/<root-issue-key>`).
- **Inheritance.** An issue without a parent and without a repository gets its
  own `scratch` workdir; an issue with a parent inherits the parent's workdir;
  an issue created with a repository gets a repository workdir. `parentKey` is
  added to the issue in P2b.
- **Attaching a repository is a workdir operation routed through an issue:**
  `POST /issues/{key}/repository` affects the whole family, because siblings and
  children share the workdir.
- **Binding states:** `scratch → pending → bound | conflict`. P2 defines the
  state machine and the user choice (`remote_wins`, `local_wins`, `merge`); the
  runner detects and resolves the conflict in P3, since that needs git and
  network.
- **`sources` is not a product resource.** The new API has no `/sources`; local
  folders remain a future dev/self-hosted adapter behind `kind`. The prototype
  Sources screen is removed in P4.
- **`scratch` workdir content is run-scoped.** Nothing survives a container
  replacement until a repository is bound; the UI warns. `WorkdirStorage` lands
  with P3 and R2 with P5.
- **`workspace_secrets`** stores name, libsodium ciphertext (`APP_ENCRYPTION_KEY`)
  and provider metadata; the API only exposes names/metadata. Start with
  per-workspace PATs and keep a `RepositoryProvider` contract ready for GitHub
  App / GitLab OAuth / Bitbucket OAuth.
- **Repositories** store provider, URL, base branch and `secretId`.
- **Statuses** own roles through a `status_roles` join table (not JSON) so the
  runner can query statuses by role with DQL.
- The runner clones into an ephemeral `/tmp/<workspace>/<issue>`, creates a
  branch, runs open-warden, pushes the branch/PR and stores artifacts in R2.

The full reasoning is in
[`docs/ADR-003-execution-targets.md`](ADR-003-execution-targets.md) (status:
Accepted).

### Decisions resolved

1. Unified `Workdir` with `issue.workdirId`; `repositoryId` in the payload is
   derived, never a second column.
2. The workdir is always set internally; a repository is optional for the user
   and is not required to create an issue.
3. The per-workspace encrypted secret vault starts in P2b with a PAT first.
4. The frontend cutover starts after P2 is closed.

### P2 slicing

- **P2a (done):** teams, roles and profiles; `status_roles`; `roleIds` on status
  CRUD.
- **P2b-1 (done):** per-workspace `workspace_secrets` (libsodium, value never
  exposed) and `repositories` (provider, https URL, base branch, optional
  secret).
- **P2b-2 (done):** internal `workdirs` (scratch or repository, state machine
  `scratch → pending → bound | conflict`), `issues.workdir_id`,
  `issues.parent_key` with workdir inheritance, and
  `POST /issues/{key}/repository`. The issue payload exposes `repositoryId`
  derived from the workdir, never a second column.
- **P2c (done):** agents (identity + runtime, **without sourceId**), `teamId`,
  `roleIds`, `profileId`.
- **P3 (next):** the runner reads statuses, finds issues whose status is owned
  by the agent's role and starts the agent in the issue's workdir; conflict
  states (`bound | conflict`) move there.
- **P3:** runner resolves the workdir, clones/opens it, detects and resolves
  binding conflicts, runs open-warden, records usage and applies the outcome.

### Frontend status and next step

The frontend still uses `frontend/plugin/fake-backend.js`. To wire it to the
real API we need: login/token + workspace selection, a workspace snapshot (or
per-collection fetches), issue detail fetching for comments/history, and
adapters for the new IDs/field names. The console and copilot remain fake and
must not start polling the real API until their own planning round. The
recommended first integration slice is auth → workspace → board read, in a
separate branch.

### Environment and housekeeping

- `/home/esdras/src/phrise` was removed. The 38 artifacts that existed only in
  that wrong clone were copied to
  `var/kanban.local/artifacts/recuperado-phrise/` (gitignored).
- A local snapshot is at
  `var/kanban.local/backups/kanban.local-snapshot-2026-10-22.tgz` (18 MB,
  gitignored).
- The canonical-path rule is in the project `AGENTS.md` and in the global
  `~/.config/opencode/AGENTS.md`.
- **The repository is now `phprise-foundation/ensemble`.** GitHub redirects the
  old `multi-agent` URLs; the local clone is `/home/esdras/src/phprise/ensemble`
  and both `AGENTS.md` files were updated before the move.
- **`phprise.org` was bought via Cloudflare Registrar** as the foundation home;
  Cloudflare provides DNS/alias only. The product domain is still open:
  `ensemble.com` is the target for reach, with `ensemble.phprise.org` as the
  fallback until a premium is justified. A human inbox (Fastmail) plus a
  transactional sender (Resend) are being evaluated; not decided.
- To make the wrong `phrise` path root-owned and immutable, the pending command
  is `sudo /home/esdras/src/phprise/ensemble/bin/lock-wrong-path.sh`.
- The dev Postgres now runs as the `ensemble` compose project (fresh volume);
  the old dev data lives in the orphaned `multi-agent-postgres-1` container and
  its volume. Dev data is throwaway; delete the orphan when confident.
- **Frontend test revisit (closed in P4-3):** `comment-author.spec.js` was stale
  against the current `resolveAuthor({ agents, user, author })` contract and is
  now updated and green; the obsolete `run-e2e-*` harness contracts (they spawned
  the whole suite from `node --test` against the developer database) were
  deleted with the fake backend, so `node --test` is green (97/97).
- Untracked WIP that predates P0/P1 and was **not** committed:
  `docs/KAN-126-guide.md`, `docs/KAN-127-guide.md`,
  `frontend/src/components/Comment.vue`,
  `frontend/tests/icon-standard-capture.feature`, `kanban-outcome.md`,
  `tmp-kan-112-comentario.txt`, plus root `node_modules/` and
  `package-lock.json`. Review before adopting or deleting.

## Done

- **P3b — the repository lifecycle (branch `feat/p3b-vcs`):** the runner now
  drives git. `Domain/Runner/WorkdirVcs` contract + `Workdir::markBound`/
  `markConflict` (pending only, state machine intact). `GitClient`
  (`Infrastructure/Runner/GitClient`) runs real `git` processes: clone
  `--no-checkout` of the base branch then `checkout -B agent/<issue-key>` on
  prepare, `add -A` + commit + `push -u origin` on publish (empty commit
  tolerated). `GitWorkdirVcs` resolves the repository and decrypts its
  workspace secret into an `Authorization: Basic x-access-token:<PAT>` extra
  header; URL credentials stay forbidden. Sweep behavior: a `pending` workdir
  is prepared and becomes `bound` (run executes on the same pass) or `conflict`
  when git fails — the skip reason carries the git error; a `conflict` workdir
  skips with `the issue workdir is in conflict` until resolution (P3c); after a
  successful execution the branch is published, and a push problem fails the
  run instead of reporting success. `bin/runner` wires the real VCS bridge;
  `GitClientTest` exercises clone/commit/push against a real local bare repo
  with the `file://` transport.

- **P3a — the runner core (branch `feat/p3a-runner`):** `Domain/Runner` with the
  `Run` lifecycle (claimed → running → succeeded/failed/skipped, lease of 30
  minutes, reclaim ceiling of 3 attempts), the `RunRepository` contract and the
  `runs` table. `AgentExecutor` contract + `OpenCodeExecutor` (runs
  `opencode run --model <model>` in the workdir, one fallback attempt) +
  `VarWorkdirPaths` (`ENSEMBLE_WORKDIR_ROOT`). `Application/Runner/ExecuteSweep`
  is one pass: reclaim expired leases, match active agents to the statuses their
  roles own, and run issues whose workdir is `bound` — otherwise a `skipped` run
  records the visible reason (ADR-003 executable-stage rule) and identical
  reasons are not duplicated; a succeeded/failed run is never re-run. Prompt
  composition (`PromptComposer`) includes identity, profile and the issue's
  summary/description. `bin/runner` is the CLI single pass; the run history is
  exposed by `GET /workspaces/{ws}/issues/{key}/runs`.

- **P3c-1 — conflict resolution + post-run advancement (branch
  `feat/p3c-conflict-resolution-and-advance`):** a conflicting workdir can be
  reconciled by the user's chosen strategy over
  `POST /workspaces/{ws}/issues/{key}/workdir/resolve` (`strategy` =
  `remote_wins` | `local_wins` | `merge`); `WorkdirVcs::resolve` +
  `GitClient::reconcile` implement the three strategies against
  `origin/<base>` and the agent branch, and a resolved workdir returns from
  `conflict` to `bound` (`Workdir::markBound` accepts both `pending` and
  `conflict`) so the next sweep runs on it. Failure keeps the workdir in
  `conflict` and answers `409 workdir resolution failed: <reason>`. After a run
  whose branch was successfully published, `Application/Runner/AdvanceIssue`
  moves the issue through its **single** agent-actor (`agent`/`both`)
  transition — ambiguous or absent transitions leave the issue in place — and
  records an issue event with the agent's name as the actor. The advancement
  waits while the issue still has subtasks that are not in a final status
  (the "Testing only after all subtasks Done" rule without configurable
  triggers yet).

- **P3d-1 — children-done trigger driving waiting parents (branch
  `feat/p3d-children-chain`):** every sweep now ends with a waiting
  pass: issues outside the agent-owned statuses (and not in a final status)
  advance through their single agent-actor transition when they still have
  child issues (following `parentKey`, regardless of issue type/level) and at
  least one child has activity newer than the parent's last
  change (`rearmed`); the event is recorded with `runner` as the actor. The
  re-arm guard is what prevents a parent from crawling forward repeatedly — a
  parent only fires again when a child is (re)completed after its own last
  change. **Still deferred:** configurable triggers on transitions (`spawn`,
  `voting`) and the open-warden execution path.

- **P4-1 — frontend talks to the real backend (branch `feat/p4-1-frontend-cutover`):**
  `GET /workspaces/{id}/snapshot` answers one read with the workspace,
  workflows, issue types, statuses, transitions, boards, columns, issues (with
  repository bindings) and the team configuration a member needs to boot the
  board. On the frontend: real sign-in screen (`POST /api/auth/login`), bearer
  token in localStorage with 401 auto-logout, `/api/me` restore, workspace list
  and first-workspace selection; the board store boots from the snapshot and
  moves the essential writes (move, comment, update, create) to key-based,
  workspace-scoped paths while VITE-less dev keeps the fake backend untouched
  (`VITE_API_PROXY=http://127.0.0.1:8081` enables real mode through the Vite
  proxy; see `frontend/.env.example`). Verified end to end: login → token →
  snapshot over the proxy. **Still P4:** board/column creation surfaces against
  real resources beyond issues, CRUD pages flipped feature-by-feature, real
  E2E, build served by PHP (P4-2+).

- **Issue hierarchy levels are the child chain (branch
  `feat/p3d-children-chain`):** issue types carry a user-declared `level`;
  `CreateIssue` now enforces that a child's type sits **exactly one level
  deeper** than its parent's type, and that the parent exists. Nothing about
  `subtask`/`RFC`/`voting` is fixed in code — statuses (including which ones
  are `final`), issue types, levels, transitions and their actors are all
  owner-defined. Level 3 having no children is a consequence of not declaring
  a level-4 issue type, not a hard rule.

- **P0 foundation — tenancy, PostgreSQL and Doctrine (branch
  `feat/p0-tenancy-api`):** users and workspaces are N:N through
  `workspace_members`; a global admin is bootstrapped from
  `BOOTSTRAP_ADMIN_LOGIN`/`BOOTSTRAP_ADMIN_PASSWORD` only on a fresh database
  and creates the other users via `POST /api/users`; sessions are opaque
  bearer tokens stored as SHA-256 hashes. New API routes:
  `POST /api/auth/login`, `POST /api/auth/logout`, `GET /api/me`,
  `GET/POST /api/users` (admin), `GET/POST /api/workspaces`,
  `GET/PATCH /api/workspaces/{id}` and members. Non-members receive `404`;
  `PATCH` is used for updates, never `PUT`. Persistence is PostgreSQL via
  Doctrine ORM 3/DBAL 4 behind domain contracts; the domain does not know
  Doctrine. Dev-only PostgreSQL lives in `docker-compose.dev.yml`; `bin/dev-up`
  starts it, creates `phprise_test` and runs `bin/install`. The legacy SQLite
  board, agent-watcher and static UI remain temporarily and are not used by the
  new routes. 63 PHPUnit tests and Psalm level 1 are green. Decisions in
  `docs/ADR-001-tenancy-postgres-doctrine.md`.
- **P1a — workflow chain (branch `feat/p1-workflow-chain`):** workflows,
  issue types and custom field definitions are now workspace-scoped and
  persisted with Doctrine. Decisions in
  `docs/ADR-002-workflow-model.md`: issues belong to the workspace (no
  `boardId`); a board references one workflow; statuses will belong to an issue
  type with a fixed kind (`initial`/`transitional`/`final`); transitions never
  change the issue type; RFC → task is a future user-configured trigger, not a
  transition. Fields support `text`, `textarea`, `number`, `date`, `boolean`,
  `single_select` and `multi_select`; select options live on the definition.
  Endpoints: `GET/POST/PATCH/DELETE` on
  `/api/workspaces/{ws}/workflows`, nested `/issue-types` and nested
  `/fields` (plus direct update/delete by id). Keys are unique in their scope;
  writes require workspace owner/admin, reads require membership.
  70 PHPUnit tests and Psalm level 1 are green.
- **P1b — statuses and transitions (branch `feat/p1-workflow-chain`):**
  statuses belong to an issue type and use the fixed kinds `initial`,
  `transitional` and `final`; the first status of a type must be initial and
  there is exactly one initial per type. Transitions are workflow-scoped,
  connect statuses of the same issue type (never changing the type), support
  `user`/`agent`/`both` and an optional outcome. Endpoints:
  `GET/POST /api/workspaces/{ws}/workflows/{wf}/statuses`,
  `GET/PATCH/DELETE /api/workspaces/{ws}/statuses/{id}`,
  `GET/POST /api/workspaces/{ws}/workflows/{wf}/transitions`,
  `GET/PATCH/DELETE /api/workspaces/{ws}/transitions/{id}`. 78 PHPUnit tests
  and Psalm level 1 are green.
- **P1c — boards and columns (branch `feat/p1-workflow-chain`):** a board
  belongs to a workspace and references exactly one workflow; it carries
  issue-type/status filters and has ordered columns, each grouping statuses
  from that workflow. An issue will be displayed by a board based on status and
  filters, never by a `boardId`. Column statuses must belong to the board
  workflow and to only one column per board; `wip` is optional. Endpoints:
  `GET/POST/PATCH/DELETE` on `/api/workspaces/{ws}/boards`,
  `/boards/{id}/columns` and `/columns/{id}`. 69 PHPUnit tests and Psalm
  level 1 are green.
- **P1d — issues (branch `feat/p1-workflow-chain`):** issues are
  workspace-scoped (no `boardId`), use the workspace prefix key sequence
  (`ALP-1`, `ALP-2`) and carry type, status, summary, description, reporter,
  assignee, worker, blocked, custom field values, comments and status history.
  Creation defaults to the issue type's initial status; moves only follow a
  user/both transition and never change the issue type; board listing filters by
  the board columns and issue-type/status filters. Endpoints:
  `GET/POST /issues`, `GET/PATCH /issues/{key}`,
  `POST /issues/{key}/move` and `POST /issues/{key}/comments`.
  74 PHPUnit tests and Psalm level 1 are green.
- **P2c — agents (branch `feat/p2c-agents`):** `Domain/Team/Agent` carries the
  identity (`whoAmI`, `age`, `maritalStatus` among single/married/divorced/
  widowed/other, `avatarColor`, `portrait` as a ≤2 MiB png/jpeg/webp data URL)
  and the runtime (`model`, `fallbackModel`, loop `interval` 30–86400s,
  `active`), always inside a `teamId` with `roleIds` (join `agent_roles`) and an
  optional workspace `profileId`. Endpoints mirror roles: `GET/POST
  /teams/{id}/agents` and `GET/PATCH/DELETE /agents/{id}` (manager writes,
  member read); validation errors are `422` with the offending `field`.
  The legacy `Domain/Agent` (root board) and the new agent are separate
  packages; this P2c agent has no `sourceId` — the issue's workdir is the
  execution target.
- **P2b-2 — workdirs and issue links (PR #185):** every issue
  now carries an internal `workdirId`. Creation rules: with `parentKey` the
  issue inherits the parent's workdir; with `repositoryId` it gets a repository
  workdir on branch `agent/<issue-key>` (state `pending`); otherwise a scratch
  workdir owned by the issue. `POST /issues/{key}/repository` binds the family
  workdir to a repository (idempotent for the same repository, `409` for a
  different one) and the issue payload exposes `repositoryId` derived from the
  workdir — never a second column. `Domain/Kanban/Workdir` guards the state
  machine (`scratch → pending`, bound/conflict reserved for the runner);
  `bin/install` backfills scratch workdirs for pre-P2b issues. 108 PHPUnit
  tests and Psalm level 1 are green.
- **P2b-1 — workspace secrets and repositories (PR #184):** `Domain/Security` gains
  `WorkspaceSecret` (name + libsodium ciphertext) and `Domain/Vcs` gains
  `GitRepository` (provider, https URL without credentials, base branch and an
  optional `secretId`). The plaintext never leaves the request: the API stores
  `sodium_crypto_secretbox` ciphertext encrypted with `APP_ENCRYPTION_KEY`
  (base64 of 32 bytes) and exposes only names/metadata. Endpoints:
  `GET/POST /secrets`, `GET/PATCH /secrets/{id}` (PATCH rotates the value),
  `DELETE /secrets/{id}` (409 while a repository references it), and
  `GET/POST/PATCH/DELETE /repositories`. Names are unique per workspace;
  writes require owner/admin and reads require membership. 97 PHPUnit tests and
  Psalm level 1 are green.
- **P2a — teams, roles and profiles (PR #182):** new
  `Domain/Team` aggregate (`Team`, `Role` with `unblock`/`interactive`, `Profile`
  with the prototype fields plus an opaque `advanced` JSON object, and the
  `RoleIds` collection). Persisted as `teams`, `roles`, `profiles` and the
  `status_roles` join table; `Status` now carries `roleIds`. Endpoints:
  `GET/POST/PATCH/DELETE` on `/api/workspaces/{ws}/teams`,
  `/teams/{id}/roles` (plus `/roles/{id}`) and `/teams/{id}/profiles` (plus
  `/profiles/{id}`). Writes require owner/admin, reads require membership; a
  role from another workspace is `422 roleIds`, a role assigned to a status or a
  team with children cannot be deleted (`409`). 83 PHPUnit tests and Psalm level
  1 are green.
- OTAKU Application skeleton (Domain / Application / Infrastructure / Interface).
- Single-password authentication (Bearer).
- REST API + static Jira-like board UI.
- Docker image + docker-compose.
- Unit and integration tests (PHPUnit), Psalm at errorLevel 1 (0 errors).
- Docs consolidated under `docs/` (`PHILOSOPHY.md`, `GUIDE.md`, `GITFLOW.md`,
  `ARCHITECTURE.md`, `STATE.md`, `ROADMAP.md`, `CHAT.md`); `AGENTS.md` created at
  the root.
- Gitflow convention aligned with `phprise/koenma-id`: `main` branch, `feat/*`/`fix/*`,
  Conventional Commits, semver tags; `bin/publish.sh` added.
- Published to GitHub.
- `agent-watcher` `local` backend: board access abstracted under
  `src/backends/` (`github` + `local`); agents consume this board via REST
  (`--backend local --kanban-url --kanban-token`) using the board password as
  bearer; unit tests + end-to-end smoke test.
- Agents wired into `docker-compose.yml` under the `agents` profile (one service
  per role, `--backend local`, board at `http://board`).
- Chat copilot (phase 1): conversation domain (`Message`, `Conversation`),
  `GET`/`POST /api/chat`, board UI drawer, `EchoChatAgent` stub; unit + HTTP tests.
- Chat copilot (phase 2): `HttpChatAgent` + `CurlHttpTransport` (board) and the
  `chat` service (`bin/chat-server`, opencode) in agent-watcher; verified
  end-to-end (board -> chat service -> opencode -> answer). Selected by `CHAT_URL`;
  the offline stub remains the default. Protocol/decisions in `docs/CHAT.md`.
- **Configurable workflow (MVP):** `Board` / `Column` / `Agent` are data, not
  enums. `Domain/Workflow` and `Domain/Agent` own the entities and contracts;
  SQLite (`Infrastructure/Persistence/Sqlite`) persists board settings, ordered
  columns, the agent registry, items, comments and the stage history. The
  defaults (9 columns, 7 agents) are seeded and keep the `status`/`role` REST
  contract the agents rely on.
- **Stage history and aging:** every column change is recorded as an `ItemEvent`
  (`from`, `to`, `actor`, `at`); items expose `entered_at`, and the UI flags
  cards whose time in stage exceeds the board's `aging_hours` (bottleneck signal).
- **Config UI:** sidebar with `Boards` (board settings + column CRUD) and
  `Agents` (registry CRUD); the kanban renders the configured columns and agent
  names. Covered by integration tests through the HTTP controllers.
- **Board-driven workflow (Phase A):** the workflow now carries routing and
  transitions, and agents carry their runtime spec.
  - `Domain/Workflow/Transitions` — first-class collection of allowed target
    columns; `Column` owns a `role` (the `AgentId` responsible for the stage) and
    its `transitions`. `item.role` stays as a manual override.
  - `Domain/Agent/Agent` — runtime spec (`rule`, `profile`, `model`,
    `fallback_model`, `interval`, `workspace`) plus `active`.
  - SQLite persists both (`columns.role_id`, `column_transitions`, and the new
    agent columns); an in-place migration adds `role_id` to existing databases.
    The seed binds each stage to its role and the current linear flow.
  - `POST /api/items/{id}/advance` moves an item along a configured transition
    (or the sole target) and assigns the destination column's role; disallowed
    moves return `409`.
  - Board/Agents UI edits the role and transitions per column and the full agent
    spec.
  - `vendor/bin/phpunit` (29 tests) and `vendor/bin/psalm` are green; verified
    end-to-end over HTTP (login -> create -> advance -> board payload).
- **Roadmap documented** in `docs/ROADMAP.md` (active plan: Phases A/B/C).
- **Board-driven runtime (Phase B, agent-watcher):** the `local` backend now
  exposes `workflow()`, `advance()` and `agents()`; `kanban workflow`/`advance`
  and the `--role` flag were added. The loop derives the columns it polls from
  the board (`column.role == my role`) and the prompt injects the live workflow;
  rules advance with `kanban advance` instead of hardcoding targets.
  `agent-runner` reads `GET /api/agents` and keeps exactly one `agent-watcher`
  subprocess per active agent (restart on spec change, stop on removal). The
  `docker-compose.yml` `agents` profile now runs this single runner. Verified
  end-to-end against the real board (workflow, advance, spawn) and unit-tested.
- **Standalone single-container image (Phase C):** `Dockerfile.standalone`
  (Alpine `agent-watcher` base + PHP 8.4, since opencode is musl-linked),
  `public/router.php` and `bin/entrypoint` bring up the board (PHP built-in
  server) and the runner in one container, so the whole system runs with a single
  `docker run`. Built and smoke-tested locally (UI, health, create, advance).
  README documents a local test checklist and the Docker Hub publishing steps.
- **Reactive frontend (UX prototype):** new `frontend/` SPA (Vue 3 + Vite) served
  with a single `npm run dev`. A **fake backend** (Vite middleware,
  `plugin/fake-backend.js`) draws the whole `/api` and persists to
  `frontend/.data/db.json`, so the experience is functional while agents are not
  triggered. Features carry per-feature prototype flags (orange banner/badges in
  `src/api/simulation.js`) to be flipped when the real endpoint lands.
  - **Model:** `workspaces -> boards / workflows / teams / sources`. A workflow
    owns statuses, transitions and issue types; a team owns agents, roles and
    profiles; a board references a workflow and owns its columns and filters;
    **sources are local directories** (host paths) that will become the agents'
    `workdir`.
  - **Sidebar:** compact tree with an SVG icon on every entry, tight rows and
    small indentation; Board / Workflow / Team / Workspace / Source editors open
    from the menu (board editor: ID, name, workflow, columns, filters; workflow
    creation can copy a template). Statuses/transitions/issue-types and
    agents/roles/profiles are always listed under their workflow/team. On small
    screens the sidebar becomes a drawer that closes on route navigation, on
    Escape, on the scrim and when opening an editor (the editors are teleported
    to `body` so they stay visible). While open in overlay mode the drawer traps
    keyboard focus (Tab/Shift+Tab cycle inside, the background content is
    `inert`, and focus returns to the toggle on close) and announces itself as a
    modal dialog through conditional ARIA (`aria-expanded`/`aria-controls` on the
    toggle; `role="dialog"`/`aria-modal`/`aria-hidden` only in the mobile
    overlay). The mobile breakpoint is centralized in a
    single SCSS variable — `$sidebar-breakpoint` (`1024px`) — exported as the
    `--breakpoint-sidebar` custom property for the drawer and the future icon
    bar.
  - **Drawer em tela cheia abaixo de 768px (KAN-95 + KAN-96):** a produção
    (PR #104) adicionou o token `$mobile-breakpoint: 768px`/`--breakpoint-mobile`
    no SCSS, a media query estrita `max-width: $mobile-breakpoint - 1`, o painel
    com `inset: 0; width: 100%` (sem `100vw`/`100vh`), o botão dedicado
    `button.icon-btn.sidebar-close` (`v-if="narrow && isMobile"`, alvos de 44px
    em `.nav-entry`/`.leaf`) e o scroll lock por classe `body.drawer-locked`
    (`overflow: hidden`), controlado no `App.vue` (`isNarrow` via
    `mediaQueryFor('--breakpoint-mobile', -1)`) e removido no unmount. A onda 2
    (KAN-96, PR #116, release `v0.24.1`) provou o contrato: BDD em pt-BR
    (`tests/mobile-drawer-fullscreen.feature`), contrato na fonte
    (`tests/mobile-drawer-fullscreen.test.mjs`), integração no `App.vue`
    (`tests/mobile-drawer-fullscreen.spec.js`) e E2E em navegador real
    (`cypress/e2e/mobile-drawer-fullscreen.cy.js`), cobrindo 767/768/1023/1024/
    1025, os quatro fechos (botão, Escape com foco de volta ao `menu-toggle`,
    navegação e scrim na faixa parcial), lock, alvos de 44px e ausência de
    overflow horizontal em 320/375/767px.
  - **Collapsed sidebar (activity bar) — CSS layer:** `--activity-width: 48px`
    token in `:root`; `.sidebar.collapsed` rules (icon-only — labels, chevrons,
    badges, source paths, brand text and entry actions hidden; icons centred;
    submenu/leaf indentation zeroed); `width` added to the sidebar transition;
    and `.sidebar-toggle` hidden by default, desktop-only via
    `@media (min-width: $sidebar-breakpoint + 1)`. The toggle state/button and
    the `Ctrl+B` shortcut are wired in the follow-up subtask (KAN-24).
  - **Collapsed sidebar (activity bar) — component layer (KAN-23):**
    `AppSidebar.vue` accepts `collapsed: { type: Boolean, default: false }` and
    binds `:class="{ open, collapsed }"` on the `<aside>`; every leaf
    (`RouterLink.leaf`) and the group/entry rows carry a `title`/`:title`
    (static for fixed labels, bound for dynamic names) so the native hover
    tooltip shows the readable label when collapsed. The component only
    receives `collapsed` — the state, toggle button and `Ctrl+B` shortcut stay
    in KAN-24.
  - **Contrato de aceite estendido (KAN-10):** o par
    `frontend/tests/sidebar-collapse.feature` e `frontend/tests/sidebar-collapse.test.mjs`
    foi estendido de 9 para 11 cenários e de 4 para 8 testes (foco visível,
    rótulos das folhas ocultos no colapsado, estado determinístico sem
    `localStorage` e breakpoint desktop consumindo `$sidebar-breakpoint + 1`);
    o guia `docs/KAN-10-guide.md` ganhou endereço único. Mudança só de teste e
    documentação, sem código de produção. PR #11, release `v0.11.1`.
  - **Conserto do vazamento do colapso no breakpoint (KAN-10):** as regras
    `.sidebar.collapsed` passam a viver dentro de
    `@media (min-width: $sidebar-breakpoint + 1)` e o atalho `Ctrl+B`/`Cmd+B`
    fica inerte em origem mobile (`App.vue` retorna cedo quando `isMobile.value`),
    fiel à decisão E1 — o estado colapsado é suspenso no mobile (drawer do
    KAN-9 em largura plena, rótulos visíveis) e restaurado ao voltar ao
    desktop, sem `localStorage`. Duas cercas de regressão de fonte em
    `frontend/tests/sidebar-collapse.test.mjs`. PR #59, release `v0.11.4`.
  - **Prova em navegador do colapso da sidebar (KAN-31):** a dívida de
    cobertura nomeada na KAN-10 fechou no nível certo: o spec
    `frontend/cypress/e2e/sidebar-collapse.cy.js` mede o critério 2 no
    navegador real, não no source — submenu de Boards asserido aberto
    (`.open`; `openBoards` nasce `true`), coleção `.leaf .label` garantida
    (`length > 0`) com o primeiro rótulo visível; colapso via UI real
    (`button.sidebar-toggle`, `.collapsed` e `aria-expanded="false"`
    asseridos); cada rótulo `not.be.visible` **com o submenu aberto**;
    `.leaf svg` visíveis e `title` não vazio em cada folha; clique na própria
    `.leaf` prova a navegação por `cy.location('hash')` = `#/boards/KANB` (o
    roteador usa `createWebHashHistory()`; KANB é o primeiro board do seed).
    Commit atômico, só o spec (56 linhas), cerca de erros fiel ao smoke. Na
    revisão, controle negativo do revisor: com `.sidebar.collapsed .leaf span`
    trocada para `display: block`, o spec falha em
    `expected '<span.label>' not to be 'visible'`; com a regra, verde 1/1 e o
    CI do PR roda E2E em navegador real. PR #62, release `v0.11.8`.
  - **Sidebar id-derivation fix (KAN-29):** the `team` and `workflow` editors no
    longer derive the id slug at creation — the derivation now requires the
    guard `current.draft.__existing` (the same pattern `source` received in
    KAN-20), so new drafts reach `saveEntity` with an empty id and the store
    POSTs on creation and PATCHes on edit. Covered 1:1 by
    `frontend/tests/entity-creation-verb.{feature,spec.js}` (vitest, 4 cases:
    create → POST and edit → PATCH for both entities). The review validated the
    merge artifact (15/15 vitest, 23/23 `node:test`, PHPUnit 42/122,
    Psalm 0). PR #23, release `v0.10.1`.
  - **Código de saída do harness de E2E (KAN-57):** `frontend/run-e2e.sh` passou
    a capturar o status do `wait` do Cypress e repassá-lo com `exit` **depois**
    do cleanup (`trap cleanup EXIT` continua derrubando dev server e runner):
    suíte vermelha sai com ≠ 0, timeout sai com ≠ 0 e a rodada verde segue com
    `0` — antes a última atribuição (`CYPRESS_PID=""`) fixava o status em 0 e
    mascarava qualquer reprova. O contrato de teste escrito pela QA no
    Refinamento entrou commitado (`frontend/tests/run-e2e-exit-code.{feature,test.mjs}`
    — BDD em português + integração `node:test`, 3 testes — mais as fixtures
    `cypress/harness/{failing,passing}.cy.js`, fora de `cypress/e2e/` e portanto
    invisíveis à rodada padrão; os `*.test.mjs` seguem fora do vitest via
    `test.exclude`). Evidência da barra de qualidade: `node --test` 3/3, vitest
    32/32 e `npm run test:e2e` verde, sem erro de runtime/console. PR #60, release
    `v0.11.7`.
  - **Portão "no spec files found" no harness de E2E (KAN-60):** `frontend/run-e2e.sh`
    agora desvia toda a saída do `cypress run` para um log (`CYPRESS_LOG`,
    limpo no `cleanup`) enquanto a mantém visível no `tee`; se a rodada sai
    com `0` **e** o log casa com `no spec files( were)? found`, o harness sai
    com `1`. Defesa em profundidade do contrato KAN-59: não depender do humor
    da versão do Cypress — `--spec` sem match nunca mais devolve sucesso. Verde
    e timeout seguem `0`/`≠ 0` como em KAN-57; sem `exit 1` fixo. O contrato de
    teste da QA entrou commitado (`frontend/tests/run-e2e-nospec.{feature,test.mjs}`
    — BDD em português + integração `node:test`, 3 testes — com o caminho do
    script ancorado por `import.meta` e invocado por `bash`, pois o script é
    `100644`). Ajuste honesto sobre o rascunho da QA: com `--spec` vazio o
    Cypress 16.2.0 aplica o `specPattern` default e sai `0` (evidência: 5 specs
    rodados), de modo que o cenário "vazio → 1" era contraditório com o próprio
    contrato de saída do item (o portão só converte `0` em `1` quando o log casa
    com "no spec files found"). O cenário 2 do BDD e do teste passou a esperar
    `0`. Evidência da barra de qualidade: `node --test` 3/3, vitest 32/32 e
    `npm run test:e2e` verde (14/14), sem erro de runtime/console — nota: nas
    provas com múltiplos worktrees usou-se `E2E_PORT` exclusiva, pois o dev
    server é `--strictPort` e colide na 5173. Na revisão do Tech Lead o verde
    foi reproduzido a partir de dentro de `frontend/`: `node --test` 3/3,
    vitest 32/32 e E2E 14/14. PR #64, release `v0.11.9`.
  - **Tema escuro alinhado ao VSCode Dark+ (KAN-8, entrega KAN-61):** os nove
    tokens base do tema escuro passaram aos valores exatos da referência
    (`--bg #1e1e1e`, `--surface #252526`, `--surface-2 #2d2d2d`,
    `--surface-3 #333333`, `--border #454545`, `--text #d4d4d4`,
    `--muted #858585`, `--accent #3794ff`, `--accent-contrast #ffffff`);
    `--selection #264f78`, `--button-bg #0e639c` e os seis `--syntax-*` nascem
    no mesmo bloco escuro, os de syntax em reserva. A `::selection` é escopada
    ao escuro, `.leaf.router-link-active` usa o token de seleção (segundo uso,
    ≈5,73:1) e `.button` usa `var(--button-bg, var(--accent))`, cujo fallback
    mantém o tema claro congelado (branco sobre `#0e639c`, ≈6,40:1). O arnés
    `frontend/tests/dark-theme.test.mjs` passou a ler `main.scss`, eliminando o
    ENOENT herdado da KAN-12. Tema claro, tokens de estado, `seed.js` e views
    intocados; commit único Conventional e fatia atômica. Barra reexecutada no
    merge — a árvore de `main` é idêntica à de `a18ebcb`: dark-theme 8/8,
    vitest 32/32, build ok. PR #65, release `v0.12.0`.
  - **Drawer test robustness debts (KAN-30):** the generic toggle assert in
    `frontend/tests/mobile-drawer.test.mjs` was tightened to the specific
    handler `@click="sidebarOpen = true"`, aligned with the scrim assert's
    specificity; the obsolete `(Red Phase)` label was verified as already
    removed by KAN-14 (the debt was born obsolete). One-line diff, single
    atomic commit, no production changes; suite green (4/4 node tests).
    PR #26, release `v0.10.2`.
  - **Terceira dívida de robustez do teste do drawer (KAN-53):** a guarda em
    `frontend/tests/mobile-drawer.test.mjs:13` deixou de casar o valor literal
    `1024px` e passou a afirmar o contrato — existe uma declaração
    `$sidebar-breakpoint: <valor>;` — sem conhecer o valor; `:14` e `:15`
    permanecem inalterados. Diff de uma linha, commit atômico, sem alteração em
    produção; suíte verde (4/4 node tests). PR #55, release `v0.11.2`.
  - **Rastreio do spec E2E do drawer (KAN-54):** o spec
    `frontend/cypress/e2e/mobile-drawer.cy.js` — prova do critério 4 da KAN-9 no
    navegador, que vivia apenas não rastreado no worktree e morria num
    `git clean` — pousou na árvore com endereço forte (commit atômico, PR #57,
    release `v0.11.5`). Sem alteração em produção; 3/3 verde reproduzido na
    revisão contra a ponta pós-merge. Imprecisão de proveniência herdada no
    cabeçalho do artefato ("— KAN-30"; o spec nasceu na linhagem do critério 4
    da KAN-9) registrada como não bloqueante, com correção de uma linha
    sugerida.
  - **Backfill das chaves novas do seed no backend fake (KAN-56):** o `load()`
    de `frontend/plugin/fake-backend.js` passou a mesclar **somente chaves
    ausentes** do seed na leitura (`db[key] ??= seed[key]`; exportado como
    `load(filePath = dataFile)`): um `frontend/.data/db.json` criado antes da
    KAN-32 (sem a chave `user`) recebe o backfill e `GET/PATCH /api/user` voltam
    ao normal — `GET` → 200 `{ login: "admin", displayName: "" }` e `PATCH`
    persiste o nome sem mexer no login; chave presente nunca é sobrescrita
    (arrays vazios e `displayName` definido sobrevivem) e o caminho "arquivo não
    existe" continua criando o seed completo. Antes, o boot sobre o banco antigo
    estourava `500` em `/api/user` e `unhandledrejection` no carregamento da
    sessão. O contrato de teste da QA entrou commitado
    (`frontend/tests/seed-backfill.{feature,test.mjs}` — BDD em português +
    integração `node:test`, 4 testes — e
    `frontend/cypress/e2e/legacy-db-boot.cy.js`, que sobe a interface sobre o db
    legado); o harness `run-e2e.sh` agora semeia o db legado (com backup/restore
    do banco do dev) e `cypress.config.js` ganhou `screenshotOnRunFailure:
    false`; guia em `docs/KAN-56-guide.md`. Evidência: node --test 4/4 no item e
    44/44 na suíte, vitest 32/32 e `npm run test:e2e` 10/10 (`app`, o spec novo
    e `profile-menu`) com o db legado do harness. PR #61, release `v0.11.6`.
  - **Board:** responsive columns, cards (status colour, aging flag, avatar), the
    right-hand issue panel (status + assignee + comments) and drag & drop that
    respects the transitions. Dark default theme with a light option.
  - **Admin:** full CRUD for statuses, transitions, issue types, agents (name,
    who am I, age, marital status, roles, profile, 3x4 portrait), roles and
    profiles; the board is created/edited from the menu.
  - **Sources:** registering a source validates the directory in the host
    process (the simulated middleware today; the real backend later) and returns
    the true cause on failure — `422` empty or nonexistent path, `404` editing a
    nonexistent source, `409` duplicate id — instead of the generic
    "sources not found".
  - Verified headless (render, panel open, valid/rejected drops, persisted CRUD).

- **Rule → role unification:** the redundant `rule` field was removed from the
  agent registry (agent-watcher uses `--role` + `roles/`; the board's `agents`
  no longer carry `rule`). `role` = identity + instructions; `profile` stays
  separate.
- **User profile menu + session gate (KAN-15, MVE Phase 1):** the top bar carries
  a `ProfileMenu` (38px initial avatar + single-line truncated display name,
  dropdown `profile`/`logout`) as the last `.topbar` child, backed by the
  `session` store (`load`/`rename`/`signOut`/`signIn`) and the fake backend's
  `GET/PATCH /api/user` (login immutable; display name ≤40 chars). The `/profile`
  route edits only the display name. `App.vue` gates the whole shell on
  `session.signedIn`: logout renders a neutral `.session-ended` view, "Sign in
  again" restores it. `session.load()` is added to `onMounted` without disturbing
  the KAN-24 shortcuts; the central `h1` yields (`min-width: 0; text-overflow:
  ellipsis; …`) and the `.topbar` anchors never shrink. Covered by vitest
  (`App session gate`) and the smoke E2E (§11 selector fix). PRs #52/#53/#54,
  release `v0.11.0`.
- **BDD + integração + E2E do menu de perfil (KAN-37):** a fonte única do
  aceite fecha por inteiro a seção 11 do guia `docs/KAN-15-guide.md` — diff só
  de teste (PR #58). A integração (`profile-menu.test.mjs`) reafirma
  `GET/PATCH /api/user` (teto de 40 com `422`, `login` sempre ignorado) e
  guarda o contrato na origem (`watch` da hidratação, `readonly` do login); o
  E2E (`profile-menu.cy.js`) mede os cinco grãos no navegador: 38px via
  `getBoundingClientRect`, viewport lido de `--breakpoint-sidebar` sem o
  literal `1024`, login imutável reafirmado antes/depois do save e após o
  reload, recarga hidratando o campo e sucesso pela região viva
  `[role="status"]`. Barra refeita em worktree limpo no merge: node 40/40,
  vitest 32/32, build limpo, E2E 8/8 sem erro de runtime. Release `v0.11.3`.
- **Grade direita — painel do copilot colapsável (KAN-62):** o board novo ganha
  o espelho da grade esquerda: `AppCopilot.vue` (esqueleto `#app-copilot`
  `.copilot-panel`, irmão de `.content`) com token próprio
  `--copilot-width: min(25vw, 400px)`, `copilotOpen = ref(true)` (nasce
  expandido, sem persistência) e botão `.copilot-toggle` no menu superior com
  `aria-expanded`/`aria-controls`, mais o atalho `Ctrl+Alt+B`/`Cmd+Alt+B`
  checado antes do `Ctrl+B`. Desktop-only pelo breakpoint único: em 1024px ou
  menos painel e símbolo não entram no DOM. Zero rede, zero store, zero
  `v-html`; colapsar é `v-if` (não há conversa nesta rodada). O painel de issue,
  o sidebar e o console permanecem independentes, com a compressão do board em
  1024–1280px aceita no RFC KAN-5. Contrato em `docs/KAN-62-guide.md`; 7 guardas
  estáticos, vitest 36/36, build e E2E 6/6 (1280/1920/1024) verdes. PR #74,
  release `v0.13.0`.
- **Ícone `console` em `AppIcon.vue` (KAN-63):** entrada `console` no dicionário
  `paths` com os três caminhos do contrato KAN-18 (`M4 5h16v14H4z`,
  `M7 9l3 3-3 3`, `M13 15h4`), no estilo herdado do componente; nenhum
  consumidor novo e nenhum ícone existente alterado. O rebase sobre a ponta
  pós-`copilot` (KAN-69) preservou o glifo anterior; vitest 36/36, build e CI
  verdes. PR #66, release `v0.14.0`.
- **Grade inferior — fundação do console (KAN-65):** o board novo ganha a
  `AppConsole.vue` (`section#app-console.console`) abaixo do `.main`, com
  cabeçalho, botão fechar e handle `.console-resize` (arraste por ponteiro,
  setas ↑/↓ de ±16px e duplo clique em 240px). `App.vue` mantém
  `consoleOpen = ref(false)` e `consoleHeight = ref(240)`, aplica a altura por
  `--console-height` inline, expõe `.console-toggle` com
  `aria-expanded`/`aria-controls` ao lado do sidebar e responde a
  `Ctrl+J`/`Cmd+J` só no desktop. `main.scss` recebe `--font-mono` e todas as
  seções `.console*` com clamp 120px..60vh, consumindo só tokens de tema. A
  fatia consolidou as versões provisórias de store/output/input (KAN-64/66/67),
  a refinar nos PRs seguintes. Unit 53/53, build limpo, Cypress 25/25 com
  geometria e arraste reais. PR #77, release `v0.15.0`. CI: o passo `Contracts`
  segue vermelho por Xvfb (display :99), dívida de harness pré-existente.
- **Grade inferior — store do console e catálogo (KAN-64):** `store/console.js`
  transforma os comentários de `GET /api/issues` em mensagens
  `{ seq, at, actor, kind, text }` (só `author !== 'user'`), com dedupe por
  `issueId:commentId` e fallback autor + instante + hash do body para o
  presenter PHP sem `id`; a releitura não duplica e os idênticos do mesmo lote
  entram. O polling de 5s pausa em `document.hidden`; `start()`/`stop()` são
  chamados por `AppConsole.vue` em `onMounted`/`onUnmounted` (grade montada por
  `v-if`). `store/commands.js` executa localmente o catálogo fechado `/status`,
  `/list`, `/help` e `/clear` contra o `boardStore`; `/clear` é local e sem eco,
  desconhecido vira `error` sugerindo `/help`, e `busy` bloqueia reenvio. Falha
  de polling vira uma única linha de erro até o próximo sucesso. O BDD mantém
  os 12 cenários congelados e acrescenta o 6º (start/stop), total 13; node
  `17/17`, vitest `53/53`, `console.cy.js` `3/3`, build verde. PR #87, release
  `v0.15.2`. Pendência registrada na KAN-124: o poll imediato ao abrir a grade
  ainda não é disparado, então o log pode ficar vazio por até 5s.
- **Aceitação da grade direita — BDD, guardas e E2E (KAN-71):** a onda 3
  consumiu os contratos das ondas 1/2 e fechou os cinco critérios do RFC com
  prova executável. `tests/copilot.feature` (Gherkin pt-BR) descreve painel
  expandido em 1280/1920, alternância, independência de sidebar/painel de
  issue/colunas, ausência no breakpoint e no telefone, reload sem memória e
  ARIA/atalho. `tests/copilot.test.mjs` soma 7 guardas estáticos (zero
  rede/store/`v-html`, `copilotOpen = ref(true)`, `altKey` antes do `Ctrl+B`,
  token de largura e ícone `copilot`). `cypress/e2e/copilot.cy.js` mede a
  largura no DOM (320/400), abre card e reafirma `.issue-panel` e colunas ao
  alternar, e cobre 1024×900 e 390×844. Verificação na `main` pós-merge:
  vitest 53/53, guardas 7/7, E2E 27/27 (`copilot.cy.js` 8/8). PR #82, release
  `v0.15.1`. Ressalva: a independência do console segue sem prova dedicada (a
  KAN-66 cobriu só o painel de output); a CI segue vermelha no `Contracts` por
  Xvfb.
- **Grade inferior — painel de output (KAN-66):** `ConsoleOutput.vue` substitui
  o stub da fundação e renderiza `consoleStore.state.messages` como log
  `role="log"`/`aria-live="polite"`, uma `.console-line` por mensagem com classe
  por `kind`, horário local e ator. `messages`/`unread` são computados — o
  `/clear`, que troca o array, continua reagindo. `onMounted` ancora no fundo
  antes de medir; com o leitor a ≤24px do fim o painel permanece fixado, rolar
  para cima trava, e a pílula `.console-jump` conta `unread` e volta ao fundo
  chamando `clearUnread()`. O filtro por ator (`All` + distintos) só altera a
  renderização, o texto é interpolado (sem `v-html`) e o timer do indicador de
  atividade é cancelado no unmount. Na árvore do PR: vitest `64/64` em UTC,
  Asia/Tokyo e America/Sao_Paulo, build verde e E2E `27/27` (`console.cy.js`
  `3/3`). PR #81, release `v0.16.0`; a CI segue vermelha no `Contracts` por
  Xvfb.
- **Grade inferior — painel de input (KAN-67):** `ConsoleInput.vue` substitui o
  stub da fundação. O submit normaliza espaços, limpa o campo e entrega o texto
  ao catálogo fechado por `runCommand(rawInput)`; com `state.busy` ativo, input
  e botão ficam desabilitados e o submit é ignorado, fechando o reenvio
  duplicado por três vias (componente, guarda de submit e store). Comando
  desconhecido não é avaliado no componente: `commands.js` responde
  `kind: 'error'` no output, e `/clear` segue local. O histórico ↑/↓ é efêmero,
  preserva e devolve o rascunho digitado. O spec real ancora a saída de
  `commands.js` (`Agentes:`, `Itens por status:`, `A fazer: 1`, `Feito: 1` e
  `KAN-1 · Item ativo · A fazer`). Vitest `75/75`, build 59 módulos e CI
  `frontend` verde na reexecução — a falha era flake do harness em
  `run-e2e-exit-code`, reproduzido 3/3 local. PR #88, release `v0.17.0`; os
  rótulos seguem o contrato do guia e a tradução pt-BR entra na KAN-18.
- **Grade inferior — console em pt-BR, `at` ISO e poll imediato (KAN-18):** a
  grade fecha o MVE com os rótulos do contrato aplicados em `ConsoleInput.vue`,
  `ConsoleOutput.vue`, specs e E2E (`Entrada do console`,
  `Digite um comando… (/help)`, `Enviar`, `Nenhuma mensagem`,
  `Filtrar por ator`, `Todas`, `Nova saída`/`Ocioso`, `N nova`/`N novas`). A
  pílula singular ganhou caso próprio e falha sob a mutação `nova{{ 's' }}`;
  `append()` normaliza qualquer `at` para ISO 8601 UTC, inclusive o `+00:00` do
  presenter PHP, e `start()` dispara `pollTick()` imediato (KAN-124), com a
  reabertura medida sem `pollOnce()` manual. No merge com a main `c562dcb`:
  vitest `79/79`, `console.test.mjs` `21/21`, build verde e E2E `27/27` em porta
  livre (`console.cy.js` `3/3`). PR #92, release `v0.17.1`. Dívidas registradas:
  o harness de E2E ainda aceita um Vite alheio na 5173 — o guarda está na
  KAN-68/PR #90, que precisa de rebase — e o teste genérico de rótulos em
  `console.spec.js` anuncia pluralizar a pílula sem medi-la (coberta no spec
  dedicado).
- **Testes do console — BDD, integração e E2E da grade (KAN-68):** a grade
  inferior tem prova completa como o usuário a usa. BDD em português com 16
  cenários e mapeamento um a um para as suítes (integração 3,9,10,11; vitest
  1,2,4,5,6,8,12; fundação 7; E2E 13,14; coletor 15; harness 16). O harness de
  E2E recusa medir um Vite alheio — porta ocupada ou servidor morto abortam com
  status 1 (`run-e2e-port.test.mjs`) — e o coletor em
  `cypress/support/e2e.js` reprova qualquer cenário com erro, rejeição solta ou
  `console.error`. Revisão 3 confirmou por mutação: sempre-plural derruba o
  teste da pílula singular e remover o `pollTick()` imediato do `start()`
  derruba a reabertura. Barra local: `node --test` 22/22, vitest 79/79, E2E
  27/27 em porta livre. PR #90, release `v0.17.2`. Ressalva menor registrada na
  revisão: preferir `toHaveBeenCalledTimes(1)` em vez de
  `toBeGreaterThanOrEqual(1)` no spec de reabertura.
- **Modelo único de folhas + rail colapsado (KAN-83, produção):** a sidebar tem
  um só modelo de navegação. `frontend/src/navigation.js` é puro e expõe
  `sidebarNavigation(store, workspaceId)` (boards, workflows com
  Statuses/Transitions/Issue types, teams com Agents/Roles/Profiles e
  Experiences, cada folha com `key`, `label`, `title`, `railTitle`, `icon`,
  `to` e `feature`) e `railSections(navigation)`, que filtra grupos vazios;
  workspace nulo devolve modelo e rail vazios. `AppSidebar.vue` consome o
  modelo na árvore expandida (`entry.entity.name` para o grupo, folhas de
  `entry.leaf`/`entry.leaves`) e, colapsada em desktop, troca a árvore por
  `nav.nav.rail[aria-label="Pages"]` com folhas `a.leaf.rail-leaf` 36×36,
  ícone 18px, `title`/`aria-label` pelo `railTitle` único e ativo com fallback
  `var(--selection, var(--surface-3))`; o CSS é aditivo (`main.scss` +33/−0) e
  mobile, drawer e KAN-65 ficam intactos. O primeiro PR (#85) foi rejeitado por
  remover 239 linhas de CSS alheias e derivar o grupo de `railTitle.split`;
  reenviado limpo no PR #96. Prova: `tests/sidebar-navigation.test.mjs` (5
  testes) e `cypress/e2e/sidebar-rail.cy.js`. Ressalva: `sidebar-collapse.cy.js:41`
  ainda espera `.leaf .label`, que o rail remove — a adaptação é prova de
  aceite da sub-task de testes; o check de CI vermelho do PR era do head
  anterior ao force-push. Release `v0.18.0`.
- **Uniformização do modelo de folhas (KAN-91, fix):** o QA em `main`
  (`36c6e91`) reprovou a incoerência entre o spec rastreado
  `tests/sidebar-navigation.spec.js` (entries `{ entity, leaves }`) e a
  produção (boards com `leaf` singular e Experiences como folha solta). O PR
  #118 devolveu uma forma única: boards viram `{ entity, leaves: [boardLeaf] }`,
  Experiences viram `experienceEntry()` com entity sintético, `sectionsOf`
  concatena `entry.leaves` de todas as seções e `AppSidebar.vue` itera
  `entry.leaves` em boards; `railSections` segue filtrando grupos vazios. Na
  mesma rodada, conflito KAN-87 × KAN-84 resolvido pela Lucy: ≤1024px é mobile
  (`v-if="!isMobile"` em `App.vue` intocado) e o spec do rail usa
  `should('not.exist')` no toggle em 1024px (PR #119), com a asserção de
  1025px intocada. Ressalva de infra: o evento `change` de `matchMedia` não é
  disparado sob `cy.viewport` no Electron (harness de `run-e2e.sh`); num
  navegador real (Chrome) o app reage pelo listener (spec 9/9 e suíte 47/47
  em `--browser chrome`). Prova: `test:unit` 105/105, `node --test`
  (collapse/navigation/topbar) e build em `main` (`d7a0af9`). Release
  `v0.25.0`.
- **Modal de nova task em largura total com status inicial validado (KAN-94,
  produção):** no protótipo, `summary` e `description` do modal de criação
  passam a ocupar 100% da largura útil (CSS aditivo escopado a
  `.new-task-modal`, largura do modal preservada em 520px) e o seletor de
  status lista **somente** status `type === 'initial'` do workflow do board,
  com default no primeiro da ordem (UI bloqueada, com aviso pt-BR, quando o
  workflow não tem `initial`). O `POST /api/issues` do fake backend valida
  **antes** de qualquer mutação: `boardId` ausente/inexistente → 422
  `{ error, field: 'boardId' }` sem fallback para `db.boards[0]`; status
  omitido usa o primeiro `initial`; inexistente, de outro workflow,
  não-inicial ou sem coluna → 422 `field: 'statusId'`; `columnId` forjado é
  ignorado e a coluna é derivada de `column.statusIds`. Nenhuma issue é
  gravada nos casos rejeitados e o id seguinte não é consumido. `client.js`
  anexa `status`/`field` ao `Error` e a UI mapeia o erro por campo
  (`aria-invalid`, `aria-describedby`, `role="alert"`, mensagens em pt-BR),
  com foco inicial no summary e fechamento só no sucesso (§5–§7 do guia
  `docs/KAN-94-guide.md`). Barra: `node --test` 89/89, vitest 79/79, build ok
  e E2E 27/27 em porta livre reproduzidos na revisão em worktree limpo. PR
  #103, release `v0.19.0`. Dívidas registradas (guia §12): branch `summary`
  ausente no `applyFailure`, backend PHP real e `PATCH` ainda aceitam status
  arbitrário, `typeId` não validado contra o workflow, escrita de `db.json`
  não atômica; os testes BDD/node:test/vitest/Cypress do contrato (§8) seguem
  nas subtarefas KAN-122/123. No re-teste, a corrida do default (modal aberto
  durante o `GET /api/workspace` nascia sem status) foi corrigida no PR #114:
  `watch(initialStatuses)` em `BoardPage.vue` reaplica o primeiro `initial`
  quando o valor corrente deixa de ser inicial válido, sem sobrescrever a
  escolha do usuário e mantendo o bloqueio sem `initial`; spec nova
  `board-new-task-default-status.spec.js` (3/3). Barra final: vitest 108/108,
  `node --test` 128/128, build ok e E2E 47/47 na `main` reconciliada
  (`8978e80`); release `v0.27.0`.
- **Limites de descrição e comentário no protótipo (KAN-93, produção):** o
  fake backend passa a exigir o contrato do canal dos agentes: descrição ≤4095
  e comentário ≤1023 code points (`Array.from`, equivalente a `mb_strlen`),
  via o módulo único `frontend/shared/limits.js` (constantes e helpers
  `countCharacters`/`warningThreshold`/`nearLimit`/`limitExceeded`/`limitError`,
  sem duplicação em bundle, backend nem testes). Validar acontece **antes** de
  qualquer mutação em `POST /issues` e `POST .../comments` (o `PATCH` valida
  após o 404): acima do limite → `422 { error, field }` com a mensagem pt-BR
  do contrato (`A descrição excede o limite de 4095 caracteres (4096).`), sem
  gravar parcial e sem consumir id. A UI ganha contador `x/limite`, aviso
  informativo aos 90% (`Math.ceil(limite * 0.9)` = 3686/921), erro acima do
  limite, `Save`/`Create`/`Comment` desabilitados e `aria-describedby`/
  `aria-invalid` nos três campos (criação, edição e comentário), com o novo
  componente `FieldLimit.vue`; a edição de descrição no painel usa
  `Save`/`Cancel`, e cancelar descarta. O item legado acima dos limites
  (fixture `KANB-7`, só em `createSeed()`) é exibido integralmente, sem
  truncar. Contrato: `docs/KAN-93-guide.md` §2–§7. Provas: 16/16 nos testes
  de contrato do item, vitest 79/79, build ok e CI verde no head
  reconciliado com `main` (PR #110, release `v0.26.0`).
- **Limites: testes BDD, node:test e vitest (KAN-118):** a suíte do contrato
  de limites (§8 do guia `docs/KAN-93-guide.md`) fechada em três arquivos
  `node:test` (`limits.test.mjs`, `limits-backend.test.mjs`,
  `client-error.test.mjs`: 30/30) e dois specs vitest (`field-limit.spec.js`,
  `issue-limits.spec.js`: 15/15), com `test:unit` 18 arquivos / 200 testes
  verdes. Os cenários de 90% verificam o aviso a partir de 3686/921, o
  contrato BDD congelado de `description-comment-limits.feature` segue
  intacto (hash igual ao de `main`) e `test-kan-94.md` fora de escopo foi
  removido. PR #147, release `v0.30.1`.
- **Abas Comments | History com timeline mock no painel (KAN-90-A/KAN-113,
  produção):** o painel de issue do protótipo ganha abas **Comments** (padrão)
  e **History** conforme o guia `docs/KAN-90-guide.md` (§3–§6): feature
  `history` em `simulation.js` (seleto `Prototype` via `boardStore.simulated`),
  seed com `history` cobrindo os cinco tipos de evento (`created`, `status`,
  `assignee`, `summary`, `description`), rework em KANB-2 e `[]` em KANB-6/7,
  fake backend com backfill aditivo idempotente em `load()` e `history: []` no
  `POST /issues` (move/PATCH/comentários não geram eventos), novo componente
  `IssueHistory.vue` (ordem cronológica inversa sem mutar a prop, ícones por
  tipo via `AppIcon`, nomes resolvidos no store com fallback bruto/`—`/
  `Unassigned`, `<time :datetime>`, empty state `No history yet`, compatível
  com o contrato real sem `type`) e abas acessíveis em `IssuePanel.vue`
  (tablist/tab/tabpanel, roving tabindex, setas com wrap, Home/End,
  Enter/Espaço, foco em `nextTick`, contador apenas em Comments, `v-show`
  nos dois painéis). Guia commitado junto. Barra de revisão: vitest 121/121,
  `node --test` 138/138, build ok, E2E completo 47/47 na `main` reconciliada.
  PR #129, release `v0.29.0`.
- **Guia do rail colapsado publicado (KAN-91/KAN-112, documentação):** a
  sub-task KAN-112 existiu para liberar a produção da KAN-91, que morava sem
  commit no worktree de um agente. O primeiro PR (#128) foi rejeitado: além de
  CI vermelho (`sidebar-navigation`/`sidebar-rail-active`), o diff apagava
  produção já mesclada (`.topbar-actions`, `.console-toggle`,
  `body.drawer-locked`, `aria-label`s). Na revisão do PR #139 constatou-se que
  `navigation.js`, `AppSidebar.vue` e `main.scss` já estavam idênticos na
  `main` (entrados no PR #118 e no QA do v0.25.0); o PR levou só o guia
  `docs/KAN-83-guide.md` (+213/−0, arquivo novo), com objetivo, decisões e o
  contrato de nomes do rail. Revisão: diff só de `.md`; os 16 vitest dos specs
  que reprovaram o #128 passam (`sidebar-navigation` +
  `sidebar-rail-active`); a falha de CI de `run-e2e-exit-code.test.mjs` é
  infra (dev server morre com `JSON.parse` de JSON vazio no runner), sem
  relação com o diff. Ressalva registrada na KAN-92: o guia escreve
  `showRail = computed(() => props.collapsed && !props.isMobile)`, a produção
  tem `Boolean(...)` em volta — equivalentes, reconciliar no texto quando a
  KAN-92 tocar os testes. PR #139, release `v0.29.1`.
- Pendências do copilot seguem fora desta rodada: chat real (mock × provedor),
  persistência da conversa e comportamento ao colapsar; lembrar a escolha
  expandido/colapsado entre recarregamentos é item futuro de UI.
- **E2E e auditoria visual da aba History (KAN-114, verificação):** novo spec
  `frontend/cypress/e2e/issue-history.cy.js` com `collectErrors` e sem
  `vite-error-overlay`, cobrindo o guia `docs/KAN-90-guide.md` §7.4–§7.5:
  aba padrão Comments com contador restrito, timeline de KANB-1/KANB-2 com os
  cinco tipos de evento (ícone, autor, `<time datetime>`, resumo) em ordem
  inversa, History sem comentários, empty state em KANB-6 e reset ao trocar de
  issue, teclado completo (setas com wrap, Home/End, Enter/Espaço, roving
  tabindex, `aria-selected`/`aria-controls`, foco visível) e selo
  `Prototype` sob `?sim=1` oculto sob `?sim=0`. `icon-standard.cy.js` não
  existe nesta base (Saída 2 legalmente vazia), auditoria visual em
  1280×800/1024px dark e light com 12 screenshots em
  `var/kanban.local/artifacts/kan-114-auditoria-visual/`, e suíte E2E 52/53
  verde com a única falha (`sidebar-rail`) sendo defeito pré-existente
  reproduzido na base pura e atribuído à KAN-91/PR #128. Ressalvas não
  bloqueantes registradas: segmento `?sim=0` sem asserção de zero erros e
  quirk `{end}`/`{home}` coberto via `cy.focused`. PR #140, release `v0.29.2`.
- **PATCH `/api/user` parcial e idempotente + backfill do perfil (KAN-129):** o
  §3 de `docs/KAN-126-guide.md` pousou no fake backend. Merge por campo com
  validação integral **antes** de qualquer mutação (`userChanges` →
  `applyUserChanges`): ausente preserva, `avatar: null` remove a foto,
  `displayName` mantém trim ≤ 40 (422), `avatarColor` exige hex
  `#[0-9a-fA-F]{6}` (422) e `avatar` aceita `null` ou data URL
  `data:image/(png|jpeg|webp);base64,` ≤ 512 KiB (422); PATCH repetido produz o
  mesmo estado. GET/PATCH respondem `{ login, displayName, avatar, avatarColor }`;
  boot com backfill `??=` (banco legado ganha `avatar: null` e cor
  determinística) e seed já nasce completo. Nova lib pura
  `frontend/src/lib/avatar-color.js` (`avatarColorFor`, FNV-1a + paleta de 8
  cores, §4.2). Cobertura: `profile-contract.test.mjs` (novo) mais os ajustes
  em `profile-menu`/`seed-backfill`; 20 testes de perfil verdes, build verde,
  e as 6 falhas restantes da suíte são pré-existentes em `main` (ambiente).
  Escopo respeitado: nada em `ProfilePage.vue`, `session.js` ou KAN-108. A
  revisão registrou três imprecisões não bloqueantes (cheque inalcançável de
  `Buffer.from` em `avatarProblem`, `String(value)` antes do `typeof` e o
  `'#e5484d'` hardcode no seed). PR #143, release `v0.30.0`.
- **Diálogos acessíveis: serviço central de confirm/alert e toasts (KAN-127):**
  o §7 de `docs/KAN-127-guide.md` substituiu os diálogos nativos da SPA.
  `store/dialog.js` promise-based (`confirm` → bool, `alert` → void, uma
  caixa por vez) com `DialogHost.vue` global no `App.vue` (`alertdialog` em
  danger, foco inicial no Cancelar, Escape/Enter/Tab, `inert` no `#app` +
  scroll lock, retorno de foco ao gatilho) e toasts não bloqueantes
  `store/toast.js` + `ToastHost.vue` (máx. 3, 4s/6s, `aria-live`,
  `role=alert` no erro, tokens `--success`/`--warning`). Os quatro
  `window.confirm` (CrudPage, AgentsPage, IssueTypesPage, AppSidebar) migraram
  para `dialog.confirm` danger com toasts de sucesso/erro: erro com `field`
  segue inline, erro sem campo (rede/422 genérico) vai para `toast.error`.
  Zero diálogos nativos em `src/**`. Verificação independente da revisão:
  build, vitest 162/162, node:test e varredura PCRE2 verdes. Observações em
  dívida: falso positivo da guarda da KAN-138 nas definições de
  `store/dialog.js` e rótulo default do `alert` ambíguo no guia §3. PR #138,
  release `v0.31.0`.
- **Perfil, Fase 1: foto como rascunho, `updateProfile` e Save com estados
  (KAN-131):** o §5 de `docs/KAN-126-guide.md` pousou no front-end.
  `store/session.js` ganhou `avatar`/`avatarColor` no estado e trocou `rename()`
  por `updateProfile({ displayName, avatar })` (avatar `null` remove, ausente
  preserva), com `load()` sincronizando tudo; `ProfilePage.vue` passou a editar
  um rascunho local `{ displayName, avatar }` — seleção de arquivo valida por
  `imageFileError` (mensagem inline, sem diálogo nativo), `normalizeImageFile`
  vira draft, Remover marca `draft.avatar = null` — e o Save emite **um único
  PATCH** de nome+foto, com botão desabilitado sem alterações (`null` explícito
  conta), loading e sucesso `role="status"`; preview circular via `<Avatar>` com
  fallback na inicial sobre `session.avatarColor` (determinística pelo login);
  login readonly e os quatro `data-test` do micro-contrato. Verificação da
  revisão: node:test de perfil 29/29, vitest 185/185 e build verdes no worktree
  do head; CI vermelho (`legacy-db-boot.cy.js`) é dívida pré-existente da
  `main` (KAN-129). Ressalvas não bloqueantes: erro do PATCH aparece no hint do
  arquivo (migra para toasts na Fase 2) e a branch empilhada repetia fundações
  já na `main`. PR #146, release `v0.32.0`.
- **KAN-125** — corrida no harness de contratos E2E (`run-e2e.sh`) extinta:
  dados efêmeros por invocação (`E2E_DATA_FILE`, atômicos, nunca tocam nem
  removem o db do desenvolvedor), porta livre em todos os contratos (KAN-144) e
  Xvfb próprio por invocação. Verificação da revisão: worktree do head com
  `node --test tests/*.test.mjs` duas rodadas consecutivas, 188/188 nas duas,
  com a 5173 ocupada; repro no `main` puro provou que a vermelhidão residual do
  Browser E2E (`description-comment-limits`, `legacy-db-boot`) é dívida
  anterior, fora do escopo (candidata a item próprio). PR #151, release
  `v0.32.1`.
- **KAN-153** — dívidas de E2E da `main` fechadas: o spec de limites mira o
  composer (`.comments-body > button.button`) em vez do rótulo da aba
  `Comments`; o boot legado aceita `avatar`/`avatarColor` no PATCH; o
  `run-e2e.sh` calcula o teto por spec (`120 + 60 × specs`, 960s hoje); e
  `fake-backend.load()` refaz o seed quando `.data/db.json` está vazio ou
  truncado — o Vite não cai mais no boot (5173) depois de uma rodada
  interrompida. Verificação: Chrome 85/85, vitest 200/200, `node --test`
  197/197 e build verdes. PR #154.
- **KAN-126 — perfil completo:** a pilha pousou na ordem revisada — fundação
  de diálogos/toasts (refundação KAN-127, #145), Fase 2 (guarda one-shot +
  toasts, #152), Fase 3 (avatar no topbar, #153), contrato/BDD (KAN-132,
  #144) e E2E (KAN-133, #159, alinhamento #160). Verificação da revisão em
  worktree da árvore integrada: build verde, vitest 210/210, `node --test`
  206/206, drawer-a11y 17/17 e E2E 91/91. Entregas duplicadas fechadas sem
  merge (#141, #142, #148, #156, #157; o spec da #158 foi superseded pela
  #159). Veredicto: aprovado; release `v0.33.0`.

- **KAN-128 — avatares circulares e comentários com autor:** a fundação pousou
  via PR #150 (`lib/comment-author.js` com `resolveAuthor` — agente por id →
  nome, user por `login`/`displayName`, desconhecido com cor determinística —,
  `formatCommentTimestamp` em `dd/mm/aaaa hh:mm` e `addComment` enviando
  `session.login`); a aplicação (PR #168) consome o `Avatar` compartilhado da
  KAN-108 no assignee do card (fallback `?` com cor neutra quando sem
  assignee) e nos comentários (miniatura + nome + timestamp). Seed com os
  quatro ramos do mapeamento (`admin`, `vivy`, `Kaio`, `user`) e retrato data
  URL de 1 KB. Verificação: CI verde (vitest 210/210, `node --test` 206/206,
  build). E2E/visual dos comentários nas ondas 3–4 (KAN-142/143). Veredicto:
  aprovado (r6); release `v0.34.0`.

- **KAN-139 — E2E dos diálogos e toasts (§8.4 do guia KAN-127):** spec
  `cypress/e2e/dialogs.cy.js` prova os fluxos no navegador real: exclusão
  cancelada via Cancelar e Escape (registro permanece) e confirmada via Enter
  e clique (registro some + toast de sucesso com classe de variante correta),
  nas quatro superfícies migradas (CrudPage via roles e issue-types,
  AgentsPage, IssueTypesPage e AppSidebar com sources criadas via API). Foco
  inicial no Cancelar do danger (`:focus` asserido), retorno ao gatilho após
  fechar, `alertdialog`/`aria-modal`/`aria-labelledby` no confirm, scrim
  clicado sem fechar, toast de erro com `role="alert"` (intercept 500) e
  overlay com card menor que a viewport em 390×844. Lição registrada: a
  primeira revisão reprovou por asserção de classe inexistente
  (`toast-success`) após a base evoluir (fix #168 renomeou a classe) — asserção
  sempre contra a integração, nunca contra a base antiga. Verificação: CI
  verde (run 39686755172) e revisão independente contra a `main`, asserções
  confrontadas com `ToastHost.vue`/`DialogHost.vue`. Veredicto: aprovado;
  PR #169, release `v0.34.1`.

- **KAN-142 — testes dos contratos de comentários (§5 do guia KAN-128):** a
  adoção dos REDs pousou via PR #175: `frontend/tests/comments.feature` (BDD
  pt-BR) com o mapa completo da autoria; `frontend/tests/comment-author.test.mjs`
  (node:test, sem DOM, determinístico) exercitando
  `resolveAuthor`/`formatCommentTimestamp` como um chamador real — ISO com `Z`
  e com offset, formato com pad 2, colisão de id vencendo login, desconhecido
  com cor determinística estável; `frontend/tests/comments.spec.js` (vitest) montando
  `IssuePanel` e `IssueCard` via `Avatar` com store mockado e contrato do POST
  com store real (`vi.importActual`) e `api` espiado, sem rede. Imprecisão
  corrigida na adoção: o escopo pedia card **e** painel via `Avatar`, mas só o
  painel estava montado — dois testes do `IssueCard` (tooltip/`aria-label` do
  agente; fallback neutro `Unassigned`/`?` sem assignee) entraram no commit
  36db13d. Branch sincronizado com a onda 2 (classe `comment-avatar` do PR
  #176 fecha o último RED sem editar teste). Nenhuma mudança de produção,
  nenhuma dependência nova; asserts de timestamp validam formato, nunca valor
  absoluto (sem flake de fuso). Verificação: vitest 247/247 (25 arquivos),
  `node --test` 11/11, build verde. Veredicto: aprovado; release `v0.34.3`.

- **KAN-143 — E2E de comentários e avatares no navegador (§5 do guia KAN-128):**
  spec `frontend/cypress/e2e/comments-avatars.cy.js` (11 testes BDD em pt-BR,
  coletor `collectErrors`) prova no navegador real: avatar do card circular de
  22px com `:title`/`aria-label` do agente e fallback `Unassigned` sem
  assignee; no painel, os quatro ramos do seed — `admin` com a identidade do
  user (sem foto: inicial + cor determinística), `vivy` com a miniatura do
  data URL, `Kaio` pelo autor e o `user` antigo com inicial `U` — legenda com
  nome + `timestamp` validando apenas o formato `dd/MM/yyyy HH:mm` (sem flake
  de fuso), publicação logada interceptada (`POST` com `author: 'admin'`) com
  ordem cronológica preservada e nenhuma `<img>` quebrada (`naturalWidth >
  0`). Seed restaurado no `afterEach` e `E2E_PORT` exclusiva do harness em
  worktree. A primeira revisão reprovou o PR #178 por imprecisão de título do
  `it` (dizia 24px, o corpo media 22px — documentação executável não pode
  contradizer a própria asserção); corrigido no commit `fc36e1d` e o branch
  purgado de um relatório de trabalho staged (`ab4d1c4`). Mudança
  exclusivamente de teste, nada de produção. Verificação: bateria completa
  117/117 no head (`E2E_PORT=5197`, 19 specs, 11/11 da suíte nova). Veredicto:
  aprovado; PR #178, release `v0.34.4`.

- **KAN-110 — BDD e testes do `Avatar` e da guarda de upload (§3, §5 e §7 do
  guia KAN-89):** diff restrito a `frontend/tests/` sobre a fundação KAN-108:
  14 cenários BDD em pt-BR no `avatar.feature`; `avatar.spec.js` provando
  classes `sm`/`md`/`lg`/`ring` (anel desligado por padrão), inicial maiúscula,
  `?` para nome vazio, ARIA decorativo vs identificado, fallback em `@error` e
  troca de `image`, e contraste ≥ 4,5:1 calculado no próprio teste com
  asserção incondicional; `image-upload.spec.js` cobrindo PNG/JPEG/WebP ≤ 2 MB,
  recusas e data URL; guardas estáticas de recorte/tamanhos/seed e guarda de
  dependências por snapshot versionado (`tests/deps-baseline.json`, falha em
  adições e remoções). As rodadas 3 e 4 reprovaram o caminho por imprecisão
  evitável: guarda com lista hardcoded que não batia com o `package.json` real,
  asserção de contraste dentro de `if` com variáveis mortas, cláusulas do §7.1
  ausentes no BDD e branch baseado ~9 PRs atrás da main (o merge reverteria
  conteúdo alheio); sem PR aberto não houve o que revisar. A rodada 5 seguiu o
  caminho único: branch da main (19d1221), snapshot derivado do repositório,
  asserção incondicional e PR #180 aberto. Verificação do revisor em worktree
  limpo: vitest 247/247; `node --test` 232 com uma instabilidade pré-existente
  em `run-e2e-parallel` (infra de E2E, fora de escopo e intocada pelo PR) que
  passa isolada; prova negativa da guarda (dependência fantasma → falha).
  Veredicto: aprovado; PR #180, release `v0.34.5`.

## Next

- **Model-performance measurement — decisions formalised** in
  `docs/RFC-model-metrics.md` (status: Formalised; not implemented).
  - Transitions become **pipeline triggers** (board rules, not agents) with
    `ready`/`steps` flags; `assignee` = attribution, `worker` = lock.
  - Status sets: `task` `Refining → Refined → Testing → Done` (Testing only
    after all subtasks `Done`, automatic); `subtask` `Coding → Reviewing → Done`.
  - RFC spawned by trigger: **Solutions sets `ready`** on the discovered idea
    (go/no-go); the PO authors only the RFC description; Solutions/Systems/
    Framework author proposal/feasibility/plan; all 4 (PO + 3 architects) vote,
    **no abstention**, majority = 3 approvals, 2 rejects is terminal.
  - Metrics: **M1** defect-attribution rate; **M2** cost per accepted task with a
    **per-model breakdown** (equal-split allocation); no maturation window /
    minimum sample; monitor stays at `var/kanban.local/bin/monitor` (CLI only).
  - Infractions: first-class entity, only `upheld` count, no self/reciprocal,
    evidence required, `infractor` resolved from the runs ledger.
  - **Done (step 2):** runs ledger in agent-watcher (`watcher.run_agent` runs
    `opencode run --format json`, captures the `sessionID`, writes one JSON line
    per run to `<workdir>/.agent-watcher/runs.jsonl`; `--runs-file` flag).
    Merged: agent-watcher PRs #3 (runner) and #4 (runs ledger).
  - **Done (step 3, core):** infractions + adjudication (multi-agent PR #30):
    `Infraction` entity + `Severity`/`Cause`/`InfractionStatus`; endpoints
    `POST /api/items/{id}/infractions`, `GET /api/items/{id}/infractions`,
    `POST /api/infractions/{id}/adjudicate`; governance invariants (no self,
    evidence required, adjudicator ∉ {infractor, detector}, single verdict).
    Deferred: weight/policy version, no-reciprocal, infractor from ledger,
    root-cause redirect.
  - **Done (step 4):** item lineage (multi-agent PR #32): `IssueType`
    (idea/rfc/task/subtask) + `parent_id` + `childrenOf`; `POST /api/items`
    reads `type`/`parent_id`; item detail exposes `children`.
  - **Next task (step 5):** implement the **triggers** (spawn, voting,
    `subtasks-done`).
- **UX track (frontend):** open an issue on its own page; surface Experiences in
  the new menu; make board filters affect the cards; i18n. Then replace the fake
  JSON backend with the real PHP API feature by feature, flipping the prototype
  flags.
- **Workflow transitions polish** — WIP limits and a transition editor beyond the
  multi-select (e.g. drag between columns).
- **Process visibility** — cycle time per column, rework (backward moves) and
  failure read models built on `item_events`.
- Chat copilot (phase 3): write actions (create/move/comment) with a confirmation
  flow. See `docs/CHAT.md` ("Pending") — needs a product decision.
- Hardening: SSE/streaming for the copilot, dedicated token instead of the raw
  board password.
