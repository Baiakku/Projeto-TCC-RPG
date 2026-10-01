# Explicação técnica -- guia de defesa

Este documento existe pra te ajudar a explicar as partes mais complexas do
projeto pra banca. Não é um changelog (isso é `docs/decisoes-estruturais.md`,
que registra CADA decisão em ordem cronológica, pra quem for mexer no código
depois) -- aqui a organização é por ASSUNTO, pensada pra estudar antes da
apresentação: o que o sistema faz, por que foi feito assim, e qual seria a
resposta se alguém perguntar "por que você não fez de outro jeito?".

Sempre que fizer sentido, aponto o arquivo e, quando é um trecho pequeno, a
linha exata -- assim, se a banca pedir pra abrir o código, você sabe
exatamente aonde ir.

---

## 1. Visão geral da stack

- **Laravel 12** (PHP) -- framework web: rotas, banco de dados (Eloquent
  ORM), autenticação, filas, etc.
- **Livewire 4** -- é a peça que evita precisar escrever uma API REST +
  front-end separado (React/Vue). Um componente Livewire é uma classe PHP
  cujas propriedades públicas viram o "estado" de um pedaço da página; cada
  clique/interação manda a página de volta pro servidor, que reprocessa e
  devolve só o HTML que mudou. Resultado prático: **um código só** (PHP) pra
  validar, persistir e renderizar -- sem duplicar regra de negócio em
  JavaScript. O custo é uma ida-e-volta ao servidor a cada interação (mais
  tráfego de rede do que uma SPA), aceitável pro tipo de aplicação (não é um
  jogo em tempo real frame-a-frame).
- **Alpine.js** -- só pra interatividade que não precisa ir ao servidor
  (abrir/fechar um menu, arrastar algo na tela, calcular uma prévia client-
  side). Usado de forma cirúrgica -- a maior exceção é a Mesa Virtual, ver
  seção 8.
- **Tailwind CSS** -- estilo via classes utilitárias, sem CSS customizado
  espalhado.
- **SQLite** em desenvolvimento (arquivo único, sem precisar instalar um
  servidor de banco à parte) -- o projeto não usa nenhum recurso específico
  de um banco só, então rodar em MySQL/Postgres em produção é só trocar a
  variável de ambiente.
- **Laravel Reverb** -- servidor WebSocket próprio (self-hosted), compatível
  com o protocolo Pusher (por isso as bibliotecas `pusher-js`/`laravel-echo`
  no front-end conversam com ele sem saber a diferença). Usado só pela Mesa
  Virtual, pra sincronizar jogadores em tempo real (seção 8).
- **Pest** -- framework de testes (por cima do PHPUnit, sintaxe mais
  enxuta). O projeto tem mais de 560 testes de FEATURE (não só unitários) --
  ver seção 9.
- **GridStack.js** -- única dependência JS de terceiros usada pra um
  propósito específico: o editor visual de arrastar/redimensionar campos da
  ficha (seção 6).

---

## 2. Identidade: um usuário, três "visões"

`app/Models/User.php` -- toda vez que um usuário é criado, um hook do
Eloquent (`static::created()`) cria AUTOMATICAMENTE um `Mestre`, um
`Jogador` e um `Criador` pra ele (hasOne, 1 User → 1 de cada):

```php
protected static function booted(): void
{
    static::created(function (User $user) {
        $user->mestre()->create([]);
        $user->jogador()->create([]);
        $user->criador()->create([]);
    });
}
```

**Por que não um campo `role` único no `User`?** Porque, nesse domínio, a
mesma pessoa normalmente ocupa papéis diferentes ao mesmo tempo -- é mestre
numa campanha e jogador em outra, ou cria um sistema (`Criador`) e também
joga com ele. Modelar como "um `role` só" forçaria escolher uma identidade
fixa na conta; modelar como "três perfis que todo usuário sempre tem" deixa
trocar de contexto sem trocar de conta. `VisaoController`
(`app/Http/Controllers/VisaoController.php`, rota `/visao`) é só a tela que
deixa a pessoa escolher COM QUAL chapéu ela quer navegar agora -- não é uma
permissão, é uma preferência de navegação.

A autorização de verdade (quem pode editar o quê) não depende dessa escolha
de visão -- cada Controller/Livewire component confere de novo, no servidor,
se o usuário logado é o dono (ou colaborador) daquele Sistema/Campanha
específico, nunca confiando em qual botão de menu a pessoa clicou.

