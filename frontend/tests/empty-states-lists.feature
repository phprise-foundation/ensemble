# Funcionalidade: Estados vazios das listas de cadastro

Como pessoa usando o board
Quero uma orientação curta e uma única ação quando uma lista de cadastro está vazia
Para abrir o cadastro do primeiro item sem procurar o botão do cabeçalho

## Contexto

Dado que o cadastro tem uma lista principal
Quando a lista não possui itens
Então o estado vazio mostra uma linha curta e no máximo uma ação
E a ação apenas abre o modal de cadastro existente

## Cenário: lista de cadastro vazia com mensagem padrão

Dado um CrudPage com o título "Issue types" e o singular "issue type"
E nenhum item na lista
Quando a página é renderizada
Então a mensagem é "No issue types yet."
E existe uma única ação com o rótulo "New issue type"
E a ação abre o modal "New issue type"

## Cenário: mensagem e ação personalizadas pelo schema

Dado um CrudPage vazio com a configuração de estado vazio
Quando a página é renderizada
Então a mensagem e o rótulo definidos no schema são exibidos
E a ação continua abrindo o modal de cadastro

## Cenário: lista de agentes vazia

Dado um time sem agentes
Quando a página de agentes é renderizada
Então a mensagem é "No agents yet."
E existe uma única ação com o rótulo "New agent"
E a ação abre o modal "New agent"

## Cenário: lista de segredos vazia após o carregamento

Dado que os segredos ainda estão carregando
Quando a página de segredos é renderizada
Então o esqueleto de carregamento aparece
E o estado vazio não aparece

Quando o carregamento termina sem segredos
Então a mensagem "No secrets yet." aparece no corpo da tabela
E a ação "New secret" abre o modal de cadastro
E nenhum segredo é criado ou excluído sem confirmação

## Cenário: erro de carregamento

Dado que o carregamento dos segredos falha
Quando a página de segredos é renderizada
Então a mensagem de erro é exibida
E o estado vazio não aparece
