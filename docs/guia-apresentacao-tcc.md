# Guia de apresentação e defesa — Forjado em D20

Este arquivo é material de ESTUDO pra você (não é documentação do
código -- essa já existe em `docs/decisoes-estruturais.md`, que registra
o histórico técnico completo). A ideia aqui é outra: te dar respostas
prontas, em linguagem falada, pras perguntas mais prováveis de uma
banca. Leia antes da apresentação, não durante.

Estrutura: primeiro o "discurso de elevador" e a espinha dorsal da
arquitetura (isso você tem que saber de cor), depois cada mecânica
importante como pergunta-e-resposta, depois uma seção só de "perguntas
difíceis" com resposta pronta, e no fim os números do projeto.

---

## 1. O resumo em 30 segundos (se só puder dizer uma coisa)

> "O Forjado em D20 é uma plataforma web onde um Criador desenha as
> regras de QUALQUER sistema de RPG de mesa baseado em d20 -- não só
> D&D --, jogadores montam fichas de personagem dentro dessas regras, e
> mestres rodam a campanha inteira numa mesa virtual: tokens, rolagem de
> dados, chat, névoa de guerra. A parte difícil não foi construir uma
> ficha de D&D -- foi construir um motor genérico o suficiente pra
> ficha, fórmula e rolagem funcionarem pra um sistema que eu nunca vi,
> sem reescrever nada."

Se a banca só entender uma coisa do projeto, tem que ser essa frase
final: **o produto não é "um site de D&D", é um motor de regras
genérico, e D&D é só o primeiro sistema montado nele pra provar que
funciona.**

---

## 2. A decisão que sustenta tudo: por que genérico?

**Pergunta provável: "Por que você não fez direto pra D&D, que é mais
conhecido? Não seria mais simples?"**

Resposta: seria mais simples, mas resolveria um problema muito mais
estreito. D&D 5e é só um entre dezenas de sistemas d20 populares --
Pathfinder, Old Dragon, Tormenta 20, Ordem Paranormal, GURPS variantes,
sistemas caseiros que grupos de amigos inventam. Se eu travasse a
estrutura de dados em "Força, Destreza, Constituição..." como colunas
fixas, o site só serviria pra D&D, e qualquer outro sistema (inclusive
um sistema autoral que um grupo de RPG inventou pra jogar entre si)
ficaria de fora. A escolha de projeto foi inverter isso: em vez de "o
banco de dados sabe o que é uma Classe", o banco de dados sabe é
"existe um Módulo, com um papel, contendo Campos de um tipo" -- e quem
decide se aquele módulo se chama "Classe" ou "Origem" ou "Arquétipo" é
o Criador, na hora de usar o site, não eu na hora de programar.

Isso foi validado na prática: ao longo do projeto eu avaliei se o
motor aguentaria Old Dragon, Ordem Paranormal (a versão 1 E a versão 2,
que tem uma mecânica de dados completamente diferente -- soma de dois
tipos de dado em vez de d20 fixo) e, com uma exceção pequena e
documentada (nível de treino em 3 estados de Ordem Paranormal, resolvido
com um contorno simples), tudo funcionou sem eu precisar mexer no
motor -- só usando as ferramentas genéricas que já existiam.

---

## 3. A espinha dorsal: `Sistema → Módulo → Campo`

Essa é a pergunta que MAIS vai aparecer, de um jeito ou de outro:
**"Como funciona a estrutura de dados por trás disso?"**

Explique com a hierarquia, de cima pra baixo:

- **Sistema**: o conjunto de regras (ex: "D&D 5e", "Tormenta 20", ou um
  sistema caseiro qualquer). Pertence a um Criador, pode ter
  colaboradores.
- **Módulo**: uma seção dentro do sistema. Tem um `papel`, que só pode
  ser um de dois valores:
  - `catalogo` — uma lista de itens que o jogador ESCOLHE (ex: Classes,
    Magias, Itens, Criaturas). O Criador cadastra os itens uma vez, os
    jogadores escolhem entre eles.
  - `ficha` — os campos que cada personagem preenche COM O PRÓPRIO
    valor (ex: Força, Pontos de Vida, Perícias). Não existe um "item"
    aqui pra escolher, existe um valor por personagem.