---

## 3. O modelo de conteúdo genérico (a decisão mais importante do projeto)

Esse é o coração do sistema, e provavelmente o ponto mais provável de
pergunta da banca: **como o mesmo código roda D&D 5e, Tormenta20 e um
sistema caseiro (Krigers), sem nenhuma linha de código específica de
sistema?**

A resposta é um modelo de 4 tabelas genéricas:

```
Sistema  →  Modulo  →  Campo  →  ModuloConteudo
```

- **`Sistema`** -- um "jogo" (D&D 5e, Tormenta20, um homebrew). Só nome,
  dono (`Criador`), se é público.
- **`Modulo`** -- uma seção dentro do sistema. Tem um `papel`:
  - `ficha` -- os campos SÃO atributos da própria ficha do personagem (ex:
    "Atributos", "Perícias"). Cada personagem tem um valor PRÓPRIO salvo
    pra cada campo (tabela `fichas_campos`).
  - `catalogo` -- uma lista de itens que o jogador ESCOLHE (ex: "Classes",
    "Magias", "Itens"). O jogador não digita valor nenhum aqui -- ele
    seleciona 1+ `ModuloConteudo` já cadastrados pelo Criador.
- **`Campo`** -- um atributo dentro de um Módulo (ex: "Força", tipo
  `numero`). Tipos existentes: `texto`, `numero`, `lista` (select fixo),
  `booleano`, `dado` (notação tipo "1d8"), `referencia` (aponta pra um item
  de OUTRO módulo catálogo -- ex: campo "Classe" referenciando o módulo
  "Classes"). Um campo numérico também tem um `modo`:
  `livre` (digitado à mão), `formula` (calculado -- ver seção 4),
  `orcamento` (uma lista de itens escolhidos com "custo", travando um total
  máximo) ou `tabela` (um valor diferente por nível de personagem -- ver
  `App\Support\TabelaPorNivel`).
- **`ModuloConteudo`** -- um item de um módulo `catalogo` (ex: a classe
  "Guerreiro"). Os valores dos campos desse item NÃO viram colunas de
  banco -- ficam todos juntos numa única coluna JSON (`data_json`), um mapa
  `campo_id => valor`. Isso é o que permite o Criador adicionar um campo
  NOVO a um módulo (ex: "Maestrias de Ataques") sem precisar de migration
  nenhuma -- é só mais uma chave no JSON.

**Por que não uma tabela "Personagem" com colunas fixas (forca, destreza,
classe...)?** Porque cada sistema de RPG tem atributos DIFERENTES (Tormenta
usa Força/Agilidade/..., outro sistema poderia usar atributos totalmente
distintos), e uma coluna fixa por atributo obrigaria alterar o schema do
banco (migration) toda vez que alguém quisesse cadastrar um sistema novo ou
mudar um já existente. Com o modelo genérico, cadastrar um sistema novo é
só inserir linhas (`Sistema`, `Modulo`, `Campo`) -- nenhum deploy de código
necessário. O preço pago é que toda leitura de "qual é a Força do
personagem" precisa de uma junção lógica (achar o `Campo` "Força" dentro do
`Sistema`, depois o valor em `FichaCampo`) em vez de um simples
`$personagem->forca`.

Os seeders em `database/seeders/` (ex: `DndSistemaSeeder`,
`KrigersSistemaSeeder`) são só DADOS -- populam esse modelo genérico com o
conteúdo de D&D/Tormenta/Krigers, exatamente como um Criador faria pela
interface, só que programaticamente (útil pra carregar o banco de
desenvolvimento/demonstração).

---

## 4. O motor de fórmulas

Um `Campo::TIPO_NUMERO` com `modo=formula` guarda uma expressão tipo
`piso((destreza - 10) / 2)` -- o clássico "modificador de atributo" de D&D.
Duas peças resolvem isso:

### 4.1 `App\Support\FormulaCampo` -- o avaliador

**Não usa `eval()`.** É um parser recursivo descendente escrito à mão (o
mesmo tipo de técnica usada em compiladores de verdade, só que pra uma
gramática bem menor). A gramática, de cima pra baixo:

