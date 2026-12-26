# Guia — KAN-78: chat por workspace (aba Chat, feed, histórico paginado e composer)

Status: entrega consolidada nas sub-tarefas KAN-83 (API/persistência), KAN-84
(aba/feed/composer) e KAN-85 (prova E2E, contrato OpenAPI e documentação).
Este guia registra as decisões, o roteiro de testes e a rastreabilidade dos 15
critérios de aceite da KAN-78.

## Escopo

Chat por workspace no painel inferior (aba **Chat** do console), persistido no
PostgreSQL/Doctrine por workspace. Não é o Copilot: o Copilot continua em
`/api/chat` com `JsonChatRepository` e está documentado em `docs/CHAT.md`.

- API: `GET/POST /api/workspaces/{workspace}/chat/messages`.
- UI: `ChatPanel.vue` (aba Chat em `AppConsole.vue`), `ChatFeed.vue`,
  `ChatComposer.vue`, `MarkdownText.vue` e store `workspaceChat.js`.
- Persistência: tabela `workspace_chat_messages` via
  `DoctrineWorkspaceChatMessageRepository`.

## Decisões tomadas

- **Cursor = id da mensagem mais antiga carregada.** `GET` devolve até 20
  mensagens em ordem cronológica e `hasOlder`/`olderCursor`; `olderCursor` é o
  `id` da primeira mensagem da página (a mais antiga) e só existe quando
  `hasOlder=true`. O cliente pede `GET ...?before={olderCursor}`. Cursor
  inválido, inexistente ou de outro workspace responde `422` com `field=before`.
- **Snapshot do autor.** O `author` é gravado no momento do envio como
  `displayName` do usuário; se vazio, usa o `login`. Renomear ou limpar o nome
  depois não altera mensagens antigas. O cliente não envia autor nem horário:
  campos extras de `author`/`createdAt` no POST são ignorados.
- **Desempate por `sequence`.** A tabela tem `sequence bigint` gerado por
  identidade e ordenação `sequence DESC` (índice composto
  `(workspace_id, sequence DESC)`). O cursor `before` filtra
  `sequence < anchor.sequence`, garantindo paginação estável mesmo com
  `createdAt` iguais.
- **Limite de 1023 code points.** Corpo vazio ou só whitespace (inclui espaços
  Unicode/Zs, `\u0085`, `\u180E`, BOM) é rejeitado com `422 field=body`;
  1..1023 code points são aceitos e preservados como enviados (sem `trim`);
  1024 ou mais é rejeitado. PHP usa `mb_strlen(..., 'UTF-8')`; o frontend usa
  `Array.from(...).length` (`CHAT_MESSAGE_LIMIT = 1023` em
  `frontend/shared/limits.js`). Acentos, emoji e quebras de linha contam como
  code points.
- **Whitelist Markdown segura.** Renderer próprio em
  `frontend/src/lib/markdown.js` (sem dependência nova). Renderiza títulos
  `h1`–`h6`, parágrafos/`<br>`, `hr`, `strong`/`em`/`del`, listas `ul`/`ol`,
  `blockquote`, `code`/`pre` (bloco com linguagem sanitizada) e links apenas
  `http://`, `https://` e `mailto:` com `target="_blank"` e
  `rel="noopener noreferrer"`. Todo HTML de entrada é escapado; `<script>`,
  `<img>`, `<iframe>`, atributos de evento e URLs `javascript:`/`data:` não
  viram marcação ativa (permanecem texto literal, sem execução).
- **Isolamento por workspace.** Listagem, envio e cursor são sempre escopados
  pelo workspace da rota e pela membership. Não membro ou workspace inexistente
  recebe `404`; sessão ausente/expirada recebe `401`; o chat não emite `403`.
- **Sem mistura com outros domínios.** Mensagens do chat do workspace não
  aparecem em comentários/eventos de demanda nem no histórico do Copilot, e
  vice-versa.

## Contrato HTTP documentado no OpenAPI

Rotas em `src/Interface/Http/Api/OpenApiSpec.php` (`workspaceChat.messages`,
`workspaceChat.send`, tag `Chat`):

| Operação | Resposta | Corpo/parâmetros |
|---|---|---|
| `GET /api/workspaces/{workspace}/chat/messages` | `200` | `{ messages, hasOlder, olderCursor }`, ordem cronológica, até 20; query `before` opcional |
| `POST /api/workspaces/{workspace}/chat/messages` | `201` | entrada `{ body }` (1..1023), saída `{ message: { id, author, body, createdAt } }` |
| Ambos | `401` | sessão ausente/expirada |
| Ambos | `404` | workspace inexistente ou ator sem vínculo (não-membro) |
| Ambos | `422` | validação (`body` vazio/longo) ou cursor `before` inválido |