- **Campo**: a menor unidade -- um atributo dentro de um módulo. Tem um
  `tipo` (texto, número, lista de opções, booleano, dado, ou
  "referência" pra outro módulo) e um `modo` que diz DE ONDE o valor
  vem: `livre` (o usuário digita), `formula` (calculado a partir de
  outros campos), `orcamento` (uma escolha limitada por pontos) ou
  `tabela` (varia por nível).

A frase de efeito pra fechar essa explicação: **"não existe uma coluna
chamada `forca` ou `pontos_de_vida` em lugar nenhum do banco -- tudo
isso é dado, não schema."** Isso é o que permite o mesmo código
desenhar a ficha de um mago de D&D e a de um agente paranormal sem
saber, em tempo de compilação, que atributos existem.

**Se perguntarem "e como isso vira uma tela de verdade?"**: o
`FichaEditor` (e o `CamposManager`, do lado do Criador) simplesmente
itera "todo módulo com papel=X, desenha um campo de tela por Campo,
conforme o tipo dele" -- não tem nenhum `if` que sabe o nome de um
atributo específico.

---

## 4. Como cada mecânica de d20 foi resolvida (sem virar código
específico de D&D)

Cada um destes é uma mini-história de "identifiquei o problema →
critiquei a primeira ideia óbvia → escolhi uma solução genérica".
Contar a MOTIVAÇÃO (por que precisava) é mais importante que contar
os detalhes técnicos.

### 4.1 "Como um valor calculado (tipo modificador de atributo) funciona?"

`Campo.modo=formula`. O Criador escreve uma expressão de texto (ex:
`piso((forca - 10) / 2)`), guardada como string. Um avaliador próprio
(`FormulaCampo`) resolve só aritmética básica -- soma, subtração,
multiplicação, divisão, parênteses, `piso`/`teto`/`min`/`max`, e uma
função condicional `se(condição, se_verdadeiro, se_falso)` (ex:
`se(treinado_em_furtividade, 5, 0)`) -- **sem usar `eval()` do PHP**, que executaria qualquer código arbitrário
digitado por um usuário (falha de segurança grave se alguém digitasse
algo malicioso no lugar da fórmula). Fórmulas podem referenciar OUTRAS
fórmulas (ex: "Salvaguarda de Força" usa "Modificador de Força", que é
ela mesma calculada) -- um resolvedor separado (`ResolvedorFormulaCampos`)
cuida disso recursivamente, detectando ciclos (A depende de B que
depende de A) pra nunca travar num loop infinito, e isolando erro por
campo (uma fórmula quebrada não derruba a ficha inteira).

**Se perguntarem "por que não usar eval()?"**: porque eval() roda
QUALQUER código PHP, não só matemática -- um Criador mal-intencionado
(ou só um erro de digitação que virasse código por acidente) poderia
ler ou apagar dados do servidor. Um avaliador que só entende uma
gramática pequena e fechada (números, operadores, essas 4 funções) não
tem essa superfície de ataque, porque fisicamente não existe um jeito
de "escapar" pra fora da aritmética.

### 4.2 "Como funciona o gasto de pontos (tipo comprar talentos)?"

`Campo.modo=orcamento`. Um campo que já é "escolha múltiplos itens de
um catálogo" (`tipo=referencia`, `multiplo=true`) ganha um teto de
pontos e aponta pra outro campo do catálogo referenciado que guarda o
CUSTO de cada item (ex: talento ativo custa 1, passivo custa 2,
digitado pelo Criador item por item). Ao salvar a ficha, o servidor soma
o custo de tudo que foi escolhido e recusa o salvamento inteiro se
passar do teto -- a validação sempre roda no servidor, nunca só na
tela, porque JavaScript no navegador pode ser burlado por qualquer
pessoa com as ferramentas de desenvolvedor abertas.

### 4.3 "Como funciona progressão por nível (tipo espaços de magia)?"

`Campo.modo=tabela`. Diferente da fórmula (que é uma reta -- sobe
linear com o nível), uma tabela guarda um mapa nível→valor digitado à
mão (ex: `1:2, 3:3, 5:4`) porque progressão de RPG raramente é linear
(espaços de magia pulam em pontos específicos, não crescem 1 por
nível). A regra de leitura é "degrau": o valor num nível qualquer é o
da MAIOR chave menor ou igual a esse nível -- não precisa preencher
todo nível manualmente.