```
comparacao := expressao (('=='|'!='|'<'|'<='|'>'|'>=') expressao)?
expressao  := termo (('+'|'-') termo)*
termo      := fator (('*'|'/') fator)*
fator      := numero | funcao | nome | '(' expressao ')' | '-' fator
```

Funciona em duas etapas clássicas: **tokenizar** (quebrar a string em
números, nomes, operadores) e depois **parsear** (cada função PHP
corresponde a uma regra da gramática acima, chamando a de baixo e
combinando o resultado). Funções suportadas: `piso`, `teto`, `min`, `max`,
`se(condição, se_verdadeiro, se_falso)`.

Por que não `eval()`? Porque a fórmula é texto digitado pelo Criador (não
confiável) -- `eval()` executaria QUALQUER código PHP escondido ali dentro
(execução arbitrária de código, uma das vulnerabilidades mais graves que
existem). O parser próprio só reconhece a gramática acima; qualquer outra
coisa vira erro.

**Nomes de campo** dentro da fórmula são livres (`"Bônus de Proficiência"`)
-- `FormulaCampo::normalizarNome()` remove acento/maiúscula/pontuação dos
dois lados (do texto da fórmula E do nome de cada Campo candidato) antes de
comparar, então o Criador escreve do jeito natural.

### 4.2 `App\Support\ResolvedorFormulaCampos` -- quem resolve as dependências

`FormulaCampo` não sabe de onde vêm os valores -- ele só recebe uma função
("me dê o valor de X") e usa. Quem monta essa função, resolvendo fórmula
que usa OUTRA fórmula (ex: "CA" usa "Modificador de Destreza", que por sua
vez é uma fórmula), é o `ResolvedorFormulaCampos`. Os dois problemas
clássicos de resolver dependências em cadeia, resolvidos aqui:

- **Referência circular** (A depende de B que depende de A): detectado com
  um conjunto "em progresso" -- antes de resolver um campo, ele entra nesse
  conjunto; se o mesmo campo for pedido de novo enquanto ainda está "em
  progresso", é ciclo. É a mesma ideia de detecção de ciclo em grafos via
  busca em profundidade (DFS), só que sem precisar montar um grafo
  explícito.
- **Memoização**: cada campo só é calculado uma vez por resolução (guardado
  num array `$efetivos`), mesmo que seja referenciado por várias fórmulas
  diferentes.

Dois conceitos que a banca pode confundir, então vale saber a diferença de
cor:
- **"travada"** -- o valor da fórmula É o campo (só leitura, nunca digitado
  à mão). Ex: "Modificador de Destreza" sempre calculado.
- **"destravada"** -- a fórmula vira só uma SUGESTÃO ao lado do campo; o
  jogador pode digitar outro valor e ele prevalece (`Ficha::valoresFormula()`
  nunca sobrescreve o que foi digitado quando destravada).

---

## 5. Pré-requisitos de conteúdo

`ModuloConteudoPrerequisito` (`app/Models/ModuloConteudoPrerequisito.php`)
deixa o Criador travar um item de catálogo atrás de uma condição. Três
tipos:

- `texto` -- só um aviso em prosa (ex: "aprovação do mestre") -- NUNCA
  bloqueia automaticamente, é avaliado por uma pessoa.
- `item` -- exige que a ficha já tenha outro `ModuloConteudo` específico
  escolhido (ex: uma habilidade exige ter a classe "Caçador").
- `atributo` -- exige um valor mínimo num campo numérico da ficha (ex:
  "Precisão >= 2" pra pegar uma classe), ou na variável embutida `nivel`.

A checagem de verdade é `ModuloConteudo::prerequisitosNaoAtendidosPor(Ficha
$ficha)` (`app/Models/ModuloConteudo.php`) -- chamada no SERVIDOR, dentro de
`FichaEditor::adicionarConteudo()`, nunca só na tela. A tela pode até
esconder a opção pro jogador, mas quem garante que ninguém "engana" o
sistema é sempre essa checagem no back-end.

---

## 6. O editor visual de layout da ficha (GridStack.js)

O Criador desenha como a ficha vai aparecer arrastando/redimensionando
caixas, numa tela dedicada ("Layout da Ficha"). Dois níveis, o mesmo
mecanismo duas vezes:

1. **Campos dentro de um módulo** -- cada `Campo` tem `posicao_x`,
   `posicao_y`, `largura`, `altura` (colunas de um grid de 12, estilo
   Bootstrap).
