#language: pt

Funcionalidade: Estados vazios do board, colunas e backlog
  Para orientar a próxima ação sem oferecer controles concorrentes
  Como pessoa usando o board
  Eu quero ver um único estado vazio com uma única ação por contexto

  Contexto:
    Dado um board "KANB" com o workflow "standard"
    E os statuses "inbox" e "ready" (initial) e "doing" (transitional)
    E as colunas "Inbox" (inbox), "Doing" (doing) e "Ready" (ready)

  Cenário: Board sem colunas
    Dado que o board não tem colunas
    Quando a página do board termina de carregar
    Então aparece "This board has no columns yet."
    E a ação "Configure columns" leva para a rota "columns" com o board atual
    E o botão "New task" não aparece na barra de ferramentas

  Cenário: Board com colunas e nenhuma tarefa exibível
    Dado que nenhuma coluna tem tarefas
    Quando a página do board termina de carregar
    Então aparece um único estado vazio no nível do board com "No tasks on this board yet."
    E a ação "Create first task" abre o modal de criação
    E nenhuma coluna exibe um estado vazio individual

  Cenário: Coluna criável sem tarefas
    Dado que existe ao menos uma tarefa em outra coluna
    E a coluna está vazia e contém um status inicial
    Quando eu aciono "Create task here"
    Então o modal abre com aquele status inicial selecionado

  Cenário: Coluna não criável sem tarefas
    Dado que existe ao menos uma tarefa em outra coluna
    E a coluna está vazia e não contém status inicial
    Quando eu observo a coluna
    Então aparece apenas "No tasks here. Drag one from another column."
    E não existe botão de criação na coluna

  Cenário: Backlog sem grupos exibíveis
    Dado que o backlog não tem tarefas exibíveis
    Quando eu abro a aba Backlog
    Então aparece "No tasks in the backlog."
    E a ação "Create task" abre o modal de criação

  Cenário: Carregamento preserva o esqueleto
    Dado que o board ainda está carregando
    Quando a página é exibida
    Então o esqueleto do board aparece
    E nenhum estado vazio é exibido

  Cenário: Erro preserva a mensagem
    Dado que o carregamento do board falhou
    Quando a página é exibida
    Então a mensagem de erro aparece
    E nenhum estado vazio é exibido

  Cenário: Nenhuma ação grava dados sem confirmação
    Dado um estado vazio com ação
    Quando eu aciono o botão ou link
    Então apenas o modal ou a rota são abertos
    E nenhuma tarefa é criada diretamente