**Detalhe que mostra cuidado técnico, bom de mencionar se perguntarem
sobre desafios**: multiclasse soma os valores de duas escolhas
diferentes só quando é o MESMO campo (ex: Mago 3 + Bruxo 2, ambos
usando o campo "Espaços Nível 1" do módulo Classes) -- nunca por
coincidência de nome entre campos DIFERENTES de módulos diferentes.
Isso existe porque, sem esse cuidado, dois campos chamados "Bônus" em
módulos sem relação nenhuma seriam somados por acidente, produzindo um
número que parece certo mas está semanticamente errado -- o tipo de bug
que não dá erro, só dá resultado errado, o mais perigoso de todos.

### 4.4 "Como o sistema sabe qual módulo é a 'classe' sem ser sempre chamado 'Classe'?"

`Modulo.papel_catalogo` -- uma marcação explícita e opcional
(`'classe'`, `'raca'`) que o Criador liga num módulo, com convenção de
NOME como reserva quando não marcado (compatibilidade com sistemas
feitos antes dessa marcação existir). Isso resolve, por exemplo, o
Mestre precisar saber "qual módulo é a classe" pra calcular
progressão, sem exigir que todo Criador chame o módulo exatamente de
"Classe" (um sistema em inglês, ou com nome de fantasia tipo "Vocação",
"Arquétipo", também funciona).

### 4.5 "Como funciona a rolagem de dados?"

`RolagemDados` -- uma classe que interpreta notação de texto
(`"1d20+5"`) e rola de VERDADE no servidor (`random_int()`, nunca no
navegador, pra ninguém conseguir forjar um resultado inspecionando o
JavaScript). Cresceu em 3 camadas ao longo do projeto, cada uma
resolvendo um problema real encontrado ao avaliar outros sistemas:

1. **Notação aditiva** (`1d20+5`, `1d8+1d6`) -- a base, cobre D&D e a
   maioria dos sistemas d20 clássicos.
2. **Pool de sucessos** (`8d10>=6`) -- rola N dados e CONTA quantos
   bateram um limiar, em vez de somar. Mecânica de sistemas estilo
   Vampiro/Shadowrun, adicionada como capacidade genérica do motor (não
   amarrada a nenhum sistema específico).
3. **Vantagem/desvantagem** (`2d20kh1`/`2d20kl1`) -- rola N dados e
   mantém só os M maiores/menores, somando só esses. A motivação foi a
   mecânica clássica de vantagem/desvantagem de D&D (rola 2, fica com o
   maior/menor), mas construída genérica o bastante pra também cobrir
   geração de atributo por "4d6, descarta o menor" -- qualquer sistema
   com mecânica de "role N, fique com M" usa a MESMA notação.

**Se perguntarem "por que decidiu por essa notação de texto em vez de
uma interface com botões pra cada tipo de dado?"**: porque notação de
texto é universal -- funciona pra digitar direto no chat livre (sem
UI nenhuma), pra guardar num campo de ficha ("Dano da Espada" =
"1d8+3"), E pra combinar automaticamente dois campos (ex: Ordem
Paranormal 2 soma um dado de Atributo com um dado de Perícia -- isso
já funcionava com ZERO mudança no motor assim que a notação aditiva
aceitou dados de tipos diferentes somados, porque "1d8+1d6" já é uma
expressão aditiva válida).

### 4.6 "Como a ficha 'aparece' na mesa virtual sem duplicar dados?"

Um token de mesa pode ser do tipo "personagem", vinculado à
`Ficha` de verdade por uma FK (`ficha_id`). A decisão importante aqui:
o token **nunca copia** os valores da ficha pra um lugar próprio --
ele lê ao vivo (`Ficha::maximoEfetivo()`, etc.) e, quando o mestre
ajusta um recurso (ex: tira 5 de vida no combate), grava DIRETO na
`FichaCampo` de origem, a mesma tabela que `FichaEditor` usa. Isso é
diferente de um token "criatura" (que copia o `data_json` de um item
de catálogo pra `atributos_json` do token) -- e a diferença é
proposital: uma criatura é um TEMPLATE compartilhado (posso botar 5
goblins iguais na mesa, nenhum pode corromper a definição original do
catálogo), mas uma ficha é ÚNICA -- se ela fosse copiada pro token,
teria duas fontes de "HP atual" (uma na ficha, uma no token) que
divergem com o tempo e ninguém sabe qual confiar depois de uma sessão.