2. **Módulos entre si** -- cada `Modulo` tem as MESMAS 4 colunas
   (`layout_x/y/largura/altura`), controlando onde a seção inteira cai na
   página (dá pra colocar "Perícias" do lado de "Atributos", por exemplo).

**GridStack.js** (biblioteca JS) lê esses valores via atributos HTML
(`gs-x`, `gs-y`, `gs-w`, `gs-h`) e cuida do arrastar/redimensionar no
navegador; ao soltar, dispara um evento que salva a nova posição via
Livewire (`LayoutFichaEditor::salvarLayout()`/`salvarLayoutModulos()`).

**O princípio central:** o que o Criador desenha é EXATAMENTE o que o
jogador vê -- a ficha de verdade (`ficha-editor.blade.php`) usa os MESMOS
números (`posicao_x`, `largura`, etc.) pra posicionar cada campo, via CSS
Grid nativo (`style="grid-column: ...; grid-row: ..."`). Não existem "dois
sistemas de layout" (um pro editor, outro pra ficha real) -- é o mesmo dado,
lido por dois templates diferentes.

Vale saber (pode virar pergunta de "que dificuldades você teve"): como
GridStack e Livewire são dois sistemas DIFERENTES mexendo no mesmo HTML
(GridStack aplica estilo via JS direto no DOM; Livewire re-renderiza o HTML
vindo do servidor), surgiu um bug real -- editar um módulo fazia o Livewire
"corrigir" o HTML de OUTRO módulo que nem tinha mudado, apagando o estilo
que o GridStack tinha aplicado (os campos pareciam ter colapsado uns em
cima dos outros). Resolvido com a diretiva `wire:ignore` -- ela instrui o
Livewire a nunca tocar de novo naquele pedaço do DOM depois do primeiro
render, deixando o GridStack (JS) ser o dono exclusivo daquele pedaço da
tela dali em diante.

---

## 7. Rolagem de dados

`App\Support\RolagemDados::rolar()` interpreta notações como `1d20+5`,
`2d6+1d4-2`, ou um "pool de sucessos" tipo `8d10>=6` (comum em sistemas
estilo Vampiro/Shadowrun -- conta quantos dados bateram um limiar, em vez
de somar). Pontos importantes:

- **A rolagem é sempre no servidor** (`random_int()`, gerador
  criptograficamente seguro do PHP), nunca no navegador -- um jogador
  mexendo no JavaScript do próprio navegador não consegue forjar um
  resultado, porque o navegador nunca decide o número, só manda a notação
  e recebe o resultado já pronto.
- **Keep-clause genérica** (`2d20kh1` = rola 2, fica só com o maior --
  "vantagem" de D&D; `kl` = fica com o menor -- "desvantagem"; `4d6kh3` =
  rola 4, descarta o menor, clássico de criação de atributo). Não foi
  implementado como "campo booleano vantagem/desvantagem" -- é uma notação
  genérica (`k` + `h`/`l` + quantidade a manter) que serve pra QUALQUER
  sistema com esse tipo de mecânica, não só D&D.
- Validação explícita de limites (máximo de termos, de dados, de lados) --
  mesma filosofia defensiva do motor de fórmulas: nunca confiar
  irrestritamente em texto vindo do usuário.

---

## 8. Mesa Virtual: tempo real e névoa de guerra

A parte mais "de sistemas distribuídos" do projeto. Resumo do fluxo: mestre
e jogadores abrem a MESMA sessão numa aba cada um; quando um move um token,
os outros veem a atualização na tela sem recarregar a página.

### 8.1 Como o tempo real funciona

- **Laravel Reverb** é um servidor WebSocket que fica rodando à parte (não é
  o mesmo processo do PHP que atende a requisição HTTP).
- Uma ação (ex: `MesaVirtualBoard::moverToken()`) salva no banco e depois
  dispara um **Event** (`TokenMovido::dispatch(...)`), que implementa
  `ShouldBroadcastNow` (manda pro WebSocket NA HORA, dentro da própria
  requisição -- não `ShouldBroadcast`, que entraria numa fila, porque o
  projeto não roda worker de fila; pra mover token o que importa é latência
  baixa, não garantia de reentrega).
- Os OUTROS navegadores conectados no mesmo canal privado (`mesa.{sessaoId}`)
  recebem o evento via Echo e chamam de volta um método Livewire marcado
  `#[On('echo-private:mesa.{sessao.id},TokenMovido')]`.
