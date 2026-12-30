# language: pt-BR
Funcionalidade: Grade inferior de console (output + input)
  Origem: KAN-18 e KAN-91 (feed global de comentários de agentes por workspace).

  A grade nasce FECHADA a cada carregamento, sem persistência (sem
  localStorage). O output consome GET /api/workspaces/{workspace}/console/feed
  com Bearer via polling de 5s: a carga inicial sem `after` recebe até 10
  comentários mais recentes (ou todos) em ordem cronológica crescente e guarda
  o `cursor`; cada poll seguinte usa `?after=<cursor>` e anexa apenas itens
  novos não vistos, sem recarregar, reordenar ou limitar o log a 10. O input
  executa APENAS o catálogo fechado (/status, /list, /help, /clear) localmente
  — /help e /clear sem HTTP; /status e /list leem o boardStore; comando
  desconhecido vira mensagem kind "error", nunca avaliação de input.

  Contrato congelado:
  - Mensagem: { seq, at, actor, kind: 'agent'|'system'|'command'|'error', text }.
  - `seq` é monotônico; `unread` cresce a cada append e zera com
    clearUnread()/clear().
  - Carga inicial sem `after` mapeia cada comentário para kind "agent",
    actor = author, text = body, at normalizado para ISO 8601 UTC, na ordem
    recebida; resposta vazia usa cursor "0".
  - Polling incremental: `?after=cursor`; dedupe pelo `id` do comentário ou,
    sem id, por autor + instante + hash do body; só itens não vistos entram no
    fim, na ordem recebida; o cursor é atualizado mesmo sem itens novos.
  - O log exibido nunca é removido, reordenado ou recarregado pelo polling e
    pode passar de 10 mensagens; empates de timestamp preservam a ordem recebida.
  - O polling roda enquanto a grade está ABERTA: start() ao abrir com tick
    imediato e stop() ao fechar, pausando com document.hidden.
  - Reabrir na mesma sessão (stop()→start()) apenas retoma o polling a partir
    do cursor salvo, sem refazer a carga inicial.
  - Nova carga do Console (reload do módulo), novo login/sessão (token
    diferente) ou troca de workspace (contexto token+workspace diferente) zera
    messages/unread/seen/cursor e busca novamente a carga inicial.
  - Selecionar/trocar issue ou board não lê boardStore, não recarrega, não
    limpa nem altera a ordem do feed; o DOM e o scroll do ConsoleOutput
    permanecem intactos (sem remontar o painel).
  - Erro de poll mantém as mensagens atuais e registra um único erro sem
    vazar comentários.
  - Todo "at" da mensagem é ISO 8601 UTC (Date#toISOString), inclusive o do
    comentário com offset; o cru só entra na chave de dedupe.
  - Console labels in English (docs/KAN-18-guide.md, name contract).
  - Catálogo fechado: /status, /list, /help, /clear; desconhecido → 'error'.
  - /help e /clear são locais e sem HTTP; /clear zera apenas messages/unread
    da sessão local, mantém seen, cursor, loaded e polling, não reaparece
    mensagens limpas, continua anexando novos comentários de agentes e não
    altera o canal compartilhado, outros operadores ou nova carga.
  - busy enquanto um comando executa: reenvio no mesmo instante é ignorado.
  - Atalho Ctrl+J/Cmd+J desktop-only (inerte no mobile, espelha o Ctrl+B).
  - Altura: 240px inicial; clamp 120px..60vh; duplo clique no handle restaura
    240px; setas ↑/↓ com o handle focado = ±16px.
  - A11y: role="log" + aria-live="polite" no output; botão com
    aria-label="Toggle console", aria-expanded e aria-controls="app-console";
    handle focável com aria-label="Resize console"; form com
    aria-label="Console input" e placeholder "Type a command… (/help)";
    botão "Send"; vazio "No messages"; filtro "Filter by actor" com
    opção "All"; atividade "New output"/"Idle"; pílula "N new".

  Mapeamento das suítes (quem mede o quê):
  - Vitest de integração e store (tests/console.spec.js): carga inicial, ordem,
    incremental sem duplicar, >10 preservado, empate/fallback, erro único,
    /clear local, reabrir, nova sessão/workspace/módulo, independência de
    issue e posição de scroll, abertura/fechamento, atalho, altura, atividade,
    labels e filtro do output.
  - Vitest de componentes (tests/console-output.spec.js e
    tests/console-input.spec.js): filtro render-only, autoscroll 24px, pílula
    unread singular/plural, DOM/scroll preservado, catálogo fechado e /help e
    /clear locais sem HTTP.
  - Navegador real (Cypress, cypress/e2e/console.cy.js): abertura, /help e
    /clear em tema claro e escuro.
  - Coletor de erro de runtime: cypress/support/e2e.js nos cenários E2E.
  - Harness (node:test, tests/run-e2e-port.test.mjs): porta ocupada aborta em
    vez de medir outro Vite.

  Contexto:
    Dado o usuário autenticado no board
    E a grade de console fechada por padrão

  Cenário: abrir e fechar a grade pelo botão e pelo atalho
    Quando clica no botão .console-toggle do topo
    Então a section#app-console fica visível com os painéis output e input
    E o botão passa a ter aria-expanded "true"
    Quando pressiona Ctrl+J (ou Cmd+J no macOS)
    Então a grade volta a ficar oculta
    E acionamentos repetidos mantêm o estado estável, sem travar nem duplicar

  Cenário: o atalho é inerte no mobile
    Dado um viewport menor que o breakpoint da sidebar
    Quando pressiona Ctrl+J
    Então a grade permanece fechada

  Cenário: carga inicial do feed do workspace
    Dado comentários de agentes no endpoint do workspace
    Quando a carga inicial roda sem after
    Então os comentários viram mensagens kind "agent" com actor = author e text = body
    E o at de cada mensagem é normalizado para ISO 8601 UTC
    E a ordem recebida é preservada e o cursor da resposta é guardado
    E uma resposta vazia produz cursor "0"

  Cenário: polling incremental deduplicado preserva todo o histórico
    Dado o feed carregado com cursor salvo
    Quando o polling de 5s consulta after=cursor
    Então só comentários novos não vistos são anexados ao fim na ordem recebida
    E ids repetidos não duplicam
    E sem id a chave é autor + instante + hash do body e também não duplica
    E empates de timestamp preservam a ordem recebida
    Quando um poll não traz itens novos
    Então o cursor ainda é atualizado com a resposta
    E o log pode passar de 10 mensagens sem remover, reordenar ou recarregar as exibidas

  Cenário: o filtro por ator é só de render
    Dado mensagens de dois atores no log
    Quando seleciona um ator no filtro do output
    Então só as linhas desse ator ficam visíveis
    E as mensagens dos demais atores continuam no estado, nada é apagado

  Cenário: autoscroll travável e pílula de volta ao fim
    Dado o log ancorado no fundo, com o usuário a até 24px do fim
    Quando uma mensagem nova chega
    Então o log desce automaticamente até ela
    Quando o usuário rola para cima, saindo da âncora, e outra mensagem chega
    Então o autoscroll fica travado e a pílula .console-jump mostra o unread
    Quando clica na pílula
    Então o log volta ao fundo e o unread zera

  Cenário: a pílula singular da volta ao fim
    Dado o log ancorado no fundo e o usuário rolou para cima, fora da âncora
    Quando exatamente uma mensagem nova chega
    Então a pílula .console-jump mostra "1 new"
    Quando mais uma mensagem chega antes de voltar ao fundo
    Então a pílula passa a mostrar "2 new"

  Cenário: start e stop acompanham a grade aberta e fechada
    Dado a grade aberta e o consoleStore em polling
    Quando a fundação fecha a grade
    Então stop() encerra o ciclo e state.polling fica "false"
    Quando a fundação abre a grade de novo na mesma sessão
    Então start() retoma o ciclo com tick imediato usando after=cursor,
    sem refazer a carga inicial, sem duplicar nem remontar o painel
    E com document.hidden nenhum poll é disparado por start()

  Cenário: nova carga, sessão ou workspace busca a carga inicial
    Dado o feed já carregado com mensagens, unread, seen e cursor
    Quando o módulo recarrega, o token da sessão muda ou o workspace muda
    Então messages, unread, seen e cursor são zerados
    E uma nova carga sem after busca os comentários mais recentes do contexto novo

  Cenário: seleção de issue ou board não altera o log
    Dado o log aberto com mensagens e uma posição de scroll
    Quando a issue selecionada ou o board muda
    Então o console não lê boardStore, não recarrega o feed, não limpa nem reordena
    E o DOM e a posição de scroll do ConsoleOutput permanecem intactos

  Cenário: erro de polling preserva o log e registra erro uma única vez
    Dado mensagens exibidas no log
    Quando um poll falha repetidamente
    Então as mensagens atuais permanecem
    E apenas uma mensagem kind "error" é registrada, sem vazar comentários

  Cenário: indicador de atividade sinaliza chegada
    Dado o painel de output visível
    Quando uma mensagem nova chega pelo polling
    Então o indicador de atividade sinaliza a chegada e depois retorna ao repouso

  Cenário: catálogo fechado de comandos
    Dado o boardStore já carregado
    Quando digita "/help" e envia pelo form.console-input
    Então o eco kind "command" e a resposta kind "system" aparecem no log
    Quando digita "/status" e envia
    Então a resposta kind "system" resume o estado dos agentes
    Quando digita "/list" e envia
    Então a resposta kind "system" lista as issues do board carregado
    E "/clear" não entra nesse laço: ele zera o log (ver cenário próprio)
    Quando digita um comando fora do catálogo e envia
    Então aparece uma mensagem kind "error" que sugere /help e nada é executado

  Cenário: /help e /clear são locais
    Dado mensagens no log
    Quando digita "/help" e envia
    Então o catálogo fechado é exibido sem nenhuma chamada HTTP
    Quando digita "/clear" e envia
    Então messages e unread ficam vazios/zero sem nenhuma chamada HTTP
    E seen, cursor, loaded e polling são preservados
    E as mensagens limpas não reaparecem na sessão e novos comentários de
    agentes continuam sendo anexados
    E o canal compartilhado, outros operadores e uma nova carga não são alterados

  Cenário: busy impede reenvio duplicado
    Dado um comando em execução
    Quando um segundo comando é enviado antes do primeiro terminar
    Então o reenvio é ignorado, com apenas um eco kind "command" no log
    E busy volta a "false" depois que o comando termina

  Cenário: redimensionamento da grade
    Dado a grade aberta com a altura inicial de 240px
    Quando arrasta o handle .console-resize ou usa as setas ↑/↓ com ele focado
    Então a altura muda respeitando o clamp de 120px a 60vh
    Quando dá duplo clique no handle
    Então a altura volta a 240px

  Cenário: E2E — a grade abre no navegador real
    Dado o dev server rodando pelo harness npm run test:e2e
    Quando o Cypress abre o board e clica no .console-toggle
    Então a grade aparece e o role "log" está presente na interface em execução
    E nenhum erro de runtime ou console é observado

  Cenário: E2E — comandos digitados no navegador
    Dado a grade aberta no navegador
    Quando digita "/help" no form.console-input e envia
    Então a resposta do /help aparece renderizada no log visível
    Quando digita "/clear" e envia
    Então o log esvazia na tela
    E o mesmo fluxo passa no tema escuro e no claro

  Cenário: E2E — erro de runtime no navegador derruba o cenário
    Dado qualquer spec do Cypress que visita o board
    Quando o console do navegador registra um erro ou uma rejeição solta
    Então o afterEach do suporte reprova o cenário com as linhas capturadas
    E um cenário sem erro passa limpo (prova de mutação do coletor)

  Cenário: E2E — o harness recusa medir um servidor alheio
    Dado outro processo escutando na porta pedida em E2E_PORT
    Quando npm run test:e2e sobe o harness
    Então o harness aborta com status 1 e avisa que a porta está em uso
    E o Cypress nem chega a rodar contra o servidor alheio