---

## 5. Como funciona a mesa virtual

**Pergunta provável: "Como funciona a parte de jogar em tempo real? O
que dá pra fazer na mesa virtual?"**

A mesa virtual é o espaço onde uma SESSÃO de campanha acontece de
verdade -- mestre e jogadores conectados ao mesmo tempo, vendo e
reagindo às mudanças uns dos outros sem precisar recarregar a página.
Cada sessão passa por um fluxo de status (`preparando` →
`aguardando` confirmação dos jogadores → `em_andamento` →
`encerrado`), e só quando está aberta é que a mesa fica acessível.

### 5.1 O tabuleiro: grid e posicionamento

O mestre escolhe um tipo de grade pra mesa -- **quadrada**,
**hexagonal**, ou **sem grid nenhum** (movimento livre, tipo um mapa de
teatro-da-mente). O "mundo" da mesa não tem limite de tamanho pra
nenhum lado (um plano infinito de coordenadas) -- ao soltar um token,
o sistema calcula matematicamente a célula mais próxima daquele ponto
conforme o tipo de grade (a lógica de hexágono e de quadrado são
geometrias diferentes, cada uma com sua própria conta de "qual célula é
essa"), inclusive ajustando pra token GRANDE (2x2, 3x3) encaixar
certinho sem ficar deslocado meia célula.

### 5.2 Tokens: 3 tipos, cada um com uma fonte de verdade diferente

Essa é provavelmente a decisão de design mais interessante dessa parte
do sistema, boa de contar se pedirem um exemplo de "decisão não óbvia":

- **Token livre** -- nome, cor, tamanho, tudo digitado na hora pelo
  mestre. Não representa nada além de si mesmo (ex: um obstáculo, uma
  marcação qualquer).
- **Token criatura** -- vinculado a um item do CATÁLOGO do sistema
  (ex: um "Goblin" cadastrado pelo Criador). Ao criar o token, os
  atributos daquele item são COPIADOS pra uma coluna própria do token
  (`atributos_json`). Isso é proposital: o item de catálogo é um
  TEMPLATE compartilhado -- o mestre pode botar 5 goblins na mesa ao
  mesmo tempo, cada um levando dano de forma independente, sem que
  isso corrompa a definição original do Goblin no catálogo.
- **Token personagem** -- vinculado à `Ficha` DE VERDADE de um
  jogador. Ao contrário da criatura, aqui NADA é copiado -- o token lê
  os valores da ficha ao vivo, e qualquer ajuste feito durante o
  combate (perder vida, gastar um recurso) escreve DIRETO na ficha de
  origem. A justificativa: uma ficha é única, não um template -- se
  fosse copiada pro token, existiriam dois números de "vida atual" (um
  na ficha, um no token) que divergem com o tempo, e ninguém saberia
  qual dos dois confiar depois de uma sessão.

Cada jogador só move o PRÓPRIO token (dono = quem controla), e o
mestre pode mover qualquer um -- checado no servidor a cada movimento,
não só escondido na tela.

### 5.3 Combate e iniciativa

Cada token pode entrar num rastreador de iniciativa (um número). A
mesa guarda de quem é a vez (`turno_token_id`) e em que rodada está --
o mestre avança o turno, e o sistema recalcula sozinho quem vem
depois (do maior pro menor valor de iniciativa, empate resolvido por
quem entrou primeiro no combate, pra ordem nunca embaralhar sozinha
sem motivo).

### 5.4 Névoa de guerra e paredes

O mestre pode ligar "névoa de guerra" -- célula por célula (ou
retângulos inteiros de uma vez) marcadas como reveladas ou ocultas.
Jogadores só veem o que já foi revelado (e sempre veem o PRÓPRIO
token, mesmo numa célula ainda escondida). Salas inteiras podem ser
salvas com nome (ex: "Sala do Tesouro") pra revelar/esconder tudo de
uma vez com um clique, em vez de célula por célula toda sessão.
Paredes desenhadas na mesa bloqueiam a visão do jogador de acordo com
o que já foi revelado -- outra peça pensada pra jogo de investigação/
masmorra, onde o mestre não quer que o jogador veja através de uma
parede só porque a célula do outro lado já foi revelada antes.

### 5.5 Layouts reutilizáveis

Um mestre pode montar um mapa (grid, imagem de fundo, paredes, salas)
UMA vez, guardado fora de qualquer campanha específica, e carregar
esse mesmo mapa em sessões futuras -- inclusive de campanhas
diferentes. Se marcado como público, outros mestres também podem usar
esse layout. Carregar um layout nunca mexe em token, névoa revelada ou
chat da sessão -- só troca o mapa por baixo, mantendo tudo que já
estava acontecendo na sessão intacto.

### 5.6 Chat e rolagem de dados

O chat mistura mensagens de texto comuns e mensagens de ROLAGEM (dado
rolado de verdade no servidor, nunca no navegador -- ver seção 4.5). O
mestre tem uma opção de "rolagem oculta" -- os dados dele são rolados
normalmente, mas só aparecem no chat dele mesmo, escondidos dos
jogadores (pra rolagens de bastidor, tipo teste de percepção de
armadilha que o mestre não quer revelar o resultado). Rolar o atributo
de um token-personagem (com ou sem vantagem/desvantagem, ver seção
4.5) cria automaticamente uma mensagem de rolagem no chat identificando
QUAL personagem rolou e QUAL atributo.

### 5.7 Como isso atualiza "ao vivo" pra todo mundo

**Pergunta provável: "Como isso funciona tecnicamente -- é só a página
recarregando sozinha?"**

Não -- usa **WebSockets de verdade** (Laravel Reverb, um servidor de
WebSocket que roda junto da aplicação), não recarregamento por
temporizador. Cada sessão tem seu próprio canal privado
(`mesa.{id_da_sessão}`), e toda ação relevante (mover token, revelar
névoa, desenhar parede, avançar o combate, mandar mensagem) dispara um
EVENTO que é transmitido só pra quem está naquele canal -- os outros
navegadores conectados recebem e atualizam a tela sozinhos, sem
precisar pedir nada.

**Detalhe técnico bom de mencionar se perguntarem "por que não usar
fila (queue) pra isso?"**: os eventos usam `ShouldBroadcastNow` (manda
pro WebSocket na mesma requisição) em vez de `ShouldBroadcast` (que
enfileiraria pra um worker processar depois) -- decisão deliberada,
porque este projeto não tem um worker de fila rodando, e mesmo que
tivesse, mover um token é uma informação de baixa importância de
"garantir entrega" e alta importância de "chegar rápido": se uma
atualização de posição se perder ocasionalmente não é grave (a próxima
já corrige), mas um atraso de segundos pra ver o token se mexer
arruinaria a sensação de estar jogando ao vivo.