- **O truque**: esse método "ouvinte" fica VAZIO de propósito. Qualquer
  método público do Livewire sendo chamado já dispara um `render()` novo,
  que busca os dados do banco de novo (já com a posição que o OUTRO usuário
  acabou de salvar). Em vez de o front-end tentar "aplicar o patch" que
  veio pelo WebSocket, ele só usa o evento como um aviso de "algo mudou,
  busque o estado atual de novo" -- o banco de dados continua sendo a ÚNICA
  fonte da verdade, nunca dois estados (WebSocket vs banco) que podem
  divergir.

### 8.2 Névoa de guerra e linha de visão

`App\Support\LinhaDeVisao::celulasVisiveis()` decide quais células do grid
um token revela ao se mover. O algoritmo (bem mais simples que um
algoritmo de visibilidade "de verdade" com polígonos, e isso é uma escolha
deliberada, suficiente pra um tabuleiro):

1. Pega todas as células dentro de um raio fixo da origem.
2. Pra cada uma, testa se o **segmento de reta do centro da origem até o
   centro da célula** cruza alguma parede.
3. Se não cruzar nenhuma, a célula é visível.

O teste de "o segmento A cruza o segmento B" é geometria computacional
clássica -- orientação de 3 pontos via produto vetorial
(`LinhaDeVisao::orientacao()`): dado um segmento P1-P2, calcular de que
LADO um terceiro ponto está (resultado positivo, negativo, ou zero =
colinear) dá pra decidir se dois segmentos se cruzam comparando a
orientação dos extremos de um em relação ao outro, sem precisar resolver
sistema de equações. Teve um bug real interessante aqui: um raio
DIAGONAL entre dois pontos quase sempre toca uma parede exatamente na
QUINA (não no meio) -- o teste clássico de cruzamento "próprio" ignora
esse caso (considera que só tocar a ponta não conta como bloqueio), o que
deixava visão vazar pela quina de uma porta fechada. Corrigido tratando
esse caso degenerado (ponto exatamente sobre o segmento) como bloqueio
também.

**Grid quadrado vs hexagonal** usam fórmulas de posição DIFERENTES (um
hexágono "encaixado" numa grade usa o esquema "odd-r": linhas ímpares
deslocadas meia célula, espaçamento vertical de `sqrt(3)/2`, não `1.0`) --
e essa conta existe em DOIS lugares: em PHP (`LinhaDeVisao`, servidor, pra
decidir o que fica permanentemente revelado) e em JavaScript (dentro do
Alpine da Mesa Virtual, pra desenhar a prévia/régua em tempo real sem
esperar o servidor). É uma duplicação REAL (documentada em comentário dos
dois lados) -- o trade-off aceito foi responsividade da UI (o jogador vê a
régua medindo/a névoa se formando instantaneamente, sem round-trip) contra
ter uma fonte única da verdade. Se a banca perguntar "e se um bug for
corrigido só de um lado?" -- é exatamente o risco conhecido dessa escolha
(ver também a seção 10, que fala sobre isso com mais profundidade).

### 8.3 Portas (regra de autorização específica)

Uma porta é uma parede com `eh_porta=true`. O mestre abre/fecha a qualquer
momento; o jogador só se o PRÓPRIO token estiver perto (usa
`LinhaDeVisao::distanciaPontoSegmento()`, a fórmula clássica de distância
ponto-segmento, pra medir isso no servidor -- nunca confia em distância
calculada no cliente).

---

## 9. Estratégia de testes

O projeto usa **Pest** com uma abordagem de **testes de feature** (não
unitários isolados com mock pra tudo) -- a maioria dos testes sobe um
componente Livewire inteiro (`Livewire::test(...)`) e simula a interação
real (preencher campo, clicar botão), checando o resultado no banco de
dados de verdade (SQLite em memória durante os testes). Isso significa que
um teste passando dá confiança de que o fluxo INTEIRO funciona (autorização
+ validação + persistência + o HTML renderizado), não só uma função isolada.

Classes de lógica pura (`FormulaCampo`, `RolagemDados`, `LinhaDeVisao`,
`TabelaPorNivel`) também têm testes bem diretos (chamam o método estático,
conferem o retorno) -- são as mais fáceis de testar porque não dependem de
banco de dados nem de autenticação.

