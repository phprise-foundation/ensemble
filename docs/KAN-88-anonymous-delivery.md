# KAN-88 — Entrega anônima de artefatos externos

Este guia cobre a política de renderização anônima de artefatos externos de
entrega. A fonte única de verdade é `App\Domain\Runner\DeliveryPolicy`, sempre
construída a partir do snapshot `Workdir::privacyMode()`; uma entrega nunca
mistura modos, mesmo que a configuração da origem mude entre etapas.

## Contrato anônimo

- **Branch:** `<tipo>/<slug-resumo>`, sem chave do quadro, agente, papel ou
  perfil.
- **Commits (inclusive preserve/WIP):** assunto `<tipo>: <resumo>` com até 120
  caracteres e corpo vazio. Autor e committer são neutros:
  `Automation <automation@noreply.invalid>`.
- **Pull request:** título `<tipo>: <resumo>` e descrição apenas com o resumo.
  Nunca inclui descrição da issue, corpo do commit, chave, processo ou regras.
- **Merge:** título `<tipo>: <resumo>` e corpo apenas com o resumo, sem
  `Implemented by`, `Merged by`, `Issue: KAN-x` nem `(#N)`.
- **Comentários:** comentários e histórico do quadro continuam intactos para
  rastreabilidade da equipe. Em modo anônimo, comentários crus de agente não são
  espelhados no PR e `PullRequests::comment` é suprimido. `bin/agent/gh`
  continua bloqueado.
- **Arquivos internos:** o modo anônimo não cria nem altera `.ens/`,
  `AGENTS.md` ou regras internas do Ensemble no repositório conectado; a
  configuração fica apenas no banco. Antes do publish há uma guarda que falha de
  forma visível no quadro, sem produzir artefato externo, se esses caminhos
  forem alterados.

## Autoria no provedor

Commits usam `git -c user.name/user.email`, portanto o autor e o committer são
controlados localmente. Já o autor de PR e de comentários no GitHub é sempre o
dono do token; a API não permite falsificá-lo. Origens anônimas exigem uma
credencial de conta de automação/bot. O aviso aparece em Integrações e no
sidebar, e não há tentativa de mascarar a identidade do provedor.

## Integração

`ExecuteSweep` (publish, ensurePullRequest e mirrorComments),
`MergePullRequest`, `GitWorkdirVcs::preserve` e `GitHubPullRequests::open/comment`
usam a mesma política. Etapas derivadas herdam o mesmo workdir, branch, PR e
snapshot de privacidade.