### 5.8 Por dentro do código: como isso foi programado, de verdade

Esta seção é pra responder especificamente **"como você PROGRAMOU
isso?"** -- não o conceito, o código por trás.

**Arquitetura de arquivos.** A mesa virtual inteira é UM componente
Livewire (`app/Livewire/MesaVirtualBoard.php`, ~1500 linhas) e UMA
view Blade correspondente (~1550 linhas) -- não é uma API REST separada
consumida por um front-end em JavaScript à parte. Isso é uma escolha:
tokens, névoa, paredes, combate, chat e o painel de ficha do token
compartilham MUITO estado em comum (a sessão atual, a mesa, o papel de
quem está logado) -- separar isso em vários componentes Livewire
menores exigiria inventar eventos/props só pra passar informação entre
eles, trocando "um arquivo grande, mas todo estado num lugar só" por
"vários arquivos pequenos com uma teia de comunicação artificial entre
eles". Foi escolhido o primeiro, conscientemente.

Por baixo, o estado mora em várias tabelas próprias: `mesas_virtuais`
(config da mesa: grid, fundo, estado de combate), `mesa_tokens`,
`mesa_fog_celulas`/`mesa_fog_grupos` (névoa), `mesa_paredes`,
`mesa_layouts` (os layouts reutilizáveis), `chat_mensagens`.

**Como o clique do jogador vira código PHP.** Livewire dispensa
escrever rota de API + JavaScript de `fetch()` pra cada ação -- um
`wire:click="removerToken(5)"` no HTML já chama o método
`removerToken(5)` do componente PHP direto, com o Laravel cuidando
sozinho da requisição por trás. Pra interações mais "vivas" (arrastar
um token suavemente com o mouse), o projeto usa **Alpine.js por cima**
só pro efeito visual imediato (o token segue o cursor sem esperar o
servidor a cada pixel -- isso destruiria a fluidez) e chama o Livewire
UMA vez só, quando o jogador solta o botão do mouse
(`$wire.moverToken(id, x, y)`).