Se a banca perguntar "quantos testes, cobre o quê": no momento em que este
documento foi escrito, a suíte tinha mais de 560 testes passando.

---

## 10. Limitações atuais e possíveis extensões futuras

Toda defesa de TCC pergunta isso -- é melhor ter uma resposta pronta e
honesta do que parecer que não pensou sobre.

### 10.1 Pontos de arquitetura que eu mudaria com mais tempo

- **`MesaVirtualBoard` virou um componente "faz-tudo"** (mais de 2000
  linhas, 80+ métodos): token, névoa, parede/porta, desenho livre,
  iniciativa, chat e carregamento de mapas salvos, tudo na mesma classe.
  Funciona e está bem testado, mas qualquer mudança pequena exige entender
  o arquivo inteiro. Um próximo passo natural seria quebrar em componentes
  Livewire menores por assunto (um pra névoa, um pra paredes, um pro
  chat...) ou pelo menos extrair a lógica de cada assunto pra classes de
  serviço à parte (como já foi feito com `LinhaDeVisao`/`RolagemDados`),
  deixando o componente Livewire mais fino.
- **~1400 linhas de JavaScript dentro de um atributo `x-data` inline** na
  view da Mesa Virtual -- funciona, mas não passa por nenhuma ferramenta de
  lint/teste de JS, e é difícil de navegar. Extrair pra um módulo `.js`
  próprio (como já foi feito pro editor de layout, `resources/js/ficha-
  layout-editor.js`) resolveria isso.
- **Matemática de grid hexagonal duplicada entre PHP e JS** (ver seção
  8.2) -- o ideal seria ter uma ÚNICA fonte da verdade (ex: expor a
  matemática do PHP via uma rota JSON que o JS consulta, ou aceitar o
  round-trip extra em troca de nunca divergir).

### 10.2 Funcionalidades que ficaram de fora (até 2026-09-29)

As 5 que estavam listadas aqui (foto do personagem, condições num
token, exportar/importar Sistema em JSON, exportar ficha em PDF,
histórico de rolagens) foram implementadas em 2026-10-01 -- ver seção
12.

---

## 11. Funcionalidades adicionadas depois da primeira versão deste documento (2026-10-01)

### 11.1 Foto do personagem

Coluna `fichas.imagem` (mesmo padrão de `MesaToken.imagem`: caminho no
disco `public`, não BLOB). Upload pela própria tela de edição da ficha
(`Jogador\FichaEditor`, `WithFileUploads`). Um token "personagem" novo
já nasce com a foto da ficha (se existir) como valor inicial, mas
depois disso a imagem do token é independente -- editar uma não muda
a outra (mesmo desacoplamento que já existia entre um token
"criatura" e o item de catálogo que ele referencia).

### 11.2 Condições ligadas a um token da Mesa Virtual

Pivot `mesa_token_condicoes` (N:N entre `MesaToken` e `ModuloConteudo`)
-- a condição ligada é sempre o item de CATÁLOGO de verdade (Envenenado,
Atordoado...), nunca uma cópia. `Modulo::ehCondicao()` identifica qual
módulo do sistema é o catálogo de condições, no mesmo molde de
`ehClasse()`/`ehRaca()` (seção 3): uma marcação explícita
(`papel_catalogo = 'condicao'`) vence; sem marcação, cai pro nome
`"condicoes"` -- convenção que os sistemas seedados já usavam antes
dessa marcação existir.

Autorização de `alternarCondicaoToken()` é a mesma regra de sempre
pra editar um token (`MesaToken::podeSerMovidoPor()`): mestre pode em
qualquer token, jogador só no que ele controla. Pergunta provável da
banca: "por que não ficou só com o mestre controlando condição?" --
resposta: condição é estado de jogo, não é diferente de ajustar PV
atual, que o jogador já podia fazer no próprio personagem.

### 11.3 Exportar/Importar Sistema em JSON

A parte interessante pra explicar é o **remapeamento de IDs em duas
passadas**. Um Sistema exportado carrega os ids de verdade do banco
original (`_id` em cada Módulo/Campo/Conteúdo) só como chave de
referência DENTRO do próprio arquivo -- um Campo tipo `referencia`
aponta pra outro Módulo (`referencia_modulo_id`), e um item de
catálogo tipo "Mago" pode ter, no `data_json`, uma lista de ids de
OUTROS itens de catálogo (magias iniciais). Na hora de importar, todo
esse id precisa virar um id NOVO (o sistema importado é sempre uma
cópia nova, nunca mescla no existente) -- e o problema é que uma Magia
referenciada pode estar num módulo criado DEPOIS do módulo Classes no
arquivo.

