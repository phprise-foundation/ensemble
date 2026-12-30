# KAN-67 — Guia de privacidade por origem (modo anônimo)

Este guia documenta o contrato de privacidade por origem implementado nas
filhas KAN-87 (configuração e snapshot) e KAN-88 (renderização dos artefatos
externos). A fonte de verdade da política em tempo de entrega é
`App\Domain\Runner\DeliveryPolicy`, sempre construída a partir do snapshot
`Workdir::privacyMode()`.

## 1. Fonte de verdade por origem

- O modo de privacidade pertence à **source** (repositório conectado,
  persistido em `repositories.privacy_mode`), não à issue, ao workdir ou ao
  agente.
- Valores aceitos: `default` e `anonymous`.
- A API expõe e aceita `privacyMode` em `POST /api/workspaces/{workspace}/repositories`
  e `PATCH /api/workspaces/{workspace}/repositories/{repository}`; valores
  inválidos respondem `422` com `field: "privacyMode"`.
- Alterar uma source não afeta outra: cada repositório guarda seu próprio modo.
- O editor de source na sidebar oferece o campo **Privacy mode** com as opções
  `Default` e `Anonymous`, o aviso de que a mudança vale só para novos trabalhos
  e de que origens anônimas exigem credencial de automação/bot.

## 2. Default sem configuração

- Source criada sem `privacyMode`, ou registro legado sem valor, resolve para
  `default`.
- Workdir legado com `privacyMode` nulo também resolve para `default` na
  construção da política (`DeliveryPolicy::forWorkdir`).
- O modo `default` preserva integralmente o comportamento anterior: branch com
  chave da issue, commits/PR/merge com identidade do agente e do processo,
  comentários espelhados no PR e corpo do merge com `Implemented by`,
  `Merged by` e `Issue:`.

## 3. Snapshot no primeiro início de qualquer etapa

- No início de qualquer etapa do workdir (run normal ou run solicitado
  manualmente), antes de preparar a branch, o runner congela em `Workdir`:
  - o `privacyMode` vigente da source;
  - a branch de trabalho derivada desse modo (`BranchName::forIssueInMode`).
- `Workdir::freezePrivacyMode` só grava uma vez: depois do snapshot o valor não
  muda até o merge/encerramento do trabalho.
- Etapas derivadas compartilham o mesmo workdir, o mesmo snapshot e a mesma
  branch/PR da issue proprietária; não congelam um modo novo.
- Artefato já iniciado com modo/branch próprios continua com eles: o runner não
  prepara de novo nem reescreve a branch.

## 4. Mudanças valem só para novos trabalhos (alternância)

- Alternar a source **antes** do primeiro início faz o novo workdir nascer com o
  modo atual (por exemplo, `anonymous -> default` antes de preparar resulta em
  `default` e branch com a chave).
- Alternar a source **depois** do início não afeta o workdir já congelado, seus
  commits, PR ou merge; a mudança só vale para novos trabalhos/workdirs.
- O modo pode ser alternado livremente na source; o congelamento é o que dá
  imutabilidade a cada entrega.

## 5. Contrato literal de artefatos anônimos

| Artefato | Modo `anonymous` |
|---|---|
| Branch | `<tipo>/<slug-resumo>` (até 55 caracteres no slug), sem chave da issue, agente, papel ou perfil |
| Commit de entrega | assunto `<tipo>: <resumo>` (até 120 caracteres) e corpo vazio |
| Commit de preserve/WIP | assunto `<tipo>: preserve work` (até 120 caracteres) e corpo vazio |
| Autor e committer do Git | `Automation <automation@noreply.invalid>` |
| Pull request (título) | `<tipo>: <resumo>` (até 120 caracteres) |
| Pull request (descrição) | apenas `<resumo>`, sem descrição da issue, corpo do commit, chave, processo ou regras |
| Merge (título) | `<tipo>: <resumo>` (até 120 caracteres), sem `(#N)` |
| Merge (corpo) | apenas `<resumo>`, sem `Implemented by`, `Merged by` ou `Issue: KAN-x` |
| Comentários no PR | suprimidos em modo anônimo (`PullRequests::comment` é no-op e o mirror não envia comentários crus) |

O tipo (`feat`, `fix`, `docs`, `refactor`, `test`, `chore`) é derivado do tipo
da issue pela mesma regra da branch convencional.

## 6. Neutralidade, quadro interno e arquivos internos

- Os artefatos externos anônimos não carregam identidade humana nem interna:
  nome de agente, papel, perfil, login, chave da issue, `Ensemble`, processo ou
  regras do board.
- O **quadro interno é preservado**: comentários, histórico, descrição, runs e a
  atribuição real ao agente continuam no Ensemble para rastreabilidade da
  equipe. Apenas a saída externa é anonimizada.
- O modo anônimo não cria nem altera regras internas do Ensemble no repositório
  conectado. Antes de publicar ou preservar, o runner compara o estado dos
  caminhos internos (`.ens`, `.ensemble`, `.agents`, `AGENTS.md`,
  `ENSEMBLE.md`) e, se houver criação, remoção ou alteração, falha a etapa de
  forma visível no quadro (`anonymous delivery blocked internal files: <path>`),
  sem produzir branch, PR ou outro artefato externo.

## 7. Limitação de autoria no GitHub

- Commits são controlados localmente via `git -c user.name/user.email`, então
  autor e committer são neutros.