**O exemplo completo, do clique até a tela de outra pessoa atualizar
(bom de desenhar num quadro se pedirem):**

1. Jogador arrasta um token e solta -- Alpine chama
   `$wire.moverToken($tokenId, $x, $y)`.
2. `MesaVirtualBoard::moverToken()` (servidor) confere se quem pediu
   TEM PERMISSÃO de mover aquele token (`podeSerMovidoPor()` -- é dono
   do personagem, ou é o mestre da campanha), calcula a célula mais
   próxima daquele grid (matemática de grid quadrado/hexagonal, seção
   5.1) e SALVA a nova posição no banco.
3. Dispara um evento (`TokenMovido::dispatch(...)`), que o Reverb
   transmite pro canal privado daquela sessão (`mesa.{id}`) -- só quem
   está conectado a ESSA sessão recebe, nunca vaza pra outra mesa.
4. Nos navegadores dos OUTROS jogadores/mestre, o componente Livewire
   já está "inscrito" nesse evento por causa de um atributo PHP --
   `#[On('echo-private:mesa.{sessao.id},TokenMovido')]` em cima de um
   método `onTokenMovido()`. Repare que esse método fica **de
   propósito vazio** -- ele não precisa fazer nada, porque QUALQUER
   método público sendo chamado pelo Livewire já dispara um novo
   `render()` inteiro, que busca os tokens de novo direto do banco --
   já vem com a posição nova que acabou de ser salva no passo 2.
5. A tela desses outros navegadores atualiza sozinha, sem o jogador
   que está vendo precisar fazer nada.

**Detalhe de resiliência bom de mencionar se perguntarem "e se
alguma coisa falhar no meio disso?"**: o passo 3 (o broadcast) fica
dentro de um `try/catch` separado do passo 2 (salvar no banco). Se o
servidor de WebSocket estivesse fora do ar por qualquer motivo, isso
NUNCA desfaz o passo 2 nem trava a ação de quem moveu o token -- a
posição já está salva e a pessoa que arrastou já vê o resultado
certo; só os outros navegadores é que ficariam sem a atualização em
tempo real até a próxima ação qualquer forçar um novo `render()`.
Prioriza "a ação de quem clicou sempre funciona" sobre "a
sincronização em tempo real nunca pode falhar" -- mesmo espírito de
"falhar alto, nunca corromper a parte que já funcionava" da seção 6.

---

## 6. Segurança, testes e qualidade

**Pergunta provável: "Como você garante que isso está correto? Você
testou?"**

- **362 testes automatizados** (Pest, framework de testes do
  Laravel), rodando a suíte inteira em ~20 segundos. Cobrem desde
  regras de negócio isoladas (ex: "fórmula com ciclo lança erro") até
  fluxos completos simulando cliques reais num componente Livewire
  (ex: "jogador tenta editar ficha de outro jogador -- deve falhar").
- **Autorização em profundidade**: toda ação que modifica dado
  verifica quem está pedindo — um jogador não move o token de outro
  jogador, um Criador não edita o Sistema de outro Criador (a não ser
  que tenha sido explicitamente convidado como colaborador via código
  de convite), um Mestre não mexe em campanha que não é dele. Isso é
  testado, não só "espero que funcione" — existem testes que tentam
  ativamente fazer essas coisas erradas e verificam que falham.
- **Nunca confiar no cliente**: toda validação de regra de negócio
  (orçamento de pontos, fórmula, permissão) roda no SERVIDOR. O
  JavaScript/Livewire só existe pra dar feedback rápido — mesmo que
  alguém adultere a requisição, o servidor recusa de novo.
- **"Falhar alto, nunca estar silenciosamente errado"** -- um
  princípio que persegui o projeto inteiro: prefiro um erro visível e
  claro (ex: "fórmula com ciclo detectado") a um número que PARECE
  certo mas está errado por trás (ex: campo desconhecido virando 0
  silenciosamente). Um bug visível se conserta; um bug silencioso
  gera desconfiança no sistema inteiro.

---