A solução (`App\Support\ImportadorDeSistema`) segue o mesmo princípio
que `App\Support\ClonadorDeSistema` já usava pra resolver isso entre
Campos (`referencia_modulo_id`/`orcamento_campo_custo_id`/
`dado_combinado_id`): cria tudo primeiro com um mapa `id antigo => id
novo` por tabela, e só numa 2ª passada -- depois que TUDO já existe --
troca as referências cruzadas pelos ids novos. A única parte nova é
que aqui o mapa de `ModuloConteudo` também precisa existir (pra
traduzir `data_json` de um campo `TIPO_REFERENCIA` e
`ModuloConteudoPrerequisito.prerequisito_conteudo_id`), e só fecha
depois que EVERY conteúdo de TODO módulo já foi criado -- não dá pra
fazer isso campo a campo como `ClonadorDeSistema` faz, porque a
referência atravessa módulo.

Testado com o sistema D&D 5e de verdade do banco (11 módulos, 367
itens, 90 campos) -- bateu 100% na reimportação, sem nenhum id
vazando pro sistema original.

### 11.4 Exportar ficha em PDF

Única dependência nova do projeto: `barryvdh/laravel-dompdf`. A
decisão mais defensável aqui é **não tentar replicar o grid livre do
editor visual** (seção 6) no PDF -- dompdf tem um motor de
renderização limitado (não lida bem com CSS Grid/flexbox moderno), e
mesmo que lidasse, uma ficha pra imprimir/levar pra mesa física deve
priorizar legibilidade linear, não o posicionamento arrastável que faz
sentido só numa tela. O PDF usa uma view HTML própria, separada de
tudo que já existe (sem Tailwind, sem componentes Blade do resto do
site), com uma tabela campo→valor por módulo.

Os valores mostrados reaproveitam os MESMOS métodos que a ficha de
verdade e o painel da Mesa Virtual já usam (`Ficha::maximoEfetivo()`
pra fórmula, `valorBrutoCampo()` pra campo tipo dado) -- o PDF nunca
recalcula nada por conta própria, só formata pra exibição.

### 11.5 Histórico de rolagens

Não precisou de tabela nova -- `ChatMensagem.tipo` já distinguia
`rolagem` de `mensagem` desde o início, só não existia uma TELA que
mostrasse só as rolagens sem o limite de 200 (compartilhado com o
chat normal) nem filtro por autor. O painel novo é só mais uma query
(`where tipo=rolagem`, mais recente primeiro, limite de 500) -- a
mesma regra de visibilidade de sempre continua valendo (rolagem oculta
do mestre nunca aparece pro jogador).

---

## 12. Perguntas prováveis e onde olhar a resposta

| Pergunta | Onde está a resposta |
|---|---|
| "Como vocês evitam SQL injection/XSS?" | Eloquent ORM (prepared statements automáticos) + Blade escapa HTML por padrão (`{{ }}`); nenhum SQL cru concatenado manualmente no projeto. |
| "Como funciona a autorização entre mestre/jogador/criador?" | Seção 2 + cada Controller/Livewire tem métodos `autorizar*()` que checam dono/colaborador no banco a cada ação, nunca confiando em sessão/estado do cliente. |
| "Por que Livewire e não uma API + front-end separado?" | Seção 1. |
| "Como o mesmo código roda sistemas de RPG diferentes?" | Seção 3 (o ponto mais importante do projeto). |
| "Como as fórmulas de atributo são calculadas sem usar eval()?" | Seção 4. |
| "Como funciona o tempo real da mesa virtual?" | Seção 8.1. |
| "Qual algoritmo decide o que fica visível/na névoa?" | Seção 8.2. |
| "O que vocês fariam diferente / quais as limitações?" | Seção 10. |
| "Quantos testes tem, como são organizados?" | Seção 9. |
| "Como funciona importar um Sistema de um arquivo?" | Seção 11.3 (remapeamento de IDs em duas passadas). |
| "Por que o PDF não é igual à tela?" | Seção 11.4. |