- Título/descrição de PR e comentários no GitHub são sempre atribuídos ao dono
  do token; a API do provedor não permite falsificar o autor.
- Por isso origens anônimas exigem uma **credencial de conta de
  automação/bot**. O aviso está em `frontend/src/views/IntegrationsPage.vue` e
  no hint do editor de source; o Ensemble não tenta mascarar a identidade do
  provedor.

## 8. Fora de escopo

- Reescrever histórico de branches, commits, PRs ou merges já produzidos.
- Alterar artefatos existentes ao alternar o modo: a mudança vale apenas para
  novos trabalhos.
- Mascarar a autoria do provedor (dono do token no GitHub).

## 9. Critérios de aceite e cobertura

Os nove critérios da KAN-67 são descritos em pt-BR em
`frontend/tests/anonymous-delivery.feature` e cobertos pelos testes abaixo:

1. **Fonte de verdade por origem:** `RepositoryApiTest::testPrivacyModeDefaultsToDefaultAndCanBeChanged`,
   `RepositoryApiTest::testRejectsInvalidPrivacyModeWithField`,
   `RepositoryApiTest::testPrivacyModesAreIsolatedBetweenRepositories`.
2. **Default sem configuração:** `RepositoryApiTest::testPrivacyModeDefaultsToDefaultAndCanBeChanged`,
   `RunnerSweepTest::testAppliesDefaultModeAndBranchWhenRepositoryHasNoExplicitConfiguration`,
   `WorkdirTest::testLegacyWorkdirUsesDefaultPrivacyMode`,
   `DeliveryPolicyTest::testDefaultPolicyKeepsCurrentDeliveryTemplates`.
3. **Snapshot no primeiro início e herança por derivadas:**
   `RunnerSweepTest::testFreezesAnonymousModeBeforePreparing`,
   `RunnerSweepTest::testRequestedRunFreezesModeBeforePreparing`,
   `RunnerSweepTest::testDerivedIssueInheritsFrozenPrivacyMode`,
   `WorkdirTest::testFreezesPrivacyModeAndBranchOnlyOnce`.
4. **Imutabilidade até merge/encerramento:**
   `WorkdirTest::testFreezesPrivacyModeAndBranchOnlyOnce`,
   `RunnerSweepTest::testAlreadyStartedArtifactsKeepTheirPrivacyModeAndBranch`,
   `RunnerSweepTest::testChangingRepositoryAfterStartDoesNotAffectStartedWork`.
5. **Mudanças valem só para novos trabalhos:**
   `RunnerSweepTest::testChangingRepositoryBeforeStartUsesCurrentMode`,
   `RunnerSweepTest::testChangingRepositoryAfterStartDoesNotAffectStartedWork`.
6. **Alternância antes/depois do início:**
   `RunnerSweepTest::testChangingRepositoryBeforeStartUsesCurrentMode`,
   `RunnerSweepTest::testChangingRepositoryAfterStartDoesNotAffectStartedWork`,
   `RepositoryApiTest::testPrivacyModeDefaultsToDefaultAndCanBeChanged`.
7. **Contrato literal dos artefatos anônimos:**
   `BranchNameTest::testBuildsAnonymousBranchWithoutIssueKeyOrInternalIdentity`,
   `GitClientTest::testAnonymousCommitUsesNeutralAuthorAndCommitterWithoutBody`,
   `DeliveryPolicyTest::testAnonymousPolicyProducesNeutralDeliveryTemplates`,
   `MergePullRequestTest::testBuildsAnAnonymousMergeTitleWithoutInternalIdentity`,
   `GitHubPullRequestsTest::testCreatesAnAnonymousPullRequestWithoutInternalIdentity`,
   `GitHubPullRequestsTest::testSuppressesPullRequestCommentsInAnonymousMode`,
   `RunnerSweepTest::testAnonymousSweepPublishesNeutralMessageAndKeepsBoardComments`.
8. **Neutralidade, quadro interno preservado e arquivos internos intocados:**
   `DeliveryPolicyTest::testAnonymousPolicyProducesNeutralDeliveryTemplates`,
   `RunnerSweepTest::testAnonymousSweepPublishesNeutralMessageAndKeepsBoardComments`,
   `RunnerSweepTest::testAnonymousSweepBlocksPublishWhenInternalFilesChange`,
   `RunnerSweepTest::testAnonymousSweepBlocksPreserveWhenFailedStageChangesInternalFiles`.
9. **Limitação de autoria GitHub, token de automação e fora de escopo:**
   `GitHubPullRequestsTest::testCreatesAnAnonymousPullRequestWithoutInternalIdentity`,
   `GitHubPullRequestsTest::testSuppressesPullRequestCommentsInAnonymousMode`,
   `DeliveryPolicyTest::testAnonymousPolicyProducesNeutralDeliveryTemplates`
   (sem chave, agente ou processo nos artefatos) e o contrato de UI em
   `frontend/tests/anonymous-delivery.spec.js` e
   `frontend/tests/anonymous-delivery.feature`.

O contrato do editor de source (campo `privacyMode`, hint e payload enviado à
API) é verificado em `frontend/tests/anonymous-delivery.spec.js`.
`OpenApiSpec`/`RouteCatalog` continuam coerentes porque as rotas de repositório
já catalogadas expõem `privacyMode` pelo presenter e pelo controller.