## 7. Desafios reais (histórias curtas pra contar se pedirem um
exemplo concreto)

Bancas gostam de "me conta um problema difícil que você resolveu" --
tenha 2 ou 3 destas na manga, contadas como uma pequena história
(problema → tentativa ingênua → por que não servia → solução):

**A avaliação do Ordem Paranormal 2.** Recebi o documento REAL de
playtest desse sistema achando (por conhecimento prévio, que se
mostrou desatualizado) que ele usaria pool de dados com contagem de
sucessos, tipo Vampiro. Ao ler o documento de verdade, descobri que a
mecânica real é outra completamente diferente: soma de dois dados de
tipos diferentes (um de Atributo, um de Perícia, cada um variando de
d4 a d12 conforme o treino). Em vez de forçar minha suposição errada,
corrigi a análise publicamente e percebi que o motor JÁ suportava essa
mecânica de graça (porque a notação aditiva já aceitava dados de tipos
misturados somados) -- só faltava uma CONVENIÊNCIA (um campo poder
"linkar" com outro pra montar a soma automaticamente), não uma mudança
de motor. Isso é um bom exemplo de honestidade intelectual: identificar
que minha primeira leitura tava errada e ajustar em vez de continuar
construindo em cima da suposição errada.

**Bug de sinal em concatenação de notação de dado.** Ao montar a
funcionalidade de "campo dado combinado", uma revisão de design pegou
ANTES do código ir pro ar que concatenar um modificador negativo
ingenuamente (`"1d8" + "+" + "-2"`) produziria `"1d8+-2"`, que é
notação INVÁLIDA pro parser -- quebraria a rolagem inteira em vez de
simplesmente subtrair 2. A correção foi tratar o sinal explicitamente:
só prefixar `+` quando o valor já não começa com `+` ou `-`. Pequeno,
mas do tipo de bug que só aparece com um valor negativo específico --
fácil de passar despercebido sem revisão dedicada.

**N+1 query numa feature de notas estilo wiki.** Um recurso de notas
com links `[[Nome da Nota]]` (parecido com Obsidian) checava, pra CADA
link encontrado no texto, se existia uma nota com aquele título -- uma
consulta ao banco por link, chamada duas vezes por carregamento de
tela. Numa nota-hub com muitos links, isso vira dezenas de consultas
desnecessárias em toda interação, mesmo as que não mudaram o texto.
Corrigido carregando todos os títulos do autor UMA vez por
carregamento e comparando em memória -- de N consultas pra 1,
independente de quantos links a nota tiver.

**Risco de XSS numa configuração padrão.** O conversor de Markdown
usado nas notas (`league/commonmark`) vem, por padrão, configurado pra
permitir HTML bruto e links `javascript:` dentro do texto -- uma
configuração perigosa mesmo que hoje só afete o próprio usuário
lendo sua própria nota. Corrigido explicitando `html_input: escape` e
`allow_unsafe_links: false` na configuração da biblioteca. Bom exemplo
de "biblioteca de terceiro com valor padrão inseguro que exige
configuração explícita" -- vale mencionar se perguntarem sobre
segurança.

---

## 8. Perguntas difíceis prováveis (com resposta pronta)

**"Por que Laravel/Livewire e não [outro framework]?"**
Livewire permite construir interfaces reativas (que atualizam sem
recarregar a página) escrevendo só PHP, sem precisar duplicar lógica
de validação/regra de negócio em JavaScript separado -- importante num
projeto onde CADA regra (fórmula, orçamento, permissão) já existe no
servidor e eu não queria replicá-la numa API + front-end separado só
por causa de reatividade. Laravel também traz testes, migrations,
autenticação e autorização prontos e maduros, deixando o tempo do TCC
focado na modelagem do domínio (que é a parte de verdade original do
trabalho), não em reinventar infraestrutura básica.

**"O que você faria diferente se fosse recomeçar?"**
(Adapte com sinceridade, mas uma resposta segura): a estrutura
Sistema/Módulo/Campo eu manteria -- ela se provou flexível o bastante
pra aguentar sistemas bem diferentes sem mudança de motor. Se pudesse
voltar no tempo, teria desenhado `orcamento_maximo` e `nivel` como
suporte a fórmula DESDE o início (hoje `orcamento_maximo` é um número
fixo, não pode crescer com o nível tipo "5 + nível") -- isso é uma
lacuna conhecida e documentada, não escondida.

