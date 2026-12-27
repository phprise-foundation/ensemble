# language: pt-BR
Funcionalidade: Privacidade por origem e entrega anônima de artefatos
  Origem: KAN-67 (filhas KAN-87 e KAN-88; guia em docs/KAN-67-guide.md).
  Contrato de referência: App\Domain\Runner\DeliveryPolicy e snapshot
  Workdir::privacyMode().

  Cenário: Critério 1 — fonte de verdade por origem
    Dado duas sources conectadas no mesmo workspace
    Quando uma source é configurada com privacyMode anonymous e a outra permanece default
    Então cada source guarda seu próprio privacyMode
    E alterar o privacyMode de uma source não altera a outra

  Cenário: Critério 2 — default sem configuração
    Dado uma source criada sem o campo privacyMode
    Quando a source é lida pela API
    Então o privacyMode exposto é default
    E o runner usa modo default com branch contendo a chave da issue
    E os artefatos mantêm o comportamento anterior de entrega

  Cenário: Critério 3 — snapshot no primeiro início de qualquer etapa do workdir
    Dado uma source configurada como anonymous e um workdir ainda sem snapshot
    Quando a primeira etapa inicia por sweep normal ou por run solicitado
    Então o modo e a branch anônima são congelados no workdir antes de preparar a branch
    E uma issue derivada que compartilha o mesmo workdir herda o snapshot congelado sem criar outro

  Cenário: Critério 4 — imutabilidade até merge/encerramento
    Dado um workdir com privacyMode e branch já congelados
    Quando ocorre uma nova tentativa de congelamento ou a source muda de modo
    Então o privacyMode e a branch do workdir permanecem os originais
    E a branch já iniciada não é preparada nem reescrita novamente

  Cenário: Critério 5 — mudanças valem só para novos trabalhos
    Dado um trabalho já iniciado em modo anonymous
    Quando a source é alterada para default
    Então o trabalho iniciado continua anonymous
    E apenas novos trabalhos passam a usar o modo default

  Cenário: Critério 6 — alternância antes e depois do início
    Dado uma source configurada como anonymous e um workdir ainda não iniciado
    Quando a source muda para default antes do primeiro início
    Então o workdir nasce com modo default e branch com a chave da issue
    E se a source mudar depois do início, o workdir já congelado não muda

  Cenário: Critério 7 — contrato literal de artefatos anônimos
    Dado um workdir congelado em modo anonymous com resumo "Ship the runner"
    Quando a entrega publica branch, commits, pull request e merge
    Então a branch tem o formato tipo/slug-resumo sem chave, agente, papel ou perfil
    E o commit e o preserve/WIP têm assunto "tipo: resumo" ou "tipo: preserve work", corpo vazio e autor/committer "Automation <automation@noreply.invalid>"
    E o pull request tem título "tipo: resumo" e descrição apenas com o resumo
    E o merge tem título "tipo: resumo" e corpo apenas com o resumo, sem Implemented by, Merged by, Issue ou #N
    E comentários no pull request são suprimidos

  Cenário: Critério 8 — neutralidade, quadro interno preservado e arquivos internos intocados
    Dado um workdir em modo anonymous com comentários e histórico no quadro interno
    Quando a etapa é executada e publicada
    Então os artefatos externos não contêm nome de agente, papel, perfil, login, chave da issue nem Ensemble
    E comentários, histórico e runs continuam preservados no quadro interno com a identidade real da equipe
    E se a etapa criar ou alterar .ens, AGENTS.md ou outra regra interna, a publicação e o preserve falham de forma visível sem gerar artefato externo

  Cenário: Critério 9 — limitação de autoria no GitHub e fora de escopo
    Dado o aviso de integrações e o editor de source com privacyMode
    Quando o usuário configura uma origem anônima
    Então o editor oferece as opções Default e Anonymous com hint sobre novos trabalhos e credencial de automação
    E o payload enviado à API preserva privacyMode na criação e na edição
    E a tela de Integrações avisa que o dono do token autoria PRs e comentários no GitHub e recomenda conta de automação/bot
    E o histórico já produzido não é reescrito ao alternar o modo
