# Regressão, fluxos de usuário e smoke de produção

## Regra obrigatória

Toda mudança que cria ou altera um fluxo de usuário deve incluir ou corrigir um
teste de regressão compatível com esse fluxo no mesmo PR.

Vale para navegação/telas/formulários, endpoints consumidos pela interface,
persistência lida por esses endpoints e migrações que mudam dados existentes.
O teste precisa exercitar o caminho real do usuário ou do chamador, não apenas
confirmar que uma função não lançou exceção.

- **Backend/API:** adicionar ou ajustar teste em `tests/Integration` quando o
  contrato HTTP, o snapshot ou a leitura/escrita persistida mudar. Use
  `tests/Unit` para regras isoladas de domínio.
- **Migração:** alterar uma migração exige teste em `tests/Integration` que rode
  a migração sobre dados legados e depois leia o resultado pelo caminho usado
  pelo usuário (por exemplo, `GET /api/workspaces/{id}/snapshot`). Conferir só
  colunas no SQL não é suficiente.
- **Frontend:** mudança em `frontend/src` exige teste em `frontend/tests`
  (unidade/componente), `frontend/cypress/e2e` (fluxo de navegador existente) ou
  `frontend/prod-smoke` (smoke de produção). Fluxos de navegação e formulários
  devem ter teste de fluxo no navegador.
- **Sem fluxo alterado:** refatorações internas, documentação e ferramentas que
  não mudam comportamento de usuário podem usar a label
  `no-user-flow-change` no PR, com justificativa curta no corpo.

O CI aplica a regra em `frontend/scripts/check-regression-tests.mjs`: qualquer
mudança em `src/` exige teste em `tests/Unit` ou `tests/Integration`;
migração exige teste em `tests/Integration`; mudança em `frontend/src/`
exige teste em `frontend/tests`, `frontend/cypress/e2e` ou
`frontend/prod-smoke`.

O agente que implementa ou corrige o fluxo é responsável por escrever o teste
de regressão junto com a mudança. O PR só está pronto quando o teste falha sem
a correção e passa com ela.

## Smoke de produção

O smoke mínimo fica em `frontend/prod-smoke/smoke.pw.js` e roda via CLI com
Playwright usando o Chrome do sistema (sem baixar navegador):

```bash
cd frontend
npm run test:smoke:prod
```

Por padrão o alvo é `https://ensemble.phprise.org`; para outro ambiente:

```bash
ENSEMBLE_BASE_URL=https://seu-ambiente.example npm run test:smoke:prod
```

Cobertura mínima atual:

1. `GET /api/health` responde 200, `ok: true` e runner online (com espera curta
   para o heartbeat após deploy).
2. `POST /api/auth/login` com credenciais inválidas responde 401
   (`invalid credentials`), provando API e banco respondendo sem erro 5xx.
3. A tela de login renderiza sem erros de console ou de runtime.
4. Se `ENSEMBLE_SMOKE_TOKEN` estiver definido, valida `/api/workspaces`,
   `/api/workspaces/{id}/snapshot` 200 e a exibição do workspace no sidebar.
   O token é lido apenas de variável de ambiente/secret; nunca é gravado no
   repositório.

O workflow `Production smoke` roda:

- depois do deploy no workflow `Release`, antes de publicar o GitHub Release;
- a cada 30 minutos por schedule;
- manualmente via `workflow_dispatch`.

Para habilitar a checagem autenticada no CI, configure o secret
`ENSEMBLE_SMOKE_TOKEN` no repositório com um token de sessão de smoke. Sem o
secret, o smoke público continua rodando e o teste autenticado fica marcado
como skip.

## Estudo de ferramenta para fluxos de usuário

Data da avaliação: 2026-12-26. Ponto de partida do repositório: Cypress 16.2.0
com 27 specs em `frontend/cypress/e2e`, Electron empacotado, Xvfb no harness
local e execução E2E apenas manual (`workflow_dispatch`).

### Comparativo

| Opção | Prós | Contras | Encaixe aqui |
|---|---|---|---|
| **Playwright Test 1.66** | Runner completo; paralelismo nativo por worker; APIRequestContext + página no mesmo teste; Chrome do sistema via `channel: 'chrome'` sem download; headless sem Xvfb; trace/screenshot sob falha; baixo consumo | Mais um runner no frontend durante a transição; specs antigos em Cypress não são convertidos automaticamente | **Escolhido** para smoke de produção e novos fluxos |
| **Cypress 16** | Já instalado; DX forte e time-travel; bom para componentes e DOM | Electron empacotado é pesado e está marcado como deprecated; paralelismo prático depende de Cypress Cloud/sharding; sobe mais processos por execução | Manter os 27 specs legados e migrar aos poucos quando o fluxo for tocado |
| **Vitest Browser Mode** | Reusa Vitest/jsdom já presentes; bom para componentes e integração de UI | Menos maduro para jornadas completas, autenticação, múltiplas páginas e smoke externo | Complemento para componentes; não substitui o smoke de produção |
| **Puppeteer** | Controle direto do Chrome, leve | Não é runner de testes completo (fixtures, paralelismo, relatórios, retries ficam por conta do projeto) | Não recomendado como base de regressão |
| **WebdriverIO / Selenium** | Matriz ampla de navegadores/dispositivos | Stack e configuração mais pesados; consumo maior para poucos ganhos neste produto | Overkill para o custo atual |

### Benchmark local

Mesmo teste simples (abrir a tela de login de produção e verificar o botão
`Sign in` sem erros), medido com `/usr/bin/time` na máquina de desenvolvimento:

| Ferramenta | Tempo total | RSS máximo |
|---|---|---|
| Playwright 1.66 + Chrome do sistema | **1,71 s** | **219 MB** |
| Cypress 16.2 + Electron padrão | 7,16 s | 534 MB |

O benchmark é de um único smoke; a diferença de startup e memória cresce com
mais specs porque o Playwright reaproveita workers e permite paralelismo sem
serviço pago. O Cypress com Chrome do sistema também reduz parte do peso, mas
continua com overhead maior de runner/launcher.

### Decisão e migração

1. **Smoke de produção e novos fluxos de navegador usam Playwright** com
   `channel: 'chrome'`, sem baixar Chromium no CI.
2. **A suíte Cypress existente não é migrada em bloco.** Ela continua verde e
   cada spec é portado para Playwright quando o fluxo correspondente for
   alterado, evitando um PR gigante e risco de regressão na própria suíte.
3. Enquanto houver Cypress, os dois comandos convivem:
   `npm run test:e2e` (legado) e `npm run test:smoke:prod` (produção).
4. Novos fluxos devem nascer com teste Playwright; não criar novos specs
   Cypress.
