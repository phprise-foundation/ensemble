# Funcionalidade: Estado vazio reutilizável

Como interface do board
Quero um estado vazio com uma linha curta de orientação e no máximo uma ação
Para orientar a pessoa sem oferecer controles concorrentes

## Cenário: mensagem com uma única ação

Dado um EmptyState com mensagem e rótulo de ação
Quando ele é renderizado
Então a mensagem aparece em um parágrafo
E existe exatamente um botão com o rótulo informado
E não existe link

## Cenário: destino transforma a ação em link

Dado um EmptyState com mensagem, rótulo de ação e destino
Quando ele é renderizado
Então a ação aparece como link para o destino
E não existe botão concorrente

## Cenário: sem ação

Dado um EmptyState apenas com mensagem
Quando ele é renderizado
Então apenas a linha de orientação é exibida
E não existe botão nem link

## Cenário: disparo da ação

Dado um EmptyState com uma ação
Quando a ação é acionada
Então o componente emite o evento action uma única vez

## Cenário: limites de texto

Dado um EmptyState
Quando a mensagem passa de 80 caracteres ou o rótulo de ação passa de 30
Então o contrato rejeita os valores
E o texto renderizado respeita os limites

## Cenário: foco único

Dado um EmptyState com ação
Quando ele é renderizado
Então a ação é o único controle focável
E sem ação não existe controle focável