## Roteiro de testes

```bash
# Frontend: unitários/componentes (inclui workspace-chat.spec.js e markdown.spec.js)
cd frontend && npm ci && npm test

# Backend: unitários + integração (inclui WorkspaceChatApiTest, OpenApiSpecTest,
# OpenApiDocsApiTest; integração usa PostgreSQL de teste)
vendor/bin/phpunit

# Análise estática
vendor/bin/psalm

# E2E em navegador real (spec nova) com portas e banco efêmeros isolados
cd frontend && E2E_PORT=5195 E2E_API_PORT=8095 \
  E2E_DATABASE_URL='pgsql://phprise:phprise@127.0.0.1:5432/ensemble_e2e_kan85' \
  bash run-e2e.sh --spec cypress/e2e/workspace-chat.cy.js
```

O harness `run-e2e.sh` recria o banco efêmero, sobe API + Vite em portas
próprias e o suporte `cypress/support/e2e.js` coleta erros de runtime,
`unhandledrejection` e `console.error` em cada cenário. `--browser chrome` é
opcional quando há Chrome disponível.

## Matriz dos 15 critérios de aceite (KAN-78 → testes)

| # | Critério de aceite | Teste(s) automatizado(s) |
|---|---|---|
| 1 | A aba **Chat** existe no painel inferior e abre o chat do workspace selecionado | `frontend/cypress/e2e/workspace-chat.cy.js` — todos os cenários via `openChat()` (`chat-panel` visível) |
| 2 | Sem sessão ou sem workspace selecionado, o chat não carrega nem grava | `frontend/tests/workspace-chat.spec.js` — "não carrega nem grava sem sessão ou workspace"; `tests/Integration/Http/WorkspaceChatApiTest.php` — `testRejectsUnauthenticatedExpiredAndNonMembersWithoutPersisting` |
| 3 | Cada workspace tem conversa isolada para listar, enviar e paginar | `tests/Integration/Http/WorkspaceChatApiTest.php` — `testWorkspacesAreIsolatedForListSendAndCursor`; `frontend/cypress/e2e/workspace-chat.cy.js` — "alterna workspace..." |
| 4 | Mensagens aparecem em ordem cronológica com autor e horário local (`<time datetime>`) | `frontend/tests/workspace-chat.spec.js` — "renderiza até 20 mensagens em ordem cronológica...", "formata horário local com time datetime e autor snapshot"; `tests/Integration/Http/WorkspaceChatApiTest.php` — `testTimestampsAreUtcAndClientAuthorAndTimeAreIgnored` |
| 5 | Autor é snapshot no envio (rename posterior não altera; fallback login) | `tests/Integration/Http/WorkspaceChatApiTest.php` — `testAuthorSnapshotSurvivesRenameAndFallsBackToLogin`; `frontend/tests/workspace-chat.spec.js` — "formata horário local com time datetime e autor snapshot" |
| 6 | Dois membros do mesmo workspace veem a mensagem um do outro com autor e horário | `frontend/cypress/e2e/workspace-chat.cy.js` — "mostra para outro membro a mensagem enviada com autor e horário após reabrir e recarregar"; `tests/Integration/Http/WorkspaceChatApiTest.php` — `testTwoMembersSeeEachOthersMessages` |
| 7 | Recarregar a página mantém as mensagens persistidas | `frontend/cypress/e2e/workspace-chat.cy.js` — cenário do critério 6 (`cy.reload()`); `tests/Integration/Http/WorkspaceChatApiTest.php` — persistência em `testTwoMembersSeeEachOthersMessages` |
| 8 | Alternar workspace com a aba Chat aberta mostra só o workspace selecionado, volta o feed à página inicial e reflete a paginação nova | `frontend/cypress/e2e/workspace-chat.cy.js` — "alterna workspace com o chat aberto resetando feed e paginação para o selecionado"; `frontend/tests/workspace-chat.spec.js` — "troca de workspace limpa imediatamente e ignora respostas em voo da workspace anterior" |
| 9 | Histórico >20 carrega em blocos de 20 até o controle "anteriores" sumir, sem duplicar nem omitir | `frontend/cypress/e2e/workspace-chat.cy.js` — "carrega histórico maior que 20 em blocos de 20 sem duplicar nem omitir até o controle sumir"; `frontend/tests/workspace-chat.spec.js` — "carrega anteriores acima, deduplica e esconde o controle no fim"; `tests/Integration/Http/WorkspaceChatApiTest.php` — `testPaginatesWithOlderCursorAndStableTieOrder` |
| 10 | Envio vazio/somente whitespace mostra aviso, não adiciona mensagem e mantém composer habilitado com o texto | `frontend/cypress/e2e/workspace-chat.cy.js` — "rejeita vazio e acima de 1023..."; `frontend/tests/workspace-chat.spec.js` — `it.each` de vazio/whitespace; `tests/Unit/Domain/WorkspaceChat/WorkspaceChatBodyTest.php` — `testRejectsBlankBodies`; `tests/Integration/Http/WorkspaceChatApiTest.php` — `testValidatesAndPreservesBodies` |
| 11 | Envio acima de 1023 code points mostra aviso, não adiciona mensagem e mantém composer habilitado; 1023 exatos são aceitos | `frontend/cypress/e2e/workspace-chat.cy.js` — "rejeita vazio e acima de 1023..."; `frontend/tests/workspace-chat.spec.js` — `it.each` de 1024 e "aceita 1023 pontos de código..."; `tests/Unit/Domain/WorkspaceChat/WorkspaceChatBodyTest.php` — `testAcceptsBodyWithExactly1023CodePointsAndPreservesIt`, `testRejectsBodyWith1024CodePoints`; `tests/Integration/Http/WorkspaceChatApiTest.php` — `testValidatesAndPreservesBodies` |
| 12 | Envios seguidos aparecem uma vez cada em ordem, mesmo iguais/com horários iguais; erro preserva texto e não duplica | `frontend/cypress/e2e/workspace-chat.cy.js` — "rejeita vazio e acima de 1023..."; `frontend/tests/workspace-chat.spec.js` — "enfileira envios seguidos em ordem e só limpa o texto após o aceite", "mantém mensagens iguais separadas como distintas", "preserva a ordem de aceitação mesmo com horários iguais", "em erro 422/5xx mostra aviso, preserva texto e não duplica" |
| 13 | Markdown seguro renderiza títulos, ênfase, riscado, listas, citação, código e links `http`/`https`/`mailto` | `frontend/cypress/e2e/workspace-chat.cy.js` — "renderiza Markdown seguro..."; `frontend/tests/workspace-chat.spec.js` — "renderiza Markdown com segurança sem scripts, handlers ou URLs perigosas"; `frontend/tests/markdown.spec.js` — testes de headings/ênfase/código/blocos/links |
| 14 | HTML/script/atributos de evento e URLs `javascript:`/`data:` são neutralizados sem execução nem erro de console | `frontend/cypress/e2e/workspace-chat.cy.js` — "renderiza Markdown seguro..." + coletor de erros do suporte E2E (`cypress/support/e2e.js`); `frontend/tests/workspace-chat.spec.js` — "renderiza Markdown com segurança..."; `frontend/tests/markdown.spec.js` — "escapes raw HTML and refuses unsafe URLs" |
| 15 | Acesso negado/sem vínculo mostra aviso genérico sem feed, composer ou "anteriores"; contrato HTTP/OpenAPI bate com o implementado (GET paginado, POST 201, 401/404/422, sem 403) e não mistura com Copilot/comentários/histórico | `frontend/cypress/e2e/workspace-chat.cy.js` — "mostra aviso sem feed nem composer quando o vínculo do workspace é removido"; `frontend/tests/workspace-chat.spec.js` — `it.each` 401/403/404/500; `tests/Integration/Http/WorkspaceChatApiTest.php` — `testRejectsUnauthenticatedExpiredAndNonMembersWithoutPersisting`, `testDoesNotMixWithIssuesCommentsHistoryOrCopilotChat`; `tests/Unit/Api/OpenApiSpecTest.php` — `testDocumentsWorkspaceChatContract`; `tests/Integration/Http/OpenApiDocsApiTest.php` — `testAdminReadsTheOpenApiDocument` |

## Notas de cobertura

- O cenário de workspace sem vínculo é executado no harness E2E removendo a
  membership de um usuário e selecionando o workspace na aba Chat; o estado de
  erro também é coberto por componente (401/403/404/500) e por integração HTTP
  (401/404).
- O OpenAPI documenta apenas `401`, `404` e `422` para as duas operações de
  chat; o antigo `403` foi removido porque não-membro responde `404` no
  roteamento de tenancy.
- Nenhum artefato de build (`node_modules/`, `vendor/`) ou segredo faz parte do
  commit; dependências são instaladas em modo dist/`npm ci` apenas para rodar os
  testes.