**"Isso escala? Quantos usuários aguentaria?"**
O banco padrão de desenvolvimento é SQLite (simples, roda sem
servidor de banco separado), mas o projeto foi construído com
Eloquent/Migrations do Laravel, que são portáveis pra MySQL ou
PostgreSQL sem mudar código de aplicação -- é uma troca de configuração,
não uma reescrita. Ao longo do projeto também caçamos ativamente
consultas N+1 (buscar dados em loop em vez de uma vez só) porque são o
maior risco real de performance numa aplicação assim.

**"Qual foi a parte mais difícil de testar?"**
Rolagem de dados é aleatória por natureza -- não dá pra testar "o
resultado tem que ser exatamente 15". A solução foi testar
CONSISTÊNCIA INTERNA em vez de valor exato: por exemplo, pro pool de
sucessos, o teste rola de verdade e confere que o total bate com uma
contagem manual dos dados individuais retornados -- não importa qual
foi o resultado aleatório, o que importa é que a CONTAGEM está
correta em relação ao que realmente saiu.

**"Você usou alguma ferramenta de IA no desenvolvimento? Como isso
foi conduzido?"**
Seja honesto conforme o que de fato aconteceu no seu processo -- mas
se ferramentas de IA (como o Claude Code) foram usadas como apoio,
enquadre como uma ferramenta de produtividade dentro de um processo
que VOCÊ conduziu: você definiu os requisitos, tomou as decisões de
arquitetura, revisou o código gerado, e é você quem entende e consegue
explicar cada decisão (como está fazendo agora, lendo este arquivo).
Um bom sinal disso, se perguntarem, é justamente o arquivo
`docs/decisoes-estruturais.md` -- um registro vivo do "porquê" de cada
mudança estrutural, mantido deliberadamente pra qualquer decisão poder
ser justificada depois, não só "porque funcionou".

---

## 9. Limitações conhecidas (falar sobre isso é ponto positivo, não
negativo)

Uma banca costuma valorizar mais um aluno que sabe as FRONTEIRAS do
próprio trabalho do que um que finge que está tudo perfeito. Se
perguntarem "o que falta" ou "quais as limitações", estas são reais e
documentadas (não invente limitações na hora, use estas):

- **Fórmulas são só aritmética** -- soma, subtração, multiplicação,
  divisão, `piso/teto/min/max`, e comparação (`se(condição, a, b)`).
  Suficiente pra maioria dos cálculos de ficha, mas não é uma
  linguagem de programação completa de propósito -- decisão
  deliberada de segurança e simplicidade, não uma limitação técnica
  incontornável.
- **`orcamento_maximo` é um número fixo**, não pode ser "5 + nível".
- **Progressão de conjurador multiclasse do D&D 5e** (uma regra bem
  específica desse sistema) não é reproduzida exatamente -- o motor
  faz soma simples por campo, que é o comportamento genérico CORRETO
  pra sistemas sem essa regra especial, e uma aproximação (não exata)
  só nesse caso específico de D&D.
- **Sem "tipo de descanso"** (curto vs. longo) pra recuperar recursos
  diferentes -- todo `rastreia_atual` recupera igual.
- **Cobertura de teste desigual**: alguns componentes de listagem
  simples (catálogo, exploração de sistemas) têm menos teste dedicado
  que os fluxos centrais (ficha, fórmula, mesa virtual, rolagem).

---

## 10. Números do projeto (pra responder "quão grande é isso")

- **35 commits**, desenvolvimento ativo entre 13/08 e 15/09.
- **362 testes automatizados**, 942 verificações (assertions), suíte
  inteira roda em ~20 segundos.
- **54 migrations** (evolução incremental do banco -- nunca uma
  reescrita completa do schema).
- **31 models**, **16 componentes Livewire**, **22 arquivos de teste**.
- Sistema de referência completo pronto pra uso: **D&D 5e**, com
  cálculo automático de modificador, salvaguarda, CA, iniciativa,
  bônus de proficiência e 18 perícias -- prova de que o motor genérico
  produz uma experiência completa pra um sistema real, não só um
  formulário em branco.
- Avaliação formal de compatibilidade com **3 outros sistemas** (Old
  Dragon, Ordem Paranormal 1 e 2) sem escrever código específico de
  nenhum deles no motor central.
