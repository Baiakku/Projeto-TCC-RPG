# Decisões estruturais

Este arquivo registra mudanças na **estrutura de dados/domínio** do projeto
(migrations, models, relações) e o *porquê* de cada uma -- não é changelog de
feature, é o histórico de "por que o schema é assim". Editar sempre que uma
mudança estrutural for feita, não só quando "der tempo".

Contexto do projeto: a plataforma precisa suportar **a maioria dos sistemas
d20** (D&D 5e é só o mais comum, não o único), então toda decisão aqui evita
travar conceitos específicos de um sistema -- "classes", "raças", "magias"
são convenções de nome que o Criador escolhe, nunca uma tabela ou coluna
fixa.

---

## 2026-09-11 -- Atalho "Sessão Ativa" no menu do Mestre (+ correção de menu duplicado)

**O que mudou:** `Mestre::sessaoAtiva()` -- pega a sessão mais recente (de
qualquer campanha desse mestre) que ainda não foi encerrada
(`Sessao::scopeAtivasParaMestre()`: preparando/aguardando/em_andamento).
`resources/views/mestre/nav.blade.php` ganhou um item "Sessão Ativa" logo
no topo da seção "Mesa Virtual", só aparece quando existe uma, e leva direto
pra `mestre.campanhas.sessoes.mesa` daquela sessão -- sem precisar navegar
campanha → sessão → mesa toda vez. `x-nav-item` (`resources/views/
components/nav-item.blade.php`) ganhou suporte a `route-pattern` também
quando usado com `href` (link calculado na mão, necessário aqui porque a
rota da mesa exige `{campanha}` e `{sessao}` -- `route()` sozinho não
aceita isso sem os parâmetros); antes disso `route-pattern` só funcionava
combinado com `route`, nunca com `href`.

**Bug real encontrado no caminho:** `resources/views/mestre/painel.blade.php`
tinha uma cópia inteira do menu lateral colada direto no `<x-slot:nav>`, em
vez de `@include('mestre.nav')` como todas as outras telas do mestre --
cópia desatualizada, sem a seção "Mesa Virtual" (nem "Meus Layouts" nem
"Explorar Layouts" apareciam nunca no Painel, só nas outras páginas).
Corrigido trocando pelo mesmo `@include('mestre.nav')` usado em todo o
resto -- não há mais duplicação de menu em nenhuma tela.

**Por quê:** o mestre só conseguia chegar na mesa virtual de uma sessão em
andamento navegando até a campanha específica e clicando na sessão -- sem
atalho visível no menu, em nenhuma tela fora da própria mesa.

---

## 2026-09-11 -- Colaboração de múltiplos criadores num mesmo sistema

**O que mudou:** nova tabela `sistema_colaboradores` (pivot `sistema_id` ×
`criador_id`, `unique` nos dois) e coluna `sistemas.codigo_colaboracao`
(gerada sozinha em `Sistema::booted()::creating()`, igual ao `codigo` de
`Campanha`). `Sistema::colaboradores()` (belongsToMany), `Criador::
sistemasColaborando()` (o inverso) e `Criador::sistemaIdsEditaveis()` (união
dos dois, usado nas telas "todos os módulos"/"todo o catálogo"). Três novos
métodos de permissão em `Sistema`: `ehDono()`, `ehColaborador()` e
`podeEditarConteudo()` (dono OU colaborador).

`ModuloController::autorizarCriador()` e `ConteudoController::autorizar()`
passaram a chamar `Sistema::podeEditarConteudo()` em vez de comparar
`criador_id` direto -- então colaborador ganha os mesmos poderes do dono
pra criar/editar/excluir módulos, campos e itens de catálogo.
`SistemaController` (renomear/excluir o sistema, `publico`, `sistema_base_id`,
gerenciar a lista de colaboradores) continua exclusivo do dono --
`autorizarCriador()` ali NÃO mudou, de propósito.

Fluxo de entrada: `criador.sistemas.colaboradores` (dono only) mostra o
código e a lista de colaboradores com botão de remover; qualquer criador
entra digitando o código na tela "Meus Sistemas" (`SistemasIndex::
colaborar()`), mesmo padrão de `Jogador\CampanhasIndex::entrar()` com
código de campanha.

**Por quê:** história de usuário do TCC ("Criador: Adicionar informações em
sistemas existentes → Permitir a criação comunitária de conteúdo") pedia
mais de uma pessoa contribuindo pro MESMO sistema -- o que já existia
(`Sistema::sistema_base_id`, "sistema baseado em outro") só cobria fork/
derivação pra um sistema novo, nunca edição conjunta do original.

**Nota de migração:** sistemas criados antes dessa coluna existir nascem
com `codigo_colaboracao` NULL (o hook só roda em `creating`, não em
registros já existentes) -- a própria migration
(`2026_09_11_090000_create_sistema_colaboradores_table.php`) já faz esse
backfill (`UPDATE ... SET codigo_colaboracao = <aleatório>` pra quem estiver
nulo) depois de criar a coluna, então não precisa rodar nada manual em
banco nenhum onde ela seja aplicada.

**Gap conhecido:** colaborador tem acesso total ao conteúdo (sem
granularidade por módulo/nível de permissão) -- não existe hoje um papel
"revisor" que sugira mudança sem aplicar direto, por exemplo.

---

## 2026-09-11 -- Rolagem oculta do mestre no chat da mesa virtual

**O que mudou:** coluna `chat_mensagens.oculta` (boolean, default false).
`MesaVirtualBoard` ganhou a propriedade pública `$rolagemOculta` (toggle
"modo oculto", visível só pro mestre no chat) -- enquanto ligada, toda
rolagem feita por `rolarDados()` grava `oculta = true`. `render()` filtra
o SELECT de mensagens (`->where('oculta', false)`) sempre que
`$this->papel !== 'mestre'`, então quem está logado como jogador nunca
recebe a linha (nem via WebSocket, já que o broadcast só avisa "alguém
mandou mensagem, recarregue" -- quem decide o que volta é esse filtro,
por instância de componente/papel). O jogador não tem acesso à propriedade
`rolagemOculta` na tela (some da UI), e mesmo que force `true` manualmente
o servidor ignora: `rolarDados()` só grava `oculta = true` quando
`$this->papel === 'mestre'` de verdade.

**Por quê:** história de usuário do TCC ("Mestre: Realizar e visualizar
rolagens → conduzir testes e eventos da campanha, públicos ou ocultos") --
antes dessa mudança toda rolagem no chat era sempre visível a todo mundo
na sessão, sem exceção.

---

## 2026-09-12 -- Sistema "D&D 5e" de referência (`DndSistemaSeeder`)

**O que mudou:** `database/seeders/DndSistemaSeeder.php` -- monta a estrutura
completa de um sistema D&D 5e (módulos `Atributos`/`Combate` como
`papel=ficha`; `classes`/`racas`/`magias`/`itens`/`condicoes`/`criaturas`/
`antecedentes` como `papel=catalogo`, cada um com Campos de verdade, não só
nome; `classes.Magias Iniciais` como `Campo::TIPO_REFERENCIA` apontando de
verdade pros itens do módulo `magias`). Chamado a partir de
`DatabaseSeeder::run()` no lugar do antigo `$criarModulo()` genérico (que só
criava `ModuloConteudo` com nome, sem nenhum Campo). Todo o seeder usa
`firstOrCreate`/`updateOrCreate`, então rodar de novo em cima de um Sistema
já parcialmente montado só completa o que falta, não duplica.

**Por quê:** depois de construir as ferramentas genéricas (`Modulo.papel`,
`Campo::TIPO_REFERENCIA`, o editor de ficha), o sistema "D&D 5e" do seed
continuava com a estrutura antiga -- só nomes de classes/raças/magias sem
NENHUM campo, e nenhum módulo de atributos. Ele não conseguia realmente
demonstrar (nem ser usado de verdade) como o D&D 5e funciona nessa
plataforma. Esse seeder é o **sistema de referência**: qualquer Criador
pode abrir "D&D 5e" e ver um exemplo completo de como usar `papel=ficha` +
`Campo::TIPO_REFERENCIA` pra montar o próprio sistema d20.

**Aplicado também ao banco de dados já existente** (não só no seeder pra
quem rodar do zero) -- chamando `DndSistemaSeeder::seed()` diretamente contra
o Sistema "D&D 5e" já seedado tanto em `ProjetoTCCconjunto` quanto em
`Projeto-TCC-RPG`, sem apagar campanhas/sessões/notas já acumuladas (só
`firstOrCreate`/`updateOrCreate` em cima do que já existia). Nos dois bancos
havia campos "órfãos" de uma modelagem antiga da classe (`Nome`, `Vida por
nivel`, `Mana por Nivel`, `Bônus` num banco; `Descrição`, `Ponto de vida
base`, `Dado de vida` no outro) -- todos vazios (nenhum item de classe tinha
valor preenchido neles), removidos na limpeza. O RPG também tinha o módulo
salvo como `"Classes"` (C maiúsculo) em vez de `"classes"` -- renomeado,
porque `Ficha::classeAtual()` procura pelo nome exato em minúsculo
(`firstWhere('modulo.nome', 'classes')`); com o C maiúsculo, esse helper
nunca encontrava a classe do personagem.

**Gap que esse trabalho não resolve:** os itens do catálogo (magias, itens,
criaturas) têm dados reais e plausíveis de D&D 5e, mas não foram conferidos
contra o SRD oficial número por número -- é conteúdo de demonstração, não
uma referência de regras certificada.

---

## 2026-09-12 -- `Modulo.papel` (catálogo vs. atributos de ficha)

**O que mudou:** coluna `papel` em `modulos` (`'catalogo'` default | `'ficha'`).
`Modulo::PAPEL_CATALOGO` / `Modulo::PAPEL_FICHA`, com `ehCatalogo()`/`ehFicha()`.

**Por quê:** antes desta mudança, `Modulo` só sabia ser uma coisa: uma lista
de itens que o jogador escolhe (`ModuloConteudo`), tipo um catálogo de
magias ou monstros. Não existia como um Criador dizer "esses campos são os
**atributos da própria ficha**" (Força, Vida, CA...) -- só dava pra simular
isso torto, criando um "catálogo" de 1 item só e fingindo que aquele item
era a ficha, o que não funciona (cada personagem precisa do PRÓPRIO valor de
Força, não um valor compartilhado do catálogo).

Com `papel = 'ficha'`, os `Campo`s daquele módulo passam a ser preenchidos
**por ficha** (via `FichaCampo`, uma linha por campo por personagem) em vez
de aparecerem como um item de catálogo pra escolher. Isso resolve a lacuna
identificada na auditoria do modelo de dados: sem isso, não dava pra montar
uma ficha de personagem de verdade pra NENHUM sistema d20, D&D ou não --
todo sistema baseado em atributos numéricos (Força/Destreza/... ou
equivalente) precisa de um lugar assim.

**Como manter a genericidade:** `papel` não sabe nada sobre D&D -- um
sistema pode ter zero, um ou vários módulos `papel=ficha` (ex: um módulo
"Atributos" e outro separado "Recursos" pra vida/mana/estamina), e o
Criador escolhe os nomes. `FichaEditor` só sabe "iterar todo módulo com
papel=ficha e desenhar os campos dele" -- não tem nenhuma lógica que
pressupõe quais atributos existem.

**Default:** `catalogo`, então nenhum módulo já existente muda de
comportamento (retrocompatível).

---

## 2026-09-12 -- `Campo::TIPO_REFERENCIA` (campo que aponta pra outro módulo)

**O que mudou:** novo valor de `campos.tipo` = `'referencia'`, mais duas
colunas: `referencia_modulo_id` (FK pra `modulos`, `restrictOnDelete`) e
`multiplo` (boolean, permite escolher mais de um item).

**Por quê:** antes, todo `Campo` só guardava um valor **solto**
(texto/número/lista de strings fixas/booleano/dado) -- não existia jeito de
um campo apontar de verdade pra um item de OUTRO módulo do catálogo. Isso
significava que, por exemplo, uma Classe não conseguia ter uma "lista de
magias iniciais" ligada aos itens reais do módulo Magias -- só dava pra
digitar texto solto (`"Bola de Fogo, Mísseis Mágicos"`) sem nenhuma garantia
de que aquilo bate com um item que existe de verdade, sem link clicável, e
sem ficar consistente se a magia for renomeada depois.

Esse é exatamente o tipo de relação que praticamente todo sistema d20 tem em
algum lugar (classe → lista de magias/talentos iniciais; raça → traços;
antecedente → equipamento inicial; talento → outro talento como
pré-requisito -- esse último inclusive já existia parcialmente via
`ModuloConteudoPrerequisito`, mas aquilo é só pra bloquear/permitir escolha,
não pra "essa classe TEM essas magias").

**Como funciona:** o valor guardado no `data_json` (catálogo) ou
`FichaCampo.valor` (ficha) deixa de ser uma string solta e passa a ser
o(s) **id(s)** de `ModuloConteudo` do módulo referenciado -- um id só se
`multiplo=false`, uma lista (JSON, quando é `FichaCampo.valor`; array PHP
quando é `data_json`) se `multiplo=true`. A exibição (`campo-valor.blade.php`,
`_campo-input-ficha.blade.php`) resolve o(s) id(s) de volta pro nome de
verdade via uma query, então sempre reflete o nome atual do item, mesmo que
ele tenha sido renomeado depois.

**Por que `restrictOnDelete` no FK, não `cascade` nem `nullOnDelete`:**
apagar o módulo referenciado sem primeiro tirar essa referência deixaria o
campo silenciosamente quebrado (apontando pra um módulo que não existe mais,
sem nenhum aviso). Preferimos travar a exclusão com uma mensagem clara --
mesmo padrão já usado em `modulo_conteudo_prerequisitos.prerequisito_conteudo_id`.
Ver `ModuloController::destroy()` / `ModulosIndex::excluir()` (checam
`Modulo::referenciadoPorCampos()` antes de deixar excluir).

**Como mantém a genericidade:** o campo não sabe o que está referenciando
-- funciona igual pra "Classe → Magias", "Antecedente → Itens",
"Talento → Talento (pré-requisito informativo)", ou qualquer outro par de
módulos que um sistema d20 qualquer precise ligar.

---

## 2026-09-12 -- Ficha de personagem: implementação (antes só existia o schema)

**O que mudou:** `App\Http\Controllers\Jogador\FichaController` (CRUD de
metadado: nome, sistema, excluir) + `App\Livewire\Jogador\FichaEditor`
(tela de edição de verdade: preenche os atributos dos módulos `papel=ficha`
e escolhe itens dos módulos `papel=catalogo`, com nível opcional pra
multiclasse/progressão). Rotas em `jogador.personagens.*`.

**Por quê:** a auditoria do modelo de dados (feita antes dessas mudanças)
encontrou que `Ficha`, `FichaCampo` e `FichaConteudo` já existiam como
**tabelas vazias de lógica** -- nenhum controller, nenhuma view, nenhuma
rota de verdade tocava nelas (o nav do Jogador já tinha "Meus Personagens"
e "Novo Personagem" como link `href="#"`, esperando esse trabalho). Sem
isso, a plataforma não conseguia rodar NENHUM sistema d20 de verdade, por
mais completo que o catálogo dele fosse -- faltava a peça de "o jogador
efetivamente monta um personagem".

**Decisões de escopo dentro dessa implementação:**
- Um jogador só cria ficha pra um **Sistema público** (`Sistema::publicos()`)
  -- mesma regra já usada pra "Explorar Layouts" da mesa virtual. Sistemas
  privados de um Criador não vazam pra qualquer jogador poder usar.
- Um jogador só pode **escolher conteúdo público** (`ModuloConteudo`
  `visibilidade = publico`) na ficha -- itens `privado`/`campanha` são do
  Criador/Mestre, o fluxo de ficha "solta" (fora de uma campanha específica)
  não tem contexto pra saber se aquele jogador pode ver um item de
  campanha. **Gap conhecido:** quando a ficha estiver vinculada a uma
  campanha (via `campanha_jogadores.ficha_id`, que já existe), fazer sentido
  também liberar conteúdo `visibilidade=campanha` daquela campanha
  específica -- não implementado ainda.
- **Nenhum valor é calculado.** Modificador de atributo, bônus de
  proficiência, progressão de espaço de magia por nível, CA final -- nada
  disso existe. Cada campo é só o que o jogador digitou. Ver seção "Gaps
  conhecidos" abaixo.

**Bugs reais encontrados e corrigidos junto com essa implementação (não
relacionados à feature em si, mas descobertos testando o fluxo completo):**
- `criador/conteudos/create.blade.php` e `show.blade.php` incluíam as
  partials `_campo-input`/`_campo-valor` (com underscore), mas os arquivos
  reais são `campo-input.blade.php`/`campo-valor.blade.php` (sem
  underscore) -- as telas de **criar** e **ver** um item de catálogo com
  qualquer campo definido sempre davam erro 500. Um teste automatizado que
  parecia passar (`assertSee` sem `assertOk` antes) escondeu esse bug por
  um tempo: a página de erro 500 do Laravel em modo debug mostra um painel
  de queries SQL executadas, e o texto procurado pelo teste apareceu ali
  (dado de uma query anterior no mesmo request), não no conteúdo real da
  página. Lição: sempre `assertOk()` antes de `assertSee()` num teste HTTP.

---

## 2026-09-12 -- `Campo.modo=formula` (valor calculado a partir de outros campos)

**O que mudou:** três colunas novas em `campos` -- `modo` (`'livre'`
default | `'formula'`, só faz sentido com `tipo=numero`), `formula` (texto
da expressão) e `formula_travada` (boolean, default `true`). Duas classes
novas: `App\Support\FormulaCampo` (avaliador puro de expressão -- só
aritmética `+ - * /`, parênteses, e `piso/teto/min/max`, sem `eval()`,
mesmo espírito defensivo do `RolagemDados` já existente) e
`App\Support\ResolvedorFormulaCampos` (resolve fórmula-que-referencia-outra-
fórmula recursivamente, com detecção de ciclo e de nome ambíguo, isolando o
erro por campo -- uma fórmula quebrada nunca derruba os outros campos que
não dependem dela).

Referência é por **nome** do campo, não id -- `FormulaCampo::
normalizarNome()` transforma "Bônus de Proficiência" em
`bonus_de_proficiencia` (minúsculo, sem acento/espaço) pros dois lados
(fórmula escrita e nome do campo) baterem sem o Criador precisar acertar o
slug exato. É a mesma fragilidade já aceita em `Ficha::classeAtual()`
(nome como convenção, não FK) -- deliberado, evita construir um seletor de
campo por id só pra isso.

`formula_travada` (só relevante na FICHA, não no catálogo -- ver abaixo)
resolve o pedido de "deixar o jogador escolher o valor": travado (padrão),
o campo fica só leitura, sempre o calculado; destravado, o jogador digita
normalmente (comportamento de sempre) e o resultado da fórmula aparece só
como uma sugestão ao lado, nunca sobrescreve o que foi digitado. Uma
fórmula pode referenciar um campo destravado -- nesse caso ela enxerga o
valor DIGITADO (efetivo), nunca a sugestão calculada dele.

`FichaEditor` calcula ao vivo, a cada render, e NUNCA grava
`FichaCampo` pra um campo travado (se ele virou fórmula depois de já ter
uma linha salva, ela é apagada). `ConteudoController::montarDataJson()`
calcula **uma vez, no momento de salvar**, e grava o número resultante
direto em `data_json` -- diferente da ficha de propósito, porque um item de
catálogo é editado raramente pelo Criador e visto muitas vezes por muitos
jogadores (recalcular a cada visita seria trabalho à toa); não existe
"destravar" fórmula de item de catálogo, só a ficha tem um jogador
decidindo se usa a sugestão ou não.

**Por quê:** Gap conhecido #1 (ver abaixo, era o item 1 antes desta
entrada) -- pedido explícito do usuário pra modelar um sistema autoral
parecido com Tormenta 20 (modificador de atributo, perícia = soma de
bônus de antecedente + treino + estudo, etc.), que não dava pra fazer sem
nenhum valor calculado.

**Gaps que esta mudança NÃO resolve** (ficam registrados aqui, não viram
gap novo numerado porque são nuances desta mesma feature, não lacunas
novas):
- Se o Criador editar a `formula` de um Campo depois que itens de catálogo
  já foram salvos com ela, os `data_json` desses itens ficam com o número
  ANTIGO até cada item ser salvo de novo manualmente -- não existe (e não
  foi construído) um "recalcular todos os itens em massa".
- A gramática de fórmula é só aritmética -- sem `se/então`, sem comparação,
  sem string. Suficiente pro pedido atual (modificador, soma de bônus, CA),
  insuficiente pra regra condicional (ex: "custo é 1 se ativa, 2 se
  passiva" precisaria ser digitado à mão em vez de derivado).
- Orçamento de pontos ("gaste 7 pontos em habilidades/magias") era gap
  nesta entrada -- resolvido logo abaixo, em `Campo.modo=orcamento`.

---

## 2026-09-12 -- `Campo.modo=orcamento` (gastar pontos escolhendo itens de catálogo)

**O que mudou:** mais duas colunas em `campos` -- `orcamento_maximo`
(inteiro, nullable) e `orcamento_campo_custo_id` (FK pra outro `campos.id`,
nullable, `restrictOnDelete` -- mesmo raciocínio de `referencia_modulo_id`:
apagar o campo de custo sem antes desligar o orçamento deixaria a conta
impossível de fazer, silenciosamente). `Campo::MODO_ORCAMENTO`,
`ehOrcamento()`, `orcamentoCampoCusto()` (belongsTo) e
`referenciadoComoCustoPor()` (hasMany, reverso -- só usado pra travar
exclusão, mesmo padrão de `Modulo::referenciadoPorCampos()`).

`modo=orcamento` só é válido em cima de `tipo=referencia` com
`multiplo=true` (o jogador escolhe VÁRIOS itens de um catálogo) e só dentro
de um módulo `papel=ficha` (é o jogador preenchendo a própria ficha que
gasta pontos -- um item de catálogo não "escolhe" outros itens com
orçamento; a UI nem mostra essa opção fora desse contexto, mas o servidor
também recusa, ver `CamposManager::validarModoOrcamento()`).
`orcamento_campo_custo_id` aponta pra um `Campo` do MÓDULO REFERENCIADO
(não deste) -- ex: um módulo "Habilidades e Magias" tem seu próprio campo
numérico "Custo", preenchido pelo Criador em cada item (1 pra ativa, 2 pra
passiva etc., digitado à mão -- ver gap de "sem condicional" na entrada
anterior).

**Persistência reaproveitada, não nova:** um campo orçamento é gravado
EXATAMENTE como um campo `referencia+multiplo` comum (lista de ids em
`FichaCampo.valor`, JSON-encoded) -- a única coisa nova é a VALIDAÇÃO extra
em `FichaEditor::salvarAtributos()` (via `validarOrcamentos()`): soma o
custo de cada item escolhido (lendo `ModuloConteudo.data_json[
orcamento_campo_custo_id]` de cada um) e, se passar de `orcamento_maximo`,
rejeita o salvamento inteiro com uma mensagem específica daquele campo --
nada é gravado, nem os outros atributos sem relação nenhuma com aquele
campo (mesma filha de escopo do resto da tela: um erro não devia impedir
o que não depende dele, mas aqui a validação roda ANTES de qualquer
gravação, então é tudo ou nada mesmo, de propósito -- salvar metade da
ficha e recusar a outra metade seria mais confuso que só pedir pra
corrigir a seleção e salvar de novo). `render()` monta o custo de cada
opção e o total já gasto (`orcamentoInfoPorCampo`) pra tela mostrar em
tempo real (`wire:model.live` no `<select>`, diferente do resto da tela
que é deferido) -- isso é só UX, quem garante de verdade é o servidor.

**Por quê:** pedido original do usuário (sistema autoral estilo Tormenta
20 -- "nível 1, personagem tem 7 pontos pra gastar em habilidades/magias,
ativa custa 1, passiva custa 2"). Fecha o segundo (e último planejado)
gap de "Nenhum valor derivado/calculado" -- fórmula resolveu valor
CALCULADO, orçamento resolve valor RESTRITO por uma regra de gasto.

**Gaps que esta mudança não resolve:**
- "Distribua 15 pontos, sendo 3 de fora da lista do antecedente" **não
  precisa** de lógica nova -- já dá pra compor com o que existe hoje: o
  Criador cria DOIS campos orçamento (um referenciando só a lista restrita
  do antecedente com `orcamento_maximo=12`, outro referenciando o catálogo
  inteiro com `orcamento_maximo=3`). Isso tem uma lacuna própria: nada
  impede o jogador de escolher o MESMO item nos dois campos ao mesmo
  tempo, gastando de dois orçamentos diferentes na mesma perícia -- não
  existe hoje o conceito de "estes dois campos orçamento compartilham o
  mesmo alvo, exclua o que já foi escolhido no outro". Aceito como
  limitação por ora (mesma postura já usada pra outras fragilidades
  documentadas aqui), não uma lacuna resolvida.
- `orcamento_maximo` é um número fixo -- não dá pra escrever algo como "5 +
  nível" (um orçamento que cresce com progressão de nível, que também
  não existe ainda, ver gap 3 abaixo). Precisaria virar uma fórmula em vez
  de um inteiro puro.

---

## 2026-09-12 -- Fórmula ganha comparação/`se()` + `nivel` embutido (suporte a D&D)

**O que mudou:** `App\Support\FormulaCampo` ganhou uma camada de gramática
acima da aritmética que já existia: `comparacao := expressao (('=='|'!='|
'<'|'<='|'>'|'>=') expressao)?` (sem encadeamento, `1 < 2 < 3` não tem
significado definido, igual C) e a função `se(condicao, seVerdadeiro,
seFalso)` (exige exatamente 3 argumentos). Resultado de uma comparação é
`1.0`/`0.0` -- mesma convenção de verdadeiro/falso que campo booleano já
usa. **`se()` avalia os DOIS ramos sempre** (não é short-circuit de
verdade) -- mesmo comportamento que `min`/`max` já tinham (avaliam todos
os argumentos antes de escolher); fazer `se()` preguiçoso de verdade
exigiria reescrever o avaliador pra duas fases (analisar tudo primeiro,
avaliar depois) em vez do parse-e-avalia-junto atual, desproporcional pro
pedido. Coberto por teste (`FormulaCampoTest`: `se(1, 1, 10/0)` ainda
lança divisão por zero), não só comentário, pra não virar um "conserto"
acidental que muda esse comportamento sem ninguém perceber.

`App\Support\ResolvedorFormulaCampos::resolver()` ganhou um 3º parâmetro
`array $variaveisEspeciais = []` (nome já normalizado => valor -- hoje só
`['nivel' => ...]`, default `[]` não muda nada pra quem já chamava sem
ele, como `ConteudoController::calcularCamposFormula()`). O universo de
campos resolvíveis deixou de ser só `tipo=numero`, passou a incluir
`tipo=booleano` também -- não pra SER fórmula (isso continua exclusivo de
`tipo=numero`, ver `CamposManager::validarModoFormula()`), mas pra ser
**referenciado** por uma (`se(treinado_em_furtividade, 5, 0)`).

**Precedência: um Campo de verdade sempre vence o embutido.** Dentro do
resolvedor de nome, só cai pra `$variaveisEspeciais` quando o nome NÃO
existe em nenhum Campo do escopo (nem como Campo real, nem como nome
ambíguo). Ou seja: achou Campo → usa Campo; dois Campos com o mesmo nome
(ambíguo) → erro de ambiguidade, NUNCA cai pro embutido como saída de
emergência; não achou Campo nenhum → tenta o embutido → não achou lá
também → erro de "campo desconhecido". Isso é o que deixa um Criador
"sobrescrever" o `nivel` embutido criando um Campo de verdade chamado
"Nível" se algum dia precisar de uma definição própria, sem ambiguidade
silenciosa. Um teste que já existia de antes desta mudança (`formula pode
referenciar campo de outro modulo... Nível`) virou de graça o guard de
regressão dessa regra.

`App\Livewire\jogador\FichaEditor::valoresFormula()` passa
`['nivel' => (float) $this->ficha->nivel()]` como `$variaveisEspeciais`
(incondicional -- toda ficha tem nível, default 1). `CamposManager::
escopoFormula()` e a dica de "nomes disponíveis" no Criador passaram a
listar campo booleano também, mais uma linha fixa avisando que `nivel`
está sempre disponível num módulo `papel=ficha`.

**Bug real encontrado e corrigido de carona:** `Ficha::nivel()` só lia o
PRIMEIRO conteúdo de classe (via `classeAtual()`, um `firstWhere`) --
personagem com duas classes (multiclasse, ex: Guerreiro 3 / Mago 2) tinha
a segunda silenciosamente ignorada, nível ficava travado em 3 em vez de
5. Corrigido somando o `level` de TODAS as entradas cujo módulo se chama
`'classes'`, mantendo o default de 1 sem nenhuma classe escolhida.

**Por quê:** avaliação de "o sistema suporta D&D 5e?" encontrou 3 lacunas
concretas; esta entrada resolve duas delas -- nível não era acessível por
fórmula (`fichas_conteudos.level` é uma coluna de pivot, fora do universo
que `ResolvedorFormulaCampos` enxerga) e não existia jeito de expressar
"só soma bônus SE for treinado", a regra condicional mais comum de D&D
(perícia/salvaguarda com treino, CA com escudo, etc.). Cobre a maioria do
dia a dia de D&D (modificador de atributo, bônus de proficiência
`teto(nivel / 4) + 1`, perícia condicional a treino, CA com `min`/`max`
que já existia).

**Gap que esta mudança NÃO resolve (de propósito, fica pra depois):**
progressão por nível em forma de TABELA (PV por nível, espaços de magia
por nível/classe) continua sem existir -- multiclasse torna isso mais
complicado do que parece (PV por nível é por-classe-específica, não pelo
nível total; espaços de magia de multiclasse seguem uma tabela COMBINADA,
diferente da de cada classe isolada), é uma peça de dados nova (algo como
"tabela indexada por nível"), sem nada a ver com o motor de fórmula em
si. `nivel` já ser resolvível por fórmula agora ajuda uma fórmula futura
a uma vez essa tabela existir, mas a tabela em si segue como gap.

---

## 2026-09-12 -- `Campo.rastreia_atual` (valor atual vs. máximo)

**O que mudou:** nova coluna `campos.rastreia_atual` (boolean, default
`false`) e nova coluna `fichas_campos.valor_atual` (texto, nullable).
Ortogonal a `modo` -- um campo `tipo=numero` de um módulo `papel=ficha`
(mesma trava de escopo de `modo=orcamento`, ver `CamposManager::
validarRastreiaAtual()`) pode ter `rastreia_atual=true` combinado com
`modo=livre` OU `modo=formula` (travada ou não). O "máximo" continua
sendo exatamente o que já existia (digitado ou calculado); o "atual" é um
valor NOVO, independente, que o jogador gasta/recupera durante a sessão
(ex: Vida Atual cai com dano, volta ao máximo num descanso) sem tocar no
"máximo" da ficha.

Toda a lógica de leitura/escrita mora em `App\Models\Ficha`
(`maximoEfetivo()`, `ajustarValorAtual()`, `definirValorAtual()`,
`restaurarValorAtualParaMaximo()`) -- não em `FichaEditor` -- de propósito:
essa mesma lógica é reusada por `MesaVirtualBoard` no token "personagem`
(ver entrada seguinte). `FichaEditor` ganhou três ações finas
(`ajustarAtual`/`definirAtual`/`restaurarAtualParaMaximo`) que só resolvem
o `Campo` pelo escopo da PRÓPRIA ficha antes de delegar pro model -- nunca
confiam num `campo_id` solto vindo do cliente.

**`valor` não virou nullable:** este projeto não tem `doctrine/dbal`
instalado (confirmado em `composer.json`/`vendor/doctrine` -- só
`deprecations`/`inflector`/`lexer`, dependências transitivas de outra
coisa), e `Schema::table(...)->change()` exige esse pacote. Como
`fichas_campos.valor` é `text()` NOT NULL desde a migration original, um
campo fórmula+travada+rastreia_atual (que nunca tem "valor" de verdade --
o máximo dele é sempre recalculado ao vivo) grava `valor = ''` como
placeholder inerte na primeira vez que o atual é ajustado. Esse
placeholder nunca é lido (`FichaEditor::carregarValoresCampos()` pula
`valor` pra todo campo fórmula+travada antes de chegar nele).

**Bug real encontrado e corrigido antes de existir em produção:**
`FichaEditor::salvarAtributos()` já tinha uma regra de "campo digitável
ficou vazio → apaga a linha inteira". Sem ajuste, salvar a ficha com o
"máximo" em branco (numa tela onde os dois valores dividem a MESMA linha)
apagaria também o `valor_atual` já rastreado -- ex: jogador tomando dano a
sessão inteira, edita outro campo qualquer, sem querer deixa "Vida" vazio
e salva, perde o histórico de dano. Corrigido: quando `rastreia_atual`,
essa limpeza vira `UPDATE valor=''` em vez de `DELETE` da linha.

**Por quê:** gap 5 da rodada de avaliação "o site suporta a maioria dos
d20?" (ver `docs/decisoes-estruturais.md` anterior a esta entrada) --
nenhum sistema d20 trata HP/espaços de magia/usos de habilidade como um
valor único; todos distinguem "quanto tenho no total" de "quanto me
sobra agora".

**Gaps que esta mudança NÃO resolve:** não existe um conceito de "tipo de
descanso" (curto vs. longo) que restaura só ALGUNS recursos -- só um botão
genérico "restaurar ao máximo" por campo, o Criador/jogador decide quando
usar. Modelar "curto restaura X mas não Y" seria específico demais de
D&D pra este motivo genérico.

---

## 2026-09-12 -- `MesaToken` ganha o tipo "personagem" (Ficha → mesa virtual)

**O que mudou:** `MesaToken::ehPersonagem(): bool` (`return $this->
ficha_id !== null`) -- sem migration nova, a coluna `ficha_id` já existia
desde a criação de `mesa_tokens` (nullable, `nullOnDelete()`), só nunca
tinha sido usada. `MesaVirtualBoard::criarToken()` ganhou um terceiro
`novoTokenTipo` ('jogador', além de 'livre'/'criatura'): o mestre escolhe
uma ficha do ELENCO da campanha desta sessão (`CampanhaJogador` com
`ficha_id` preenchido) e o token nasce com `ficha_id` setado e
`controlado_por_jogador_id` = dono da ficha automaticamente (o jogador já
pode mover o próprio token assim que criado, reusando `MesaToken::
podeSerMovidoPor()` sem nenhuma atribuição manual extra do mestre).

Três ações novas em `MesaVirtualBoard` (`ajustarRecursoTokenFicha`/
`definirRecursoTokenFicha`/`restaurarRecursoTokenFicha`) deixam ajustar,
durante o combate, só os campos `rastreia_atual` da ficha (ver entrada
anterior) -- os outros atributos do personagem aparecem no painel do
token como MÁXIMO só-leitura; editar de verdade continua sendo trabalho
exclusivo de `FichaEditor`, o token nunca duplica essa responsabilidade.

**Por que o padrão `atributos_json` de token "criatura" NÃO foi reusado
aqui:** criatura copia o `data_json` do catálogo porque o item de
catálogo é um TEMPLATE compartilhado -- N goblins independentes na mesa,
nenhum pode corromper a definição original. Uma ficha é o oposto: só
existe UMA, e ela É a fonte de verdade que o jogador edita em
`FichaEditor`. Forkar uma cópia no token criaria dois "HP atual"
divergentes sem nenhuma reconciliação -- alguém erraria qual dos dois é
o de verdade depois da primeira sessão. Por isso o token-personagem
escreve DIRETO nas `FichaCampo` da própria ficha (via os métodos de
`Ficha` da entrada anterior), nunca em `atributos_json`.

**Refatoração de suporte (nenhuma mudança de comportamento):**
`FichaEditor::modulosFicha()`/`valoresFormula()` foram extraídos pra
`App\Models\Ficha` (métodos públicos de mesmo nome) -- necessário pra
`MesaVirtualBoard` conseguir calcular a mesma coisa sem duplicar a lógica
de resolução de fórmula. `Ficha::valoresFormula()` ganhou um parâmetro
opcional (`$valoresBrutosPorNome`): omitido, lê os valores JÁ SALVOS
direto do banco (uso do `MesaVirtualBoard`, só leitura); `FichaEditor`
continua passando o buffer EM MEMÓRIA explicitamente, preservando a
sugestão calculada atualizando ao vivo enquanto o jogador digita, antes
de salvar -- comportamento de antes desta mudança, inalterado.

**Risco de segurança/consistência encontrado e corrigido:** as três ações
novas nunca confiam num `campo_id` vindo do cliente sem antes confirmar
que ele pertence de fato aos módulos `papel=ficha` do SISTEMA daquela
ficha (`campoRastreavelDaFicha()`). Sem essa checagem, seria possível
mandar o id de um campo `rastreia_atual` de OUTRO sistema/ficha e criar
uma linha `FichaCampo` fantasma (escopada certo por `ficha_id`, não é
vazamento entre fichas, mas é dado corrompido -- um "atributo" sem
nenhuma relação com os módulos de verdade daquela ficha).

**Ficha excluída depois de virar token:** `ficha_id` vira `null`
(`nullOnDelete`, já existia), o token silenciosamente vira indistinguível
de um token "livre" -- comportamento intencional, não um bug (não faz
sentido travar a exclusão de uma ficha por causa de um token numa mesa).

**Por quê:** gap 6 da mesma rodada de avaliação -- sem isso, o mestre não
tinha como colocar o personagem de verdade do jogador na mesa; só um
token em branco (nome/cor manuais) ou uma cópia de criatura do catálogo.

---

## 2026-09-12 -- `Campo.quantificavel` (quantidade em referência múltipla)

**O que mudou:** nova coluna `campos.quantificavel` (boolean, default
`false`). Válida só em cima de `tipo=referencia` + `multiplo=true`, num
módulo `papel=ficha` (mesmo escopo de `modo=orcamento`, com quem é
mutuamente exclusivo no mesmo campo -- ver abaixo). Muda o FORMATO salvo
em `FichaCampo.valor` (e seria o mesmo em `ModuloConteudo.data_json`, mas
esse campo só é usado em ficha, nunca em catálogo): `quantificavel=false`
(padrão) continua exatamente como sempre foi, uma lista JSON de ids
(`[3,7,9]`, "tenho ou não tenho" cada item); `quantificavel=true` passa a
ser um MAPA JSON `id => quantidade` (`{"3":2,"7":1}`, `JSON_FORCE_OBJECT`).
A UI muda de um `<select multiple>` pra um input numérico por item (0/
vazio = não tem; qualquer positivo = tem essa quantidade) -- mais simples
que um par checkbox+quantidade, que permitiria estado inválido tipo
"marcado mas com 0".

**Por que "moeda" NÃO virou uma feature nova:** um `Campo tipo=numero`
comum já cobre um recurso fungível (ouro, PO) sem nenhuma estrutura nova
-- ainda mais combinado com `Campo.rastreia_atual` (entrada anterior),
que já dá "quanto tenho no total" vs. "quanto me sobra agora". Só a
CONTAGEM por item (3 poções, 20 flechas) exigia algo novo.

**Por que orçamento + quantidade ficam fora de escopo juntos nesta
rodada:** `CamposManager::validarQuantificavel()` recusa `quantificavel`
no mesmo campo que já é `modo=orcamento`. Calcular "gastei 5 pontos
carregando 3 poções a 1 ponto cada mais 1 espada a 2 pontos" é uma
extensão razoável, mas juntar as duas coisas de uma vez alargava demais
o escopo desta rodada -- aceito como limitação por ora, mesma postura já
usada pra outras lacunas registradas aqui (ex: a de duplo-orçamento no
mesmo item, na entrada de `Campo.modo=orcamento`).

**Trava contra corrupção silenciosa:** alternar o flag num campo que JÁ
tem `FichaCampo` salvo reinterpretaria o dado antigo do jeito errado (uma
lista `[3,7,9]` vira um "mapa" sem sentido `{0:3,1:7,2:9}`, e vice-versa)
-- `validarQuantificavel()` recusa a edição com mensagem clara pedindo pra
criar um campo novo em vez de mudar este, mesmo padrão de
`restrictOnDelete` já usado noutros lugares deste arquivo (não é uma
trava de banco, é uma trava de aplicação, porque o "erro" aqui é semântico
-- os dados salvos continuam válidos como JSON, só passam a significar
outra coisa).

**Por quê:** gap 7 (rescoped) da rodada de avaliação -- inventário com
apenas "tenho/não tenho" não cobre a maioria dos sistemas d20, que quase
sempre precisam contar munição, poções, materiais componentes etc.

---

## 2026-09-12 -- Ficha vinculada a campanha enxerga conteúdo `visibilidade=campanha`

**O que mudou:** nenhuma migration -- `Ficha::campanhas()` (belongsToMany
via `campanha_jogadores`) já existia e nunca tinha sido usada pra isso.
`FichaEditor` ganhou `visibilidadesPermitidas(): array`: `[PUBLICO]`
sempre, mais `CAMPANHA` quando `$this->ficha->campanhas()->exists()` --
ou seja, quando a ficha tem PELO MENOS UM vínculo `campanha_jogadores.
ficha_id` preenchido, não importa qual campanha especificamente. Os três
lugares que antes filtravam só `visibilidade=publico` (`adicionarConteudo()`,
o loop de `conteudosDisponiveisPorModulo` e o de `opcoesReferenciaPorCampo`
em `render()`) passaram a usar `whereIn('visibilidade',
$this->visibilidadesPermitidas())`. `privado` nunca entra nessa lista --
continua exclusivo do Criador/Mestre.

**Por que não importa QUAL campanha especificamente:** `modulo_conteudos`
não tem (e nunca teve) uma coluna `campanha_id` -- confirmado na migration
original (`enum('visibilidade', ['privado','campanha','publico'])`, sem
mais nada). `visibilidade=campanha` sempre significou "visível pra
qualquer campanha rodando este sistema", não "visível só pra ESTA
campanha específica" -- é a mesma leitura que `MesaVirtualBoard::
conteudosDisponiveis()` já fazia pro mestre desde antes desta mudança
(`whereIn('visibilidade', [PUBLICO, CAMPANHA])`, escopado só por sistema).
Então "a ficha está em alguma campanha" já é suficiente -- não precisa
descobrir MAIS NADA sobre qual campanha, porque o dado não existe pra
descobrir.

**Fichas em mais de uma campanha:** nada no schema impede isso hoje
(`campanha_jogadores` não tem `unique` em `ficha_id` nem em
`campanha_id`+`jogador_id`, e `ficha_id` é nullable) -- não é uma decisão
nova desta mudança, é o que já existia. `visibilidadesPermitidas()` não
precisa se importar com QUANTAS campanhas a ficha está vinculada, só que
está em pelo menos uma (mesmo raciocínio do parágrafo acima: visibilidade
não é por-campanha, é por-sistema).

**Por quê:** gap 2 da avaliação de suporte a d20 -- uma ficha "solta" (sem
estar numa campanha) só via conteúdo público; itens que um Mestre queria
liberar só pra sua mesa (`visibilidade=campanha`) ficavam inacessíveis
pro jogador escolher na própria ficha, mesmo já fazendo parte da
campanha dele.

---

## 2026-09-12 -- `Campo.modo=tabela` (progressão por nível)

**O que mudou:** novo valor de `modo` = `'tabela'` (sem migration --
`modo` é uma coluna `string` livre, não enum). Válido SÓ em `tipo=numero`
dentro de um módulo `papel=catalogo` -- o OPOSTO de `rastreia_atual`/
`orcamento` (que exigem `papel=ficha`): uma tabela de progressão é
propriedade do ITEM DE CATÁLOGO (ex: espaços de magia do Mago por nível),
não um atributo pessoal da ficha. `Campo::ehTabela()`, `validarModoTabela()`
(mesmo padrão de `validarRastreiaAtual()`).

O valor de um campo `tabela` deixa de ser um número solto e passa a ser um
MAPA `{"nível":"valor"}` guardado em `ModuloConteudo.data_json[campo_id]`
(ex: `{"1":2,"3":3,"5":4}`) -- função DEGRAU: o valor num nível qualquer é
o da maior chave ≤ esse nível (sobe no nível definido, segura até o
próximo), não precisa preencher todo nível. O Criador digita como texto
simples `"1:2, 3:3, 5:4"` (mesmo espírito minimalista da lista de opções
de `tipo=lista`), parseado por `App\Support\TabelaPorNivel::parse()`
(nova classe pura, mesmo estilo de `FormulaCampo`/`RolagemDados`) em
`ConteudoController::montarDataJson()` -- ANTES do `match($campo->tipo)`
existente, senão o texto bruto cairia no branch `'numero' => (float)
$valor` e o PHP converteria silenciosamente pra `1.0`, corrompendo a
tabela sem erro nenhum. Erro de sintaxe vira `ValidationException` clara,
mesmo padrão de fórmula inválida.

**Exposição pra fórmulas da ficha:** `Ficha::variaveisDeTabelaPorNivel()`
(nova -- renomeada pra `variaveisDeConteudosEscolhidos()` e ampliada em
2026-09-13, ver entrada mais recente) resolve, pra cada conteúdo escolhido
pela ficha, o valor de cada campo `modo=tabela` do módulo dele no nível
DESSE conteúdo
(`pivot->level`, o próprio nível da classe -- multiclasse; sem nível
próprio, ex. uma raça, usa o nível TOTAL da ficha como fallback) e expõe
sob o nome normalizado do Campo, junto de `nivel` no terceiro parâmetro
(`variaveisEspeciais`) de `ResolvedorFormulaCampos::resolver()` -- uma
fórmula na ficha (ex: "Espaços Disponíveis") referencia
`espacos_de_magia_nivel_1` como se fosse um nome embutido qualquer.
`nivel` é atribuído POR ÚLTIMO na mesclagem, sempre vence mesmo se um
campo tabela normalizar pro mesmo nome por acidente.

**Soma só quando é o MESMO Campo, nunca por coincidência de nome (bug
real evitado antes de existir):** multiclasse soma os valores de dois
CONTEÚDOS diferentes que preenchem o MESMO `campo_id` (ex: Mago 3 + Bruxo
2, ambos do módulo "Classes", ambos com o campo "Espaços de Magia Nível
1"). Mas dois Campos DIFERENTES (ids diferentes, de módulos diferentes)
que só coincidem no nome normalizado (ex: "Bônus" em Classes E "Bônus" em
Talentos) NÃO são somados -- ficam de fora do mapa, e uma fórmula que
referenciar esse nome cai no erro normal de "campo desconhecido" em vez
de somar dois valores sem relação nenhuma por acaso do nome. Coberto por
teste dedicado, não só comentário.

**Fail-loud, não silencioso:** um campo `modo=tabela` guarda um ARRAY, não
um escalar -- `ResolvedorFormulaCampos::resolver()` passou a excluir
explicitamente campo tabela do universo resolvível por nome (mesmo filtro
que já existia pra `tipo`), senão uma fórmula que o referenciasse
diretamente (ex: no mesmo módulo de catálogo, via `calcularCamposFormula()`)
passaria pelo `is_numeric()` de `valorBruto()` e resolveria pra `0.0`
silenciosamente em vez de dar erro claro. Mesma exclusão no hint
"nomes disponíveis" de `CamposManager`; um hint SEPARADO ("também
disponível, se a ficha tiver escolhido o conteúdo") lista os nomes de
tabela do sistema, já que só ficam resolvíveis condicionalmente.

**Dois arquivos corrigidos de carona** (achados numa revisão de design
antes do código, não depois): `campo-valor.blade.php` (tela "Ver" de um
item de catálogo) ganhou um branch pra tabela -- sem isso, mostrar um item
com campo tabela quebraria tentando converter array pra string.
`MesaVirtualBoard::salvarToken()` e o painel de edição de token "criatura"
passaram a IGNORAR campo tabela (token não tem "nível" pra resolver a
tabela) -- sem isso, `(float)` num array vira `1.0` sem erro nenhum no
PHP, corrompendo a tabela do item na primeira vez que o mestre abrisse e
salvasse aquele token.

**Limitação aceita, documentada de propósito:** este trabalho NÃO tenta
reproduzir a tabela COMBINADA de conjurador multiclasse do D&D 5e (que
calcula um "nível de conjurador efetivo" ponderado por tipo de classe --
uma regra bem específica daquele sistema). Soma simples por Campo é o
comportamento genérico correto pra sistemas sem essa regra especial, e
uma aproximação (não exata) pra D&D multiclasse com conjuradores de tipos
diferentes -- mesma postura já usada aqui pra outras lacunas aceitas.
Também aceita: o fallback de nível de `variaveisDeConteudosEscolhidos()`
(nome atual desde 2026-09-13, ver entrada mais recente -- conteúdo sem
nível próprio usa o total da ficha) é sutilmente diferente do fallback
que `Ficha::nivel()` já usa PRA CLASSE sem nível definido
(`?? 1`, não o total) -- os dois códigos leem o "mesmo" estado (pivot
nulo) de formas levemente diferentes; não vale abrir uma segunda detecção
por nome de módulo só pra unificar isso (mesma postura já aceita pro gap 4).

**Por quê:** gap 3 da avaliação de suporte a d20, o maior que restava --
o sistema de fórmula (`modo=formula` + `nivel` embutido) já resolvia a
parte LINEAR de progressão por nível (bônus de proficiência, por
exemplo), mas não o caso IRREGULAR (espaços de magia saltam em pontos
específicos, não sobem numa reta) que só uma tabela de verdade resolve.

**Gaps que esta mudança NÃO resolve:** a tabela combinada de conjurador
multiclasse do D&D 5e (ver acima); "tipo de descanso" (curto vs. longo)
continua sem existir (mesma limitação já aceita em `Campo.rastreia_atual`);
`orcamento_maximo` continuar sendo um número fixo (não uma fórmula que
cresce com o nível) é um gap à parte, mencionado desde a entrada de
`Campo.modo=orcamento`, não resolvido por este trabalho.

---

## 2026-09-12 -- `Modulo.papel_catalogo` (classe/raça sem depender do nome do módulo)

**O que mudou:** nova coluna `modulos.papel_catalogo` (string, nullable,
`after('papel')`). Ortogonal a `papel` -- só faz sentido em `papel=
catalogo`; `ModuloController` valida isso (`prohibited_unless:papel,
catalogo`). Valores: `'classe'`, `'raca'`, ou `null` (catálogo genérico --
magias, itens, talentos...). `Modulo::ehClasse()`/`ehRaca()` (novos):
`papel_catalogo` explícito bate primeiro; SÓ quando ele é `null`, cai pra
convenção antiga de nome (`nome === 'classes'`/`'racas'`) -- uma marcação
explícita sempre vence, nunca soma com o nome (evita contar duas vezes se
alguém tiver as duas coisas ao mesmo tempo por acidente).
`Ficha::classeAtual()`/`racaAtual()`/`nivel()` passaram a chamar esses
métodos em vez de comparar `modulo.nome` diretamente.

**Sem backfill nos dados já existentes, de propósito:** um módulo já
seedado/criado com `papel_catalogo` null continua funcionando EXATAMENTE
como antes via o fallback de nome -- não migramos automaticamente nenhum
módulo existente pra marcação explícita, porque isso seria uma suposição
("todo módulo chamado 'classes' É de fato uma classe") que o sistema não
tem como confirmar sozinho. O Criador migra manualmente pela tela de
editar módulo (novo select "Papel no catálogo", só aparece quando
`papel=catalogo`) quando quiser -- inclusive pra dar ao módulo um nome
qualquer, livre da convenção (`Ficha::nivel()` já funciona nesse caso, ver
teste "Ficha::nivel() soma classes identificadas por papel_catalogo=classe
com nome qualquer"). `DndSistemaSeeder` foi atualizado pra já marcar
`classes`/`racas` explicitamente (`moduloCatalogo()` ganhou um parâmetro
opcional `$papelCatalogo`) -- de demonstração, o sistema de referência
passa a usar a forma robusta desde já.

**Por quê:** gap 4 (o último da rodada de avaliação de suporte a d20) --
identificar "qual módulo é a classe" só pelo nome funcionava mas era
frágil (dependia do Criador nomear o módulo exatamente "classes"/"racas");
`Modulo.papel` (catálogo vs. ficha) não resolvia isso porque `papel=
catalogo` é compartilhado por vários módulos (classes, raças, magias,
itens são todos `catalogo`) -- faltava um jeito de dizer QUAL catálogo é
qual coisa dentro do papel catálogo, exatamente como a entrada de
`Modulo.papel` já tinha previsto que seria a solução se algum dia isso
virasse um problema real.

**Gaps que esta mudança NÃO resolve:** só cobre `classe`/`raca` -- outras
convenções de nome que porventura existam noutro lugar do código
continuam por nome (nenhuma outra foi encontrada nesta revisão, ver grep
em `app/` por `'classes'`/`'racas'` antes desta mudança).

---

## 2026-09-13 -- Fórmula da ficha lê atributo simples de conteúdo escolhido

**O que mudou:** `Ficha::variaveisDeTabelaPorNivel()` foi renomeado pra
`variaveisDeConteudosEscolhidos()` (só uso interno, `protected` -- grep
confirmou nenhum teste ou outra classe chamando pelo nome antigo) e
ampliado: antes só expunha campo `modo=tabela` de um conteúdo escolhido
pra fórmulas da ficha; agora expõe QUALQUER campo `tipo=numero`/
`booleano` do módulo desse conteúdo, qualquer que seja o `modo` --
`modo=livre` (Criador digitou direto, ex: "Bônus de Força" de uma raça,
"PV Base" de uma classe) e `modo=formula` (resultado já calculado e
gravado em `data_json` desde `ConteudoController::montarDataJson()`, veja
a ressalva abaixo) também ficam resolvíveis por nome, do mesmo jeito que
`nivel` e campo tabela já eram. `CamposManager::slugsTabelaDoSistema()`
virou `slugsConteudoDoSistema()`, com o mesmo filtro ampliado, pro hint
"também disponível" da tela de fórmula continuar completo.

**Correção real feita ANTES de existir em produção (achada numa revisão
de design):** ao agregar o mesmo Campo escolhido por mais de um conteúdo
(multiclasse), `tipo=numero` soma normalmente, mas `tipo=booleano` passou
a ser OR (`min(1.0, max(atual, novo))`), nunca soma aritmética. Motivo:
`ResolvedorFormulaCampos::valorBruto()` já garante que um valor booleano
resolvido numa fórmula é SEMPRE exatamente `0.0` ou `1.0` -- e esse
projeto já trata "booleano como multiplicador" (ex: `bonus *
visao_no_escuro`) como idioma de primeira classe, não uso indevido (tem
teste próprio disso). Se dois conteúdos escolhidos somassem pra `2.0`,
esse idioma quebraria silenciosamente -- só sobreviveria por sorte quando
alguém usasse `se()` (que só testa `!= 0`). Coberto por teste dedicado
que usa multiplicação, não `se()`, de propósito (pra não mascarar o bug).

**Exibição:** a ficha já buscava o `data_json` de cada conteúdo escolhido
mas nunca mostrava nada além do nome -- `FichaEditor::render()` ganhou
`$atributosExibiveisPorConteudo` (mesmo universo de campos exposto às
fórmulas, mas por-conteúdo em vez de agregado) e a tela agora mostra uma
linha discreta tipo "Bônus de Força: 2" abaixo de cada item escolhido.
Avaliado e recusado reusar `criador/conteudos/campo-valor.blade.php`
(parcial já existente pra isso na tela "Ver" do Criador) -- layout errado
pro contexto: aquele parcial é um bloco por campo com label em linha
própria, pensado pra uma página inteira; dentro da lista compacta de
conteúdo escolhido da ficha viraria um cartão de várias linhas por item.
Escrita formatação compacta nova, local ao componente.

**Limitação aceita, já existente, só mais visível agora:** o resultado de
um campo `modo=formula` de item de catálogo é calculado UMA VEZ ao salvar,
nunca recalculado ao vivo (ver entrada de `Campo.modo=formula`) -- se o
Criador editar a fórmula depois, itens já salvos ficam com o valor antigo
até serem salvos de novo manualmente. Já era assim pra exibição do
próprio item; esta mudança só significa que uma fórmula da ficha também
pode agora consumir esse valor potencialmente desatualizado. Não é um bug
novo desta mudança, é extensão de uma ressalva já aceita antes.

**Por quê:** avaliação de suporte a d20 comparando com outros sistemas
além do D&D (Tormenta20, Pathfinder) -- bônus racial de atributo e
estatística base de classe são mecânicas praticamente universais em
sistemas d20, e não tinham NENHUM caminho até uma fórmula da ficha (só
`nivel` e campo tabela tinham).

**Achados desta mesma avaliação:** (1) a ficha e a mesa virtual continuavam
desconectadas -- nenhum valor calculado na ficha tinha um botão de "rolar"
ligado ao rolador de dados do chat; (2) nenhum antecedente/conteúdo
escolhido "concedia" treino automaticamente num campo booleano da ficha.
**Ambos resolvidos/explicados na entrada seguinte (mesmo dia).**

---

## 2026-09-13 -- Rolar valor da ficha na mesa + treino concedido por conteúdo escolhido

Implementa os 2 achados da entrada anterior (mesmo dia).

### Achado 1 -- rolar valor calculado da ficha pelo token "personagem"

**O que mudou:** `Ficha::maximoEfetivo()` virou `public` e ganhou um
segundo parâmetro opcional `?array $formula = null` (o resultado já
calculado de `valoresFormula()`, quando quem chama já tem em mãos).
`MesaVirtualBoard::render()` passou a chamar esse método em vez de
duplicar a lógica ternário inline que já tinha. Novo helper
`MesaVirtualBoard::campoDaFicha()` (valida que o campo pertence de fato a
um módulo `papel=ficha` do sistema da ficha e é `tipo=numero`, sem exigir
`rastreia_atual`) do qual `campoRastreavelDaFicha()` passou a derivar
(comportamento idêntico ao de antes, só reaproveita a checagem comum).
Nova ação `MesaVirtualBoard::rolarValorFichaToken(int $campoId)`: pega o
`maximoEfetivo()` do campo (bruto ou calculado, tanto faz), monta
`1d20+valor` (ou `1d20-valor` pra modificador negativo) e posta no chat
da sessão como uma rolagem normal. Blade ganhou um botão "Rolar" ao lado
de todo campo numérico não-`rastreia_atual` no painel do token
"personagem" (o widget -1/+1/definir/restaurar de `rastreia_atual`
continua sem botão de rolar -- "1d20 + vida atual" não é uma mecânica de
jogo real).

**Duas correções feitas ANTES de existir em produção (achadas numa
revisão de design):**
- **N+1 evitado:** sem o parâmetro `$formula`, `render()` chamando
  `maximoEfetivo()` dentro do loop de todo campo `numero` da ficha
  recalcularia `valoresFormula()` inteiro (que roda `modulosFicha()` +
  `ResolvedorFormulaCampos::resolver()`) UMA VEZ POR CAMPO -- e `render()`
  dispara a cada evento de WebSocket em QUALQUER navegador conectado
  (token movido, névoa, chat, combate), não só na interação do próprio
  jogador. Com o parâmetro, `render()` continua calculando `$formula` uma
  vez só antes do loop, exatamente como já fazia.
- **Atribuição no chat:** o texto da mensagem inclui o nome do TOKEN
  (`"{$token->nome} — {$campo->nome}: ..."`), não só o nome do campo --
  sem isso, o mestre abrindo o token de OUTRO jogador e rolando apareceria
  no chat só como "Mestre: Furtividade: ..." sem dizer de qual personagem.

`maximoEfetivo()` também ganhou `$this->loadMissing('campos')` como
primeira linha -- antes dependia implicitamente do chamador já ter
carregado `$this->campos` (verdade só de carona, via `render()` já ter
chamado `valoresFormula()` antes). Virando API pública de verdade
(múltiplos chamadores independentes agora), não pode mais depender disso
-- mesmo padrão que `ajustarValorAtual()` já usa.

**Convenção fixa, não configurável:** sempre `1d20 + valor` -- a própria
plataforma se chama "Forjado em D20". Não generalizado por sistema nesta
rodada; se precisar um dia, o ponto de extensão natural é uma
configuração por Sistema/Campo alimentando a mesma chamada de
`RolagemDados::rolar()`, nada aqui impede.

**Onde a rolagem acontece:** só no painel do token "personagem" na mesa
virtual -- é o único lugar com uma sessão (logo, um chat) pra postar o
resultado. Não construído um roller separado dentro do `FichaEditor`
(fora de sessão não tem chat nenhum pra postar).

### Achado 2 -- treino concedido por conteúdo escolhido (sem código novo)

**Já resolvido de graça** pela entrada anterior (mesmo dia,
`variaveisDeConteudosEscolhidos()`): um campo booleano comum (`modo=livre`)
num item de catálogo (ex: "Treinado em Furtividade" = true numa
Antecedente "Criminoso") já fica resolvível por nome numa fórmula da
ficha assim que aquele conteúdo é escolhido -- exatamente o "conceder
treino automaticamente" que o achado descrevia. Nenhuma linha de produção
nova; o trabalho foi travar isso com teste
(`tests/Feature/ModuloReferenciaEFichaTest.php`) e documentar a nuance
abaixo.

**Nuance real, comportamento deliberado (não é bug):** diferente de um
Campo de ficha de verdade (que sempre resolve pra `false`/`0.0` quando
não marcado), uma variável vinda de conteúdo escolhido só existe no mapa
de variáveis especiais quando ALGUM conteúdo escolhido a preenche -- se
NENHUM conteúdo escolhido tiver esse campo, uma fórmula que o referencia
(ex: `se(treinado_em_furtividade, 5, 0)`) dá erro de "campo desconhecido"
em vez de silenciosamente resolver pra `false`. **Decisão: não mudar
isso.** Fazer um nome nunca encontrado resolver pra `0.0` por padrão
mascararia erro de digitação de verdade (Criador escreve `treinaod_em_x`
por engano) atrás de um valor errado silencioso -- contradiz o "fail
loud" que este projeto já mantém em `FormulaCampo`/
`ResolvedorFormulaCampos`. O erro fica ISOLADO só no campo que usa esse
nome (não derruba a ficha inteira) -- ficha nova sem antecedente escolhido
mostra "Erro na fórmula" só ali até o jogador escolher um antecedente,
depois resolve sozinho.

**Limitação aceita, não implementada (não foi pedida):** combinar a
MESMA concessão de treino vinda de DOIS módulos diferentes (ex: uma
classe E um antecedente ambos "concedendo" o mesmo nome) não funciona --
cai na mesma trava de ambiguidade que impede soma por coincidência de
nome (ver entrada de `variaveisDeConteudosEscolhidos()`). Exigiria uma
forma explícita de "isto e aquilo contam como o mesmo grant", que não
existe.

**Por quê:** conclusão dos 2 achados pendentes da rodada de avaliação
anterior (mesmo dia) -- usuário pediu explicitamente pra implementar os
dois.

---

## 2026-09-14 -- Pré-requisito de conteúdo aplicado + campo tipo=dado rolável no token

Nova rodada de avaliação (usuário pediu pra continuar resolvendo lacunas
rumo ao propósito do site) encontrou 2 achados, ambos implementados.

### Achado A -- pré-requisito de conteúdo era só decorativo

`ModuloConteudoPrerequisito` (tipo=texto/item/atributo) já era totalmente
modelado e editável pelo Criador desde 2026-09-11, mas NUNCA era checado
do lado do jogador -- `FichaEditor::adicionarConteudo()` anexava qualquer
conteúdo escolhido sem checar nada. Um jogador podia escolher um talento
que exige "Nível 5" ou "possui Talento X" sem ter nenhum dos dois.

**O que mudou:**
- `ModuloConteudo::prerequisitosNaoAtendidosPor(Ficha $ficha)`: nova
  checagem por tipo -- `texto` nunca bloqueia (prosa livre, GM-adjudicada,
  não é verificável automaticamente); `item` checa se a ficha já tem
  aquele `ModuloConteudo` específico escolhido (`$ficha->conteudos()->
  where('modulo_conteudo_id', ...)->exists()`); `atributo` compara
  `Ficha::valorAtributoPorNome($p->atributo) >= $p->valor_minimo`.
- `Ficha::valorAtributoPorNome(string $nome): ?float`: resolve um nome
  livre (não um campo_id -- `ModuloConteudoPrerequisito.atributo` é uma
  string digitada pelo Criador, do mesmo jeito que uma fórmula referencia
  campo por nome) com a MESMA prioridade que `ResolvedorFormulaCampos`
  usa pra fórmula (Campo real da ficha vence variável embutida; nome
  ambíguo entre dois Campos nunca resolve; sem Campo, cai pro `nivel`
  embutido ou pra uma variável de conteúdo escolhido). Reimplementação
  LOCAL dessa prioridade (agrupamento próprio por nome normalizado),
  igual `variaveisDeConteudosEscolhidos()` já faz -- não reusa o
  agrupamento PRIVADO de `ResolvedorFormulaCampos`, que o próprio
  docblock da classe marca como "uso interno, nunca exposto fora".
- `FichaEditor::adicionarConteudo()`: dentro do `if (! já escolhido)`,
  checa `prerequisitosNaoAtendidosPor()` antes do `attach()`; se algo
  falta, `addError("novoConteudoId.{$moduloId}", ...)` com a lista via
  `ModuloConteudoPrerequisito::descricaoFormatada()` (já existia) e
  `return` sem `attach()` -- a seleção do jogador fica visível junto do
  erro (não é limpa).

**Decisão deliberada -- nome de atributo que não resolve pra nada NUNCA
é considerado atendido** (`?? -INF` no lado esquerdo da comparação, e
`?? PHP_INT_MAX` no `valor_minimo` caso venha nulo por algum motivo):
gate FECHADO por padrão, nunca aberto por engano. Um Criador que digita
`sabedoria_ancestral` em vez de `sabedoria` (erro de digitação, campo
não existe) trava a escolha em vez de deixar passar silenciosamente --
mesma filosofia de "fail loud" já aplicada em `FormulaCampo`/
`ResolvedorFormulaCampos`.

**Bug real corrigido ANTES de existir em produção (achado numa revisão
de design):** o plano original só gravava o erro no error bag do
Livewire (`addError()`), mas
`resources/views/livewire/jogador/ficha-editor.blade.php` não tinha
NENHUM `@error(...)` perto do botão "Adicionar" (só existe um, pra
`nome`, no topo do arquivo) -- o jogador clicaria e nada apareceria na
tela, erro completamente invisível. Corrigido adicionando o `@error(
"novoConteudoId.{$modulo->id}")` que faltava.

**Fora de escopo, aceito:** remover um conteúdo do qual outro já
escolhido depende não é travado (player-side, não pedido); baixar
nível/atributo depois de já ter escolhido algo que dependia dele não
re-checa retroativamente; o formulário do Criador só oferece pré-requisito
`item` do MESMO módulo (restrição pré-existente só da UI -- a checagem em
runtime funciona pra qualquer módulo, coberto por teste).

### Achado B -- `Campo::TIPO_DADO` não tinha nenhum jeito de virar rolagem

Um campo tipo "dado" (ex: "Dano da Espada: 1d8+3") nunca entra em
fórmula (correto -- não é numérico) e, diferente do `tipo=numero` que
ganhou o botão "Rolar" no token em 2026-09-13, não tinha NENHUM caminho
pra virar uma rolagem no chat -- só texto estático no painel, apesar de
dano de arma ser o uso de dado mais comum em qualquer sistema d20.

**O que mudou:**
- `Ficha::valorBrutoCampo(Campo $campo): ?string` extraído de
  `maximoEfetivo()` (que passou a chamá-lo internamente, comportamento
  idêntico pro caso numero) -- devolve o valor bruto SEM coerção pra
  float, necessário pra `tipo=dado` (que não é numérico).
- `MesaVirtualBoard::campoDaFicha()` aceita `Campo::TIPO_DADO` além de
  `TIPO_NUMERO`. `campoRastreavelDaFicha()` continua seguro sem mudança
  -- `rastreia_atual` só é alcançável em `tipo=numero`
  (`CamposManager::validarRastreiaAtual()`), então um campo dado nunca
  passa por ali.
- `MesaVirtualBoard::rolarValorFichaToken()` ramifica por tipo: dado
  rola a PRÓPRIA notação pura (nunca `1d20+dado`) -- convenção universal
  de d20, ataque é `1d20+mod`, dano é a notação do dado sozinha; numero
  continua `1d20+valor`, sem mudança. `RolagemDados::rolar()` agora fica
  dentro de um `try/catch (InvalidArgumentException) { abort(422); }`
  pro caso dado, porque `tipo=dado` é texto livre NUNCA validado ao
  salvar (confirmado: zero regra em `FichaEditor`/`CamposManager`) -- um
  jogador pode ter digitado "espada longa" em vez de "1d8+3", e isso
  vira 422 controlado em vez de um erro 500 ou uma rolagem inventada.
- `MesaVirtualBoard::render()` e a blade do painel do token passam a
  incluir campo `tipo=dado` no mapa de valores mostrados (antes só
  `tipo=numero`), mostrando o valor bruto (string) em vez do calculado
  (float). O botão "Rolar" trocou seu guard de `is_numeric($maximo)`
  pra `filled($maximo)` -- concordam em todo valor que já existia
  (float ou null, incluindo `0.0`), e agora `filled()` também aceita uma
  string dado não-vazia.

**Por quê:** mesma rodada de avaliação do Achado A -- pré-requisito e
dano de arma são, junto com o que já foi resolvido em 2026-09-12/13, as
peças que faltavam pra cobrir os mecanismos mais universais de d20
(atributo derivado, progressão por nível, treino automático, rolagem
integrada ao chat, e agora gate de escolha + dano de arma).

---

## 2026-09-14 -- Layout pré-cadastrado ao criar um Sistema (`ModelosDeConteudo`)

**O que mudou:** até aqui, um Criador de verdade usando o site ao vivo
não tinha NENHUM ponto de partida -- criava um Sistema do zero e
precisava inventar, campo por campo, quais atributos uma "Magia" ou uma
"Raça" deveriam ter. O único conteúdo "pronto" (raças, magias, classes,
antecedentes, itens, condições, criaturas ao estilo D&D) existia só
dentro de `database/seeders/DndSistemaSeeder.php`, fixture de dev
inacessível pro Criador.

**Pedido original mal-entendido, corrigido no mesmo dia:** a primeira
versão desta feature deixava o Criador escolher ITENS prontos
individuais (ex: marcar "Elfo" e "Bola de Fogo" e eles apareciam
prontos no catálogo). O usuário esclareceu que não era isso -- ele quer
a FORMA (quais campos uma Magia/Habilidade/Perícia tem: Nível, Escola,
Duração...), não conteúdo enlatado tipo "Bola de Fogo" ou "Ataque
Extra", que é criativo demais pra vir pronto (cada sistema homebrew tem
o seu). A versão final abaixo já reflete essa correção -- **nenhum
ModuloConteudo é criado por esta feature, só Módulo + Campo**.

Nova classe `App\Support\ModelosDeConteudo`: `categorias(): array` é
dado PURO (sem nenhuma query) descrevendo 9 categorias -- as 7 que já
existiam no seeder (raças, magias, classes, antecedentes, itens,
condições, criaturas, com os MESMOS nomes de módulo/campo) mais 2
categorias novas que não existiam em lugar nenhum: **Perícias** (campo
Atributo-Chave) e **Habilidades/Passivas** (campo Tipo:
Talento/Característica de Classe/Traço Racial). Cada categoria também
carrega uma lista de `exemplos` (nome + descrição curta, ex: "Furtividade",
"Ataque Extra") -- mas esses exemplos são só TEXTO DE INSPIRAÇÃO
mostrado no picker ("ex: Furtividade, Atletismo, ..."), nunca viram
linha no banco. `Magias Iniciais` de `classes` referencia outra
categoria pelo NOME (`'referencia_categoria' => 'magias'`), não um
Modulo id, porque nada existe até a hora de importar.

`importar(Sistema $sistema, array $categoriasSelecionadas): array`
materializa só Módulo + Campo das categorias marcadas -- um fecho
recursivo memoizado garante que uma categoria REFERENCIADA (hoje só
"magias", alvo de "classes") tem seu Módulo+Campo escaffoldado por
completo mesmo se o Criador não marcou "magias" explicitamente (o campo
"Magias Iniciais" precisa de um `referencia_modulo_id` válido -- e o
módulo "magias" auto-criado vem com TODOS os seus campos de verdade,
não um shell vazio, já que ele é processado pela mesma lógica de
qualquer categoria marcada). **Sem detecção de ciclo** -- seguro hoje
porque o grafo de dependência é uma árvore (só uma aresta,
`classes -> magias`), documentado explicitamente no código como
limitação aceita, não uma garantia real.

**Por que NÃO reaproveitar/refatorar `DndSistemaSeeder`:** aceito
deliberadamente que as 7 categorias já existentes tenham o schema de
campos duplicado entre os dois arquivos (comentário cruzado em cada um
apontando pro outro). `DndSistemaSeeder` é fixture de dev determinística
travada por teste de CONTAGEM EXATA
(`tests/Feature/DndSistemaSeederTest.php`) e monta itens por closure
POSICIONAL, não por nome de campo -- unificar exigiria reescrever o
interno dele, pra um ganho pequeno; além disso ele também seeda 2
módulos papel=ficha (Atributos/Combate) sem equivalente aqui, então
nunca viraria um wrapper fino de qualquer jeito.

**Novo componente `App\Livewire\Criador\ImportarConteudoModelo`,
embutido em `criador/sistemas/edit.blade.php` só quando
`$sistema->modulos()->count() === 0`** (aparece "ao criar um Sistema
novo", por decisão explícita do usuário -- não fica disponível depois
que o Sistema já tem conteúdo). Um checkbox por CATEGORIA (não por
item -- `value="{{ $chave }}" wire:model="selecionados"`, array plano),
mostrando os nomes dos campos que ela traz e uma linha de exemplos
("ex: Furtividade, Atletismo, ...") como inspiração.

**Bug real evitado ANTES de existir em produção (achado numa revisão de
design, na primeira versão item-a-item desta feature) e confirmado por
verificação manual num navegador de verdade -- ver "Verificação"
abaixo):** o binding de checkbox-em-array do Livewire só empilha/filtra
valores quando o caminho já é um ARRAY no client ANTES do primeiro
clique. Na versão item-a-item (`selecionados.{categoria}`, array
ANINHADO por categoria) isso exigiu popular cada chave de categoria com
`[]` num `mount()` antes do primeiro render. Na versão final (`selecionados`,
um único array PLANO de categorias) esse `mount()` deixou de ser
necessário -- `public array $selecionados = []` já serializa como um
array de verdade desde o início, sem chave aninhada nenhuma pra faltar
-- confirmado de novo por verificação manual (ver abaixo) antes de
remover o `mount()`.

**Verificação manual num navegador de verdade:** este projeto não tem
Dusk/Playwright, então nenhum teste Pest exercita o binding real de
checkbox no JS do navegador. Rodei `php artisan serve` + `npm run dev`
e usei Playwright (via um script descartável fora do repo) duas vezes
-- uma pra versão item-a-item (confirmou que só os itens marcados eram
criados) e outra pra versão final por-categoria (confirmou que marcar
"Magias" e "Habilidades/Passivas" cria só esses 2 módulos, com os
campos certos, e "0 items no catálogo" em ambos). Sistema e usuário de
teste removidos depois via tinker nas duas rodadas.

**Fora de escopo, aceito:** uma vez que o Sistema ganha qualquer módulo
(mesmo por essa importação parcial), o picker desaparece pra sempre
daquele Sistema -- não existe um jeito de voltar e importar mais
categorias depois por essa mesma tela (o Criador pode sempre criar o
resto manualmente, é só um atalho inicial).

---

## 2026-09-14 -- Sistema de referência D&D 5e ganha cálculo automático de verdade

**O que mudou:** usuário pediu pra ver o que falta pra "cadastrar o D&D
5e" -- investigação achou que `DndSistemaSeeder` só tinha campos LIVRES
na ficha (Atributos/Combate): nenhum modificador de atributo, bônus de
proficiência, iniciativa ou CA era calculado; "Pontos de Vida" usava 2
campos soltos em vez de `rastreia_atual`; não existia nenhum campo de
perícia nem salvaguarda. Nada disso era limitação do motor -- só
conteúdo nunca pré-configurado. Usuário pediu pra preencher tudo,
incluindo perícias e salvaguardas.

**`seedAtributos()`** (6 campos → 24): mantém os 6 atributos brutos e
adiciona, pra cada um, um "Modificador de X" (`modo=formula` travada,
`piso((x - 10) / 2)`), um "Treinado em Salvaguarda de X" (booleano
livre) e uma "Salvaguarda de X" (`modo=formula` travada,
`modificador_de_x + (treinado_em_salvaguarda_de_x *
bonus_de_proficiencia)` -- referencia um campo de OUTRO módulo,
"Combate", que já funciona porque `ResolvedorFormulaCampos` resolve
nome entre TODOS os módulos papel=ficha do sistema juntos).

**`seedCombate()`** (7 campos → 6): "Pontos de Vida Máximos" removido --
"Pontos de Vida" agora usa `rastreia_atual=true` (o valor digitado é o
máximo, o atual rastreado à parte, com o botão -1/+1/definir/restaurar
já disponível no token "personagem" da mesa virtual, que antes ficava
sem uso nenhum aqui). "Classe de Armadura" vira `modo=formula`
DESTRAVADA (`10 + modificador_de_destreza`) -- é só a sugestão sem
armadura, o jogador sobrescreve digitando a CA real; "Iniciativa"
(`modificador_de_destreza`) e "Bônus de Proficiência" (`teto(nivel / 4)
+ 1`) viram formula TRAVADA (nunca faz sentido digitar outra coisa).

**`seedPericias()`** (método novo, módulo "Perícias" novo, papel=ficha,
36 campos): 18 perícias clássicas de d20, cada uma como par "Treinado em
X" (booleano livre) + "X" (`modo=formula` travada,
`modificador_do_atributo_chave + treinado * bonus_de_proficiencia`) --
mesmo idioma "booleano como multiplicador" já testado desde
`variaveisDeConteudosEscolhidos()` (2026-09-13).

**Única limitação real de motor identificada, aceita e não resolvida:**
PV Máximo a partir do "Dado de Vida" (`Campo::TIPO_DADO`) da classe não
pode ser calculado por fórmula -- `TIPO_DADO` nunca entra em
`ResolvedorFormulaCampos` (só tipo=numero/booleano). PV continua
digitado à mão a cada nível.

**Revisão por agente de design ANTES do código:** confirmou
EMPIRICAMENTE via tinker que todo slug normalizado usado nas ~20
fórmulas com nome acentuado bate exatamente (`FormulaCampo::
normalizarNome()`), confirmou resolução cross-módulo contra o
resolvedor de verdade, e não achou colisão de slug entre os ~66 campos
novos. Achou 1 bug real: o loop de `$atributos` dentro do closure
`$preencherFicha` (`DatabaseSeeder.php`) gravava `(string) $valor` SEM o
guard `is_bool()` que o loop de `$combate` já tinha -- `(string) false`
vira `''` em PHP, não `'0'` (inofensivo até então porque todo valor de
`$atributos` era inteiro; passou a importar ao adicionar `'Treinado em
Salvaguarda de X' => false` nesse mesmo array). Corrigido extraindo um
helper `$gravar` único usado pelos 3 loops (atributos/combate/perícias).

**`DatabaseSeeder.php`:** os 3 personagens de exemplo (Aldric, Sylaveth,
Brenn) perderam `'Pontos de Vida Máximos'`/`'Iniciativa'`/`'Bônus de
Proficiência'` das fixtures (agora calculados, nunca gravados) e
ganharam 2 salvaguardas + 3 perícias treinadas ilustrativas cada
(Guerreiro: Força/Constituição + Atletismo/Intimidação/Percepção; Mago:
Inteligência/Sabedoria + Arcanismo/História/Investigação; Druida:
Inteligência/Sabedoria + Natureza/Sobrevivência/Lidar com Animais) --
dado pra enriquecer o demo, não uma tabela oficial de classe.

**Verificação end-to-end:** `php artisan migrate:fresh --seed` (banco
de dev já tinha o seeder ANTIGO -- `firstOrCreate`/`updateOrCreate`
nunca remove, `migrate:fresh` foi necessário pra não deixar "Pontos de
Vida Máximos" órfão) + checagem visual real num navegador (Playwright)
na ficha de Aldric (Força 18/Destreza 14/Constituição 16/Sabedoria
12/Carisma 8, Guerreiro nível 7): todos os 6 modificadores, as 6
salvaguardas (incluindo as 2 treinadas), CA (sugestão 12 calculada vs.
18 digitado por cima), Iniciativa, Bônus de Proficiência e as 18
perícias (incluindo as 3 treinadas) bateram exatamente com o cálculo
manual esperado.

---

## 2026-09-14 -- Avaliação: Ordem Paranormal -- treino de perícia em 3 estados

Usuário perguntou se o site suportaria "Ordem Paranormal" (RPG de terror
brasileiro, também d20). Avaliação mecânica achou que quase tudo já
reaproveita ferramentas existentes sem nenhuma mudança:

- **NEX** (progressão em %, não nível 1-20 fixo) -- não precisa do
  `nivel` embutido nenhum: um Campo comum "NEX" (numero, livre) na
  ficha, e fórmulas escritas em cima dele direto (`PV = base + nex/5 *
  incremento`) -- aritmética comum, já funciona hoje.
- **Trilhas desbloqueadas por NEX** (ex: só disponível a partir de 20%)
  -- encaixa direto no pré-requisito `tipo=atributo` (`nex >= 20`, ver
  entrada de pré-requisito de conteúdo, mesmo dia) -- validação real de
  que aquela feature generaliza além de D&D.
- **Rituais** (Círculo + Elemento) e **Poderes** -- mesmo padrão de
  "magias" (catálogo + referência) e "habilidades/passivas" já
  existentes.
- **PV, Sanidade, Pontos de Esforço** -- 3 recursos rastreáveis,
  `rastreia_atual` resolve os 3 sem esforço extra.
- **Testes de Resistência** -- mesmo padrão de salvaguarda montado pro
  D&D 5e (entrada anterior, mesmo dia).

**Gap real achado, documentado aqui como padrão aceito (usuário decidiu
NÃO estender o motor pra isso, só registrar o contorno):** perícia em
Ordem Paranormal tem 3 estados (Destreinado/Treinado/Especializado), não
2 -- e `Campo::TIPO_LISTA` NUNCA entra em fórmula
(`ResolvedorFormulaCampos`/`Ficha::variaveisDeConteudosEscolhidos()` só
aceitam `tipo=numero`/`booleano` no escopo resolvível, ver
`app/Support/ResolvedorFormulaCampos.php`) -- não dá pra ter 1 campo
lista de 3 opções alimentando um bônus calculado direto por fórmula.

**Contorno aceito, usando só ferramentas que já existem, sem mudar
nada no motor:** 2 campos booleano empilhados em vez de 1 seletor
único -- "Treinado em Furtividade" + "Especializado em Furtividade" --
e a fórmula soma os dois como multiplicador (mesmo idioma "booleano
como multiplicador" já testado desde 2026-09-13):

```
Furtividade = modificador_de_destreza
    + (treinado_em_furtividade * 5)
    + (especializado_em_furtividade * 5)
```

Especializado sem Treinado marcado (estado que não deveria existir no
jogo de verdade) resolveria pra modificador+5 em vez de +10 -- não
travado pelo motor (nenhuma validação de "não pode marcar B sem A" pra
2 booleanos livres), fica por conta do jogador/mestre não marcar errado.
Aceitável pra este caso -- travar isso exigiria uma regra de validação
cruzada entre 2 campos específicos, que não existe genericamente hoje e
não foi pedida.

**Por que não estender o motor pra "nível de treino" nativo:** decisão
explícita do usuário -- o contorno de 2 booleanos já resolve o caso
real sem nenhum risco/custo de mudar `Campo`/`ResolvedorFormulaCampos`
(que são núcleo, usados por toda fórmula do sistema). Fica registrado
como candidato se aparecer um caso de uso mais forte no futuro (ex: um
sistema com MUITOS graus de treino, tipo Pathfinder 2e com 5 rangs de
proficiência, onde empilhar N booleanos ficaria bem mais estranho).

---

## 2026-09-14 -- Dado combinado (Atributo+Perícia) + pool de dados com contagem de sucessos

Usuário compartilhou o playtest de verdade do Ordem Paranormal 2 --
mecânica real é "step dice somados" (Físico/Mente/Emoção + 20 perícias,
cada um um TIPO de dado d4-d12; um teste rola 1 dado de atributo + 1
dado de perícia e SOMA os dois contra uma DT fixa), não d20 e não pool
de sucessos como cheguei a supor antes de ver o documento real. Essa
mecânica já funciona hoje sem nenhuma mudança no motor -- `RolagemDados`
já aceita notação aditiva com dados mistos (`"1d8+1d6"`) livremente.
Faltava só a CONVENIÊNCIA de montar essa combinação automaticamente a
partir de 2 campos da ficha, em vez do jogador digitar a notação
combinada na mão -- e, separadamente, o usuário também pediu pool de
dados com contagem de sucessos (Vampiro/Shadowrun-style) como
capacidade GERAL do motor, não específica de nenhum sistema.

**Achado A -- `Campo::dado_combinado_id`.** Mesmo padrão já usado por
`orcamento_campo_custo_id` (`app/Models/Campo.php`,
`app/Livewire/Criador/CamposManager.php`): um Campo tipo=dado pode
opcionalmente apontar pra outro Campo tipo=dado do mesmo sistema -- ao
rolar pelo token da mesa virtual (`MesaVirtualBoard::rolarValorFichaToken()`),
os dois valores são combinados numa única expressão (`"1d8+1d6"`), sem
exigir que o Criador construa isso manualmente. Nova coluna
`dado_combinado_id` (FK nullable pra `campos`), validação idêntica em
formato à de `orcamento_campo_custo_id` (só vale em tipo=dado, só em
módulo papel=ficha, não pode apontar pra si mesmo, alvo precisa ser
tipo=dado do mesmo sistema), select opcional na blade do Criador,
badge mostrando o campo combinado, e hint visual no painel do token na
mesa virtual.

**2 bugs reais achados pelo agente de design (Plan), corrigidos antes
de escrever qualquer código:**
1. **Concatenação sem cuidado de sinal.** Um `$expressao .=
   "+{$valorCombinado}"` fixo quebraria se o campo vinculado guardasse
   um valor começando com `-` (produziria `"1d8+-2"`, inválido pro
   regex de `RolagemDados`) -- mesma classe de bug de sinal já
   documentada e evitada 2 branches abaixo neste mesmo arquivo, pro
   caso `numero`. Corrigido prefixando `+` só quando `$valorCombinado`
   não começa com `+`/`-`.
2. **Texto lixo no campo vinculado abortava a rolagem INTEIRA**, não só
   pulava o combinado -- como `tipo=dado` é texto livre nunca validado
   ao salvar (ver `Ficha::valorBrutoCampo()`), o campo vinculado pode
   conter qualquer coisa (`"espada longa"`), e concatenar isso quebra o
   regex da expressão INTEIRA, derrubando até o campo PRINCIPAL que era
   perfeitamente rolável sozinho. Corrigido com um novo método
   `RolagemDados::ehNotacaoValida()` (checagem puramente sintática, sem
   `random_int`) chamado ANTES de concatenar -- se o vinculado não for
   notação válida, o combine é pulado em silêncio e só o principal rola.

Também adicionada re-checagem de `tipo === Campo::TIPO_DADO` no campo
combinado resolvido em tempo de rolagem, defendendo contra o Criador
trocar depois o tipo do campo alvo (mesmo gap latente que
`orcamento_campo_custo_id` já tem hoje, não uma regressão nova).

**Por que `nullOnDelete()` em vez de `restrictOnDelete()`** (como
`orcamento_campo_custo_id` usa): decisão deliberada, não descuido --
`ModulosIndex::excluir()` hoje só trava exclusão de módulo checando
`conteudos()`/`referenciadoPorCampos()`, nunca `dado_combinado_id` de um
Campo dentro do módulo -- com `restrictOnDelete()` isso viraria uma
exception de banco não tratada ao excluir um módulo inteiro.
`nullOnDelete()` evita herdar esse gap pré-existente sem precisar
consertá-lo agora (fora de escopo, não pedido nesta rodada).

**Achado B -- pool de dados com contagem de sucessos.** Extensão pura
do parser em `RolagemDados::rolar()` -- nenhuma mudança em
`Campo`/`CamposManager`/`MesaVirtualBoard`/blade necessária. Herdado
automaticamente por tudo que já chama `rolar()` (chat livre via
`rolarDados()`, botão "Rolar" de campo tipo=dado). Nova sintaxe
`<quantidade>d<lados>(>=|>)<limiar>` (ex: `8d10>=6`), testada ANTES da
gramática aditiva existente -- mutuamente exclusivas por construção
(`>`/`=` nunca aparecem na notação aditiva). `total` passa a significar
contagem de sucessos em vez de soma só para essa notação -- mesmo
formato `{total, detalhes, formatado}` de sempre, então nenhum
consumidor existente precisou mudar.

**Fora de escopo, aceito explicitamente com o usuário:** sem dados que
"explodem" (Shadowrun), sem regra de "1 cancela sucesso" (Vampiro), sem
configuração por Sistema de limiar padrão -- o limiar é digitado na
própria notação a cada rolagem, mesmo espírito de todo o resto de
`RolagemDados` (o jogador digita o modificador na notação, não existe
"padrão" configurado em lugar nenhum hoje).

**Verificação:** 16 testes novos (7 em `ModuloReferenciaEFichaTest.php`
cobrindo validação de `dado_combinado_id`, 9 em
`SessoesCampanhaTest.php` cobrindo rolagem combinada -- incluindo os 2
bugs acima como regressão direta -- e pool de dados). Suíte completa:
343 passed (904 assertions), sem regressão. Migration nova é aditiva
(coluna nullable).

---

## 2026-09-14 -- Revisão geral: 4 correções achadas numa varredura pontual

Usuário pediu uma varredura livre por coisas melhoráveis no site
(nenhuma feature nova pedida). Agente de pesquisa (general-purpose)
verificou autorização, N+1, mass-assignment/SQL cru, cobertura de
teste e gaps genéricos de d20 -- a maior parte veio limpa (autorização
consistente em todo `mount()`/ação de Livewire; sem `dd()`/debug
esquecido; fillable e SQL cru revisados sem achado). 4 problemas reais
encontrados e corrigidos nesta rodada:

1. **Código de convite de campanha não aceita minúsculas.**
   `Jogador\CampanhasIndex::entrar()` fazia `Campanha::where('codigo',
   $codigo)` com o texto exatamente como digitado, mas `Campanha`
   sempre gera `codigo` em maiúsculas (`strtoupper(Str::random(8))`,
   ver `booted()` do model). O fluxo irmão de colaboração em Sistema
   (`Criador\SistemasIndex::colaborar()`) já normalizava com
   `strtoupper()` -- inconsistência, não decisão deliberada. Corrigido
   com `strtoupper($codigo)` na query. Sem nenhum teste cobrindo
   `entrar()` antes disso -- é como o bug ficou parado sem ser notado;
   `tests/Feature/EntrarCampanhaComCodigoTest.php` criado do zero (4
   testes: minúsculas, espaços ao redor, código inválido, já
   participante).

2. **Risco de XSS armazenado nas Notas.** `NotasIndex::
   renderizarMarkdown()` instanciava `CommonMarkConverter` sem config
   -- por padrão o CommonMark permite HTML bruto e links
   `javascript:`, e o resultado é renderizado com `{!! !!}` na blade.
   Hoje é só self-XSS (toda query de `NotasIndex` filtra `autor_id =
   Auth::id()`), mas vira XSS de verdade no dia em que notas passarem
   a ser compartilhadas entre usuários -- config perigosa mesmo sem
   exploração possível hoje. Corrigido passando `['html_input' =>
   'escape', 'allow_unsafe_links' => false]` no construtor.

3. **N+1 ao renderizar wikilinks nas Notas.**
   `linkarReferenciasEntreNotas()` batia 1 query `exists()` por
   `[[link]]` encontrado, chamada 2x por `render()` (preview +
   destaque do backdrop de edição) -- uma nota-hub com muitos
   backlinks pagava esse custo em QUALQUER interação que disparasse
   `render()`, não só ao editar o conteúdo (ex: mover a nota de pasta).
   Corrigido com `existeNotaComTitulo()`: 1 query só (todos os títulos
   do autor, minúsculo -> existe) cacheada numa propriedade `protected`
   (reseta sozinha a cada request novo, já que só propriedade `public`
   é hidratada pelo Livewire entre requests) e compartilhada pelas 2
   chamadas do mesmo `render()`. Teste novo em
   `NotasPastasWikilinkTest.php` cobrindo o caso "link resolvido" (só
   existia teste do caso "link quebrado" antes).

4. **Exclusão sem confirmação em `ficha-editor`.** Todo outro botão
   destrutivo do site usa `wire:confirm` (módulo, campo, token, sala,
   pasta...) -- `removerConteudo` na ficha do jogador era o único sem,
   um clique errado desvinculava permanentemente uma classe/raça/magia/
   item escolhido. Corrigido com o mesmo padrão `wire:confirm` já usado
   em todo o resto do site.

**Fora desta rodada, achados mas não corrigidos (exigem decisão de
design, não são bug):** falta de vantagem/desvantagem (`2d20`, mantém
maior/menor) em `RolagemDados`/rolagem de token -- mecânica icônica de
d20 sem nenhum suporte hoje, mas implementar exige decisão de notação e
UI, não é um fix pontual; e cobertura de teste zero em
`CatalogoItens`, `ConteudosIndex`, `ExplorarSistemas`,
`ModulosGlobalindex`, `Mestre\CampanhasIndex` (achado 1 é evidência
direta do custo disso). Registrados aqui pra não se perder, não
bloqueiam nada.

**Verificação:** 5 testes novos (4 de código de convite + 1 de
wikilink resolvido). Suíte completa: 348 passed (913 assertions), sem
regressão.

---

## 2026-09-15 -- Vantagem/desvantagem (keep-highest/keep-lowest) em RolagemDados

Fechamento do gap achado na varredura de 2026-09-14: nem
`RolagemDados` nem a rolagem de atributo pelo token da mesa virtual
suportavam "role N dados, fique só com os M maiores/menores" -- a
mecânica de vantagem/desvantagem clássica de d20 (`2d20`, mantém o
maior/menor). Construído GENÉRICO de propósito (não é "vantagem"/
"desvantagem" só de nome) -- a mesma notação cobre qualquer sistema
com mecânica de "role N, fique com M", incluindo geração de atributo
estilo "4d6, descarta o menor" (`4d6kh3`).

**Notação nova:** um termo de dado pode terminar em `k[hl]<N>` -- ex.
`2d20kh1` (vantagem: mantém o maior de 2), `2d20kl1` (desvantagem:
mantém o menor), `4d6kh3` (mantém os 3 maiores de 4). Continua
compondo com o resto da gramática aditiva sem mudança nenhuma
(`2d20kh1+5` funciona) -- extraído numa constante `TERMO_DADO`
reaproveitada nos 3 pontos que precisavam da gramática (`rolar()`,
`ehNotacaoValida()`, e o regex de captura por termo), sem ambiguidade
com a notação de pool (`>=`/`>` nunca aparecem aqui, `k` nunca aparece
lá). Só a soma dos valores MANTIDOS entra no total -- os descartados
aparecem no `formatado` entre parênteses (`2d20kh1 [15, (8)] = 15`),
já que o chat renderiza `{{ }}` puro (sem tachado/HTML possível).

**Conveniência no botão "Rolar" de atributo:**
`MesaVirtualBoard::rolarValorFichaToken()` (ramo `tipo=numero`) ganha
uma prop nova, `modoRolagemAtributo` (`normal`|`vantagem`|
`desvantagem`), que troca `1d20±valor` por `2d20kh1±valor`/
`2d20kl1±valor` ao montar a expressão -- um toggle de 3 botões acima
do painel "Atributos da ficha" (mesmo padrão visual já usado pra
"Ferramenta" no editor de layout), disponível pra jogador E mestre
(diferente de `rolagemOculta`, que é só do mestre -- quem decide
vantagem/desvantagem é quem está rolando). O ramo `tipo=dado` (dano de
arma) fica deliberadamente de fora -- vantagem/desvantagem é de teste
de atributo/perícia/resistência, não de dano, mesma convenção já
documentada nesse método ("dano é rolado PURO"). A rolagem livre por
chat (`rolarDados()`) ganha a notação de graça, sem nenhuma mudança --
digitar `2d20kh1+5` direto já funciona assim que o motor aceita.

**Achado do agente de design (Plan) antes do código, corrigido aqui:**
tratar `modoRolagemAtributo` como um análogo direto de `rolagemOculta`
(persistente até trocar) seria um risco real de "silenciosamente
errado" -- um mestre que liga desvantagem pra um teste específico e
depois clica em "Rolar" num atributo de OUTRO token/campo aplicaria
desvantagem numa rolagem que não deveria, sem nenhum aviso.
Corrigido com semântica de "1 tiro só": a prop é lida e resetada pra
`'normal'` no MOMENTO em que a expressão é montada (antes de qualquer
`abort_if` mais abaixo), nunca fica "armada" pra rolagem seguinte de
outro campo -- e também é resetada em `abrirToken()`, como defesa
extra ao trocar de token selecionado. Consequência aceita e testada
explicitamente: como o reset só acontece dentro do ramo `numero`, uma
vantagem "armada" e uma rolagem de dano (`tipo=dado`) no meio do
caminho NÃO a consome -- ela continua valendo pro próximo atributo
rolado depois. Também confirmado pelo agente: `usort` por valor nunca
muda a SOMA mesmo com empate (só importa quais valores entram no
conjunto mantido, não qual dado físico "é" o mantido); e o guard de
sinal do `dado_combinado_id` (que olha só o primeiro caractere) não
quebra com `k`/`h`/`l`/dígitos.

**Segunda correção do mesmo agente:** o `formatar()` original só
parentetizava os dados descartados sem reescrever o rótulo -- perderia
o próprio `kh1`/`kl1` da notação no resultado exibido. Corrigido
incluindo o sufixo de volta no rótulo (`"{$quantidade}d{$lados}k
{$manter}{$manterQtd}"`). E as 3 chaves novas de `detalhes`
(`manter`/`manter_quantidade`/`mantidos_indices`) são SEMPRE
gravadas (mesmo como `null` numa rolagem sem keep-clause), nunca
omitidas -- senão `formatar()` bateria em chave inexistente em toda
rolagem de dado comum, não só nas novas.

**Verificação:** 14 testes novos (9 em `RolagemDados::rolar()` --
vantagem/desvantagem/keep-3-de-4, combinação com termo aditivo,
limites de manter-quantidade, formatação, no-op de 1 dado só,
`ehNotacaoValida()` -- e 5 em `SessoesCampanhaTest.php` cobrindo o
toggle no token: vantagem, desvantagem, normal por padrão, "1 tiro só"
não fica armado, não afeta `tipo=dado`, reset ao trocar de token).
Suíte completa: 362 passed (942 assertions), sem regressão.

---

## 2026-09-15 -- Revisão geral #2: interação entre pool + dado combinado, e teto de névoa

Segunda varredura livre por coisas melhoráveis (a primeira foi
2026-09-14, achou 4 correções pontuais). Desta vez o foco foi
justamente nas 3 features de dado adicionadas nas últimas 2 entradas
(dado combinado, pool, vantagem/desvantagem) E nos subsistemas da mesa
virtual menos exercitados por revisão até agora (névoa, paredes,
layout, combate) -- confirmando que autorização, N+1 e índices de FK
nesses subsistemas estão OK (sem achado novo ali), mas encontrando um
bug real na INTERAÇÃO entre duas features que, isoladas, já tinham
sido revisadas e testadas:

**Bug real: campo principal em notação de pool + `dado_combinado_id`
abortava a rolagem inteira com 422.**
`MesaVirtualBoard::rolarValorFichaToken()` já checava
`RolagemDados::ehNotacaoValida()` no campo COMBINADO antes de
concatenar (ver entrada de 2026-09-14, "dado combinado") -- mas nunca
checava se o campo PRINCIPAL também era compatível com concatenação
aditiva. Como `tipo=dado` é texto livre nunca validado ao salvar, nada
impedia um jogador de digitar a notação de pool (`"8d10>=6"`, também
adicionada na mesma entrada) no campo PRINCIPAL de um `Campo` que
também tivesse `dado_combinado_id` configurado -- o método montava
`"8d10>=6+1d8"`, que não é pool (regex ancorada, não aceita sufixo) nem
aditiva (`>=` não existe nessa gramática), e `RolagemDados::rolar()`
rejeitava a expressão INTEIRA, abortando com 422 uma rolagem que,
sozinha (só o pool, sem o combinado), era perfeitamente válida --
exatamente a mesma classe de bug que o cuidado com "texto lixo no
campo combinado" já evitava, só que do lado do campo PRINCIPAL em vez
do combinado.

**Corrigido:** `RolagemDados::ehNotacaoValida($expressao)` (o
PRINCIPAL, não só o combinado) agora também precisa passar antes de
tentar combinar -- `if ($campo->dado_combinado_id &&
RolagemDados::ehNotacaoValida($expressao))`. Se o principal for pool
(ou qualquer notação que `ehNotacaoValida()` não aceite), o combine é
pulado e o principal rola sozinho, sem abortar -- mesmo espírito de
"degrada graciosamente" já documentado pra essa feature. Um campo
principal em notação aditiva ou vantagem/desvantagem (`kh`/`kl`)
continua combinando normalmente, sem mudança nenhuma nesses casos.

**Limitação aceita, não corrigida (cosmética, não funcional):** o
badge "+ {campo} ao rolar" na blade do token continua aparecendo
sempre que `dado_combinado_id` está configurado, independente do texto
ATUAL do campo principal -- reflete a CONFIGURAÇÃO (o Criador ligou os
2 campos), não uma prévia ao vivo de "vai combinar ou não no próximo
clique". Um jogador que trocar o principal pra notação de pool vê o
badge mesmo sabendo que, tecnicamente, esse clique específico não vai
combinar -- checar isso ao vivo exigiria rodar `ehNotacaoValida()` a
cada render só pra decidir mostrar ou não um texto informativo, custo
não justificado por um caso de uso raro (um sistema misturar pool e
dado combinado no MESMO campo).

**Segundo achado, menor: `criarGrupoFog()` sem teto de tamanho.**
`aplicarRetanguloFog()` já trava área grande demais (`> 10000`
células) desde antes, mas `criarGrupoFog()` (salvar uma "sala"
nomeada) recebia o array de células do cliente sem limite nenhum --
inconsistente com o método irmão. Corrigido com o mesmo teto
(`abort_if(count($celulas) > 10000, 422, ...)`) -- baixa severidade
(só mestre da própria mesa consegue chamar), mas defesa barata contra
um bug de JS ou requisição adulterada inflar um insert em massa
desnecessário.

**Confirmado sem achado nesta rodada:** autorização de
névoa/paredes/layout/combate (todo mutator confirmado passando por
`autorizarMestre()`); `carregarLayoutSalvo()` escopado certo
(`mestre_id` OU `publico=true`, sem vazamento entre mestres);
`moverTurno()`/ordem de iniciativa sem off-by-one; nenhum
`dd()`/`dump()`/debug esquecido. **Registrado, não corrigido nesta
rodada (fora de escopo, decisão consciente de não fazer tudo de uma
vez):** `CatalogoItens`, `ConteudosIndex`, `ExplorarSistemas`,
`ModulosGlobalindex`, `Mestre\CampanhasIndex` continuam com zero teste
dedicado (mesmo gap já registrado em 2026-09-14); ausência de índice
explícito em algumas FKs recentes (`campos.dado_combinado_id`,
`mesa_paredes`, `mesa_layout_grupos`) -- mas isso é convenção do
projeto INTEIRO (nenhuma tabela tem índice de FK explícito hoje), não
uma regressão desta rodada, e o volume de dados por mesa/campo é
pequeno o bastante pra não importar na prática.

**Verificação:** 2 testes novos (regressão do bug de pool+combinado,
e do teto de névoa). Suíte completa: 364 passed (952 assertions), sem
regressão.

---

## 2026-09-16 -- Botão "Copiar código" da campanha não copiava nada

Usuário reportou: o botão de copiar o código de convite (páginas
`mestre/campanhas/{id}` e `.../edit`) não fazia nada ao clicar --
nenhum erro visível, o ícone nunca virava o "check".

**Causa raiz:** o `@click` do Alpine chamava
`navigator.clipboard.writeText(...)` direto. `navigator.clipboard` só
existe em CONTEXTO SEGURO (HTTPS, ou "localhost" literal -- um IP de
rede tipo `192.168.x.x` NÃO conta como seguro) -- fora disso o objeto
inteiro é `undefined`, e `undefined.writeText(...)` lança um
`TypeError` SÍNCRONO, antes de qualquer `.then()`/`.catch()`. Não
existia nenhum fallback, então o clique simplesmente não fazia nada,
sem erro visível na tela (só no console do navegador).

**Corrigido:** novo módulo `resources/js/clipboard.js`
(`copiarParaClipboard(texto)`) com `if (navigator.clipboard &&
window.isSecureContext)` ANTES de tentar usar a API -- fallback pro
truque clássico de `<textarea>` oculto + `document.execCommand('copy')`
quando a API não está disponível, sempre retornando uma Promise (dos 2
jeitos) pra quem chama não precisar saber qual caminho rodou. Módulo
compartilhado entre os 2 bundles do Vite (`app.js`, layout autenticado
onde a página de campanha vive; `rpg.js`, layout de convidado) --
cada um importa e expõe em `window` (Alpine inline roda no escopo
global, não no escopo de módulo ES). O helper antigo `copiarTexto()`
de `rpg.js` (não usado em lugar nenhum hoje, mas com o MESMO bug --
`.catch()` também nunca rodaria) foi reescrito por cima do novo módulo
em vez de deixar 2 implementações quebradas da mesma forma no
código.

**Verificado com navegador de verdade (Playwright), não só leitura de
código** -- Pest não executa JavaScript, esse bug era literalmente
invisível pra suíte de testes: 1) fluxo normal (localhost, contexto
seguro) -- clipboard recebe o código certo, ícone vira check, zero
erro de console; 2) fluxo com `navigator.clipboard` forçado pra
`undefined` (simulando o cenário real do bug -- acesso por IP/host
não-seguro) -- fallback via `execCommand` copia certo, ícone vira
check do mesmo jeito. Sem o segundo teste, a correção só teria sido
validada no caminho que JÁ funcionava (localhost é sempre contexto
seguro) -- não provaria nada sobre o bug de verdade.

**Sem teste Pest novo** -- isso é comportamento de navegador puro
(Clipboard API, contexto seguro), não tem como um teste HTTP/Livewire
alcançar essa camada. Verificação ficou só no Playwright manual acima.

---

## 2026-09-16 -- Jogador adiciona o próprio token + status de sessão em tempo real

Usuário pediu 3 coisas relacionadas à experiência do jogador na mesa
virtual: (1) o jogador poder colocar o token do próprio personagem na
mesa sozinho, mover esse token e clicar nele pra ver a ficha, igual o
mestre já faz com token de criatura; (2) o painel "Sessões" da tela
"Minha Campanha" (jogador) só atualizar ao recarregar a página quando
o mestre abre uma sessão; (3) o mesmo problema na própria mesa virtual
-- jogador preso na tela "aguardando o mestre iniciar" só via a sessão
começar recarregando a página.

**Achado ao investigar (1): mover token e ver a ficha JÁ FUNCIONAVAM.**
`MesaToken::podeSerMovidoPor()` já libera o dono do personagem, o
`@click`/drag do token no blade já fica ativo pra `$token->
controlado_por_jogador_id === jogador atual` (não só mestre), e
`render()` já calcula `dadosFichaToken` pra QUALQUER papel, não só
mestre. O único pedaço que faltava de verdade era o jogador nunca
conseguir CRIAR esse token -- `criarToken()` sempre foi
`autorizarMestre()`-only, e o botão "+ Token" nunca aparecia fora do
`@if ($papel === 'mestre')`. Sem ponto de entrada, o resto (mover,
ver ficha) nunca tinha sido exercitado por um jogador de verdade --
confirmado com 6 testes novos que passaram de primeira assim que o
ponto de entrada foi criado, sem precisar tocar em NADA da lógica de
mover/abrir já existente.

**Corrigido:** `MesaVirtualBoard::adicionarMeuToken()` -- self-service,
usa a MESMA ficha já vinculada em `CampanhaJogador.ficha_id` (nunca
uma escolhida livremente; um jogador não cria token de ficha
qualquer), idempotente (não duplica se chamado de novo), 422 se o
jogador não tem ficha vinculada nesta campanha ainda. Botão "+ Colocar
meu personagem na mesa" aparece pro jogador só quando ele tem ficha
vinculada e ainda não tem token nesta mesa.

**Achado (2)/(3): as 3 transições de status de sessão
(`abrirParaJogadores`/`iniciarSessao`/`encerrarSessao`) nunca
disparavam NENHUM evento de broadcast.** Diferente de mover token,
névoa, parede e combate (que já tinham `TokenMovido`/`FogAtualizada`/
`ParedeAtualizada`/`CombateAtualizado` desde antes), status de sessão
era 100% silencioso -- por isso só atualizava recarregando.

**Corrigido:** novo evento `App\Events\SessaoStatusAtualizado`
(`ShouldBroadcastNow`, mesmo padrão dos outros 4), mas com uma
diferença -- transmite em **2 canais**, não 1, porque tem 2 audiências
esperando a MESMA mudança em 2 telas diferentes: `mesa.{sessaoId}`
(quem já está na mesa virtual -- `MesaVirtualBoard`) e
`campanha.{campanhaId}` (quem está só na tela "Minha Campanha", antes
de sequer ter uma sessão carregada pra assinar o canal da mesa --
`Jogador\SessaoPainel`). Canal `campanha.{campanhaId}` novo,
registrado em `routes/channels.php` com a MESMA regra de acesso de
`mesa.{sessaoId}` (mestre da campanha, ou jogador participante).
Handlers `#[On('echo-private:...,SessaoStatusAtualizado')]` em ambos
os componentes ficam **vazios de propósito** -- mesmo raciocínio já
usado em `onTokenMovido()`: qualquer método público chamado já dispara
um novo `render()`, que busca o status fresco do banco sozinho (prop
`Sessao $sessao` é model-binding do Livewire, refeito a cada request).

**Verificação:** 373 passed (976 assertions), 9 testes novos (self-
service de token: adicionar, idempotência, sem ficha vinculada,
mestre não usa esse método, mover o token self-adicionado, abrir e
ver a ficha, botão aparece/some certo; broadcast: as 3 transições
disparam `SessaoStatusAtualizado` com o payload certo, e um teste de
reflection conferindo a string EXATA do canal/evento em cada listener
-- esse último existe porque um typo aqui (canal errado, nome de
evento errado) nunca quebraria nenhum teste HTTP normal, só ficaria
silenciosamente sem funcionar em produção). **Não testado**: a entrega
de verdade via WebSocket (Reverb) ponta-a-ponta entre 2 sessões de
navegador -- o driver de broadcast em teste é `null`
(`phpunit.xml`), que nunca consulta os canais registrados de verdade;
tentativa de trocar pra `reverb` só durante o teste (`config(...)`)
esbarrou em complexidade não investigada a fundo (403 inesperado no
endpoint `/broadcasting/auth`) e foi abandonada por não valer o
esforço frente ao ganho -- a lógica dos 2 canais novos espelha
exatamente o padrão já em produção de `mesa.{sessaoId}`, que também
nunca teve teste de autorização de canal dedicado.

---

## 2026-09-16 -- Botão "Criar Personagem" na campanha + token sem ficha vinculada

Fechamento de um gap real encontrado ao testar a rodada anterior (jogador
adiciona o próprio token): **não existia NENHUM jeito, na aplicação de
verdade, de um jogador vincular uma ficha a uma campanha**
(`CampanhaJogador.ficha_id`) -- só o teste automatizado fazia isso direto
no banco (`criarFichaVinculadaNaCampanha()`). Sem essa peça, o botão "+
Colocar meu personagem na mesa" da rodada anterior nunca aparecia pra
nenhum jogador de verdade, só em teste.

**Corrigido:** botão "+ Criar Personagem" na tela "Minha Campanha"
(jogador), visível só enquanto ele não tem personagem NESSA campanha
(`CampanhaJogador.ficha_id` nulo). Leva pra
`jogador.personagens.create?campanha_id=X` -- `FichaController::
create()` carrega essa campanha (só se o jogador REALMENTE participa
dela, nunca confia no query string sozinho) e a view mostra o sistema
JÁ TRAVADO (texto fixo + `<input type=hidden>`, não mais um `<select>`
livre) em vez de deixar escolher um sistema qualquer -- criar um
personagem "pra esta campanha" só faz sentido pro sistema DELA.
`FichaController::store()` recebe esse `campanha_id` de volta (também
nunca confia só nele -- reconfirma participação e que o sistema bate)
e, se tudo bater, vincula automaticamente
(`CampanhaJogador.ficha_id = $ficha->id`) -- só quando ainda não havia
vínculo nenhum (`whereNull`), nunca sobrescreve um personagem que já
existia. O fluxo de criar personagem SOLTO (sem vir de uma campanha,
`jogador.personagens.create` sem query string) continua idêntico a
antes -- sistema livre pra escolher, sem vínculo automático.

**Segunda mudança, na mesa virtual: `adicionarMeuToken()` deixa de
exigir ficha vinculada.** Pedido explícito -- mesmo sem personagem
ainda, o jogador precisa conseguir colocar PELO MENOS 1 token na mesa
pra ter algo pra mover enquanto não cria a ficha. Sem `CampanhaJogador.
ficha_id`, o método agora degrada graciosamente pra um token "livre"
(sem `ficha_id`, `MesaToken::ehPersonagem()` fica `false`) com o nome
da própria conta (`Auth::user()->name`) em vez de abortar com 422 como
na rodada anterior. O rótulo do botão muda conforme o caso ("+ Colocar
meu personagem na mesa" com ficha vinculada, "+ Adicionar meu token"
sem) -- mesma ação (`adicionarMeuToken`), só o texto e o resultado
(personagem vs. livre) mudam.

**Verificado com navegador de verdade (Playwright), ciclo completo --
não só os testes Pest:** login → "Minha Campanha" mostra "Criar
Personagem" → clica → tela vem com sistema travado no nome certo →
envia → ficha criada E vinculada → volta pra "Minha Campanha", botão
sumiu → entra na mesa virtual → vê "+ Colocar meu personagem na mesa"
(rótulo certo, confirma que detectou o vínculo) → clica → token
aparece no tabuleiro. **2 armadilhas do próprio processo de
verificação, não bugs da aplicação, documentadas aqui porque quase
levaram a um diagnóstico errado:**
1. Nesta máquina, a porta 8000 já estava ocupada por um Laravel Herd
   rodando em background (servindo o MESMO projeto) -- o script de
   verificação tentou subir `php artisan serve` nela, falhou
   silenciosamente, e acabou testando contra o processo do Herd sem
   perceber. O Herd tinha uma ACL do Windows com DENY explícito pro
   usuário do processo em `storage/framework/views`, quebrando
   qualquer página com `<x-breadcrumb>` com "Access denied" na hora de
   compilar a view -- nada a ver com o código desta mudança. Resolvido
   simplesmente rodando a verificação numa porta própria (8001).
2. O script de teste usava um seletor genérico
   (`button[type="submit"]`) que, na página de criar personagem, casava
   com 2 botões -- o do formulário de verdade E o botão de "Sair"
   (logout) escondido no menu do layout -- e clicava no primeiro da
   ordem do DOM (o de logout), derrubando a sessão e produzindo um
   302 pra "/" que parecia (e quase foi lido como) um bug de
   redirecionamento no controller. Confirmado como problema só do
   script comparando com `curl` puro (funcionou perfeito de primeira)
   e depois corrigido escopando o seletor ao formulário certo.

**Verificação automatizada:** 5 testes novos em
`ModuloReferenciaEFichaTest.php` (trava o sistema na tela, vincula
automaticamente, ignora `campanha_id` de campanha que o jogador não
participa, nunca sobrescreve vínculo existente, botão aparece/some
certo) + 2 testes reescritos em `SessoesCampanhaTest.php` (token sem
ficha agora funciona em vez de dar 422; rótulo do botão muda
conforme o caso). Suíte completa: 378 passed (998 assertions), sem
regressão.

---

## 2026-09-16 -- Névoa/seleção em grade hexagonal viravam quadrado + UX de "arraste pra selecionar"

Usuário reportou: numa mesa com layout hexagonal, revelar/ocultar névoa
e "selecionar área" continuavam desenhando quadrados (não hexágonos), e
perguntou se a UX de "arraste pra selecionar" tinha um jeito melhor de
funcionar.

**Causa raiz confirmada:** suporte a hexágono sempre existiu só em 2
lugares -- o PADRÃO DE FUNDO (`hexSvgDataUri()`/`estiloFundo()`) e o
encaixe de TOKEN ao soltar (`MesaVirtual::celulaHexagonal()`/
`calcularCelula()` no JS). Névoa (`aplicarRetanguloFog`,
`celulasFogOcultas`) e seleção (`celulasSelecionadas`) sempre usaram
`Math.floor(mundo.x)`/`Math.floor(mundo.y)` puro como índice de
célula -- matemática que só faz sentido em grade quadrada (1 unidade
de mundo = 1 célula) -- e desenhavam sempre `<div>` retangular, nunca
um hexágono de verdade.

**Corrigido no JS do componente (`resources/views/livewire/
mesa-virtual-board.blade.php`):**
- `celulaHexIndice(x, y)`/`hexIndiceParaMundo(col, row)` -- conversão
  ponto-do-mundo ↔ índice (col, row) de célula hexagonal, MESMA
  matemática de `MesaVirtual::celulaHexagonal()` (odd-r offset),
  extraída como funções próprias (antes só existia embutida dentro de
  `calcularCelula()`, só pro encaixe de token).
- `celulaIndiceGenerica(x, y, gridTipo)` -- novo ponto único que
  `iniciarRetanguloFog()`/`atualizarRetanguloFog()` usam em vez de
  `floor()` cru, decidindo hex vs. quadrado.
- Retângulo em ÍNDICE (col, row) continua sendo iterado do mesmo jeito
  de sempre (`for x1..x2, for y1..y2`) -- em coordenada hex "offset"
  isso forma um paralelogramo na tela (não um retângulo reto), que é o
  resultado ESPERADO/padrão pra seleção retangular em grade hexagonal
  (mesmo comportamento de ferramentas de VTT estabelecidas) -- backend
  (`aplicarRetanguloFog`) não mudou nada, já era agnóstico ao
  significado de x/y.
- Hexágono desenhado via `clip-path: polygon(50% 0%, 100% 25%, 100%
  75%, 50% 100%, 0% 75%, 0% 25%)` -- os 6 vértices caem em quartos
  exatos da altura, MESMA geometria do hexágono de fundo
  (`hexSvgDataUri()`), então a célula pintada encaixa nas linhas da
  grade sem ficar desalinhada. Sem borda (só preenchimento) -- borda
  CSS comum desenha no retângulo ORIGINAL antes do recorte, não no
  contorno do hexágono recortado (ficaria quebrada); as linhas da
  própria grade de fundo já servem de contorno visual.
- `celulasFogOcultas()` ganha ramo hexagonal -- sem a fusão em faixa
  horizontal que a grade quadrada usa (otimização que não faz sentido
  em hexágono, já que linhas ímpares são deslocadas): 1 `<div>` por
  célula oculta. Aceito -- mapas de mesa são bem menores que o pior
  caso (6400 células) que motivou aquela otimização.
- Prévia AO VIVO do arraste (`celulasRetanguloFogPreview()`) desenha
  CADA hexágono do arraste em grade hexagonal, em vez do 1 `<div>`
  retângulo barato que a grade quadrada continua usando -- um
  retângulo reto por cima de hexágonos mostraria uma área diferente da
  que seria aplicada de verdade ao soltar.

**Bug real introduzido e corrigido NO MEIO desta própria correção,
achado com navegador de verdade, não em teste automatizado:** um
comentário novo usava aspas duplas literais dentro de um comentário
`//` (ex: `grade quadrada. "Sem grade" cai...`) -- esse bloco JS
inteiro vive dentro do atributo HTML `x-data="..."`, TAMBÉM delimitado
por aspas duplas (regra já documentada num comentário Blade `{{-- --}}`
bem no topo do arquivo, que o autor desta correção leu e mesmo assim
não seguiu à risca em 3 comentários novos). Uma aspa dupla literal aí
dentro FECHA o atributo HTML no meio -- o navegador trunca o resto do
`x-data` (o componente Alpine inteiro fica com só uma fração do
código, ~4.6KB de ~34KB), quebrando toda a reatividade da mesa (painel
de névoa parava de abrir, SVG de fundo aparecia corrompido, erro
"Cannot read properties of undefined" no console). Diagnosticado
comparando o HTML renderizado ANTES/DEPOIS via `git stash` +
`curl`, extraindo o atributo `x-data` direto do DOM (não do HTML
bruto -- o navegador já mostrava só a versão truncada) e comparando
tamanho em bytes (4622 vs. ~34000 esperado). Corrigido trocando aspas
duplas por simples/sem aspas nos 3 comentários (`celulaIndiceGenerica`,
`celulasRetanguloFogPreview`, `clipPathHexagono`), com um comentário
novo bem na função mais arriscada avisando explicitamente sobre essa
armadilha específica.

**UX de "selecionar área" -- pergunta do usuário: o que seria
melhor?** Antes, cada célula do retângulo arrastado era invertida
individualmente (`toggle` por célula) -- um único arraste cobrindo ao
mesmo tempo células já marcadas E livres invertia cada uma pro lado
oposto, sem "sentido" único pro gesto (parte marcava, parte
desmarcava, dentro do MESMO arraste). Corrigido copiando o padrão já
estabelecido em ferramentas de seleção por arraste (Photoshop,
Excel): a CÉLULA ONDE O ARRASTE COMEÇOU decide o sentido do arraste
INTEIRO -- começou numa célula já marcada, o arraste inteiro só
DESMARCA; começou numa célula livre, o arraste inteiro só MARCA.
Verificado com navegador de verdade: arrastar duas vezes pelo mesmo
caminho marca 12 células na primeira vez e desmarca as 12 na segunda
(sem sobra, sem mistura) -- alternativa de "maioria decide" (contar
quantas já estavam marcadas dentro do retângulo antes de decidir) foi
considerada e descartada por ser menos previsível (o mesmo arraste
poderia inverter de sentido sozinho dependendo de quantas células
cruzasse por acaso) e mais cara (precisa varrer o retângulo inteiro
antes de agir, em vez de decidir na hora do clique inicial).

**Verificação:** mudança 100% frontend (JS/blade), sem teste Pest
possível pra geometria/canvas -- verificado com Playwright real:
carregamento sem erro de console, névoa revelar/ocultar/selecionar
desenhando hexágonos alinhados à grade (com screenshot conferido
visualmente), filtragem célula-revelada-some-do-overlay correta, e o
arraste-duplo-inverte-tudo confirmado via inspeção direta do estado
Alpine (`celulasSelecionadas`). Suíte Pest: 378 passed (998
assertions), sem regressão (nenhum arquivo PHP tocado).

---

## 2026-09-16 -- Contorno dourado da célula hexagonal (névoa/seleção) estava ausente

Usuário mandou um screenshot depois da correção anterior: o preenchimento
da névoa/seleção JÁ formava um hexágono certo, mas o CONTORNO colorido
da célula (o "traço dourado"/colorido que marca visualmente aquela
célula específica, equivalente ao `border-2` que a grade quadrada já
tinha) não aparecia -- a célula ficava só com a cor de preenchimento,
sem contorno próprio, dependendo só das linhas neutras da grade de
fundo por baixo.

**Causa raiz:** a correção anterior desenhava a célula hexagonal como
um `<div>` com `clip-path: polygon(...)` -- decisão deliberada na
hora (documentada explicitamente), mas que tinha uma limitação real:
`clip-path` recorta o PREENCHIMENTO certinho, mas uma `border` CSS
comum desenha ao longo do RETÂNGULO ORIGINAL do elemento, antes do
recorte -- nunca ao longo do contorno hexagonal já recortado. Resultado:
sem jeito nenhum de dar uma borda visível que siga o hexágono com CSS
puro num `<div>` recortado.

**Corrigido:** trocado `<div>` + `clip-path` por `<svg>` +
`<polygon fill=... stroke=...>` nos 3 lugares que desenham célula
hexagonal (névoa oculta, destaque de "selecionar área", prévia ao vivo
do arraste) -- um `<polygon>` desenha preenchimento E contorno seguindo
exatamente o MESMO caminho, sem o problema do `clip-path`. Cores
mantidas equivalentes às da grade quadrada (ember pro mestre ver
névoa oculta, preto sólido pro jogador, violeta pra célula selecionada
que já estava oculta, azul "lore" pra selecionada normal, e as 3 cores
de prévia conforme o pincel ativo) -- só que agora como `fill`/`stroke`
inline no polygon em vez de classe Tailwind (SVG não lê `bg-*`/`border-*`
do Tailwind da mesma forma que HTML).

**Mesmo bug de aspas duplas dentro do `x-data` se repetiu NESTA
correção também** (2 comentários novos), pego pela mesma varredura
que já virou hábito depois da rodada anterior (`grep` procurando `"`
literal dentro do range de linhas do `x-data`, antes de considerar a
mudança pronta) -- corrigido antes de testar no navegador desta vez,
não depois.

**Verificação:** só frontend de novo. Testado com Playwright em zoom
150% (pra ficar bem visível) nos 3 contextos -- névoa oculta com
contorno ember nítido, seleção com contorno violeta nítido, prévia ao
vivo do arraste com contorno esmeralda nítido -- screenshot conferido
visualmente confirmando o contorno colorido agora acompanha CADA
hexágono individualmente, igual a grade quadrada sempre teve. 378
passed (998 assertions), sem regressão (nenhum PHP tocado).

---

## 2026-09-16 -- Grade hexagonal de FUNDO distorcida (bug antigo, achado com print do usuário)

Usuário mandou um print da mesa hexagonal SEM névoa nenhuma ativa
("mesa normal") mostrando as linhas douradas da grade formando um
padrão estranho, não hexágonos de verdade -- diferente dos 2 achados
anteriores desta mesma semana (que eram sobre a NÉVOA/SELEÇÃO por
cima da grade), este era sobre a GRADE DE FUNDO em si, pré-existente
desde muito antes de qualquer mudança desta semana.

**Causa raiz:** `estiloFundo()` monta o fundo hexagonal com um `<svg>`
de 64 de largura por 110.851 de altura como `background-image`,
esticado via `background-size` pra `escala x alturaTile`. Esse SVG
NÃO é "1 hexágono" -- é 1 LADRILHO inteiro (hexágono principal +
metade de cima/baixo de outros 2), feito de propósito 1.5 hexágono de
altura pra fechar sem costura ao repetir. A proporção certa de
altura/largura desse ladrilho é `2 * ESPACAMENTO_LINHA_HEX` = `1.5 *
ALTURA_HEX` = **raiz de 3** (≈1.732) -- só que `alturaTile` usava
`ALTURA_HEX` (≈1.1547, a proporção de **1 hexágono só**, não do
ladrilho inteiro) por engano. Como `background-size` estica a imagem
INTEIRA (com a proporção original 64:110.851) pra caber na caixa
pedida, pedir uma caixa com a proporção ERRADA (1.1547 em vez de
1.732) distorce a imagem inteira de forma NÃO uniforme (X e Y
escalam por fatores diferentes) -- resultado: hexágonos visivelmente
espremidos/deformados, não uma grade "levemente torta". A prova de
que o valor certo é raiz de 3, não a escolha ao acaso: `1.5 *
ALTURA_HEX = 1.5 * 1.1547 = 1.7320508 = raiz de 3` bate exatamente
com `110.851/64 = 1.7320484` (a proporção que o próprio SVG já
declarava, dentro do erro de arredondamento de quem desenhou aqueles
pontos à mão).

**Corrigido:** `alturaTile = Math.round(escala * 1.7320508075688772)`
(raiz de 3) em vez de `escala * 1.1547005383792517` (ALTURA_HEX).
Continua arredondando pra inteiro, mesmo motivo de sempre
(`escalaAtual()`) -- só o multiplicador estava errado, não a
estratégia de arredondar.

**Por que não foi achado nas 2 rodadas anteriores desta semana:**
aquelas mexiam só na NÉVOA/SELEÇÃO (elementos desenhados POR CIMA da
grade, usando a matemática CERTA de `hexIndiceParaMundo()`/
`ALTURA_HEX`, nunca tocando `estiloFundo()`) -- o bug sempre esteve
só na função do FUNDO, que é código bem mais antigo (de antes desta
semana), nunca antes testado de perto o suficiente pra notar a
distorção. A prova de que a névoa/seleção sempre esteve
matematicamente CERTA, só o fundo errado: depois desta correção, a
área revelada bate perfeitamente com as linhas da grade de fundo (nem
precisou mexer em `hexIndiceParaMundo()`/`estiloCelulaFog()` -- eles
já usavam a constante certa o tempo todo).

**Verificação:** testado com Playwright em viewport grande (1400x1400,
muitas repetições do ladrilho visíveis) em 60%/100% de zoom, sem
distorção nem costura visível -- e a névoa revelada por cima batendo
perfeitamente com a grade corrigida (print conferido visualmente).
378 passed (998 assertions), sem regressão (nenhum PHP tocado).

---

## 2026-09-16 -- Revertido o contorno SVG da névoa/seleção hexagonal (virou gambiarra desnecessária)

Depois da correção da grade de FUNDO (entrada anterior), o usuário
pediu pra tirar o contorno `<svg>`+`<polygon stroke=...>` da névoa/
seleção (entrada "Contorno dourado..." acima) e deixar só o
preenchimento, com a célula contando com as linhas douradas da grade
de FUNDO por baixo pra "desenhar o hexágono" -- exatamente como a
grade quadrada sempre fez (o `<div>` da célula quadrada nunca teve
`border` própria, só preenchimento; quem desenha a linha é o
`background-image` por baixo).

**Por que fazia sentido tirar:** o contorno SVG só existia porque, na
hora em que foi criado, a grade de FUNDO estava com o bug do
`ALTURA_HEX` (entrada anterior a esta), e um contorno próprio por
célula deixava a névoa "parecer certa" mesmo com o fundo torto por
baixo -- era uma gambiarra em cima de um sintoma, não a causa. Uma vez
que a grade de fundo foi corrigida pra usar a proporção certa
(raiz de 3), a linha de fundo sozinha já desenha um hexágono perfeito
sob a área de preenchimento, tornando o contorno extra redundante --
e, pior, mantê-lo geraria DUAS bordas levemente desalinhadas (o
polígono da célula desenhado com `ALTURA_HEX`/preenchimento vs. a
grade de fundo com a proporção raiz-de-3) que só ficariam idênticas
por coincidência de escala, não por serem a mesma fonte de verdade.

**Corrigido:** revertidos os 3 lugares que usavam `<svg>`+`<polygon
fill=... stroke=...>` (névoa oculta, destaque de "selecionar área",
prévia ao vivo do arraste) de volta pro `<div>` + `estiloCelulaHexPos()`
com `clip-path: polygon(...)`, igual a versão anterior à entrada
"Contorno dourado...", só preenchimento (`fill`/`bg-*`), sem
`stroke`/borda -- consistente com o mesmo princípio que a grade
quadrada sempre seguiu: a linha do grid vem do fundo, não de cada
célula individualmente. Comentários que citavam o motivo do SVG (agora
desatualizados) foram limpos junto.

**Mesmo cuidado de aspas duplas no `x-data` de novo:** comentários
reescritos verificados com o mesmo `grep`/`awk` de sempre antes de
testar -- desta vez sem nenhuma aspa dupla literal introduzida.

**Verificação:** só frontend. Testado com Playwright em zoom 100%/150%
confirmando visualmente que a névoa/seleção continua formando hexágonos
certos (preenchimento seguindo o `clip-path`), agora sem contorno
próprio duplicado -- só a linha dourada da grade de fundo (já corrigida
na entrada anterior) marcando o hexágono. 378 passed (998 assertions),
sem regressão (nenhum PHP tocado).

---

## 2026-09-16 -- Paredes em grade hexagonal encaixavam no canto de quadrado, não no vértice do hexágono

`iniciarDesenhoParede()`/`atualizarDesenhoParede()` sempre encaixaram
as pontas da parede em `Math.round(x)`/`Math.round(y)` -- correto pra
grade quadrada (onde cada canto de célula É uma coordenada inteira de
mundo), mas sem sentido pra grade hexagonal: um hexágono não tem
"canto = coordenada inteira arredondada", os 6 vértices de cada célula
ficam espalhados ao redor do CENTRO dela (mesma matemática de
`hexIndiceParaMundo()`), quase nunca caindo em cima de um número
inteiro. Resultado: numa mesa hexagonal, desenhar uma parede produzia
uma linha reta qualquer, sem relação nenhuma com os vértices do
hexágono desenhado por baixo.

**Corrigido:** duas funções novas no `x-data` de
`mesa-virtual-board.blade.php`, perto de `celulaHexIndice()`/
`hexIndiceParaMundo()`:
- `verticeHexMaisProximo(x, y)` -- acha a célula hexagonal que contém
  o ponto (via `celulaHexIndice()`), calcula os 6 vértices dela a
  partir do centro (mesma fórmula de `ALTURA_HEX` usada em todo o
  resto do arquivo) e devolve o mais próximo do ponto clicado.
- `pontoParedeGenerico(x, y, gridTipo)` -- dispatcher: vértice do
  hexágono mais próximo em grade hexagonal, `Math.round()` de sempre
  em grade quadrada/sem grade.

`iniciarDesenhoParede()` ganhou um segundo parâmetro `gridTipo`
(passado pelo `@mousedown`/`@touchstart` do blade, mesmo `{{
$mesa->grid_tipo }}` que `iniciarRetanguloFog()` já recebia), guardado
em `paredeGridTipo` -- mesmo padrão de `retanguloFogGridTipo`, porque
`atualizarDesenhoParede()` só recebe o `$event` do
`@mousemove.window`, sem acesso direto a um parâmetro novo.

**Zero mudança de backend.** Conferido lendo
`MesaVirtualBoard::criarParede(float $x1, float $y1, float $x2, float
$y2)`: só valida comprimento mínimo do segmento e grava os 4 floats
crus em `MesaParede`, sem NENHUMA matemática de célula/grade -- o
backend já era inteiramente agnóstico ao tipo de grade. Toda a decisão
fica isolada no JS: o ponto de encaixe é calculado no cliente ANTES de
chamar `$wire.criarParede(...)`, então qualquer geometria de grade
futura (ex: um grid triangular) só precisaria de mais um `case` em
`pontoParedeGenerico()`, sem tocar o model/migration.

**Verificação:** `verticeHexMaisProximo()` testado via
`Alpine.$data()` direto no navegador (Playwright), comparando contra
os 6 vértices calculados manualmente pra célula (0,0) -- bateu exato
nos 2 vértices testados (topo e inferior-direito). Parede de verdade
desenhada por arraste de mouse numa mesa hexagonal: gravou
`x1=0, y1=-0.86602540378444, x2=0.5, y2=0` em `mesa_paredes` --
coordenadas fracionárias derivadas da geometria hexagonal (não
inteiros), confirmando o encaixe no vértice em vez do arredondamento
de quadrado. Print conferido visualmente: a parede desenhada acompanha
exatamente 2 vértices adjacentes do hexágono de fundo. 378 passed (998
assertions), sem regressão (nenhum PHP tocado).

Nota à parte, não relacionada a esta mudança: reproduzido também num
teste de controle numa mesa de grade QUADRADA um erro de console
pré-existente ("parede is not defined", durante o `x-for` que lista
paredes já criadas) -- confirmado que acontece igual em grade quadrada
sem nenhuma das mudanças desta rodada, então é falha antiga e alheia a
este trabalho; registrado aqui só pra não ser confundido com regressão
numa auditoria futura, não corrigido (fora do escopo pedido).

---

## 2026-09-17 -- Régua de medição (linha/cone/círculo) + desenho livre na mesa virtual

Usuário pediu uma ferramenta de régua/template de área -- linha, cone,
círculo -- que tanto MESTRE quanto JOGADOR possam usar pra conferir
alcance de magia/habilidade ("quantos acertariam"), já que hoje toda
ferramenta de desenho na mesa (Paredes, Névoa, Layout) é exclusiva do
mestre. Junto, pediu uma segunda ferramenta separada de desenho livre
("como o Paint") pra anotar/apontar coisas na mesa.

**Decisões de design** (revisadas com o usuário via plano antes de
implementar):
- Dois modos de duração: "some sozinho" (~5s) e "manter marcado" (até
  alguém apagar manualmente). Sem worker de fila nesse projeto (mesmo
  motivo de `TokenMovido`/`ShouldBroadcastNow`), então "some sozinho"
  NÃO depende do servidor expirar nada -- o PRÓPRIO navegador de quem
  desenhou agenda um `setTimeout(~5s)` que chama `removerDesenho()` de
  verdade (apaga do banco + avisa todo mundo via broadcast). Aceito
  como limitação: se a aba de quem desenhou fechar antes dos 5s, a
  marcação fica até o mestre apagar manualmente -- confirmado na prática
  durante os testes desta rodada (sobrou lixo de execuções anteriores
  do Playwright que fecharam o navegador antes do timeout).
- Cada pessoa tem a própria régua, simultânea com a de outras pessoas,
  numa cor determinística por `user_id % paleta.length` (não existia
  nenhum conceito de "cor por usuário" antes, só `cor` de TOKEN,
  escolhida manualmente).
- Régua destaca os tokens atingidos + mostra contagem. TODA a geometria
  de "quais tokens estão dentro da forma" roda no CLIENTE (Alpine/JS),
  não no PHP -- precisa aparecer já enquanto a pessoa arrasta o mouse,
  antes de qualquer round-trip; o backend só guarda/retransmite a forma
  em unidades de mundo. Cone com ângulo fixo de 90° (não existe um
  ângulo "certo" único entre sistemas d20 -- meio-termo genérico,
  mesmo espírito de manter a plataforma genérica). Desenho livre não
  participa da contagem (é só anotação, sem geometria de área definida).

**Novo:** tabela `mesa_desenhos` (mesmo padrão de `mesa_paredes`,
`autor_user_id`/`autor_nome`/`autor_tipo` denormalizados igual
`chat_mensagens`), model `MesaDesenho`, evento `DesenhoAtualizado`
(cópia de `ParedeAtualizada`), relação `MesaVirtual::desenhos()`.
Métodos novos em `MesaVirtualBoard.php`: `criarDesenho()` (SEM
`autorizarMestre()` -- deliberado, é a exceção às outras ferramentas de
desenho), `removerDesenho()` (dono OU mestre, comparando `autor_user_id`
bruto -- reaproveita exatamente o formato de autoria que
`ChatMensagem` já usava), `limparTodosDesenhos()` (mestre só),
`validarDadosDesenho()` (validação defensiva leve -- `criarDesenho()`
é chamável por QUALQUER jogador autenticado, não só mestre, então
não dá pra confiar cegamente no payload: rejeita tipo fora da lista,
valor não-finito/absurdo, mais de 300 pontos no desenho livre).
Renomeado `autorEChat()` → `autorAtual()` (já existia, usado por
`enviarMensagem()`/`rolarDados()`/`rolarValorFichaToken()` -- reaproveitado
integralmente pra `criarDesenho()` em vez de duplicar a lógica de
autoria mestre-ou-jogador).

No blade, a régua é o PRIMEIRO botão de toolbar visível pros dois
papéis (fora do `@if ($papel === 'mestre')` que engloba Layout/
Iniciativa/Névoa/Paredes) -- o painel que abre é controlado só por
Alpine (`x-show`), não por uma prop Livewire nova, já que não guarda
nenhum estado privilegiado de servidor. Geometria (`distanciaPontoSegmento`,
`tokenAtingido` por tipo, `estiloDesenhoLinha`/`estiloDesenhoCirculo`/
`pontosDesenhoCone`/`pontosTelaLivre`) e handlers de arraste
(`iniciarDesenhoForma`/`atualizarDesenhoForma`/`finalizarDesenhoForma`)
ficam perto das funções equivalentes de parede, mesmo padrão de
`paredeGridTipo` pra guardar contexto no início do gesto.

**Achado real durante os testes (bug corrigido antes de terminar):**
`$tokensPosJson` (snapshot de posição de token pro Alpine calcular
"quantos atingidos" já durante o arraste) inicialmente vazava nome e
posição de token ESCONDIDO (por `visivel=false` ou por névoa não
revelada) direto no HTML/JS da página pro jogador, mesmo com a div do
token corretamente escondida -- porque o snapshot usava `$tokens` sem
repetir o filtro de visibilidade que só existia no loop Blade que
desenha cada token. Pego pelos 2 testes já existentes de névoa
(`assertDontSee`) que passaram a falhar rodando a suíte inteira --
reforça o hábito de sempre rodar `php artisan test` completo, não só
os testes novos filtrados. Corrigido replicando exatamente a mesma
regra (`visivel` + névoa + `controlado_por_jogador_id`) antes de montar
o snapshot.

**Geometria é inteiramente agnóstica de grid** (`quadrado`/`hexagonal`/
`sem_grid`) -- não existe nenhum branch por `grid_tipo` em nenhuma
função nova, porque régua/desenho trabalham só em coordenadas de mundo
contínuas (iguais às de token/parede), nunca em índice de célula. Não
foi testado visualmente nos 3 tipos de grid por decorrência disso (o
mesmo código roda idêntico nos três), só confirmado no quadrado.

**Limitação aceita, não corrigida:** rótulos (nome + contagem) de
réguas desenhadas muito perto umas das outras podem se sobrepor na
tela e "roubar" o clique do botão "×" de remover uma da outra --
confirmado durante os testes (precisou de `force: true` no clique pra
contornar). Fora de escopo resolver arbitragem de colisão de rótulos
nesta rodada; na prática normal (poucas réguas ativas por vez, não
sobrepostas) não é um problema.

**Verificação:** `php artisan test` -- 383 passed (1023 assertions),
5 testes novos (mestre cria régua, jogador cria régua -- diferente de
parede, isso TEM que funcionar --, jogador remove só a própria/mestre
remove qualquer uma, só mestre limpa todas, validação rejeita tipo/
dados inválidos). Fora do Pest (só JS, ver decisão de design acima):
testado com Playwright em 2 sessões de navegador simultâneas (mestre +
jogador logados ao mesmo tempo) -- círculo/cone destacando token com
contagem ao vivo durante o arraste E depois de salvo, linha/livre
funcionando, cores diferentes por pessoa confirmadas visualmente, modo
"some sozinho" desaparecendo pra AMBOS os usuários depois de ~5s
(via o timeout do lado de quem desenhou), modo "manter marcado"
sobrevivendo ao mesmo período, botão "×" removendo de verdade
(confirmado via contagem direto no banco).

---

## 2026-09-17 -- Régua desenhava círculo E linha juntos, não importa a ferramenta + tamanho em quadrados/hexágonos/metros

Usuário reportou: "em todos os tipos [de régua] tem um círculo e uma
linha" -- ou seja, escolher Linha, Cone ou Livre também desenhava um
círculo residual junto, e vice-versa. Pediu também pra régua mostrar o
TAMANHO (não só a contagem de atingidos): em quadrados/hexágonos numa
mesa com grid, em metros numa mesa `sem_grid`.

**Causa raiz do círculo fantasma, achada com Playwright + inspeção
direta do DOM (não só visual):** as 4 prévias ao vivo (linha/cone/
círculo/livre, desenhadas ENQUANTO a pessoa arrasta o mouse, antes de
salvar) usavam `x-show` E `:style` no MESMO elemento -- ex.:
```blade
<div x-show="desenhandoForma && desenhoFerramenta === 'circulo'"
    :style="estiloDesenhoCirculo(...) + '...'"
></div>
```
O Alpine, quando `x-show` e `:style` ficam juntos assim, às vezes deixa
a reatividade do `:style` (que recalcula o atributo `style` inteiro a
cada movimento do mouse) SOBRESCREVER o `display:none` que o `x-show`
tinha acabado de aplicar -- confirmado direto: escolhendo "Linha" e
arrastando, `Alpine.$data(el).desenhoFerramenta` valia `'linha'`
corretamente, mas o `<div>` da prévia de CÍRCULO aparecia com
`display: block` mesmo assim, exibido ao lado do da linha. Os 4 tipos
ficaram vulneráveis a isso (qualquer combinação podia "vazar").

**Corrigido:** as 4 prévias trocadas de `x-show` pra
`<template x-if="...">` -- com `x-if`, o elemento simplesmente não
EXISTE no DOM quando a condição é falsa, então não sobra nenhum
`:style` antigo pra conflitar com nada. Mesmo princípio de robustez já
usado pra névoa/seleção (`x-if` em vez de `x-show` dentro de
`x-for`, ver entrada de 2026-09-16 "Paredes em grade hexagonal...")
-- esse caso aqui é o mesmo tipo de bug, só que fora de um `x-for`.

**De quebra, outro bug real achado e corrigido na mesma varredura:**
os desenhos já SALVOS/transmitidos (não a prévia ao vivo) usavam
`<template x-for="desenho in {{ json_encode($desenhosJson) }}">` com
`<template x-if>` aninhado por dentro pra escolher a forma -- MESMO
padrão que `mesa_paredes` já tinha, e que já tinha um bug documentado
("parede is not defined", entrada de 2026-09-16): o Livewire remonta o
DOM e o Alpine tenta reler o item do `x-for` antes de revincular o
escopo, jogando um erro de console nesse instante -- e, com um desenho
de verdade em cena (não só uma parede), esse instante às vezes deixava
o `<template x-if>` de dentro preso mostrando a forma ERRADA por um
tempo, até o próximo evento reativo corrigir sozinho. **Trocado o
`x-for` inteiro por um `@foreach` do Blade puro** (mesmo padrão que os
TOKENS sempre usaram, e que nunca teve esse bug) -- cada desenho já
sai pronto do servidor a cada render, sem o Alpine precisar reconciliar
lista nenhuma; só a geometria de tela (`estiloDesenhoLinha()` etc.,
que depende de câmera/zoom ao vivo) continua em JS, chamada com os
valores literais injetados pelo Blade por item, igual
`estiloToken({{ $token->id }}, {{ $token->pos_x }}, ...)` já fazia.

**Tamanho em quadrados/hexágonos/metros:** calculado em PHP direto no
`@foreach` pros desenhos salvos (`hypot()` da distância em unidades de
mundo, formatado conforme `$mesa->grid_tipo`), e duplicado em JS
(`formatarTamanho()`) só pra prévia ao vivo, que precisa aparecer antes
de qualquer round-trip. Conversão adotada pra `sem_grid`: 1 unidade de
mundo = 1.5 metro (mesma equivalência de "1 quadrado = 5 pés" comum em
sistemas d20 -- só referência visual, não vira regra de jogo nenhuma).

**Ajuste extra, mesma rodada:** a largura padrão da régua tipo "linha"
era 1 unidade de mundo inteira (1 célula) -- larga demais: um arraste
curto virava uma "pílula" quase redonda, o que ajudava a confundir com
um círculo de verdade mesmo depois do bug principal corrigido. Reduzida
pra 0.2 (um quinto de célula), bem mais fina e reconhecível como linha.

**Mesmo cuidado de aspas duplas de sempre:** pego DUAS vezes nesta
mesma rodada (um `@php` literal dentro de um comentário `//`, que o
Blade tentou compilar como diretiva de verdade e quebrou a suíte
inteira -- 110 testes falhando -- até ser achado e corrigido; depois
uma aspa dupla literal num comentário novo) -- ambos achados pelo
`grep`/`awk` de sempre ou pela suíte de testes, nunca em produção.

**Verificação:** `php artisan test` -- 383 passed (1023 assertions),
sem teste novo (mudança só de renderização/JS, comportamento das
regras de autorização não mudou). Testado com Playwright, inspecionando
o DOM diretamente (não só a screenshot) em quadrado/hexagonal/
`sem_grid`: cada ferramenta agora desenha exatamente 1 forma na prévia
ao vivo (confirmado contando elementos no DOM, não só olhando print);
label mostra "N quadrados"/"N hexágonos"/"N m" corretamente conforme o
grid da mesa, tanto na prévia ao vivo quanto no desenho já salvo.

---

## 2026-09-17 -- Cone menos largo + acerto da régua considera o tamanho do token, não só o centro

Usuário reportou dois ajustes na régua: (1) a linha só contava acerto
"na ponta", não ao longo dela -- na prática, o teste de acerto sempre
foi matematicamente correto pro segmento inteiro (`distanciaPontoSegmento`
já cobria do início ao fim), mas só considerava o CENTRO exato do
token, com uma faixa de acerto bem fina (0.2 de largura, reduzida na
entrada anterior) -- um token levemente fora do centro da linha, ou
qualquer token maior que um ponto, ficava de fora mesmo encostando
visualmente; (2) pediu o cone menos largo; (3) pediu que TOCAR na
borda/extremidade do token conte como acerto, não só o centro dele.

**Corrigido -- acerto agora considera o círculo do token (centro +
raio), não um ponto:** `tokenAtingido(desenho, tokenX, tokenY,
raioToken = 0)` ganhou um 4º parâmetro -- `raioToken`, calculado por
`raioToken(tamanho) { return (tamanho || 1) * 0.5; }` (mesma convenção
de tamanho já usada em `estiloToken()`/`MesaVirtual::celulaQuadrada()`:
tamanho 1 = 1 célula = 1 unidade de mundo de diâmetro, então raio =
metade disso). Cada tipo agora soma esse raio na margem de acerto:
- `circulo`: `distancia <= raio + raioToken` (era só `<= raio`).
- `linha`: `distancia_ao_segmento <= largura/2 + raioToken` (era só
  `<= largura/2`) -- resolve o "só na ponta" (na verdade "só bem no
  centro exato", em qualquer ponto do comprimento).
- `cone`: mais delicado por não ser uma distância simples -- se o
  CENTRO do token já está dentro do triângulo (mesmo teste de
  ângulo+distância de antes), conta direto; se está FORA, calcula a
  distância do centro até os 3 LADOS do triângulo (reaproveitando
  `distanciaPontoSegmento` pra cada lado) e conta se essa distância
  for `<= raioToken` -- ou seja, a BORDA do token (não o centro)
  encostando em qualquer lado do triângulo já basta.

`tokensAtingidosPor()` (usado na contagem/destaque dos desenhos já
salvos) e `tokenDestacado()` (usado no anel de destaque de cada token
individual) repassam esse raio -- `tokensPosJson`/`$token->tamanho`
tiveram que ganhar o campo `tamanho` (antes só tinham id/x/y/nome) pra
isso funcionar tanto na prévia ao vivo quanto nos desenhos persistidos.

**Cone menos largo:** ângulo total reduzido de 90° pra 60° (30° de
cada lado do eixo do arraste). Extraído pra um método só,
`metadeAnguloCone()`, usado tanto por `pontosDesenhoCone()` (desenha o
triângulo na tela) quanto por `tokenAtingido()` (testa o acerto) --
antes o ângulo estava duplicado como `Math.PI / 4` cru em cada função;
centralizar evita os dois ângulos um dia saírem dessincronizados (o
desenho mostrando uma coisa, o acerto calculando outra).

**Verificação:** `php artisan test` -- 383 passed (1023 assertions),
sem regressão (mudança só de geometria em JS, nenhuma prop/método
Livewire novo). A geometria em si foi verificada chamando
`tokenAtingido()`/`metadeAnguloCone()` DIRETO via `Alpine.$data()` no
Playwright, com casos controlados (não só visual):
token no MEIO de uma linha comprida, deslocado 0.5 unidade pra fora da
faixa fina -- sem considerar o raio do token, erra (confirma que o
antigo comportamento realmente exigia proximidade quase exata); com o
raio (tamanho 1 = raio 0.5), acerta. Círculo pequeno com token cujo
CENTRO fica fora do raio desenhado mas a BORDA (tamanho 2 = raio 1.0)
alcança -- erra sem raio, acerta com raio. Cone: `metadeAnguloCone()`
confirmado em exatamente 30°; token fora do triângulo por uma margem
pequena erra sem raio, acerta com raio grande o bastante pra tocar um
dos lados. Print conferido confirmando o triângulo do cone visualmente
mais estreito que a versão anterior (90° -> 60°).

---

## 2026-09-17 -- Desenho livre separado da régua num botão próprio ("Desenhar")

Usuário achou confuso ter o traço livre ("Livre", tipo Paint) misturado
com as formas de medição de área (Linha/Cone/Círculo) dentro do mesmo
painel "Régua" -- pediu pra separar numa ferramenta/botão à parte,
chamado "Desenhar".

**Corrigido só na camada de UI/Alpine, zero mudança de model/evento/
geometria:** o traço livre já era só mais um valor de
`desenhoFerramenta` (`'livre'`), igual `'linha'`/`'cone'`/`'circulo'` --
tudo que desenha, testa acerto ou salva (`iniciarDesenhoForma()`,
`tokenAtingido()`, o `@foreach` que renderiza os desenhos salvos, etc.)
já lia só essa variável, sem saber ou se importar com QUAL botão a
setou. Bastou:
- Novo estado `desenharPainelAberto` (ao lado do `desenhoPainelAberto`
  já existente, que agora é só da Régua).
- Novo botão "Desenhar" na toolbar, ao lado de "Régua" -- como só existe
  UM modo possível (livre), o próprio clique já seta
  `desenhoFerramenta = 'livre'` direto (sem precisar de um sub-botão
  dentro do painel, diferente da Régua que tem 3 formas pra escolher).
- Painel "Desenhar" próprio, com só o toggle "Some sozinho"/"Manter
  marcado" (reaproveitando a mesma `desenhoPersistente`, que já era uma
  configuração compartilhada) + descrição própria explicando que não
  conta acerto de token.
- Os dois botões se fecham mutuamente ao abrir um do outro (clicar
  "Régua" zera `desenharPainelAberto`/`desenhoFerramenta`, e
  vice-versa), pra nunca os dois painéis ficarem abertos ao mesmo tempo
  nem sobrar uma ferramenta de um painel selecionada com o outro
  aberto.
- Removido `'livre'` do array de ferramentas do painel Régua
  (`['linha', 'cone', 'circulo', 'livre']` -> só as 3 formas de
  medição).

**Verificação:** `php artisan test` -- 383 passed (1023 assertions),
sem teste novo (mudança pura de toolbar/Alpine, nenhuma regra de
autorização ou dado novo). Testado com Playwright: painel Régua
confirmado só com linha/cone/circulo (sem livre); clicar "Desenhar"
seta `desenhoFerramenta='livre'` e fecha o painel da Régua
(`Alpine.$data()` conferido direto, não só visual); clicar "Régua" de
volta fecha o painel Desenhar e zera a ferramenta; traço livre
desenhado de verdade a partir do novo botão salva e renderiza
normalmente, com "Manter marcado" funcionando.

---

## 2026-09-17 -- Revelação automática de névoa por linha de visão ao mover token

Usuário perguntou (exploratório) se seria complicado fazer o jogador
revelar a névoa automaticamente ao mover o próprio token, respeitando
parede como bloqueio de visão. Combinado antes de implementar: reveal
**permanente** (mesmo modelo de hoje -- uma vez revelada, fica revelada
pra sempre, compartilhada, não é "visão dinâmica" que esconde de novo
ao token sair) e paredes passam a bloquear visão **por padrão**, sem
flag por parede -- eram só decorativas até agora (ver docblock de
`MesaParede`, "não bloqueia line-of-sight"). Só se aplica a mesas com
grid (`quadrado`/`hexagonal`); `sem_grid` não tem célula de névoa.

**Novo `app/Support/LinhaDeVisao.php`** -- classe estática pura, sem
Eloquent/Livewire, mesmo espírito de `RolagemDados`/`TabelaPorNivel`
(testável direto com Pest, sem banco nem `Livewire::test()`).
`celulasVisiveis($origemX, $origemY, $raio, $paredes)` varre um círculo
de `$raio` unidades de mundo ao redor da origem (mesa_fog_celulas
trabalha em quadrados de 1 unidade, independente do grid_tipo da mesa)
e, pra cada célula candidata, testa se o segmento origem→centro-da-
célula cruza alguma parede (teste clássico de interseção de 2 segmentos
via orientação/produto vetorial de 3 pontos).

**Limitação aceita:** testa só o CENTRO de cada célula candidata, não a
célula inteira -- não é um algoritmo de polígono de visibilidade de
verdade (uma célula quase toda visível mas com o centro exato atrás de
uma quina de parede conta como oculta). Também não detecta os casos
degenerados do teste de interseção (segmentos colineares, ou um
tocando exatamente na ponta do outro) -- mesmo nível de simplificação
já aceito em outras partes do projeto (ex: ciclo de 2 nós em
`Campo::dado_combinado_id`).

**Integração em `MesaVirtualBoard::moverToken()`:** logo depois de
salvar a nova posição do token, se `papel === 'jogador'` (mestre nunca
aciona -- ele já vê tudo e revela manualmente quando quiser;
`podeSerMovidoPor()` já garante que um jogador só move o PRÓPRIO token,
então esse `papel` já implica "jogador movendo o dele") e a névoa está
ativa numa mesa com grid, chama `revelarVisaoDoToken()`: monta a lista
de paredes da mesa, pede a `LinhaDeVisao` as células visíveis, e insere
só as que ainda não existem em `mesa_fog_celulas` -- mesmo padrão
diff-then-insert que `aplicarRetanguloFog()` já usava, necessário
porque a tabela tem `unique(mesa_id, cel_x, cel_y)` (inserir uma célula
já revelada de novo estouraria a constraint).

**Zero mudança em JS/blade.** `TokenMovido` (já disparado) e
`FogAtualizada` (disparado por `avisarFogAtualizada()`, chamado quando
alguma célula nova é revelada) já forçam os outros navegadores a
re-renderizar via os listeners vazios já existentes -- `render()` já
recalcula `$fogRevelado` do banco a cada render, sem saber nem precisar
saber quem revelou o quê.

**Achado durante a verificação visual (não é bug da lógica nova, é o
mesmo problema pré-existente já documentado 3x nesta sessão -- ver
entradas "parede is not defined"/"desenho is not defined"):** a
PRIMEIRA revelação automática de um jogador (o salto de 0 pra ~100+
células reveladas de uma vez, bem maior que uma pincelada manual do
mestre que normalmente revela poucas células por vez) as vezes deixa a
tela do jogador presa mostrando a névoa toda preta, com o console
acusando "faixa is not defined" -- mesmo tipo de falha de reconciliação
do `x-for` do Alpine durante o morph do Livewire, só que mais visível
aqui porque a lista de células ocultas muda de tamanho de um jeito bem
mais drástico de uma vez. Confirmado com precisão que é só um problema
de renderização, não de dado: a query no banco sempre mostra as
células certas reveladas (paredes bloqueando exatamente onde deveriam);
um F5 na página mostra tudo certo imediatamente; e o PRÓXIMO movimento
do token (mesmo um pequeno) sempre corrige a tela sozinha, sem erro
nenhum no console dessa vez. Não corrigido nesta rodada -- consertar a
causa raiz exigiria reescrever a lista de células ocultas de Alpine
`x-for` pra Blade `@foreach` (mesmo remédio já aplicado aos desenhos),
mas essa lista depende de posição/zoom da câmera ao vivo, que só existe
no JS do cliente, nunca chega no servidor -- não dá pra fazer o mesmo
truque sem repensar a arquitetura inteira da névoa. Ficou registrado
aqui pra não ser confundido com regressão numa auditoria futura.

**Verificação:** `php artisan test` -- 395 passed (1040 assertions), 6
testes novos em `tests/Feature/LinhaDeVisaoTest.php` (geometria pura:
raio inclui/exclui por distância, parede bloqueia, parede fora do
caminho não bloqueia, parede diagonal bloqueia diagonal, própria célula
sempre visível, raio zero só revela a própria célula) e 6 testes novos
em `SessoesCampanhaTest.php` (jogador revela a área ao mover, parede
bloqueia só a célula certa, mestre nunca aciona reveal automático,
névoa desativada não revela nada, mesa `sem_grid` não revela nada,
mover pra área já totalmente revelada não estoura a unique constraint).
Verificado também na prática com Playwright: parede desenhada
separando duas "salas", jogador move o token pra perto da parede do
lado de dentro -- confirmado direto no banco que ZERO células do outro
lado da parede foram reveladas, mesmo estando bem dentro do raio de
visão.

---

## 2026-09-17 -- Mostrar quantas casas o token andou durante o arraste

Usuário pediu um indicador de distância enquanto arrasta um token --
mesma necessidade prática de "quantos quadrados eu andei" que jogadores
de mesa costumam contar na mão.

**Reaproveitado 100% o `formatarTamanho()` que a régua já tinha** (ver
entrada "Cone menos largo..." acima) -- mesma formatação "N quadrados"/
"N hexágonos"/"N m" conforme `grid_tipo` da mesa, sem duplicar lógica
nenhuma. A única peça nova é saber de ONDE o token partiu: `iniciarArraste()`
ganhou 2 parâmetros (`worldX`, `worldY` -- posição de mundo salva do
token, injetada pelo Blade igual `{{ $token->pos_x }}`/`{{ $token->pos_y }}`
já eram passados pra `estiloToken()`), guardados em
`arrasteInicioMundo`. Um novo método `distanciaArrasteAtual()` mede a
distância euclidiana em unidades de mundo entre essa posição inicial e
a posição ATUAL do arraste (`posicoesLocais[arrastando]`, já existente)
-- e um `<template x-if>` novo (não `x-show`, aprendendo do bug já
documentado de `x-show`+`:style` no mesmo elemento) mostra essa
distância formatada, ancorado embaixo do token, só enquanto
`arrastando !== null` e o arraste já andou de verdade (não um clique
parado).

**Decisão de design:** distância em linha reta (mesmo critério que a
régua já usa pra círculo/linha/cone), não "número de passos de grade"
com alguma regra de diagonal específica de sistema -- generalizaria mal
entre sistemas d20 diferentes (5e conta diagonal como 1 passo, outras
edições/sistemas contam diferente); reta é a mesma aproximação já
aceita e testada na régua.

**Verificação:** `php artisan test` -- 395 passed (1040 assertions),
sem teste novo (mudança pura de JS/Alpine no cliente, nenhum método
Livewire tocado). Testado com Playwright: arrastar um token 3 casas
mostra "3 quadrados" ao vivo; um arraste diagonal de 3+4 mostra "5
quadrados" (triângulo 3-4-5, confirma a distância euclidiana calculada
certa); rótulo some assim que solta o token.

---

## 2026-09-17 -- Linha de rastro do arraste + confirmação da rotulagem hexagonal

Usuário pediu, em cima do indicador de distância acima: (1) uma linha
ligando de onde o token estava pra onde ele está indo durante o
arraste, pra dar noção visual de onde começou a andar; (2) confirmar
que o rótulo escreve "hexágonos" (não "quadrados") numa mesa hexagonal
-- essa parte já tinha sido implementada junto do indicador de
distância (mesmo `formatarTamanho()` compartilhado com a régua), mas
nunca tinha sido verificada visualmente numa mesa hexagonal de
verdade, só numa quadrada.

**Linha de rastro:** reaproveita `estiloParede()` (mesma barrinha fina
rotacionada que já desenha parede e a régua tipo "linha") ligando
`arrasteInicioMundo` (posição salva de onde o token partiu, guardada na
entrada anterior) até `posicoesLocais[arrastando]` (posição ao vivo do
arraste). `<template x-if>` com a MESMA condição do rótulo de
distância (`distanciaArrasteAtual() !== null`) -- aparece e some
exatamente junto, sem estado novo nenhum. Cor `bg-accent/50`,
translúcida, z-[9] (acima da névoa/régua, abaixo do próprio token) pra
não competir visualmente com nada mais na mesa.

**Rotulagem hexagonal confirmada, não um bug novo:** testado de
verdade com Playwright numa mesa `grid_tipo=hexagonal` -- arraste
diagonal de mesma distância (3+4, raiz de 4.5) mostrou corretamente
"4.5 hexágonos", igual ao "4.5 quadrados" já visto na mesa quadrada.
Não precisou de nenhuma mudança de código -- só a verificação visual
que faltava.

**Verificação:** `php artisan test` -- 395 passed (1040 assertions),
sem teste novo (mudança pura de JS/Alpine). Testado com Playwright em
mesa quadrada E hexagonal: linha de rastro aparece ligando origem até
o token durante o arraste, some ao soltar junto com o rótulo de
distância; rótulo confirmado dizendo "hexágonos" na mesa hexagonal.

---

## 2026-09-17 -- Névoa hexagonal fundida em faixas (performance) + limite visual de tamanho da mesa

Usuário reportou que dar zoom out numa mesa hexagonal pra ver mais do
mapa travava a tela, e pediu de volta a opção de limitar a mesa a uma
largura/altura (existia antes de a mesa virar um plano infinito,
removida na migration `2026_09_10_130000_mesa_virtual_infinita.php`).
Confirmado com o usuário antes de implementar (pergunta feita): o
limite é só uma referência VISUAL -- um contorno marcando onde o mapa
deveria acabar, sem travar token nem câmera, que continuam podendo
passar dele (mantém a mesa genuinamente infinita por baixo).

**Causa raiz da trava confirmada:** já era uma limitação DOCUMENTADA e
aceita (comentário em `celulasFogOcultas()`) -- a grade QUADRADA já
fundia cada sequência horizontal contígua de células ocultas numa
`<div>` só ("faixa"), mas a HEXAGONAL nunca ganhou essa otimização,
desenhando 1 `<div>` por célula oculta sempre. Com zoom bem aberto isso
vira a mesma explosão de milhares de elementos que motivou a fusão da
grade quadrada originalmente -- o "aceitável" documentado não se
sustentou na prática.

**Corrigido -- mesmo algoritmo de fusão da grade quadrada, adaptado pra
hexágono:** `celulasFogOcultas()` (ramo hexagonal) agora detecta
sequências contíguas de colunas ocultas em cada linha (mesmo loop
"abre/fecha faixa quando `oculta` muda de valor" que a grade quadrada
já usava, só copiado pro contexto de linha hexagonal). Nova função
`estiloFaixaHexFundida(colInicio, largura, row)` desenha o contorno de
N hexágonos "pointy-top" grudados na mesma linha como UM polígono só:
zigue-zague no topo/base (cada hexágono contribui seu vértice de topo +
superior-direito, que já É o mesmo ponto que o superior-esquerdo do
próximo -- hexágonos grudados na mesma linha compartilham vértice exato
onde se tocam) e ponta reta nas duas extremidades. Generaliza a fórmula
de 6 vértices de 1 hexágono só (`estiloCelulaHexPos`) -- degenera
exatamente pros mesmos 6 pontos, na mesma ordem, quando a faixa tem
largura 1 (conferido à mão antes de implementar).

**Limite visual de largura/altura:** nova migration
`add_largura_altura_a_mesas_virtuais.php` -- `largura`/`altura`
NULÁVEIS em `mesas_virtuais` (em CÉLULAS, unidade de mundo de sempre --
diferente do sistema antigo removido, que era percentual 0-100%).
Painel "Layout" ganhou 2 campos opcionais; `salvarLayout()` grava
`null` quando vazios/zero (sem limite, comportamento padrão preservado
pra toda mesa existente). Nova função `estiloLimiteMapa(largura,
altura)` desenha um retângulo tracejado de `(0,0)` até `(largura,
altura)` -- mesmo padrão de `estiloParede()`/`pontoTelaParede()` (canto
absoluto, sem `-translate`, já que é um retângulo alinhado aos eixos).
Renderizado só quando ambos definidos, `z-[2]` (abaixo de paredes/
névoa), funciona em qualquer `grid_tipo` inclusive `sem_grid`.

**Verificação:** `php artisan test` -- 398 passed (1047 assertions), 3
testes novos (`salvarLayout` grava largura/altura; limpa quando vazias;
mover token muito além do limite continua funcionando normalmente --
regressão explícita da decisão "só visual", guarda contra alguém
"consertar" isso sem querer no futuro). Fusão hexagonal é geometria
pura de cliente, sem teste Pest possível -- verificado com Playwright:
numa mesa hexagonal com névoa ativa e só 1 célula revelada, zoom no
mínimo (20%) cobrindo a tela inteira gerou exatamente **68 `<div>`**
(faixas fundidas, uma delas fundindo 58 hexágonos) em vez de uma
célula-a-célula que teria sido milhares nesse mesmo viewport -- e o
resultado visual ficou perfeito em 2 níveis de zoom (100% e 20%), sem
nenhum buraco nem sobreposição entre faixas vizinhas, com a célula
revelada aparecendo corretamente em meio às faixas ocultas. Contorno de
limite (largura=25, altura=15) confirmado visível nos dois zooms, e
token/câmera continuaram livres de qualquer trava.

---

## 2026-09-17 -- Revelação automática de visão numa mesa hexagonal formava um círculo torto, não regular

Usuário reportou que a revelação automática de névoa (jogador move o
próprio token, ver entrada "Revelação automática de névoa..." acima)
não formava um círculo regular numa mesa hexagonal.

**Causa raiz:** `App\Support\LinhaDeVisao::celulasVisiveis()` sempre
tratava o índice `(x, y)` de uma célula de névoa candidata como um
quadrado de 1 unidade de mundo (`centro = (x+0.5, y+0.5)`) -- correto
pra `grid_tipo=quadrado`, mas ERRADO pra `grid_tipo=hexagonal`, onde
`(x, y)` é o ÍNDICE hexagonal "odd-r" (linha ímpar deslocada meia
célula, espaçamento vertical `sqrt(3)/2`, não `1.0` -- mesmo esquema de
`hexIndiceParaMundo()` no Alpine e `MesaVirtual::celulaHexagonal()` no
PHP). Calcular a distância até o centro ERRADO da célula faz o "círculo"
de alcance ficar sistematicamente esticado/torto -- pior quanto mais
longe da origem, porque o erro de altura de linha (quadrado assume 1.0,
hexágono é ~0.866) acumula célula a célula. O docblock da própria
classe, escrito na rodada anterior, já estava errado ("mesa_fog_celulas
trabalha em quadrados... independente do grid_tipo") -- nunca foi
testado contra uma mesa hexagonal de verdade na rodada em que foi
criada (só testado com `grid_tipo` padrão, que é `quadrado`).

**Corrigido:** `celulasVisiveis()` ganhou um parâmetro `$gridTipo`
obrigatório e virou um dispatcher pra 2 métodos protegidos --
`celulasVisiveisQuadrado()` (lógica antiga, inalterada) e
`celulasVisiveisHexagonal()` (novo): mesmo range de linhas via
`ESPACAMENTO_LINHA_HEX`, mesmo deslocamento de coluna por linha ímpar,
mesmo cálculo de centro que `MesaVirtual::celulaHexagonal()`/
`hexIndiceParaMundo()` já usam -- agora as 3 implementações (Alpine,
PHP de posicionamento de token, PHP de linha de visão) concordam entre
si. `MesaVirtualBoard::revelarVisaoDoToken()` passa `$mesa->grid_tipo`
adiante.

**Verificação:** `php artisan test` -- 403 passed (1054 assertions), 5
testes novos: 4 em `LinhaDeVisaoTest.php` testando o ramo hexagonal
isoladamente (destaque: um teste que só passa calculando o centro
hexagonal de verdade -- com raio 2.8, uma célula a distância real
`sqrt(7)≈2.6458` fica DENTRO, mas a mesma célula tratada como quadrado
teria distância `2.9226`, FORA -- prova direta de que o bug antigo
teria falhado nesse teste) e 1 em `SessoesCampanhaTest.php` confirmando
que `moverToken()` liga tudo certo numa mesa hexagonal de verdade.
Verificado também medindo direto no banco: mesa hexagonal, jogador move
o token, todas as 241 células reveladas ficam entre distância 0 e
EXATAMENTE 8.0 (o raio configurado) quando medidas com a posição
hexagonal real -- nenhuma além do raio, confirmando círculo perfeito.
Print conferido (visão do mestre, com contraste melhor) mostrando um
círculo/octógono hexagonal genuinamente regular e simétrico ao redor do
token, sem esticamento nem serrilhado.

---

## 2026-09-17 -- Botão direito do mouse move a câmera mesmo com uma ferramenta selecionada

Usuário pediu: com uma ferramenta ativa (Régua, Desenhar, Paredes,
Névoa), o botão ESQUERDO do mouse fica ocupado desenhando -- pediu uma
forma de mover a câmera sem precisar desmarcar a ferramenta toda vez.

**Corrigido:** o dispatcher de `@mousedown` do viewport ganhou uma
checagem `$event.button === 2` (botão direito) NA FRENTE de toda a
cadeia de ferramentas -- se for o botão direito, chama
`iniciarPanCamera($event)` direto, ignorando `editandoParedes`/
`editandoFog`/`desenhoFerramenta` por completo (a ferramenta continua
selecionada depois, só não é acionada por esse clique).
`iniciarPanCamera()` já tinha a única guarda que importa aqui (`if
(this.arrastando !== null) return` -- não interrompe um token sendo
arrastado), então não precisou de nenhuma mudança nela. Também
adicionado `@contextmenu.prevent` no viewport -- sem isso, o menu
nativo do navegador (Voltar/Recarregar/Inspecionar) apareceria por cima
da mesa toda vez que o botão direito fosse solto.

**Decisão de design:** botão direito move a câmera SEMPRE, não só
quando uma ferramenta está ativa -- mais simples de explicar ("botão
direito sempre move a câmera") do que uma regra condicional, e não
conflita com nada (botão esquerdo continua fazendo exatamente o que já
fazia em todos os modos).

**Verificação:** `php artisan test` -- 403 passed (1054 assertions),
sem teste novo (mudança pura de Alpine/JS, nenhum estado ou método
Livewire novo). Testado com Playwright: ferramenta "Círculo" da régua
selecionada, arraste com o botão DIREITO -- câmera se move
(`camX`/`camY` mudaram), `desenhoFerramenta` continua `'circulo'`
depois (não foi desmarcada), e ZERO desenhos foram criados no banco
(confirmando que o botão direito não acionou a ferramenta por engano).
Print conferido sem menu de contexto nenhum aparecendo.

---

## 2026-09-17 -- Parede tipo "porta" -- jogador abre se estiver perto, mestre a qualquer momento

Usuário pediu um tipo especial de parede que funciona como porta:
bloqueia visão igual parede comum enquanto fechada, mas pode ser
aberta -- pelo mestre a qualquer momento, ou pelo jogador só se o
token dele estiver perto.

**Banco:** nova migration `add_porta_a_mesa_paredes.php` -- `eh_porta`/
`aberta` (boolean, default false) em `mesa_paredes`. `aberta` só
importa quando `eh_porta=true`; parede comum sempre fica com os dois
em false. Aproveitado pra corrigir o docblock de `MesaParede`, que
desde a rodada da revelação automática de visão dizia (errado) "não
bloqueia line-of-sight" -- toda parede JÁ bloqueia desde aquela
feature; porta é a exceção que pode desligar.

**Criar uma porta:** painel "Paredes" ganhou um toggle "Parede"/"Porta"
(mesmo padrão visual dos pincéis da Névoa), controlando uma nova prop
`desenhandoComoPorta`; `criarParede()` grava `eh_porta` conforme esse
toggle. A prévia do arraste muda de cor (dourado vs. ember) igual a
prévia do retângulo de névoa já muda com `$wire.fogPincel`.

**Abrir/fechar:** novo método `alternarPorta()` -- mestre sempre pode;
jogador só se algum token que ele controla estiver a até
`ALCANCE_PORTA_JOGADOR` (1.5 unidades -- cobre adjacência reta/
diagonal num grid quadrado e célula vizinha num hexagonal) do
segmento da porta, verificado com uma nova função pública
`LinhaDeVisao::distanciaPontoSegmento()` (mesma fórmula clássica que já
existia em JS pra régua tipo "linha", portada pra PHP e exposta como
método reutilizável). `revelarVisaoDoToken()` passou a excluir portas
abertas da lista de bloqueios antes de chamar `LinhaDeVisao::
celulasVisiveis()`.

**Renderização:** `$paredesJson` virou array ASSOCIATIVO (era
posicional `[$id,$x1,...]`) -- mais claro agora que ganhou `ehPorta`/
`aberta`; as 2 únicas `x-for` que liam posicionalmente foram
atualizadas. Parede comum continua dourada; porta fechada fica ember
sólida, aberta vira contorno tracejado (mesmo `<div>`, só troca de
classe Tailwind conforme o estado -- nenhuma mudança na geometria de
`estiloParede()`). Novo botão "Abrir"/"Fechar" no meio do segmento,
SEMPRE visível quando é porta (diferente do marcador de excluir, que só
aparece com o painel Paredes aberto -- jogador nunca tem esse painel),
`z-[4]` (abaixo da névoa, some pra jogador em célula não revelada,
igual a parede em si). Sem checagem de distância no cliente pro
jogador -- clique sempre manda pro servidor, que rejeita se não fizer
sentido; mesma tolerância já aceita em `moverToken()`.

**Achado durante a verificação (bug real, corrigido antes de
terminar):** o botão de abrir/fechar e o marcador de excluir parede
(mestre, painel aberto) ficavam exatamente sobrepostos -- os dois
ancoram no mesmo ponto médio do segmento (`estiloPontoParede()`).
Corrigido com um `translate-y-3` extra só no botão de porta, deslocando
ele pra baixo do marcador circular de excluir.

**Verificação:** `php artisan test` -- 412 passed (1071 assertions), 6
testes novos em `SessoesCampanhaTest.php` (mestre cria porta via
`desenhandoComoPorta`; mestre abre/fecha a qualquer momento; jogador
perto abre; jogador longe não consegue -- estado não muda; alternar
parede comum é rejeitado 422; porta aberta não bloqueia visão automática,
fechada continua bloqueando) e 3 em `LinhaDeVisaoTest.php` pra
`distanciaPontoSegmento()` (sobre o segmento = 0, ao lado = distância
perpendicular, além de uma ponta = distância até a ponta, não reta
infinita). Testado com Playwright: porta desenhada com cor distinta de
parede comum quando fechada; mestre abre de qualquer distância --
confirmado no banco e, após um reload, visualmente com contorno
tracejado e botão trocando pra "Fechar" (mesmo atraso de renderização
já documentado em rodadas anteriores -- o clique em si funciona
imediatamente no servidor, só a atualização visual às vezes espera o
próximo evento reativo ou um reload); jogador com token perto abre a
porta com sucesso (confirmado no banco); jogador longe tentando abrir
resulta no mesmo comportamento padrão do Livewire pra uma ação barrada
(403) que `moverToken()` já tinha -- não foi criado tratamento novo
pra isso, mesma tolerância já aceita.

---

## 2026-09-17 -- Ferramenta "Borracha" no Desenhar + rastro/rótulo do arraste escondidos atrás de token grande

Duas queixas do usuário sobre features desta mesma rodada:

1. No traço livre ("Desenhar"), o rótulo com nome de quem desenhou + um
   "×" pra apagar ficava incômodo boiando em cima do próprio traço.
   Usuário pediu uma ferramenta de borracha no lugar.
2. Numa mesa hexagonal, arrastando um token grande (ex: tamanho 4), a
   linha de rastro do arraste (adicionada numa rodada anterior, ver
   "Linha de rastro do arraste..." acima) parecia começar na BORDA do
   token em vez do centro, e o rótulo "N casas" ficava escondido.

**Causa raiz do item 2 (não era um bug de posição, era de z-index):**
o rastro (`z-[9]`) e o rótulo (`z-[11]` mas só com um offset FIXO de
`translate-y-6`) foram desenhados numa rodada em que só se testou com
tokens pequenos (tamanho 1). O ponto de ancoragem (`arrasteInicioMundo`
= `pos_x`/`pos_y` do token, igual ao centro usado por `estiloToken()`)
sempre esteve certo -- o problema é que um token grande (`multiplicador`
2/3/4 em `estiloToken()`) desenha um círculo BEM maior, que:
- fica ACIMA do rastro no z-index (token é `z-10`, chegando a `z-20`
  no hover -- que acontece o tempo todo durante o arraste, já que o
  cursor segue o próprio token), escondendo o trecho inicial da linha
  atrás do próprio disco do token;
- não deixa espaço suficiente pro deslocamento fixo de 24px do rótulo,
  que sobra colado/atrás do próprio círculo.

**Correção:** nova função `raioTokenPx(tamanho)` no x-data (mesma conta
de `base`/`tamanho` que `estiloToken()` já usa) calcula o raio em
pixels do token na escala atual. O rastro e o rótulo agora usam
`z-[25]` (acima de qualquer z-index que o token alcança) e o rótulo
troca o `translate-y-6` fixo por um `margin-top` calculado
(`raioTokenPx(arrastandoTamanho) + 8px`), então a distância sempre
limpa a borda do token, seja ele tamanho 1 ou 4. Ver
[mesa-virtual-board.blade.php](../resources/views/livewire/mesa-virtual-board.blade.php).

**Ferramenta Borracha (item 1):** o painel "Desenhar" ganhou 2
sub-ferramentas -- "Pincel" (o antigo comportamento, `desenhoFerramenta
= 'livre'`) e "Borracha" (`desenhoFerramenta = 'borracha'`), no mesmo
padrão visual da Régua. O rótulo (nome do autor + "×") foi REMOVIDO só
para traços `tipo=livre` -- as formas de régua (linha/cone/círculo)
mantiveram o rótulo normal, porque ali ele também mostra a contagem de
"atingidos", informação que não faz sentido tirar.

A borracha reaproveita todo o pipeline existente
(`iniciarDesenhoForma`/`atualizarDesenhoForma`/`finalizarDesenhoForma`)
em vez de criar um caminho novo: com `ferramenta==='borracha'`, cada
mousedown/mousemove chama uma nova função `tentarApagarEm(x, y)`, que
apaga o traço `livre` INTEIRO que o cursor tocar (não recorta um
pedaço do traço -- exigiria editar o array de pontos salvo, bem mais
complexo pra um ganho que o usuário não pediu). `finalizarDesenhoForma`
não precisou de nenhum branch novo: como `'borracha'` não bate em
nenhum `else if` existente, `dados` continua `null` e a função só
limpa o estado, sem criar nada.

`tentarApagarEm` só tenta apagar (chama `$wire.call('removerDesenho',
...)`) um traço que o usuário TEM permissão de apagar -- reaproveita a
mesma regra do servidor (`autor_user_id === Auth::id() || papel ===
'mestre'`, já coberta por testes em `removerDesenho()`), verificada no
cliente com 2 constantes novas no x-data (`meuUserId`, `souMestre`,
ambas fixas por sessão, preenchidas uma vez a partir de Blade). Sem
essa checagem, arrastar a borracha por cima do traço de outra pessoa
dispararia uma rejeição 403 a cada evento de mousemove -- pior que o
"clique isolado barrado" já tolerado em outras features, porque aqui
seriam VÁRIAS rejeições por segundo durante o arraste.

**Verificação:** `php artisan test` -- 412 passed (1071 assertions,
sem teste novo em PHP -- mudança inteira ficou no Blade/Alpine, a
autorização de `removerDesenho()` já estava coberta). Playwright: token
tamanho 4 arrastado numa mesa hexagonal -- rastro cruza visivelmente
por cima do disco do token (antes ficava escondido) e o rótulo
"N hexágonos" aparece limpo, abaixo da borda do token; traço livre
desenhado sem nenhum "×"/nome flutuando; ferramenta Borracha arrastada
sobre o traço remove ele (confirmado ausente no DOM E na tabela
`mesa_desenhos` depois, repetido 3x pra garantir que não era
coincidência). Detalhe encontrado SÓ no script de teste, não no app:
trocar de "Pincel" pra "Borracha" muda a altura do painel (esconde o
toggle "Some sozinho"/"Manter marcado", que não faz sentido pra
borracha), deslocando a mesa ~40px na tela -- o script inicial reusava
coordenadas de página antigas e por isso errava o alvo; corrigido
recalculando a posição a cada troca de ferramenta. Não é um bug do
app, só do script de verificação.

---

## 2026-09-17 -- Parede tipo "janela" -- nunca bloqueia visão

Usuário perguntou se seria viável um tipo de parede "janela", como
extensão natural da porta (rodada anterior, ver "Parede tipo
'porta'..." acima). Diferente da porta, janela não tem estado
aberta/fechada -- nasce e fica pra sempre transparente pra linha de
visão, só visualmente distinta de uma parede comum no mapa (nenhuma
parede bloqueia MOVIMENTO neste projeto, só visão -- então "janela"
aqui é só "nunca bloqueia visão", não precisa de nenhuma lógica de
colisão que não existia antes).

**Banco:** nova migration `add_janela_a_mesa_paredes.php` -- `eh_janela`
(boolean, default false) em `mesa_paredes`, mutuamente exclusiva com
`eh_porta` (garantido pela UI que cria o segmento, não por constraint
de banco). `MesaParede::$fillable`/`casts()` e o docblock atualizados.

**Criar uma janela:** painel "Paredes" ganhou um 3º botão (Parede/
Porta/Janela). `revelarVisaoDoToken()` passou a excluir TANTO porta
aberta QUANTO qualquer janela da lista de bloqueios antes de chamar
`LinhaDeVisao::celulasVisiveis()`. `alternarPorta()` numa janela
continua rejeitando com 422 (mesma checagem `abort_unless($parede->
eh_porta, ...)` de antes -- não precisou de nenhuma mudança, já que
janela nunca tem `eh_porta=true`).

**Renderização:** `$paredesJson` ganhou `ehJanela`; parede comum
continua dourada, porta como já era, janela vira um traço azulado
(cor `lore` do tema) tracejado -- sempre no mesmo estilo, sem variação
de estado (diferente da porta, que muda de cor conforme aberta/
fechada). Sem botão de interação nenhum (diferente do botão Abrir/
Fechar da porta): não há nada pra clicar numa janela, ela só existe.

**Bug real encontrado testando esta feature (corrigido antes de
terminar):** os 3 botões do painel (Parede/Porta/Janela) inicialmente
mudavam de tipo com `wire:click="$set('desenhandoComoPorta', x);
$set('desenhandoComoJanela', y)"` -- 2 chamadas de `$set()` encadeadas
com `;` no mesmo `wire:click`. Na prática, a SEGUNDA chamada da cadeia
nem sempre tinha efeito: voltar de "Janela" pra "Parede" deixava
`desenhandoComoJanela` "grudado" em `true`, e a próxima parede
desenhada saía como janela por engano, mesmo com o botão "Parede"
selecionado. Corrigido trocando os 3 botões por um método único,
`selecionarTipoDeParede(string $tipo)`, que sempre liga exatamente 1
dos 2 flags e desliga o outro -- mais robusto que confiar em múltiplas
chamadas encadeadas de `$set()` num só `wire:click`.

**Verificação:** `php artisan test` -- 416 passed (1081 assertions), 4
testes novos em `SessoesCampanhaTest.php` (mestre cria janela via
`desenhandoComoJanela`; janela nunca bloqueia a revelação automática de
visão, sem precisar de `alternarPorta`; `alternarPorta` numa janela é
rejeitado com 422; `selecionarTipoDeParede` alterna entre os 3 tipos
sem deixar 2 flags ligados juntos -- teste que teria pego o bug do
`$set()` encadeado se já existisse antes). Playwright: as 3 paredes
(comum/porta/janela) desenhadas lado a lado mostram cores/estilos
distintos na mesma tela -- achado e confirmado o bug do `$set()`
encadeado justamente aqui (a 2ª parede desenhada, que devia ser comum,
saía com `eh_janela=1` no banco), e confirmado corrigido depois
(3 paredes com os 3 tipos corretos no banco).

---

## 2026-09-17 -- Estruturas -- pedaços de mapa reutilizáveis, carimbados num ponto da mesa

Usuário pediu uma "aba de estruturas": paredes/portas prontas, feitas
uma vez, pra puxar/carimbar em qualquer mesa depois -- diferente de
`MesaLayout` ("Carregar Mapa"), que troca o mapa INTEIRO (fundo, grade,
TODAS as paredes, salas de névoa) de uma vez, uma Estrutura é só um
punhadinho de segmentos ADICIONADO num ponto escolhido, sem apagar nada
do que já existe, e pode ser usada várias vezes (inclusive na mesma
mesa). Perguntado ao usuário como preferia criar uma estrutura nova
(editor em branco dedicado vs. selecionar/laçar paredes já desenhadas
numa mesa em sessão) e se deveria ser compartilhável desde já -- optou
por editor em branco dedicado + compartilhável desde o início (mesmo
padrão de "Explorar Layouts" que `MesaLayout` já tinha).

**Por que um sistema PARALELO a `MesaLayout`, não uma extensão dele:**
`MesaLayout`/`LayoutEditor` já são exatamente o "editor em branco
dedicado" que o usuário pediu -- mas carregam fundo de imagem e salas
de névoa, que não fazem sentido pra um pedacinho de mapa solto, e a
única operação que `MesaLayout` sabe fazer numa mesa de sessão é
SUBSTITUIR tudo (`carregarLayoutSalvo()`). Misturar os dois conceitos
(mapa completo vs. fragmento aditivo) no mesmo modelo/UI confundiria
"Explorar Layouts" com "Explorar Estruturas" mostrando coisas com
propósitos bem diferentes juntas. Optado por duplicar o ESQUELETO
(Controller/Editor/rotas/views, o `LayoutController`/`LayoutEditor` já
eram um blueprint pronto) com um modelo de dados novo e mais simples.

**Banco:** 2 tabelas novas, mesmo padrão de `mesa_layouts`/
`mesa_layout_paredes`: `estruturas` (mestre_id, nome, descricao,
grid_tipo, publico) e `estrutura_paredes` (estrutura_id, x1..y2,
eh_porta, eh_janela -- coordenadas RELATIVAS a uma origem (0,0); sem
`aberta`, que é estado de jogo em andamento, não faz parte do molde
salvo -- uma porta carimbada sempre nasce fechada). `App\Models\
Estrutura`/`EstruturaParede` espelham `MesaLayout`/`MesaLayoutParede`;
`Mestre::estruturas()` novo, ao lado de `mesaLayouts()`.

**CRUD solto (fora de sessão):** `Mestre\EstruturaController` (index/
explorar/create/store/edit/destroy) + rotas `mestre.estruturas.*` +
views `mestre/estruturas/*.blade.php` -- cópia quase 1:1 de
`LayoutController`/`mestre/layouts/*.blade.php`, trocando "layout" por
"estrutura" e removendo tudo relacionado a imagem de fundo. Nav ganhou
"Minhas Estruturas"/"Explorar Estruturas" ao lado de "Meus Layouts"/
"Explorar Layouts".

**`EstruturaEditor`** (`app/Livewire/Mestre/EstruturaEditor.php` +
`livewire/mestre/estrutura-editor.blade.php`) -- versão AINDA mais
simples que `LayoutEditor`: sem upload de fundo, sem ferramenta "sala"
(`celulasSelecionadas`/grupos). A parte de desenhar parede foi PORTADA
de `mesa-virtual-board.blade.php` (não do `LayoutEditor`, que usa só
`Math.round()` cru pras pontas) -- incluindo `verticeHexMaisProximo()`/
`pontoParedeGenerico()`, pra uma estrutura desenhada com grade
hexagonal encaixar direito nos vértices do hexágono, não no canto de um
quadrado inexistente. Ganhou o mesmo toggle Parede/Porta/Janela de 3
botões que `MesaVirtualBoard` tem, com `selecionarTipoDeParede()`
idêntico (ver função abaixo).

**Carimbar numa mesa de sessão** -- `MesaVirtualBoard::
posicionarEstrutura(estruturaId, px, py)`: carrega a Estrutura (própria
OU pública de outro mestre, mesma checagem `where(mestre_id=X OR
publico=true)->findOrFail()` que `carregarLayoutSalvo()` já usa) e
cria 1 `MesaParede` NOVO por segmento dela, cada um deslocado por
`(px, py)` -- x1+px, y1+py, x2+px, y2+py -- preservando eh_porta/
eh_janela (sempre com `aberta=false` de fábrica). NUNCA apaga nada;
pode ser chamado várias vezes (inclusive com a mesma estrutura), cada
carimbo é 100% aditivo.

**UI de carimbar:** novo botão "Estruturas" (ao lado de "Carregar
Mapa") abre um painel listando "Minhas estruturas"/"Comunidade" (mesmo
formato do painel "Carregar Mapa"); clicar "Selecionar" numa delas
ARMA a estrutura -- um novo estado 100% client-side no Alpine
(`estruturaArmada = { id, nome, paredes: [...] }`, o array de segmentos
relativos já vem embutido no botão via `json_encode`, sem round-trip
nenhum) -- e fecha o painel de navegação, trocando por uma barra
"Clique na mesa pra carimbar '{nome}' -- Cancelar". Enquanto armada, o
mousedown/touchstart do tabuleiro ganhou a prioridade MAIS ALTA (antes
até de parede/névoa/régua): um único clique (não precisa arrastar)
calcula o ponto de mundo, encaixa no `pontoParedeGenerico()` (mesmo
encaixe de uma ponta de parede normal) e chama `$wire.posicionarEstrutura()`.

**Prévia fantasma:** `mover()` (o handler de `@mousemove.window`, que já
roda em toda a página) passou a atualizar `estruturaHoverMundo` sempre
que há uma estrutura armada, MESMO sem nenhum botão do mouse
pressionado (só rastreando o cursor) -- um novo `<template x-for>`
desenha cada segmento relativo da estrutura armada deslocado por esse
ponto, com opacidade reduzida, dando a mesma sensação de "objeto
fantasma seguindo o cursor" de jogos de construção, antes de confirmar
o clique.

**Bug real encontrado testando esta feature (corrigido antes de
terminar):** o botão "Selecionar" injetava o nome da estrutura no
`@click` do Alpine com `{!! json_encode(...) !!}` (RAW, sem escapar) em
vez de `{{ json_encode(...) }}` -- diferente de `paredesJson`/
`tokensPosJson`/etc., que sempre usam a forma escapada. `json_encode()`
gera aspas duplas literais na string; sem o escape do Blade
(`htmlspecialchars` vira `&quot;`), essas aspas fecham o atributo
`@click="..."` no meio (mesmo tipo de acidente já documentado várias
vezes nesta rodada pra comentários dentro de `x-data`, só que aqui foi
num atributo comum, fora do x-data) -- o resto da expressão JS
(`, paredes: [...] }; $wire.set(...)`) vazava como HTML solto no botão,
e o Alpine falhava com "Unexpected token '}'" ao tentar avaliar o
`@click` truncado. Corrigido trocando pra `{{ }}` nos dois lugares
(painel "Minhas estruturas" e "Comunidade").

**Verificação:** `php artisan test` -- 430 passed (1130 assertions),
14 testes novos (`EstruturaTest.php`: CRUD completo, autorização,
editor desenha os 3 tipos de segmento, `explorar` respeita público/
privado; `SessoesCampanhaTest.php`: `posicionarEstrutura` desloca cada
segmento corretamente e preserva porta/janela, funciona com estrutura
pública de outro mestre, rejeita (`ModelNotFoundException`) estrutura
privada de outro mestre, jogador não pode carimbar, carimbar a mesma
estrutura 2x soma em vez de substituir). Playwright: criada uma
estrutura com os 3 tipos de segmento (parede/porta/janela) num editor
em branco quadriculado; painel "Estruturas" na mesa de uma sessão lista
a estrutura com a contagem certa de segmentos; prévia fantasma
acompanha o cursor corretamente; clique confirma o carimbo -- os 3
segmentos aparecem no banco com as coordenadas certas (deslocadas pelo
ponto clicado) e os tipos preservados; a exibição na tela sofreu o
mesmo atraso de renderização já documentado várias vezes nesta rodada
pra listas recém-atualizadas (dado sempre correto no banco desde o
primeiro instante, tela às vezes só atualiza no próximo evento reativo
ou reload -- confirmado com um reload da página, mostrando os 3
segmentos com as cores/estilos certos, incluindo o botão "Abrir" da
porta).

**Fora de escopo desta rodada:** editar uma estrutura JÁ carimbada
(virou parede normal da mesa, sem vínculo nenhum de volta pra
Estrutura de origem -- editar/mover depois é feito segmento por
segmento, igual qualquer outra parede); rotação/espelhamento ao
carimbar (sempre na orientação original); apagar uma estrutura não
afeta cópias já carimbadas em mesas (sem referência entre elas depois
do carimbo).

---

## 2026-09-17 -- Abrir porta como jogador não atualizava a revelação de visão na hora

Usuário reportou: jogador abre uma porta perto do token dele, mas o que
fica visível do outro lado só aparecia depois de mover o token de novo.
Causa: `revelarVisaoDoToken()` (rodada anterior, ver "Revelação
automática de névoa..." acima) só era chamada dentro de `moverToken()`
-- `alternarPorta()` só atualizava o campo `aberta` da parede e avisava
o cliente pra redesenhar a parede, sem recalcular NADA de névoa. Abrir
a porta remove um bloqueio de visão exatamente como se o jogador tivesse
"andado" até enxergar mais longe, então devia disparar a mesma
revelação.

**Correção:** `alternarPorta()` agora, quando é o PRÓPRIO jogador quem
abre a porta (não o mestre -- ver abaixo por quê) e a mesa tem
`fog_ativo` com grid (mesmo guard que `moverToken()` já usa), chama
`revelarVisaoDoToken()` pra cada token que esse jogador controla, a
partir da posição ATUAL dele -- sem precisar mover nada. Reaproveita o
método inteiro sem nenhuma mudança nele: como o campo `aberta` já foi
salvo ANTES dessa chamada, `LinhaDeVisao::celulasVisiveis()` já calcula
sem considerar essa porta como bloqueio, exatamente como esperado.

**Por que só quando o JOGADOR abre (não o mestre):** o pedido foi
específico ("quando o JOGADOR abre uma porta") e é o único caso em que
dá pra saber com certeza qual token estava perto o bastante da porta
pra ter disparado a ação (`jogadorPertoDaPorta()` já tinha achado esse
token pra autorizar a abertura). O mestre pode abrir de QUALQUER lugar
do mapa, sem token nenhum necessariamente perto -- não faria sentido
"revelar" a partir de uma posição arbitrária. Mesma linha de
`moverToken()`, que também só revela quando quem move é jogador.

**Fechar de novo não esconde nada:** `revelarVisaoDoToken()` só
ADICIONA célula em `mesa_fog_celulas` (nunca remove) -- fechar a porta
depois de abrir não desfaz a revelação, mesmo comportamento de sempre
(uma vez visto, o jogador "lembra" do lugar até o mestre ocultar de
novo manualmente pelo pincel "Ocultar").

**Verificação:** `php artisan test` -- 433 passed (1138 assertions), 3
testes novos em `SessoesCampanhaTest.php` (abrir a porta já revela a
célula do outro lado SEM chamar `moverToken` depois; fechar de novo não
esconde o que já foi revelado; mestre abrindo a mesma porta NÃO
dispara revelação nenhuma, já que não há um token de jogador
necessariamente envolvido). Playwright: mesa com névoa ativa, jogador
com token a 0.5 unidade de uma porta fechada, área além dela (bem fora
do alcance revelado) -- antes de abrir, tudo preto além do próprio
token; clique em "Abrir" confirmado no banco (porta `aberta=true` +
~200 células novas em `mesa_fog_celulas`, incluindo bem além da porta);
a tela em si sofreu o mesmo atraso de renderização já documentado
várias vezes nesta rodada pra atualizações reativas (dado sempre
correto no banco desde o primeiro instante -- confirmado com um reload
da página, mostrando a névoa já recuada e o botão da porta trocado pra
"Fechar").

---

## 2026-09-17 -- Visão vazava pela QUINA de uma parede/porta fechada (raio diagonal)

Usuário reportou, testando a feature de porta: fechou a porta, pediu
pro mestre ocultar de novo a área do outro lado, e mesmo assim o
jogador conseguia revelar aquela área de novo -- com o token do lado
de CÁ da porta (fechada), não do lado de lá. Pra investigar sem
adivinhar, testei `LinhaDeVisao::celulasVisiveis()` isolada com uma
sala fechada nos 4 lados (só a porta como abertura) e confirmei o
vazamento -- perguntei ao usuário se a sala dele estava mesmo fechada
nos 4 lados (não só a porta solta, sem parede nenhuma ao redor) antes
de seguir, pra não caçar bug de código onde na verdade seria só uma
sala mal desenhada; confirmou que sim, sala fechada de verdade.

**Causa raiz:** `segmentosSeCruzam()` usa o teste clássico de
cruzamento de segmentos por orientação de 3 pontos, que considera
cruzamento só o caso PRÓPRIO -- um ponto tocando exatamente EM CIMA do
outro segmento (incluindo bem na ponta dele) contava como "não
bloqueado" (documentado no código como simplificação aceita, igual
outras simplificações já existentes no projeto). Só que isso importa
de verdade aqui, ao contrário de um cruzamento genérico qualquer: toda
parede/porta encaixa num canto de coordenada INTEIRA da grade (ver
`pontoParedeGenerico()` no Alpine), e a origem (token) quase sempre
fica no CENTRO de uma célula, coordenada MEIO-INTEIRA (ex: 3.5, 1.5).
Um raio DIAGONAL (deslocamento igual em x e y) entre dois pontos
meio-inteiros cruza uma linha de grade inteira EXATAMENTE na quina --
ou seja, na ponta de uma parede, não no meio dela. Reproduzido isolado
com uma sala 4x4 fechada + porta de 1 célula: 13 células do lado de
fora apareciam como visíveis com a porta fechada, todas alcançáveis só
por um raio que roçava exatamente a quina da porta ou de uma parede
vizinha.

**Correção:** `segmentosSeCruzam()` ganhou os 4 casos degenerados que
faltavam -- quando um dos 4 pontos tem orientação exatamente zero
(colinear com o outro segmento), agora checa se esse ponto cai DENTRO
da caixa delimitadora do segmento (`noSegmento()`, novo método) e, se
sim, conta como bloqueio também. Pra visão de tabuleiro isso é o
comportamento certo: uma quina sólida bloqueia, não deixa passar um
fiozinho de visão por ela. Comparação usa tolerância `1e-9` (não
igualdade exata de float) por segurança, já que a mesma função também
é usada pelo cálculo hexagonal (espaçamento `sqrt(3)/2`, irracional).

**Verificação:** `php artisan test` -- 436 passed (1141 assertions), 3
testes novos em `LinhaDeVisaoTest.php` (sala fechada 4x4 com porta
fechada não vaza nenhuma célula, nem por raio diagonal na quina -- a
mesma reprodução isolada do bug; a mesma sala com a porta aberta volta
a revelar o outro lado, confirmando que a correção não quebrou o caso
normal; uma parede solta cuja ponta fica exatamente no caminho diagonal
também bloqueia, versão mínima do bug sem a sala em volta). Suite
inteira revalidada sem nenhuma regressão -- a mudança só ENDURECE o
teste de cruzamento (mais casos contam como bloqueio), nunca afrouxa,
então nenhum teste que dependia de "não bloquear" poderia quebrar por
engano.

---

## 2026-09-17 -- Auditoria: criação de Sistema e criação de Personagem pelo jogador

Usuário pediu pra revisar (1) se dá pra melhorar o jeito de criar um
Sistema e (2) se criar personagem na tela do jogador está funcionando
certo. Investigação encontrou 1 inconsistência de UX (não corrigida,
precisa de decisão) e 2 bugs reais (corrigidos).

### (1) ~~"Baseado em" na criação de Sistema não faz o que promete~~ Resolvido em 2026-09-18 (ver entrada abaixo)

`criador/sistemas/create.blade.php` mostra, ao escolher um sistema no
campo "Baseado em": *"Seu sistema vai herdar a estrutura de X como
ponto de partida"*. Isso é falso -- `SistemaController::store()` só
grava `sistema_base_id` como uma referência/rótulo (pra mostrar
"Baseado em: X" depois, ver `explorar-sistemas.blade.php`); NENHUM
Módulo/Campo é copiado. Confirmado lendo `Sistema::modulos()` (só
`hasMany` direto, sem merge com o do sistema base) e buscando
`sistema_base_id` em todo o projeto -- só aparece no Model e no
Controller, nunca em nenhuma lógica de cópia.

Piora a confusão: existe uma feature DIFERENTE que faz cópia de
verdade -- `Livewire\Criador\ImportarConteudoModelo` (embutida em
`criador/sistemas/edit.blade.php`, só aparece quando o sistema ainda
tem 0 módulos), que importa Módulo+Campo de `App\Support\
ModelosDeConteudo` (templates ESTÁTICOS embutidos no próprio app, não
o conteúdo de nenhum sistema de outro criador). Ou seja, hoje existem
2 caminhos de "começar com uma base", sem relação um com o outro, e um
deles (o dropdown "Baseado em") promete algo que não entrega.

Apresentado ao usuário como decisão em aberto -- (a) só corrigir o
texto, ou (b) implementar a cópia de verdade. Usuário escolheu (b) --
ver entrada "Clonagem de estrutura ao criar Sistema 'Baseado em'"
abaixo, mesmo dia.

### (2) Criar personagem via campanha com sistema PRIVADO dava 404

`Jogador\FichaController::store()` sempre validava o sistema escolhido
com `Sistema::publicos()->findOrFail(...)` -- mas um mestre pode
perfeitamente criar uma campanha usando um sistema PRÓPRIO privado
(`Mestre\CampanhaController::create()` já permite: público OU sistema
do próprio criador). A tela "Criar Personagem" (`?campanha_id=X`)
trava corretamente o `<select>` no sistema da campanha (mesmo privado),
mas ao enviar o formulário, `store()` rejeitava esse sistema com 404,
porque não era público -- todo jogador de uma campanha homebrew privada
ficava incapaz de criar personagem pelo fluxo normal.

**Correção:** `store()` agora resolve a campanha (reconfirmando que o
jogador participa dela, mesma checagem de antes) ANTES de validar o
sistema; se o sistema enviado bate exatamente com o da campanha, usa
ele direto (sem checar `publico`) -- fora desse caso (sem campanha, ou
sistema que não bate), continua exigindo `Sistema::publicos()` como
antes. Nenhuma brecha nova: um jogador só ganha acesso ao sistema da
PRÓPRIA campanha (`$jogador->campanhas()->where('campanhas.id', ...)`
já garante isso), nunca a um sistema privado arbitrário de outra
campanha que ele não participa.

**Bug relacionado, mesma tela:** `jogador/personagens/create.blade.php`
escondia o formulário INTEIRO atrás de "Nenhum sistema público
disponível ainda" sempre que `$sistemas` (lista de sistemas públicos,
usada só na escolha LIVRE) vinha vazia -- mesmo vindo de uma campanha
com sistema já determinado (`$campanha` setado), onde `$sistemas` nem
importa. Corrigido: a condição de "esconder tudo" agora também exige
`! $campanha`.

**Verificação:** `php artisan test` -- 438 passed (1150 assertions), 2
testes novos em `ModuloReferenciaEFichaTest.php` (criar personagem via
campanha com sistema privado funciona de ponta a ponta -- GET mostra o
formulário, POST cria a ficha e vincula na campanha; a mesma tela GET
renderiza o formulário mesmo com ZERO sistemas públicos no banco
inteiro, contanto que venha de uma campanha).

---

## 2026-09-18 -- Clonagem de estrutura ao criar Sistema "Baseado em"

Usuário pediu explicitamente a opção (b) da auditoria acima: fazer o
dropdown "Baseado em" cumprir a promessa da tela ("sua estrutura vai
herdar a estrutura de X") de verdade, copiando Módulo+Campo do sistema
escolhido pro novo.

**Nova classe `App\Support\ClonadorDeSistema::clonarEstrutura(Sistema
$base, Sistema $novo)`** -- mesmo espírito de `ModelosDeConteudo::
importar()` (só ESTRUTURA, nenhum `ModuloConteudo` -- catálogo de
verdade, tipo uma criatura ou magia específica, é conteúdo autoral de
cada sistema, não faz sentido herdar só por ter escolhido a mesma
base), só que lendo de um Sistema de VERDADE em vez de um template
estático embutido no app.

**Duas passadas, por causa de 3 referências cruzadas em `Campo`**
(`referencia_modulo_id`, `orcamento_campo_custo_id`,
`dado_combinado_id` -- todas apontam pra OUTRO Modulo/Campo, possíveis
só depois que TUDO já foi clonado):
1. Clona todo Modulo do sistema base, guardando o mapa id-antigo →
   id-novo.
2. Clona todo Campo de cada Modulo, com as 3 colunas de referência
   cruzada zeradas por enquanto (apontariam pra IDs do sistema base,
   que não existem no novo) -- guarda o mapa id-antigo → id-novo
   também.
3. Segunda passada: para cada Campo recém-clonado cujo ORIGINAL tinha
   alguma dessas 3 referências preenchida, faz um `UPDATE` traduzindo
   pelo mapa certo (`referencia_modulo_id` pelo mapa de módulos, as
   outras duas pelo mapa de campos) -- assim um campo tipo "Magias
   Iniciais" (referência) no sistema clonado aponta pro módulo "magias"
   CLONADO, não pro original.

**`SistemaController::store()`** chama `clonarEstrutura()` logo após
criar o Sistema, só quando `sistema_base_id` veio preenchido -- seguro
porque o Sistema novo está SEMPRE vazio nesse momento (acabou de ser
criado), sem risco de duplicar ou misturar com nada. Mensagem de
sucesso passou a informar quantos módulos/campos foram copiados (ex:
`"...criado com sucesso! 2 módulo(s) e 3 campo(s) copiados de
"X"."`), ou a mensagem simples de sempre quando o sistema base não
tinha nenhum módulo. Texto da tela de criação (`"Seu sistema vai
herdar a estrutura de X..."`) não precisou mudar -- agora é verdade.

**Verificação:** `php artisan test` -- 446 passed (1189 assertions), 8
testes novos em `ClonadorDeSistemaTest.php` (clona módulo/campo simples
preservando valores, sem alterar o sistema base; `referencia_modulo_id`
aponta pro módulo clonado, não pro original; `orcamento_campo_custo_id`
e `dado_combinado_id` apontam pro campo clonado; nenhum ModuloConteudo
é copiado, mesmo o sistema base tendo itens de catálogo; clonar de um
sistema sem nenhum módulo não quebra; e 3 testes de ponta a ponta via
`POST criador.sistemas.store` -- clona de verdade com "Baseado em"
preenchido, não clona nada sem ele, mensagem sem contagem quando a base
está vazia). Playwright: criado um sistema público com 2 módulos
(`magias`, `classes` com `papel_catalogo=classe`) incluindo um campo
`tipo=referencia` apontando de "classes" pra "magias"; criado um
segundo sistema "Baseado em" o primeiro -- mensagem de sucesso mostrou
"2 módulo(s) e 3 campo(s) copiados"; tela de editar o módulo "classes"
clonado mostra "Magias Iniciais -- Referência a outro módulo → magias
(múltiplo)", confirmando que a referência foi traduzida pro módulo
CLONADO; "Catálogo de Conteúdo" mostrou "0 items cadastrados",
confirmando que nenhum item foi copiado, só a estrutura.

---

## 2026-09-18 -- Removida a picker "Comece com um Modelo Pronto" (redundante após clonar "Baseado em")

Com `ClonadorDeSistema` (entrada acima) fazendo "Baseado em" clonar
Módulo+Campo de um Sistema de VERDADE, a picker de templates
ESTÁTICOS embutidos no app (`Livewire\Criador\ImportarConteudoModelo`,
só aparecia em `sistemas/edit.blade.php` quando o sistema ainda tinha 0
módulos) virou uma segunda forma de fazer a mesma coisa -- "começar com
uma estrutura pronta" -- só que mais limitada (9 categorias fixas
embutidas no código, sem poder escolher de um sistema publicado por
outro criador). Usuário pediu pra remover.

**Removido:**
- Embed `<livewire:criador.importar-conteudo-modelo>` de
  `sistemas/edit.blade.php`.
- `App\Livewire\Criador\ImportarConteudoModelo` + sua view
  (`livewire/criador/importar-conteudo-modelo.blade.php`).
- `App\Support\ModelosDeConteudo` (as 9 categorias de template
  estático -- raças, magias, classes, antecedentes, itens, condições,
  criaturas, perícias, habilidades).
- `tests/Feature/ImportarConteudoModeloTest.php` e `tests/Feature/
  ModelosDeConteudoTest.php`.

**Não afetado (verificado antes de remover):**
`database/seeders/DndSistemaSeeder.php` -- apesar do conteúdo ser
DELIBERADAMENTE parecido (mesmas 7 categorias), é uma fixture de dev
independente, sem nenhuma referência a `ModelosDeConteudo` no código;
continua funcionando normalmente.

**Verificação:** `php artisan test` -- 432 passed (1149 assertions,
-14 em relação à rodada anterior, exatamente os testes dos 2 arquivos
removidos -- nenhuma outra regressão). Playwright: tela de editar um
sistema recém-criado sem nenhum módulo não mostra mais "Comece com um
Modelo Pronto", layout sem buraco nem espaço sobrando onde a picker
ficava.

---

## 2026-09-18 -- Aviso de consequência ao trocar o TIPO de um campo já usado

Usuário perguntou se hoje dava pra alterar o cadastro de um módulo
depois de já ter criado item de catálogo pra ele, e se não desse, se
dava pra permitir com um aviso da consequência (ex: valor de um campo
número vira texto e o dado se perde).

**Confirmado investigando (a resposta era diferente do que o usuário
supunha):** editar JÁ era permitido -- `CamposManager::salvarEdicao()`
nunca bloqueou trocar `tipo` de um Campo, mesmo com `ModuloConteudo`
ou `FichaCampo` já usando ele (só existia 1 trava, bem mais estreita,
em `validarQuantificavel()`: não deixa alternar o flag `quantificavel`
se já existe `FichaCampo` pro campo). Ou seja, o problema não era
"não dá pra editar", e sim "dá pra editar sem NENHUM aviso da
consequência".

**Consequência de verdade, confirmada lendo `ConteudoController::
montarDataJson()`:** `data_json`/`FichaCampo.valor` são chaveados pelo
ID do Campo (nunca o nome -- renomear já era seguro). Só que o valor
gravado tem o FORMATO do tipo de quando foi salvo (float pra número,
string pra texto, id/lista de ids pra referência...). Mudar o `tipo`
depois NÃO apaga esse valor na hora -- ele fica órfão, com o formato
do tipo ANTIGO. O estrago acontece na PRÓXIMA vez que alguém abre e
salva aquele item/ficha: o formulário, não reconhecendo mais o valor
antigo no widget do tipo NOVO (ex: um float não aparece selecionado
num `<select>` de Lista), manda um valor vazio no lugar dele, apagando
o que existia de vez.

**Implementado -- avisa, nunca bloqueia:** `CamposManager::
dadosAfetadosPelaTrocaDeTipo()` conta quantos registros seriam
afetados, só quando o `<select>` de tipo no formulário de edição está
DIFERENTE do tipo original (`editTipoOriginal`, novo snapshot guardado
em `editar()`): em módulo catálogo, `ModuloConteudo::whereNotNull(
"data_json->{$campoId}")->count()` (testado que a query JSON funciona
certo no SQLite -- ver verificação abaixo); em módulo ficha,
`FichaCampo::where('campo_id', ...)->whereNotNull('valor')->count()`.
0 sempre que a troca não muda o `tipo` (editar nome/obrigatório/etc.
nunca mostra aviso nenhum, mesmo com dado existente).

**UI:** `campos-manager.blade.php` mostra uma faixa de aviso (cor
ember) explicando a consequência em texto claro assim que o `<select>`
de tipo muda pra um valor diferente do original E existe dado
afetado; o botão "Salvar" ganha um `wire:confirm` (mesmo popup nativo
já usado noutras ações destrutivas do app) com a MESMA mensagem,
condicionalmente incluído só quando há risco -- sem risco nenhum, o
botão continua sem confirmação nenhuma, edição normal.

**Bug real encontrado escrevendo a mensagem (corrigido antes de
terminar):** usei `Str::plural('item', $qtd)`/`Str::plural(
'personagem', $qtd)` pra montar o texto -- `Str::plural()` só conhece
regras de inglês, e "item"/"personagem" (terminados em "m") pluralizam
diferente em português ("-ns", não "-ms"): virou "2 items"/"3
personagems" em vez de "2 itens"/"3 personagens". Confirmado com
`Str::plural('item', 2)` retornando literalmente `"items"` num teste
isolado. Corrigido trocando pro plural manual (`$qtd === 1 ? 'item' :
'itens'`), já que não vale a pena configurar um inflector de português
só por causa de 2 palavras neste projeto.

**Verificação:** `php artisan test` -- 437 passed (1160 assertions), 5
testes novos em `ModuloReferenciaEFichaTest.php` (troca de tipo com
item de catálogo preenchido conta certo, ignorando item cujo campo
está vazio; MESMO campo em módulo ficha conta `FichaCampo` de
personagens diferentes; editar só nome/obrigatório sem trocar tipo não
mostra aviso mesmo com dado existente; campo sem NENHUM dado
preenchido em nenhum item não mostra aviso; tela mostra o texto do
aviso reativamente ao trocar o `<select>`; e confirmado que a edição
em si NUNCA é bloqueada -- `assertHasNoErrors()` mesmo com aviso
ativo). Playwright: campo "Peso" (número) com 2 itens de catálogo já
preenchidos -- trocar pra "Texto" mostra a faixa de aviso na hora,
certo ("2 itens do catálogo", plural corrigido); clicar "Salvar"
dispara o `confirm()` nativo do navegador com a mesma mensagem;
aceitando, o tipo é salvo normalmente (`Campo.tipo` vira `texto` no
banco) -- a troca nunca foi bloqueada, só avisada.

---

## 2026-09-18 -- Trocar o tipo de um campo às vezes não salvava (erro invisível, config órfã de outro modo)

Usuário reportou, testando o aviso da entrada acima: a mensagem de
confirmação aparecia, mas depois de confirmar o campo não era salvo.

**Causa raiz -- bug PRÉ-EXISTENTE, não introduzido pelo aviso (só
ficou mais fácil de notar testando a feature nova):** `CamposManager`
guarda várias propriedades "extras" que só fazem sentido pro tipo/modo
ATUAL de um campo (`editModo`, `editFormula`, `editRastreiaAtual`,
`editDadoCombinadoId`, `editOrcamentoMaximo`, etc.). Trocar `editTipo`
no `<select>` NUNCA resetava essas propriedades -- elas continuavam
com o valor de ANTES da troca. Se o campo original era, por exemplo,
`tipo=número, modo=fórmula`, e o usuário trocava só o tipo pra
"Texto" sem tocar em mais nada, `editModo` continuava `'formula'`
mesmo o `<select>` de Modo já não aparecendo mais na tela pra esse
tipo (só existe pra tipo=número). `salvarEdicao()` chama
`validarModoFormula()` incondicionalmente, que rejeita com "Modo
Fórmula só é válido para campos do tipo Número" -- um erro de
validação real, só que preso num campo (`editModo`) cujo `<select>`
já não existe mais na tela pra esse tipo, então NINGUÉM via a
mensagem de erro em lugar nenhum. Mesmo problema, causas equivalentes,
confirmado também em `validarRastreiaAtual()` (campo "Rastreia valor
atual") e `validarDadoCombinado()` (campo "Combinar com outro dado") --
qualquer um desses 3 guards podia disparar silenciosamente dependendo
de qual config extra o campo tinha ANTES da troca de tipo. **E existia
igualzinho no formulário de ADICIONAR campo novo** (`novoTipo`/
`novoModo`/etc.), não só na edição -- confirmado escrevendo um teste
isolado antes de mexer em qualquer código.

**Correção:** dois novos métodos de ciclo de vida do Livewire,
`updatedNovoTipo()` e `updatedEditTipo()` -- chamados AUTOMATICAMENTE
toda vez que `novoTipo`/`editTipo` muda (são `wire:model.live`).
Resetam TODAS as propriedades específicas de tipo/modo pro valor
neutro/padrão (`modo` volta pra `'livre'`, fórmula/orçamento/
referência/rastreia/dado-combinado voltam todos pro estado vazio) --
mesmo espírito de por que um campo RECÉM-criado sempre nasce com
`modo=livre`: cada tipo começa limpo, nunca herda configuração de
outro tipo/modo incompatível. Ortogonal ao aviso de consequência da
entrada anterior (`dadosAfetadosPelaTrocaDeTipo()`) -- aquele avisa
sobre o VALOR já salvo nos itens/fichas; isto evita o PRÓPRIO
salvamento falhar calado por causa de config extra órfã.

**Verificação:** reproduzido ANTES de corrigir com um teste isolado
(`Livewire::test(...)->set('editTipo', 'texto')->call('salvarEdicao')`
num campo `modo=formula`) -- confirmado o erro exato
(`editModo => "Modo Fórmula só é válido..."`) e que o campo
continuava com o tipo antigo no banco. Depois da correção: `php
artisan test` -- 441 passed (1173 assertions), 4 testes novos e
permanentes em `ModuloReferenciaEFichaTest.php` (editar campo
modo=fórmula trocando tipo salva sem erro e reseta modo pra livre;
ADICIONAR campo repetindo a mesma sequência também salva sem erro;
trocar tipo com `rastreia_atual` ligado reseta o flag; trocar tipo com
`dado_combinado_id` preenchido reseta e salva). Playwright: reproduzido
o cenário exato do usuário via chamadas diretas no componente Livewire
do navegador (`window.Livewire.find(...).set('editTipo', 'texto')` +
`.call('salvarEdicao')`) -- confirmado `editModo`/`editFormula`
resetando na hora que o tipo muda, e o campo salvando de verdade no
banco (`tipo=texto, modo=livre, formula=null`) sem nenhum erro.

---

## 2026-09-18 -- Dono de um sistema privado não conseguia criar personagem de teste pra ele

Usuário perguntou por que não conseguia criar personagem no sistema
"Krigers". Investigando: é um sistema PRIVADO (`publico=false`) do
próprio usuário (ele é o `criador_id` dono), sem nenhuma campanha
usando ele ainda.

**Causa:** `Jogador\FichaController::create()`/`store()` só ofereciam
`Sistema::publicos()` na escolha livre de sistema (sem `campanha_id`)
-- mesma regra de "Explorar Layouts" (conteúdo de outro criador só
aparece se ele marcou público), correta pra sistema de OUTRA pessoa,
mas sem exceção nenhuma pro próprio dono. Resultado: o criador de um
sistema homebrew não tinha como criar um personagem de teste pra ele
mesmo sem publicá-lo antes da hora (expondo pra todo mundo) ou criar
uma campanha só pra isso -- mesma classe de bug já corrigida numa
rodada anterior pro caso "personagem via campanha com sistema
privado", só que essa era a mesma limitação no fluxo de criação LIVRE
(sem campanha nenhuma envolvida).

**Correção:** novo método privado `FichaController::
sistemasAcessiveisQuery()` -- sistemas públicos OU sistemas que o
usuário atual pode editar como criador (dono OU colaborador, via
`Criador::sistemaIdsEditaveis()`, já existente). Mesmo raciocínio já
usado em `Mestre\CampanhaController::create()` (mestre cria campanha
com sistema público OU próprio) -- agora replicado pro fluxo de
personagem. `create()` usa pra listar o `<select>`; `store()` usa pra
validar o `sistema_id` enviado (substituindo o `Sistema::publicos()`
antigo, exceto no caminho já existente de campanha com sistema
privado, que continua intacto).

**Cuidado de precedência SQL documentado no código:** a condição
"público OU editável" precisou ficar dentro de 1 `where(fn...)` só --
um `Sistema::where('publico', true)->orWhereIn('id', $ids)` SOLTO,
sem essa closure, quebraria ao combinar com o `->where('id', X)` que
`findOrFail()` adiciona depois em `store()`: "OR" tem precedência
menor que "AND" em SQL, então viraria `publico=1 OR (id IN (...) AND
id=X)` -- aceitando QUALQUER sistema público, ignorando completamente
o id pedido. A closure força o agrupamento certo: `(publico=1 OR id
IN (...)) AND id=X`.

**Verificação:** `php artisan test` -- 444 passed (1185 assertions), 3
testes novos em `ModuloReferenciaEFichaTest.php` (dono de um sistema
privado cria personagem pra ele mesmo, como jogador; colaborador de um
sistema privado também consegue; um criador SEM relação nenhuma com o
sistema continua bloqueado, tanto na listagem quanto tentando enviar o
id direto -- privacidade de sistema alheio preservada). Confirmado
direto no banco de dev: o sistema real "Krigers" (privado, id=26,
dono=usuário que reportou) agora aparece na query de sistemas
acessíveis dele, ao lado dos públicos.

---

## 2026-09-18 -- Discussão: módulo devia ser "molde" pro item? + rótulo "Livre (jogador digita)" enganava em módulo catálogo

Duas conversas em sequência sobre como um Módulo vira Campo/item.

**(1) Usuário perguntou se não seria melhor um módulo (ex: "Classe")
servir só de MOLDE, e o conteúdo de verdade (ex: uma classe
específica) virar item que referencia esse molde, permitindo
"referenciar um atributo em si" (ex: uma Perícia apontar pra qual
Atributo é o dela).** Discutido, não implementado -- usuário pediu pra
não mexer por enquanto. Resumo da resposta: a observação é válida --
confirmado no `DndSistemaSeeder` que uma Perícia como "Furtividade"
hoje referencia seu atributo-chave só via TEXTO SOLTO dentro da
fórmula (`modificador_de_destreza`), não uma referência estruturada;
renomear um Atributo pela UI não atualiza nada automaticamente. Mas a
proposta de reestruturar (Atributo virar módulo-catálogo com item
"parte da ficha automaticamente") exigiria inventar um conceito novo
(item de catálogo incluído sem escolha do jogador) e reescrever
`ResolvedorFormulaCampos` (hoje resolve por NOME PLANO entre todo
Campo `papel=ficha` do sistema, não por instância). Alternativa bem
menor sugerida, não implementada: deixar `Campo::TIPO_REFERENCIA`
apontar também pro próprio Campo de um módulo `papel=ficha` (não só
pra item de módulo `papel=catalogo`), resolvendo a mesma dor de
sincronização sem tocar no motor de fórmula.

**(2) Usuário achou que faltava uma forma de "hardcode" um valor
numérico (ex: Nível de uma Magia = 3, fixo, sem o jogador poder
mudar), já que as opções de modo pareciam ser só Livre/Fórmula/
Tabela.** Investigado: ISSO JÁ EXISTE E JÁ FUNCIONA -- confirmado que
`ConteudoController` (criar/editar item de catálogo) é ação exclusiva
do CRIADOR (`Sistema::podeEditarConteudo()`), e `Jogador\FichaEditor`
só LÊ `ModuloConteudo.data_json` (pra exibir/calcular custo), nunca
escreve nele -- não existe NENHUM caminho de código onde um jogador
edita o valor de um campo de item de catálogo. Ou seja, `modo=livre`
num módulo `papel=catalogo` (ex: "Nível" de uma Magia) já é
exatamente esse "hardcode": o criador digita uma vez ao cadastrar o
item, e fica travado pra sempre do ponto de vista do jogador. O único
problema real era o RÓTULO -- `$modoLabelsTodos['livre']` sempre
mostrava "Livre (jogador digita)", texto escrito pensando em módulo
`papel=ficha` (onde quem digita É o jogador, na própria ficha, podendo
mudar quando quiser) e reaproveitado sem ajuste nenhum pro caso
`papel=catalogo`, onde quem digita é outra pessoa (o criador) e o
resultado é permanente.

**Correção (só o rótulo, nenhum dado/comportamento mudou):**
`campos-manager.blade.php` -- `$modoLabelsTodos['livre']` agora é
condicional a `$modulo->ehCatalogo()`: continua "Livre (jogador
digita)" em módulo ficha, vira "Fixo (você define ao cadastrar o
item)" em módulo catálogo. `modo` no banco continua literalmente
`'livre'` nos dois casos (só o texto exibido no `<select>` muda) --
zero migração, zero mudança de comportamento, só honestidade na
interface sobre quem realmente preenche o valor e se ele pode mudar
depois.

**Verificação:** `php artisan test` -- 444 passed (1185 assertions),
sem nenhuma mudança de contagem (é troca de texto estático, não afeta
lógica nenhuma testável). Playwright: módulo `papel=ficha` continua
mostrando "Livre (jogador digita)"/"Fórmula (calculado)"; módulo
`papel=catalogo` (magias) agora mostra "Fixo (você define ao
cadastrar o item)"/"Fórmula (calculado)"/"Tabela por nível" pro mesmo
campo tipo Número.

---

## Gaps conhecidos (não resolvidos nesta rodada)

Registrado aqui pra não se perder -- são lacunas reais que impedem a
plataforma de suportar um sistema d20 "de verdade" até serem endereçadas.
**Os 7 itens abaixo, encontrados na avaliação de suporte a d20 em geral
(2026-09-12), foram todos resolvidos** -- a lista fica como registro
histórico do que foi encontrado e corrigido, não como lacunas em aberto;
uma PRÓXIMA avaliação (não feita ainda) pode encontrar lacunas novas, que
entram como itens 8+ quando existirem:

1. ~~**Nenhum valor derivado/calculado.**~~ Resolvido em 2026-09-12: valor
   calculado por `Campo.modo=formula` (com comparação e `se()` desde a
   entrada mais recente) e gasto de pontos restrito por
   `Campo.modo=orcamento` (ver as entradas acima). Progressão por nível
   (item 3 abaixo) também resolvida depois -- mas o "orçamento que cresce
   com o nível" especificamente (orcamento_maximo virar uma fórmula, não
   só um inteiro fixo) continua gap à parte, não resolvido ainda.
2. ~~**Conteúdo `visibilidade=campanha` não é considerado na ficha solta.**~~
   Resolvido em 2026-09-12: `FichaEditor::visibilidadesPermitidas()` (ver
   entrada acima) -- basta a ficha ter algum vínculo `campanha_jogadores.
   ficha_id` (não precisou de FK direta em `fichas`; `visibilidade=
   campanha` nunca foi escopada por campanha específica, só por sistema).
3. ~~**Progressão por nível não existe.**~~ Resolvido em 2026-09-12:
   `Campo.modo=tabela` (ver entrada acima) -- um item de catálogo (ex:
   uma Classe) define uma tabela nível→valor, exposta pra fórmulas da
   ficha. Ressalva aceita: não reproduz a tabela COMBINADA de conjurador
   multiclasse específica do D&D 5e -- soma simples por Campo é o padrão
   genérico, exato pra sistemas sem essa regra especial, aproximado pra
   esse caso específico do D&D.
4. ~~**`Ficha::classeAtual()`/`racaAtual()` identificam por nome do
   módulo.**~~ Resolvido em 2026-09-12: `Modulo.papel_catalogo` (ver
   entrada acima) -- marcação explícita `'classe'`/`'raca'`, com a
   convenção de nome como fallback só quando não marcado (sem backfill
   automático nos módulos já existentes).
5. ~~**Sem estado "atual" separado do calculado/máximo.**~~ Resolvido em
   2026-09-12: `Campo.rastreia_atual` + `FichaCampo.valor_atual` (ver
   entrada acima) -- qualquer campo `tipo=numero` de um módulo `papel=
   ficha` pode ter um "atual" gasto/recuperado durante a sessão,
   independente do "máximo" (digitado ou calculado por fórmula).
6. ~~**Ficha do jogador não vira um token na mesa virtual.**~~ Resolvido em
   2026-09-12: `MesaToken::ehPersonagem()` + `MesaVirtualBoard::
   criarToken(novoTokenTipo: 'jogador')` (ver entrada acima) -- o mestre
   coloca o personagem de verdade do jogador na mesa, com atributos lidos
   ao vivo da ficha (nunca copiados) e recursos `rastreia_atual` ajustáveis
   direto no combate.
7. ~~**Inventário sem quantidade nem moeda.**~~ Resolvido em 2026-09-12:
   `Campo.quantificavel` (ver entrada acima) -- um campo `referencia+
   multiplo` pode guardar quantidade por item em vez de só "tem ou não
   tem". "Moeda" deixou de ser considerado gap de verdade nessa mesma
   avaliação -- um `Campo tipo=numero` comum já cobre um recurso fungível,
   ainda mais combinado com `rastreia_atual` do item 5. Orçamento +
   quantidade no MESMO campo continua fora de escopo (limitação aceita,
   ver a entrada acima).

---

## 2026-09-18 -- Seeder dedicado pro sistema "Krigers" (substitui o placeholder "Kriger") + classe Caçador completa

Usuário já tinha cadastrado à mão, pelo Painel do Criador, um sistema
"Krigers" de verdade (id=26 no banco local) com 8 módulos reais
(`magias`, `classes`, `antecedentes`, `itens`, `criaturas`, `pericias`
[papel=ficha], `habilidades`, `Atributos` [papel=ficha]) -- bem mais
completo que o placeholder "Kriger" que o `DatabaseSeeder` cria desde
sempre (só `Modulo`+`ModuloConteudo` com nome solto, sem `Campo`
nenhum: Vindicador/Feiticeiro de Gelo, Kriger/Forasteiro etc.). Pediu
pra inspecionar a estrutura real do Krigers, colocá-la no seeder no
lugar do Kriger, e usar um texto extenso (classe "Caçador" completa,
narrativa + ~50 habilidades nomeadas com Tipo/Gasto/Ação/Alcance/
Duração/Descrição por nível) pra popular os itens do sistema.

**`database/seeders/KrigersSistemaSeeder.php`** (novo, mesmo padrão de
`DndSistemaSeeder`: `moduloFicha()`/`moduloCatalogo()`/`campo()`/
`item()`, tudo `firstOrCreate`/`updateOrCreate`, seguro rodar de novo)
-- replica campo a campo a estrutura real inventariada em `Krigers`
(nomes, tipos, `modo`, `necessario`, `multiplo`, `referencia_modulo_id`
exatamente como estavam) e semeia:
- **classes**: item "Caçador" com `Pontos de Vida`="2d4+Vigor",
  `Pontos de Mana`="5 por Nível.", `Ramificações` com a descrição das
  duas sub-classes (Domador de Feras / Predador), e `Habilidades`
  (referencia+multiplo) apontando pras 52 habilidades abaixo.
- **habilidades**: 52 itens (todos os níveis 1-7 do texto colado, mais
  uma habilidade de ramificação sem nível fixo que o próprio usuário
  marcou "(REVER)" no texto original -- mantido esse aviso na
  descrição, não resolvido por conta própria).

**Decisões em campos ambíguos** (documentadas em comentário no próprio
seeder também):
- `Pontos de Habilidade`/`Maestria`/`Treinamento`/`Estudo` (`modo=
  tabela`) e `Origem de Magias`: o texto colado NÃO tinha esses
  números -- mas o sistema live já tinha esses 4 campos preenchidos
  pelo próprio usuário com progressões reais (balanceamento de
  verdade). Mantidos tal como estavam; **erro cometido e corrigido no
  meio da tarefa**: a primeira versão do seeder esqueceu de incluir
  esses 4 campos no array passado pro `item()`, e como `data_json` é
  substituído por inteiro (não faz merge), rodar o seeder contra o
  sistema live apagou esses valores -- percebido comparando o
  `data_json` antes/depois via tinker, corrigido re-adicionando os
  valores exatos e rodando de novo.
- "Maestrias de Ataques" (tabela de 8 níveis com pontos-para-comprar
  do texto colado, ex: Nível 1 = +3) **não foi mapeada pra nenhum**
  **campo `modo=tabela` existente** -- os 4 campos tabela já tinham
  progressões PRÓPRIAS e diferentes (não relacionadas a essa tabela
  específica), então forçar essa informação em cima de uma delas
  destruiria dado real. Guardada como texto solto dentro da
  `descricao` do item "Caçador" em vez disso.
- Campos `Perícias`(referencia) e `Atributo`(referencia) de `classes`
  apontam pra módulos `papel=ficha` (`pericias`/`Atributos`) -- que não
  têm `ModuloConteudo` pra referenciar (ver discussão "módulo devia ser
  molde?" logo acima nesse arquivo). Ficam vazios/nulos por limitação
  estrutural já conhecida, não por esquecimento. A lista de "Perícias
  treinadas" do texto colado foi parar como texto solto na `descricao`
  em vez do campo de referência, pelo mesmo motivo.
- Tipos de habilidade fora do vocabulário do campo `Tipo`
  (`Passiva`/`Ativa`/`Restrita`) -- "Ativa / Casual", "Ativa
  (Passiva)", "Refino" -- normalizados pro mais próximo (`Ativa` ou
  `Passiva`), com a classificação original preservada como nota no
  início da `descricao` de cada item afetado, pra não perder a
  informação.
- "Requisito: X" de algumas habilidades (ex: "Corte do Caçador" exige
  arma cortante/perfurante) não tem campo próprio -- também vira nota
  no início da `descricao`.

**`database/seeders/DatabaseSeeder.php`**: `$kriger` (sistema "Kriger")
trocado por `$krigers` (sistema "Krigers"), populado via
`(new KrigersSistemaSeeder())->seed($krigers, $criador)` no lugar dos
4 `$criarModulo($kriger, ...)` antigos; a ficha de teste "HIM" que
usava `$kriger->id` passa a usar `$krigers->id`.

**Também rodado uma vez, direto por tinker, contra o sistema `Krigers`
real (id=26) do banco de dev** -- não só o seeder ganhou a estrutura,
o sistema que o usuário já estava usando no Painel do Criador recebeu
as 52 habilidades e o item "Caçador" enriquecido imediatamente (sem
precisar de `migrate:fresh`).

**Verificação:** teste temporário confirmando que o seeder roda sem
erro, cria os 8 módulos, gera as 52 habilidades e liga todas ao
"Caçador" (11 assertions), e que rodar 2x não duplica nada
(`firstOrCreate`/`updateOrCreate`); segundo teste temporário batendo
as páginas reais do Painel do Criador (`GET` nas rotas de índice/edição
de conteúdo) como o criador autenticado, confirmando 200 + texto
esperado na página (nomes de habilidade, "2d4+Vigor"). `php artisan
test` -- 444 passed (1185 assertions) depois de remover os testes
temporários (eram só de verificação, não regressão permanente --
não há comportamento de app novo aqui, só dado semeado).

---

## 2026-09-18 -- Pré-requisito "tipo item" agora aceita item de OUTRO módulo do mesmo sistema

Usuário perguntou se uma Habilidade podia exigir uma Subclasse/
Ramificação específica como pré-requisito (ex: "Companheiro Animal"
só disponível pra quem seguiu "Domador de Feras"). Investigado: o
sistema de Pré-requisitos (`ModuloConteudoPrerequisito`, tipo `item`)
já existe e já é IMPOSTO de verdade -- `ModuloConteudo::
prerequisitoAtendidoPor()` bloqueia `FichaEditor::adicionarConteudo()`
se o pré-requisito não for cumprido -- mas a tela (`ConteudoController::
create()`/`edit()`) só oferecia itens do MESMO módulo do conteúdo
sendo criado (`$modulo->conteudos()`), então uma Habilidade só podia
exigir outra Habilidade, nunca um item de outro módulo (ex: um módulo
"ramificacoes" seria necessário pra modelar Subclasse como item
escolhível, mas mesmo existindo esse módulo a tela não deixaria
escolher um item de lá). A restrição era só da QUERY que monta o
`<select>` -- o model (`prerequisito_conteudo_id` é um `belongsTo
ModuloConteudo` comum) e a regra de validação antiga (`exists:
modulo_conteudos,id`, sem filtro de módulo OU sistema) nunca
impediram isso -- na real, a validação antiga aceitava cegamente
qualquer id de `modulo_conteudos` existente no banco inteiro, de
QUALQUER sistema/criador, só não oferecia essas opções na tela.

**`ConteudoController.php`:**
- `regrasPrerequisitos(Sistema $sistema, ?conteudoAtual)` (assinatura
  mudou, agora recebe `$sistema`) -- troca `exists:modulo_conteudos,id`
  solto por `Rule::exists('modulo_conteudos','id')->whereIn('modulo_id',
  $idsModulosCatalogoDoSistema)`, fechando de vez o buraco de aceitar
  item de sistema alheio (que já existia antes, só nunca era
  explorável pela tela).
- Novo `prerequisitosDisponiveis(Sistema $sistema, ?excluir)` --
  substitui a query antiga de `create()`/`edit()`: busca
  `ModuloConteudo` de QUALQUER módulo `papel=catalogo` do MESMO
  sistema (não só do módulo atual), agrupado por nome do módulo
  (`groupBy` + `sortKeys()`), excluindo o próprio item quando editando.
- `_prerequisitos-input.blade.php`: o `<select>` de "Item do catálogo"
  passa a renderizar `<optgroup>` por módulo (`@foreach ($disponiveis
  as $nomeModulo => $itens)`), já que agora mistura itens de módulos
  diferentes -- sem isso ficaria confuso saber de onde vem cada opção.

Com isso, modelar Subclasse como um módulo catálogo próprio (ex:
"ramificacoes", com um item por subclasse) já habilita a Habilidade
exigi-la como pré-requisito, sem tocar em mais nada -- o bloqueio na
ficha do jogador já funciona hoje pra qualquer `tipo=item`,
independente de módulo. Modelar esse módulo de ramificações em si
NÃO foi feito nesta rodada (usuário só perguntou se dava pra fazer o
requisito cruzar módulo; a criação do módulo "ramificacoes" pro
Krigers fica pra quando ele pedir).

**Verificação:** `tests/Feature/PrerequisitosConteudoTest.php` ganhou
2 testes (pré-requisito de outro módulo do mesmo sistema funciona;
pré-requisito de item de OUTRO sistema é rejeitado na validação) --
`php artisan test` -- 446 passed (1191 assertions), incluindo os 5
testes de pré-requisito já existentes intactos. Conferido também ao
vivo (curl autenticado como o criador do Krigers): a tela de editar a
habilidade "Combate com Duas Armas" (id=75) mostra dois `<optgroup>`
("classes", com "Caçador"; "habilidades", com as outras 51 -- sem o
próprio item, confirmando que a auto-exclusão continua funcionando).

---

## 2026-09-21 -- Módulo ganha `ordem` própria (não é mais alfabética)

Usuário perguntou se o criador conseguia montar o LAYOUT da ficha pra
o jogador já ver uma sequência pensada ao criar o personagem.
Investigado: hoje não existe nenhum controle visual de layout (grid,
largura por campo, seção com título) -- isso seria uma feature grande,
exigindo um modelo de dados novo pra posição/agrupamento e reescrever
o renderizador da ficha. Mas achei um problema bem mais barato de
resolver primeiro: `Modulo` não tinha NENHUMA ordem própria -- toda
listagem (ficha do jogador, catálogo, painel do criador) sempre
exibia por `nome` alfabético (`Ficha::modulosFicha()`, `FichaEditor::
modulosCatalogo()`, `ModulosIndex::modulosQuery()`, todas com
`orderBy('nome')` fixo), sem o criador poder escolher a sequência das
seções da ficha (ex: "Atributos" antes de "Combate"). Diferente de
`Campo`, que já tinha `ordem` desde sempre. Usuário pediu pra fazer só
essa parte agora, deixando o layout visual completo pra depois.

**Migration `add_ordem_a_modulos`:** `modulos.ordem` (unsignedInteger,
default 0) + backfill no próprio `up()` -- cada módulo existente recebe
a ordem alfabética que já era exibida até agora (por sistema), então
ninguém vê os módulos "embaralharem" só por causa da migration.

**`Sistema::modulos()`** (relação) ganhou `->orderBy('ordem')` -- mesmo
padrão que `Modulo::campos()` já usava. Com isso, os `orderBy('nome')`
espalhados em `Ficha::modulosFicha()`, `FichaEditor::modulosCatalogo()`
e `ModulosIndex::modulosQuery()` viraram redundantes e foram
removidos -- a ordenação por `ordem` já vem de graça de qualquer
`$sistema->modulos()`/`$sistema->modulos` em qualquer lugar do app,
sem precisar lembrar de repetir o orderBy em cada consulta nova.

**Criação de módulo recebe a próxima ordem automaticamente**
(`ModuloController::store()`, e os helpers `moduloFicha()`/
`moduloCatalogo()` dos seeders `DndSistemaSeeder`/`KrigersSistemaSeeder`,
e o `$criarModulo` de `DatabaseSeeder`) -- mesmo padrão de
`CamposManager` pro `Campo.ordem` (`max('ordem') + 1`), garantindo que
um sistema recém-seedado já nasce com uma sequência sensata (a ordem
em que os módulos aparecem no código do seeder) em vez de todo mundo
empatado em 0.

**Reordenar (`ModulosIndex::mover()`):** mesma limitação assumida de
`CamposManager::mover()` -- sem drag-and-drop (exigiria SortableJS),
só subir/descer trocando a `ordem` com o vizinho. Só que aqui a
listagem pode estar filtrada (busca/filtro ativo/inativo) -- `mover()`
sempre opera na lista COMPLETA do sistema (`$sistema->modulos()->get()`,
sem `busca`/`filtro`), nunca na lista filtrada exibida na tela, senão
trocar com o "vizinho" de uma busca filtrada moveria o módulo pra
perto de um item que não é realmente adjacente na ordem de verdade. A
view esconde os botões de mover quando `busca`/`filtro` estão ativos,
pelo mesmo motivo -- evita o criador clicar achando que está movendo
um vizinho de verdade.

**`ClonadorDeSistema::clonarEstrutura()`** passa a copiar `ordem` do
módulo do sistema BASE pro módulo clonado (mesmo que já fazia com
`Campo.ordem`) -- sem isso, "Baseado em" perderia o layout do sistema
original.

**Verificação:** 4 testes novos em `ModuloReferenciaEFichaTest.php`
(módulo criado via formulário recebe a próxima ordem; `mover` sobe
trocando com o anterior e a listagem reflete; `mover` não faz nada nos
limites; `Ficha::modulosFicha()` respeita a ordem configurada, não
alfabética) -- `php artisan test` -- 450 passed (1200 assertions).
Migration rodada de verdade no banco de dev: conferido via tinker que
o backfill preservou a ordem alfabética anterior do sistema Krigers
(1=Atributos, 2=Caminhos, 3=antecedentes, ..., 9=pericias); confirmado
ao vivo (curl autenticado) que a tela `/criador/sistemas/26/modulos`
mostra os módulos nessa mesma ordem, com os botões de subir/descer.

Layout visual de verdade (grid, largura por campo, seções com título
dentro de um módulo) continua não implementado -- ver a pergunta
original do usuário; fica pra quando ele pedir essa parte.

---

## 2026-09-22 -- Módulo "só pra mestre" (`visivel_para_jogador`) + painel expandido com todas as infos do item escolhido na ficha

Duas perguntas em sequência, ambas resolvidas nesta rodada.

**(1) Módulo catálogo "mais pra mestre" (ex: Criaturas), que o jogador
quase nunca usa.** Só existia `Modulo.ativo`, que esconde de TODO
MUNDO -- inclusive da mesa virtual do mestre, que é exatamente onde
"Criaturas" É usado (pra criar token de monstro). Investigado antes de
mexer: `MesaVirtualBoard::conteudosDisponiveis()` já busca catálogo por
um caminho TOTALMENTE separado do `FichaEditor` (`Sistema::conteudos()`,
sem filtrar `Modulo.ativo` nem nada de `Modulo`) -- confirmando que dava
pra esconder um módulo só da ficha do jogador sem risco nenhum de
quebrar a tela do mestre.

**`modulos.visivel_para_jogador`** (boolean, default `true` -- todo
módulo já existente continua aparecendo como sempre): migration com
`$attributes` no model pro mesmo gotcha de sempre (Eloquent não relê
default do banco num `create()` que omite a coluna). Consumido só em
`FichaEditor::modulosCatalogo()` (`->where('visivel_para_jogador',
true)`) -- nenhuma outra tela filtra por ele. Só faz sentido em módulo
`papel=catalogo` (esconder as próprias seções de atributos da ficha do
DONO dela não faz sentido nenhum) -- travado em 3 lugares: a UI só
mostra o toggle pra módulo catálogo (`modulos-index.blade.php` e
`modulos/edit.blade.php`, ambos com o mesmo `x-show`/`@if` já usado pra
`papel_catalogo`), `ModulosIndex::alternarVisivelParaJogador()` recusa
mexer num módulo `papel=ficha`, e `ModuloController::update()` força
`true` sempre que o `papel` salvo for `ficha` (cobre o caso de trocar
de catálogo pra ficha com o campo já desmarcado). Toggle rápido na
listagem (`ModulosIndex`) mesmo estilo do badge "Ativo"/"Inativo" já
existente. `ClonadorDeSistema` passa a copiar o valor ao clonar
estrutura, mesmo padrão de `ordem`/`ativo`.

**(2) Ficha só mostrava nome + nível do item escolhido (ex: uma
Habilidade), nada de Tipo/Gasto/Ação/Alcance/Duração nem a
descrição.** Investigado: `$atributosExibiveisPorConteudo`
(FichaEditor) só incluía campos `tipo=numero`/`booleano` -- Tipo (lista)
e Gasto/Ação/Alcance/Duração (texto) ficavam de fora por construção, e
`descricao` nunca era lida em lugar nenhum do lado do jogador. Achado
um atalho e tanto: a tela do Criador (`criador/conteudos/show.blade.php`)
já tinha exatamente essa funcionalidade pronta -- uma partial "somente
leitura" (`criador/conteudos/campo-valor.blade.php`) que sabe formatar
QUALQUER tipo de campo (número, booleano, tabela por nível, referência
resolvendo pro nome do item referenciado, texto/lista/dado como
string), inclusive marcando campo vazio com "— não preenchido —".

**Removido** `$atributosExibiveisPorConteudo` inteiro de `FichaEditor.
php` (a lógica curada de número/booleano) -- **substituído** por um
botão de expandir/recolher por item escolhido (Alpine `x-show`, ícone
gira 90°) que, aberto, mostra a `descricao` do item (se tiver) e reusa
a MESMA partial `criador.conteudos.campo-valor` pra listar TODOS os
campos do módulo dele, sem duplicar lógica de formatação nenhuma.
`FichaEditor::modulosCatalogo()` ganhou `->with('campos')` (o `$modulo`
do loop externo já FICA disponível pra partial, não precisa passar por
`$conteudo->modulo`) -- zero query nova além da que já existia
(`$fichaConteudosPorModulo` já vinha com `with('modulo.campos')`).
Resolução de campo `tipo=referencia` pra nome (dentro da partial) roda
uma query por campo-referência por item expandido -- aceito pelo mesmo
padrão que a tela do Criador já usa pra isso, escala de sobra pro
tamanho de ficha de personagem (não é lista de catálogo inteiro).

**Verificação:** `tests/Feature/ModuloReferenciaEFichaTest.php` -- o
teste antigo do resumo curado foi reescrito pra cobrir o painel novo
(campo texto, campo vazio com placeholder, descrição, tudo no HTML
mesmo com o painel começando fechado -- `assertSee` do Livewire lê o
HTML bruto, não o estado visual do Alpine); mais 4 testes novos pro
`visivel_para_jogador` (escondido some da ficha; nasce `true` por
padrão; trocar pra `papel=ficha` reseta pra `true`; toggle não faz nada
em módulo ficha). `php artisan test` -- 454 passed (1209 assertions).
Conferido ao vivo na ficha real "Nihil" (personagem já existente do
Krigers, com Caçador + 2 habilidades escolhidas): a descrição completa
do Caçador ("...mestre das trilhas...") e os campos Gasto/Ação/
Alcance/Duração das habilidades já vêm no HTML antes mesmo de clicar
expandir; escondido "criaturas" (`visivel_para_jogador=false`) via
tinker, a seção sumiu da ficha do jogador mantendo as outras intactas,
restaurado o valor original depois do teste.

---

## 2026-09-22 -- Input de "nível" ao lado do item escolhido só aparece quando faz sentido

Usuário notou que o input de nível (`fichas_conteudos.level`, ao lado
do "remover") aparecia até em Habilidades, e perguntou por quê --
confundia com o campo "Nível" PRÓPRIO da habilidade (fixo, definido
pelo criador, visível no painel de expandir da entrada acima). Esse
pivot `level` só é lido em dois lugares: `Ficha::nivel()` (soma nível
de módulo CLASSE pra nível total, multiclasse) e
`Ficha::variaveisDeConteudosEscolhidos()` (escolhe a linha de um campo
`modo=tabela` do módulo do item). Em qualquer módulo catálogo que não
seja classe e não tenha nenhum campo `modo=tabela` -- caso de
"habilidades" no Krigers -- esse valor não é lido em lugar nenhum,
então mostrar o input era só ruído.

**`Modulo::usaNivelDoItemEscolhido()`** (novo): `true` se `ehClasse()`
OU se algum `campos` do módulo for `ehTabela()` (requer `campos`
carregado, já eager-loaded em `FichaEditor::modulosCatalogo()`).
`ficha-editor.blade.php` esconde os dois inputs de nível (o do item já
escolhido E o "nível (opcional)" do formulário de adicionar) quando
`false`. Não mexe em dado nenhum já salvo -- só a exibição; um módulo
que só GANHASSE um campo tabela depois volta a mostrar o input
normalmente, sem precisar de migração.

**Verificação:** 5 testes novos em `ModuloReferenciaEFichaTest.php`
(`usaNivelDoItemEscolhido()` true pra classe sem campo tabela, true
pra catálogo comum COM campo tabela, false pra catálogo comum sem
nenhum dos dois; ficha esconde os 2 inputs pro caso false; ficha
continua mostrando pro caso classe). `php artisan test` -- 459 passed
(1216 assertions). Conferido ao vivo na ficha "Nihil": só o item da
classe "Caçador" manteve o input de nível; as habilidades escolhidas
perderam o input, e o formulário de adicionar habilidade continua
funcionando (select + botão), só sem o campo de nível.

---

## 2026-09-22 -- Criador escolhe por qual campo o catálogo de um módulo é ordenado (ex: Habilidades por Nível, não alfabético)

Usuário notou que "habilidades" sempre lista por ordem alfabética e
perguntou por um jeito GENÉRICO do criador escolher outra ordem (ex:
por "Nível"). Não existia nada assim -- toda listagem de catálogo pro
jogador/mestre escolher (`FichaEditor`, `MesaVirtualBoard`) sempre
ordenava por `ModuloConteudo.nome`, sem opção nenhuma.

**`modulos.ordenar_conteudo_por_campo_id`** (nullable, FK pra
`campos.id`, `nullOnDelete()` -- diferente de `referencia_modulo_id`/
`orcamento_campo_custo_id`/`dado_combinado_id` em `Campo.php`, que
travam a exclusão do campo referenciado, aqui perder o campo não
quebra nada de verdade, só volta a ordenar por nome; não fazia sentido
bloquear exclusão por causa disso). Null = comportamento de sempre
(nome, A-Z).

**`Modulo::ordenarConteudos(Collection $conteudos)`** (novo, genérico):
sem campo configurado, ordena por nome; com campo configurado, ordena
pelo valor daquele campo dentro de `data_json` de cada item -- numérico
de verdade se o campo for `tipo=numero` (`(float)`), string nos
outros casos, item SEM valor preenchido vai pro FIM (não pro início --
`0`/`''` furaria a fila). **Ordenação em memória, não em SQL** --
`data_json` é uma coluna JSON, e catálogo é sempre pequeno (dezenas de
itens); ordenar em PHP evita depender de sintaxe de JSON diferente por
banco (SQLite/MySQL/Postgres) só pra isso, com custo desprezível nessa
escala. Não aceita campo `tipo=referencia` (não tem valor escalar,
seria preciso resolver nome de outro item) nem `modo=tabela` (guarda
mapa nível→valor, não um valor único) como opção de ordenação --
filtrado fora da lista de campos elegíveis, não só uma trava de
validação.

**`CamposManager`** ganha um `<select>` "Ordenar itens do catálogo
por" (só em módulo `papel=catalogo`, mesmo `x-show`/`@if` já usado
pros outros controles condicionais dessa tela) com "Nome (A-Z,
padrão)" + cada campo elegível do módulo; `wire:model.live` com
`updatedOrdenarConteudoPorCampoId()` salvando na hora, sem botão de
salvar separado (mesmo espírito de `ModulosIndex::alternarAtivo()`).
Precisou de `mount(Modulo $modulo)` explícito nesse componente (não
tinha nenhum até agora -- Livewire preenchia a prop `$modulo` sozinho
por convenção; declarar `mount()` exige atribuir `$this->modulo`
manualmente, senão quebra esse preenchimento automático).

**Consumido em 3 lugares** (os únicos que hoje montam catálogo pra
alguém ESCOLHER um item, jogador ou mestre): `FichaEditor::render()`
-- lista "disponíveis" (formulário de adicionar) e lista "já
escolhidos" (agrupada por módulo, cada grupo ordenado pelo PRÓPRIO
critério do seu módulo -- por isso não dá pra ordenar antes de
agrupar, cada grupo pode usar um campo diferente); `MesaVirtualBoard::
conteudosDisponiveis()` -- catálogo que o mestre vê ao criar um token.
`ConteudoController::prerequisitosDisponiveis()` (tela do Criador de
escolher pré-requisito) e a listagem de catálogo do próprio Criador
ficaram DE FORA de propósito -- a pergunta original era só sobre "como
aparece pro jogador", e alfabético continua sendo o mais útil pra
quem está gerenciando/procurando um item específico numa lista grande.

**Verificação:** 4 testes novos em `ModuloReferenciaEFichaTest.php`
(sem campo configurado ordena por nome; com campo numero ordena
numérico e manda item sem valor pro fim; `CamposManager` persiste a
escolha; `FichaEditor` renderiza normalmente com um campo de ordenação
configurado). `php artisan test` -- 463 passed (1221 assertions).
Conferido ao vivo no Krigers: configurado "habilidades" pra ordenar
por "Nivel" via tinker (a tela `/criador/sistemas/26/modulos/28/edit`
já mostra o `<select>` com a opção "Nivel"), a lista de habilidades
disponíveis na ficha do "Nihil" deixou de começar em "Camuflagem"
(alfabético) e passou a intercalar por nível -- "Caçada Final (REVER)"
(a única habilidade sem Nível preenchido) foi pro fim da lista, e
habilidades de nível mais alto (Ataque Extra, Mais Habilidoso 2)
ficaram por último, confirmando o fallback e a ordenação numérica.
Configuração deixada aplicada de propósito (era literalmente o
exemplo que o usuário deu do que queria).

---

## 2026-09-22 -- Seletor de "escolher item" separa em seções (`<optgroup>`) pelo campo de ordenação, não só ordena

Complemento direto da entrada anterior: usuário pediu pra ir além de
só ORDENAR por Nível -- queria "quebrar por seção" (Nível 1 separado
de Nível 2, etc.) especificamente NO SELETOR de escolher item na
ficha, pra facilitar achar o item certo num catálogo grande.

**`Modulo::agruparConteudosEmSecoes()`** (novo): mesmo critério de
`ordenarConteudos()` (compartilham `valorOrdenavel()`, extraído nessa
rodada pra não duplicar), só que devolve uma Collection de GRUPOS em
vez de uma lista plana -- uma seção por valor distinto do campo
configurado (rótulo `"{nome do campo}: {valor}"`, ex: "Nivel: 1"),
item sem valor cai numa seção "Sem {nome do campo}" sempre por
último, e dentro de cada seção os itens ficam em ordem alfabética. Sem
campo de ordenação configurado, devolve UM grupo só sob a chave `''`
(string vazia) -- **não `null`**: PHP converte chave `null` de
array/Collection pra `''` sozinho, então usar `null` de propósito só
esconderia essa conversão; `''` deixa explícito o que a chave
realmente é. **Erro pego pelo teste antes de ir pro ar**: a primeira
versão usava `null` como chave e comparava `$nomeSecao === null` na
view -- nunca era verdade (a chave real chegava como `''`), então TODO
módulo sem ordenação configurada teria passado a renderizar um
`<optgroup label="">` vazio ao redor da lista inteira, um regresso
visual silencioso. O teste novo pra esse método (não um já existente)
pegou isso na hora (`toBe([null])` falhou, `Actual: ['']`), corrigido
antes de aplicar em qualquer lugar.

**`FichaEditor::render()`**: `conteudosDisponiveisPorModulo` passa a
vir de `agruparConteudosEmSecoes()` em vez de `ordenarConteudos()`.
`ficha-editor.blade.php`: o `<select>` de "escolher item" agora itera
as seções -- chave `''` renderiza `<option>` soltos (sem
`<optgroup>`), qualquer outra chave vira um `<optgroup label="...">`
de verdade. A lista de "já escolhidos" (fora do seletor) e o catálogo
do mestre na mesa virtual continuam com `ordenarConteudos()` plano --
"quebrar por seção" foi pedido especificamente "na hora de escolher"
(o `<select>`), não pros outros lugares.

**Verificação:** 3 testes novos em `ModuloReferenciaEFichaTest.php`
(sem campo configurado, uma seção só sob `''`; com campo numero,
seções por valor distinto + "Sem Nivel" por último + alfabético dentro
da seção; ficha do jogador renderiza os `<optgroup>` de verdade no
HTML). `php artisan test` -- 466 passed (1231 assertions). Conferido
ao vivo na ficha "Nihil" (Krigers, já configurado pra ordenar
Habilidades por Nível desde a rodada anterior): o HTML mostra
`<optgroup label="Nivel: 1">` até `label="Nivel: 5"`, pula direto pra
`label="Nivel: 7"` (não existe nível 6 nas habilidades cadastradas --
seção simplesmente não aparece, não fica um buraco vazio) e termina
com `label="Sem Nivel"` (só "Caçada Final (REVER)"); zero
`<optgroup label="">` vazio em módulos sem ordenação configurada
(ex: "classes").

---

## 2026-09-22 -- Restante do catálogo Krigers: 17 classes adicionais + 15 Antecedentes, transcritos de Google Docs/OneDrive do usuário

Usuário pediu pra importar o material de regras do "Krigers" que ele
mantém fora do sistema (12 classes em Google Docs, 5 em PDFs do
OneDrive colados diretamente no chat, mais um documento "Livro" com
regras gerais e os Antecedentes) -- conteúdo transcrito, não estrutura
nova (a estrutura já existia desde `KrigersSistemaSeeder`, que só
tinha o Caçador cadastrado).

**Novo arquivo `database/seeders/KrigersClassesAdicionaisSeeder.php`**
(não um trait/base class compartilhado com `KrigersSistemaSeeder` --
mesma convenção de duplicar helpers privados já usada entre os
seeders de sistemas diferentes, mantida aqui mesmo sendo o mesmo
sistema, por ser um seeder de CONTEÚDO separado, não de estrutura). Ele
recebe os módulos já criados (`classes`, `habilidades`, `magias`,
`antecedentes`) como parâmetros do próprio `seed()` -- não cria módulo
nem campo nenhum, só popula `ModuloConteudo`. `DatabaseSeeder.php`
chama os dois em sequência: `KrigersSistemaSeeder::seed()` primeiro
(estrutura + Caçador), depois este (resto do conteúdo).

Decisões de transcrição (aplicadas a todas as 17 classes por
consistência, decididas com o usuário via `AskUserQuestion` antes de
começar a rodada):

- **Habilidade com TODOS os campos em branco no documento original**
  (rascunho de nome só, sem Tipo/Gasto/Ação/Alcance/Descrição) --
  pulada de propósito, não cadastrada. Habilidade com só ALGUNS campos
  em branco (ex: Alcance ou Duração vazios, mas com Descrição real)
  foi mantida, com o campo vazio virando `null`.
- **Comentário de revisor entre colchetes** (ex: `[a]Habilidade forte
  pra nível 1`) -- vira uma "Nota de balanceamento" no fim da
  descrição da habilidade, nunca descartado. Mesmo tratamento pra
  observações soltas do próprio autor perto do nome (ex: "(Rever
  nome)", "(em análise/não usar)", "-> modificar").
- **Magias do Mago vão pro módulo "magias"** (Nível/Origem/
  Componentes/Ação/Alcance/Duração), não "habilidades" -- é uma lista
  de feitiços por nível de MAGIA (a mecânica de "Grimório"/cartas do
  Mago), não uma progressão de classe por nível de PERSONAGEM. Todas
  as outras classes com magias na lista de habilidades (Necromante,
  Druida, Feiticeiro, Clérigo, etc.) mantiveram elas dentro de
  "habilidades" mesmo, porque pra elas a lista de feitiços SEGUE o
  padrão de progressão por nível de personagem igual qualquer outra
  habilidade -- só o Mago tem a mecânica de card draft que justifica o
  módulo separado. Novo helper `seedListaMagias()` (análogo a
  `seedListaHabilidades()` já existente) faz esse mapeamento; a
  "Gasto: X PM / componentes" do documento original vai pro campo
  "Componentes" (única forma de preservar o custo em mana, já que o
  módulo magias não tem campo de mana dedicado). Campo "Origem" é lista
  fixa (Arcana/Feérica/Divina/Nefasta) -- a maioria das magias do Mago
  usa "Arcana", exceto as poucas marcadas "nefasta" no próprio
  documento original (mantido literal).
- **Tabelas genéricas de progressão do "Livro"** (Perícias de
  Treinamento e Perícias Estudos/Atributos, níveis 1-12) aplicadas nos
  campos "Treinamento" e "Estudo" das 17 classes novas -- convertidas
  de delta-por-nível (como o documento descreve, ex: "+7 no nível 1,
  +3 no nível 2...") pra total ACUMULADO antes de guardar, porque
  `Campo::MODO_TABELA`/`TabelaPorNivel` é uma função DEGRAU ("maior
  chave <= nível", valor vale até a próxima chave), não uma soma de
  deltas. Caçador manteve os valores que o próprio usuário já tinha
  calibrado à mão antes deste seeder existir -- não mexido.
- **"Maestrias de Ataques"** (tabela própria de cada classe) e
  "Condição" (atributo mínimo pra pegar a classe) não têm campo
  dedicado -- vão como texto dentro da descrição da classe, mesmo
  padrão já usado pro Caçador.
- **Nomes duplicados com efeitos diferentes** apareceram várias vezes
  nos documentos originais (ex: duas habilidades "Invocação Maior" no
  Necromante com estatísticas diferentes, duas "Ataque Fatal" no
  Ladino -- uma comum de Nível 3, outra Restrita de Assassino, dois
  "Golpe de Sorte" no Ladino, uma "Consagrar Armas" comum de Nível 2 e
  outra Restrita de Cruzado no Clérigo). Como `habilidades` é um único
  módulo compartilhado por TODAS as classes (nomes idênticos com o
  MESMO texto são intencionalmente reaproveitados entre classes via
  `updateOrCreate`), nomes duplicados com textos DIFERENTES precisavam
  ser desambiguados -- resolvido sufixando o nome (ex: "Invocação
  Maior / P (versão escalável)" vs "(versão de atributos fixos)"),
  sempre com uma nota cruzada explicando a duplicata no documento
  original.
- Seções claramente marcadas como rascunho/incompletas no material
  original (ex: "Andarilho Sombrio" do Ladino em texto colorido,
  "Origem Divina" do Feiticeiro, "Eremita/Rascunhos" do Clérigo,
  "Outras magias" do Mago, "Níveis Além" do Ladino) foram cadastradas
  mesmo assim, com `nivel => null` e uma nota explicando que não
  tinham nível de personagem atribuído no documento original.

**Verificação:** `tests/Feature/KrigersClassesAdicionaisSeederTest.php`
(4 testes -- 18 classes + 15 antecedentes cadastrados, idempotência,
Furioso/Guerreiro não misturam suas próprias listas de habilidades,
Mago cadastra magias em "magias" e não duplica "Conjurador Iniciante"
em "habilidades"). `php artisan test` completo -- 467 passed (1237
assertions), sem regressão. Seeder também aplicado ao sistema "Krigers"
já existente no banco de dev (id=26, que só tinha o Caçador) via
tinker, confirmado com as mesmas contagens do teste (18 classes, 15
antecedentes, 659 habilidades, 86 magias) -- mesmo padrão já usado
quando o Caçador foi cadastrado nesse sistema em rodada anterior.

---

## 2026-09-22 -- "Condição"/Perícias/Maestrias de Ataques saem da descrição corrida e viram dados estruturados (Krigers)

Complemento direto da entrada anterior: usuário notou que várias
informações das 18 classes Krigers estavam só em prosa dentro da
descrição, quando dava pra ter ficado em campo próprio -- "Perícias
treinadas", "Condição" (atributo mínimo pra pegar a classe) e
"Maestrias de Ataques" (Pontos para Comprar por Nível). Pediu pra
estruturar as três, em TODAS as classes.

**Investigação antes de mexer**: "Condição" pedia uma referência a um
Atributo + um número mínimo. Atributos e Perícias do Krigers são
módulos `papel=ficha` (campos soltos como "Força"/"Furtividade", não
itens de catálogo com `ModuloConteudo`) -- `Campo::TIPO_REFERENCIA` só
sabe apontar pra um `ModuloConteudo` de módulo `papel=catalogo`, então
não dava pra fazer uma referência de verdade sem estender esse tipo de
campo (mudança de motor, afetando também o D&D, que usa o mesmo
`Campo` model). Perguntado ao usuário, que inicialmente pediu pra
construir essa referência de verdade -- mas durante a investigação
apareceu um mecanismo **já existente e testado** que resolve
exatamente esse caso sem tocar no motor: `ModuloConteudoPrerequisito`
(tabela `modulo_conteudo_prerequisitos`), que qualquer `ModuloConteudo`
já tem via `prerequisitos()`, com `tipo=atributo` guardando `atributo`
(nome, texto livre) + `valor_minimo` (inteiro) -- e checado DE
VERDADE, ao vivo, por `ModuloConteudo::prerequisitoAtendidoPor()`
sempre que um jogador tenta adicionar a classe na ficha (compara
contra `Ficha::valorAtributoPorNome()`, que já normaliza acento/caixa
via `FormulaCampo::normalizarNome()` -- "Espírito" bate com o campo
"Espirito", sem acento, sem precisar tratar isso à parte). Apresentado
esse achado, usuário confirmou usar o mecanismo existente em vez de
estender `Campo::TIPO_REFERENCIA`. Perícias treinadas, por não ter um
mecanismo equivalente pronto (é uma LISTA de ~10 perícias, não um par
atributo+número), virou texto estruturado mesmo (mesma limitação de
"papel=ficha sem itens pra referenciar", sem solução melhor disponível
sem também estender o motor).

**`database/seeders/KrigersSistemaSeeder.php`** (estrutura):
- Campo "Perícias" da classe muda de `TIPO_REFERENCIA` (sempre `[]`,
  nunca populável de verdade) pra `TIPO_TEXTO` -- mesmo Campo (mesmo
  id, `campo()` usa `updateOrCreate` por nome), só muda o tipo.
- Novo campo "Maestrias de Ataques" (`TIPO_NUMERO`, `MODO_TABELA`) --
  **diferente** do campo "Maestria" já existente (que tem sua própria
  progressão, já calibrada à mão pro Caçador antes deste seeder
  existir; ver entrada de 2026-09-22 anterior). Ao contrário de
  Treinamento/Estudo, aqui NÃO precisa converter delta-por-nível pra
  acumulado -- o documento já dá o valor direto de cada nível (ex:
  "+4 no Nível 1, 0 no Nível 2..."), e como todo nível de 1 a 8 tem uma
  chave própria na tabela, a busca DEGRAU de
  `TabelaPorNivel::valorNoNivel()` já dá o valor exato de qualquer
  jeito.
- Novo helper privado `condicao(ModuloConteudo, string $atributo, int
  $valorMinimo)`, `updateOrCreate` num `ModuloConteudoPrerequisito`
  `tipo=atributo` (idempotente -- não duplica ao rodar de novo).
- Caçador: "Condição: 2-Precisão" some da descrição, vira
  `condicao($cacador, 'Precisão', 2)`; "Perícias treinadas: ..." vira
  o valor de texto do campo Perícias; adicionado o valor de "Maestrias
  de Ataques" que já estava documentado em prosa mas nunca fora
  estruturado.

**`database/seeders/KrigersClassesAdicionaisSeeder.php`** (conteúdo):
`itemClasse()` ganha dois parâmetros novos, `string $condicaoAtributo,
int $condicaoValorMinimo`, e chama o mesmo `condicao()` (duplicado
aqui, mesma convenção de não compartilhar helper entre arquivos de
seeder diferentes) antes de retornar o `ModuloConteudo`. Todas as 17
classes: linha "Condição: N-Atributo" removida da descrição (vira
argumento de `itemClasse()`), "Perícias treinadas: ..." removida da
descrição (vira valor do campo "Perícias"), bloco "Maestrias de
Ataques: ... (sem campo estruturado...)" removido da descrição (vira
valor do campo "Maestrias de Ataques", convertido de "Nível X: +Y" pra
`[X => Y]`). Achado notável durante a extração: o Lutador tem
"Condição: 2-Agilidade" mas "Bônus de Acerto"/"CD das Habilidades" no
mesmo documento usam Força -- confirma que a suposição de "o atributo
da Condição é sempre o mesmo do Acerto/CD" NÃO é universal (motivo a
mais pra não ter tentado inferir um a partir do outro -- cada classe
manteve o valor literal do próprio documento).

**Verificação:** 3 testes novos em
`KrigersClassesAdicionaisSeederTest.php` -- Condição vira Prerequisito
tipo=atributo (não sobra `"Condição:"` na descrição, idempotente ao
rodar 2x), a Condição É CHECADA DE VERDADE numa ficha de jogador de
teste (Força 1 bloqueia pegar o Furioso, Força 2 libera --
`prerequisitosNaoAtendidosPor()`), e Perícias/Maestrias de Ataques
saem como campo de texto/tabela de verdade (não mais `[]`), com
"Maestria" continuando intacto como campo à parte. `php artisan test`
completo -- 473 passed (1281 assertions), incluindo
`DndSistemaSeederTest` e `PrerequisitosConteudoTest` (nada quebrou no
D&D nem no mecanismo de pré-requisito genérico, apesar de mexer em
Campo compartilhado só na SEMÂNTICA de uso, não no model). Estrutura +
conteúdo reaplicados ao sistema "Krigers" já existente no banco de dev
(id=26) via tinker, conferido ao vivo: campo "Perícias" virou
`tipo=texto`, novo campo "Maestrias de Ataques" existe e tem os
valores certos, Furioso tem um `ModuloConteudoPrerequisito`
`atributo=Força, valor_minimo=2`, e a descrição não tem mais
`"Condição:"` sobrando.

---

## 2026-09-22 -- D&D 5e ganha as 12 classes clássicas com traços por nível (1-20) + lista de magias bem mais ampla

Usuário pediu pra olhar o sistema "D&D 5e" (o sistema de referência da
plataforma) e completar o que estivesse faltando -- especificamente
classes, habilidades de nível, e magias. Levantamento antes de mexer:
só 7 das 12 classes clássicas do PHB existiam (faltavam Feiticeiro,
Monge, Paladino, Patrulheiro, Bruxo), NENHUMA classe tinha um traço de
classe cadastrado (não existia módulo "habilidades" pro D&D, diferente
do Krigers, que já tinha isso desde o início), e só 7 magias no total.
Perguntado o tamanho do que fazer (dado que "completo" pode significar
coisas MUITO diferentes em volume de trabalho), usuário escolheu
cobertura ampla: 12 classes, traços em TODOS os níveis 1-20 (incluindo
os principais traços de subclasse), e uma lista de magias bem mais
extensa.

**`database/seeders/DndSistemaSeeder.php`** (estrutura): novo módulo
"habilidades" (`seedHabilidades()`, papel=catálogo) com campos "Nível"
(número) e "Subclasse" (texto, em branco pra traços de classe base, ou
com o nome da subclasse -- ex: "Campeão" -- pra traços exclusivos
dela; não existe módulo "subclasses" à parte, o texto faz esse papel).
Novo campo "Habilidades" em "classes" (`Campo::TIPO_REFERENCIA`,
multiplo, apontando pro módulo novo) -- mesmo padrão já usado no
Krigers. As 7 classes que já existiam ganham esse campo com valor `[]`
(quem preenche de verdade é o seeder de conteúdo, ver abaixo).

**Novo arquivo `database/seeders/DndClassesEMagiasSeeder.php`**
(conteúdo, mesma separação estrutura/conteúdo já usada pro Krigers --
ver `KrigersClassesAdicionaisSeeder`): traços de classe (resumo
mecânico de 1-2 frases cada, não uma transcrição literal do livro) pra
todas as 12 classes, nível a nível, com os principais traços de
subclasse incluídos (ex: Campeão pro Guerreiro, Berserker pro Bárbaro,
Colégio do Conhecimento pro Bardo, Domínio da Vida pro Clérigo,
Círculo da Lua pro Druida, Linhagem Dracônica pro Feiticeiro, Assassino
pro Ladino, Escola de Evocação pro Mago, Caminho da Mão Aberta pro
Monge, Juramento da Devoção pro Paladino, Caçador pro Patrulheiro, O
Corruptor pro Bruxo -- uma subclasse por classe, não todas as opções
do livro). Mais ~63 magias novas (do truque ao 9º círculo), levando o
catálogo de 7 pra mais de 70.

**Problema técnico resolvido**: as 7 classes originais já tinham Dado
de Vida/Atributo de Conjuração/Magias Iniciais salvos por
`DndSistemaSeeder`, e `item()`/`ModuloConteudo::updateOrCreate`
SUBSTITUI o `data_json` inteiro -- rodar `item()` de novo em cima de
"Guerreiro" só com a chave "Habilidades" apagaria os outros campos
dele. Resolvido com um novo helper `merge(ModuloConteudo, array
$novosDados)` que faz `$novosDados + $conteudo->data_json` (o `+` de
array preserva as chaves antigas que não estão em `$novosDados`) --
diferente de `item()`, que sempre é uma substituição completa. As 5
classes novas (que este seeder cria do zero) não precisam de
`merge()`, só de `item()` normal com todos os campos de uma vez.

**Verificação:** 7 testes novos em `DndClassesEMagiasSeederTest.php`
-- as 12 classes existem, as 7 originais mantêm Dado de
Vida/Magias Iniciais intactos E ganham Habilidades (prova que o
`merge()` não apaga nada), traços cobrem nível 1 a 20 com pelo menos
um traço de subclasse presente, cada classe referencia só as próprias
habilidades (Monge não tem "Fúria", Bárbaro não tem "Ki"), Monge não
conjura magia e as 4 classes conjuradoras novas usam o atributo certo
(Feiticeiro/Paladino/Bruxo = Carisma, Patrulheiro = Sabedoria), a
lista de magias cobre todos os níveis 0-9 sem duplicar as 7
originais, e idempotência (rodar duas vezes não duplica nem apaga
nada). Dois asserts do `DndSistemaSeederTest.php` já existente
tiveram que ser atualizados pra refletir a estrutura nova (11 módulos
em vez de 10, 4 campos em "classes" em vez de 3). `php artisan test`
completo -- 480 passed (1335 assertions), sem regressão em nenhum
outro sistema (Krigers, D&D antigo, Tormenta). Estrutura + conteúdo
reaplicados ao sistema "D&D 5e" já existente no banco de dev (id=1)
via tinker, conferido ao vivo: 12 classes, 259 habilidades, 70 magias,
e o Guerreiro manteve "Dado de Vida" = "1d10" (não foi apagado pelo
`merge()`).

## 2026-09-22 -- Tormenta20 ganha estrutura completa do zero + 14 classes com poderes por nível + magias por Círculo

Pedido do usuário: "Agora faça o de tormenta 20 também" -- mesmo
tratamento já dado ao D&D (ver seção acima) e ao Krigers, mas partindo
de uma base bem mais pobre: Tormenta20 nunca teve nenhum `Campo` de
verdade, só o padrão antigo `$criarModulo()` do `DatabaseSeeder`
(nomes soltos em `ModuloConteudo`, sem `data_json` nenhum). Precisou
de um seeder de estrutura do zero antes de dar pra pensar em conteúdo,
diferente do D&D (que já tinha `DndSistemaSeeder` de uma rodada
anterior e só faltava completar classes/magias).

**Novo arquivo `database/seeders/TormentaSistemaSeeder.php`**
(estrutura): mesmo modelo genérico Sistema→Modulo→Campo→ModuloConteudo
já usado por D&D/Krigers, mas respeitando as diferenças mecânicas
reais de Tormenta20 em vez de forçar o molde de D&D:
- Reaproveita os mesmos 6 atributos (Força/Destreza/Constituição/
  Inteligência/Sabedoria/Carisma) e o mesmo cálculo de modificador
  (`piso((valor-10)/2)`).
- Combate usa Pontos de Vida E Pontos de Mana (`rastreia_atual` nos
  dois, em vez de PV + espaços de magia por nível como D&D), Defesa em
  vez de Classe de Armadura (fórmula destravada `10 +
  modificador_de_destreza`, mesma ideia da CA de D&D: sugestão
  calculada, jogador sobrescreve com o valor real usando armadura).
- Testes de Resistência (Fortitude/Reflexos/Vontade) viram PERÍCIAS
  treináveis comuns, não uma categoria própria -- isso é uma escolha
  de design de verdade do Tormenta20, não um erro de modelagem. As 30
  perícias oficiais usam a fórmula `modificador_do_atributo +
  (treinado * 2) + piso(nivel / 2)`, reaproveitando a mesma variável
  `nivel` (resolvida a partir da classe escolhida na ficha) que o
  Bônus de Proficiência do D&D já usava.
- Magias organizadas por Círculo (1º-5º, campo numérico) e Tradição
  (lista Arcana/Divina/Ambas -- decide quais classes aprendem cada
  uma), em vez de Nível 0-9 + Escola como D&D.
- Módulo "habilidades" (papel=catálogo) com "Nível" + "Subclasse",
  idêntico ao mesmo módulo do D&D -- cobre o equivalente de Tormenta a
  subclasses (Devoções de Clérigo/Paladino, Ordens de Cavaleiro etc.).
- Módulo novo "divindades" (não existe em D&D): as 13 divindades do
  panteão de Arton (Allihanna, Arsenal, Azgher, Hyanna, Khalmyr, Lena,
  Lin-Wu, Marah, Oceano, Tenebra, Thwor, Valkaria, Wynna), cada uma com
  campo "Domínio" -- importa de verdade pra Clérigo/Paladino (decide
  os Poderes Concedidos), por isso virou catálogo em vez de texto
  solto na descrição.
- 14 classes (Arcanista, Bárbaro, Bardo, Bucaneiro, Caçador, Cavaleiro,
  Clérigo, Druida, Guerreiro, Inventor, Ladino, Lutador, Nobre,
  Paladino) e 14 raças (Humano, Anão, Dahllan, Elfo, Goblin, Golem,
  Hynne, Lefou, Minotauro, Qareen, Sereia, Sílfide, Suraggel, Trog) do
  livro básico, com campos reais (Pontos de Vida/Mana por Nível,
  Atributo-Chave, Deslocamento, Modificadores de Atributo, Tamanho).
- "classes" só recebe a estrutura + dados base aqui -- "Habilidades" e
  "Magias Iniciais" ficam com `[]`, preenchidos de verdade pelo seeder
  de conteúdo abaixo (mesma separação estrutura/conteúdo do D&D).

**Novo arquivo `database/seeders/TormentaClassesEMagiasSeeder.php`**
(conteúdo): poderes de classe (resumo mecânico de 1-2 frases, não
transcrição literal do livro) pras 14 classes, nível a nível de 1 a
20, incluindo o "Aprimoramento de Atributo" transversal (regra que
vale pra TODAS as classes de Tormenta20 nos níveis 3/7/11/15/19 --
repetida em cada lista de habilidades, mesma lógica de D&D repetir
"Aumento no Valor de Habilidade" em cada classe apesar de ser a mesma
regra). Mais ~35 magias novas cobrindo o 1º ao 5º Círculo, levando o
catálogo de "magias" de 0 pra 43 (a base ficou vazia de propósito --
diferente do D&D, que já tinha 7 magias estruturadas de uma rodada
anterior). "Magias Iniciais" só foi ligado pras classes realmente
conjuradoras desde o 1º nível ou perto disso (Arcanista, Bardo,
Clérigo, Druida, Paladino); as outras 9 ficam com `[]` de propósito.

**Bug encontrado e corrigido antes de aplicar**: duas habilidades
receberam o mesmo nome em classes diferentes ("Ataque Furtivo Maior" e
"Ataque Furtivo Supremo", usadas tanto no Bucaneiro quanto no Ladino)
-- como o módulo "habilidades" é compartilhado por TODAS as classes e
`item()`/`updateOrCreate` casa por nome dentro do mesmo `modulo_id`, a
segunda chamada teria sobrescrito o nível/descrição da primeira
silenciosamente. Encontrado rodando `grep -o "'nome' => '[^']*'" | sort
| uniq -d` (mesma técnica usada na rodada do D&D) antes de aplicar --
os 4 nomes duplicados que apareceram foram conferidos um a um: 2 eram
colisões reais (corrigidas renomeando pra "(Bucaneiro)"/"(Ladino)"), e
2 eram seguros (nomes iguais em módulos DIFERENTES -- "Cura em Massa
(T20)"/"Forma Selvagem (T20)" existem tanto como habilidade quanto
como magia, `modulo_id` diferente, sem colisão de verdade).

**Verificação:** 14 testes novos, split em dois arquivos espelhando o
padrão do D&D --
`TormentaSistemaSeederTest.php` (estrutura: módulos papel=ficha com as
contagens certas de campo, panteão de Arton com Domínio preenchido,
classes com Atributo-Chave certo mas Habilidades/Magias Iniciais ainda
vazias antes do seeder de conteúdo rodar, idempotência, condições
usando descrição nativa, fórmula de perícia calculada de ponta a ponta
via `FichaEditor` Livewire -- Misticismo do Arcanista = modificador +
treino + piso(nível/2), Defesa destravada aceitando override manual) e
`TormentaClassesEMagiasSeederTest.php` (conteúdo: as 14 classes
existem, classes mantêm Pontos de Vida/Mana por Nível e Atributo-Chave
E ganham Habilidades sem perder nada, poderes cobrem nível 1 a 20
incluindo o Aprimoramento de Atributo, cada classe referencia só as
próprias habilidades sem se misturar, só as 5 conjuradoras ganham
Magias Iniciais com o atributo certo, lista de magias cobre do 1º ao
5º Círculo, idempotência). `php artisan test` completo -- 494 passed
(1424 assertions), sem regressão em nenhum outro sistema.

`database/seeders/DatabaseSeeder.php`: removido o antigo placeholder
`$criarModulo($sistemaTormenta, ...)` (6 chamadas, só nomes soltos) e
a própria closure `$criarModulo` (ficou sem nenhum outro uso depois
disso), substituídos pelas chamadas a `TormentaSistemaSeeder` +
`TormentaClassesEMagiasSeeder`, mesmo padrão de
`$dydModulos`/`$krigersModulos` já usado pros outros dois sistemas.

Estrutura + conteúdo aplicados ao sistema "Tormenta20" já existente no
banco de dev (id=2) via tinker, reaproveitando o registro (mesmo id,
mesma `Campanha`/`Ficha` já ligadas a ele) em vez de recriar do zero.
Como o `moduloCatalogo()`/`item()` casam por nome, os módulos e itens
antigos do placeholder que bateram nome com o conteúdo novo foram
atualizados no lugar -- os que NÃO bateram nome (grafia diferente ou
conceito descontinuado: magias "Bola de Fogo"/"Cura Ferimentos"/"Névoa
Arcana"/"Escudo Élfico", itens "Espada Rúnica"/"Elmo do
General"/"Poção de Vigor", condições "Enfeitiçado"/"Confuso", criatura
"Larvas do Caos" no plural vs a nova "Larva do Caos" no singular)
ficaram órfãos, sem `data_json`/descrição, e foram apagados na mesma
sessão de tinker. Conferido ao vivo depois da limpeza: 14 classes, 14
raças, 43 magias, 5 itens, 7 condições, 7 criaturas, 261 habilidades,
13 divindades -- todos batendo exatamente com o conteúdo curado, sem
nenhum resquício do placeholder antigo.

## 2026-09-25 -- Tormenta20 ganha módulo "origens" (equivalente aos Antecedentes de D&D/Krigers)

Depois de fechar a rodada do Tormenta20 (ver seção acima), revisão a
pedido do usuário ("veja se tem algo que possa melhorar ou algo que
ainda falta implementar") encontrou um buraco real: Tormenta20 era o
único dos 3 sistemas sem nenhum equivalente a Antecedente/Background --
D&D tem "antecedentes" (`DndSistemaSeeder::seedAntecedentes()`) e
Krigers também, mas Tormenta não tinha nada cobrindo Origem, apesar de
Raça + Origem + Classe ser o trio de criação de personagem oficial do
sistema. Usuário confirmou (`AskUserQuestion`) que queria fechar essa
paridade agora.

**`database/seeders/TormentaSistemaSeeder.php`**: novo método
`seedOrigens()` (chamado em `seed()`, resultado incluído no array de
retorno) -- catálogo "origens" com 2 campos de texto estruturado,
"Perícias" (2 perícias treinadas, mesmo padrão do "Perícias" de
antecedentes de D&D e da mesma decisão já tomada pro Krigers em
2026-09-22: não compensa o esforço de referenciar perícia por perícia)
e "Poder de Origem" (nome do poder concedido -- diferença real de
Tormenta20 em relação ao antecedente de D&D: aqui o poder tem nome e
efeito mecânico próprio, não é só flavor). A descrição do que o poder
faz vai na `descricao` nativa do item, mesmo padrão já usado em
divindades/condições. 20 origens do livro básico cadastradas
(Acadêmico, Acólito, Aristocrata, Artesão, Artista, Capanga,
Charlatão, Criminoso, Curandeiro, Eremita, Fazendeiro, Herege,
Investigador, Marinheiro, Mercador, Militar, Nobre, Órfão, Religioso,
Sertanejo).

**Bug encontrado e corrigido antes de rodar teste nenhum**: a closure
`$origem(string $p, string $nomePoder)` foi declarada exigindo os 2
argumentos, mas 18 das 20 chamadas de `item()` foram escritas
passando só o primeiro (as perícias), esquecendo o nome do poder --
teria disparado `ArgumentCountError` fatal ao rodar o seeder pela
primeira vez. Pego na revisão antes de rodar `php artisan test`,
corrigido passando o nome do poder em todas as 20 chamadas (extraído
do texto que já estava descrito em `descricao`, ou inventado quando a
frase não citava um nome explícito -- ex.: "Sangue Nobre" pro
Aristocrata, "Vigarice" pro Charlatão).

**Verificação:** 1 teste novo em `TormentaSistemaSeederTest.php` (as
20 origens existem, "Perícias"/"Poder de Origem" batem com o
esperado pro Acadêmico, descrição nativa preenchida); o teste de
idempotência existente foi atualizado (12 módulos em vez de 11).
`php artisan test` completo -- 495 passed (1428 assertions), sem
regressão em nenhum sistema. Aplicado ao vivo no sistema "Tormenta20"
já existente no banco de dev (id=2) via tinker: 20 origens confirmadas
na contagem, módulo "origens" aparece na lista de módulos do sistema.

## 2026-09-25 -- Excluir Sistema agora avisa e permite apagar módulos/itens junto (em vez de bloquear tudo)

Pedido do usuário: a tela de excluir Sistema bloqueava qualquer
exclusão se já existisse módulo cadastrado (`modulo_conteudos.modulo_id`
é `restrictOnDelete`) -- na prática, quase todo sistema de verdade tem
módulo, então a exclusão nunca era usável. Pedido: avisar que módulos e
itens serão apagados, e permitir a exclusão mesmo assim.

**Continua bloqueando** quando o sistema tem CAMPANHA ou FICHA de
personagem vinculada -- isso é dado de jogo jogado, bem diferente de
estrutura/conteúdo de catálogo, e `campanhas.sistema_id`/
`fichas.sistema_id` são `restrictOnDelete` de propósito. A checagem de
`fichas()` é NOVA: o código antigo só olhava `modulos()`/`campanhas()`,
então um sistema sem módulo/campanha mas com uma Ficha órfã vinculada
(personagem criado fora de qualquer campanha) já ia estourar um
`QueryException` cru na hora do `$sistema->delete()` -- bug latente,
corrigido de graça por já estar mexendo nessa mesma lógica.

**Novo `app/Support/ExcluidorDeSistema.php`** (`excluir(Sistema):
?string`, `null`=sucesso): dentro de uma transação, zera as
autorreferências `restrictOnDelete` (`campos.referencia_modulo_id`,
`campos.orcamento_campo_custo_id`) antes de apagar em massa -- não
depende de nenhum comportamento específico do motor de banco pra
autorreferência dentro do mesmo `DELETE`. Apaga
`ModuloConteudoPrerequisito` que toquem qualquer conteúdo do sistema
(nas duas direções: `conteudo_id` e `prerequisito_conteudo_id`, esse
segundo também `restrictOnDelete`), depois `ModuloConteudo`, depois
`Modulo` (campos vão junto via `cascadeOnDelete`), depois o próprio
`Sistema` (colaboradores vão junto via `cascadeOnDelete`). Confirmado
em `CamposManager::modulosDisponiveis()` e
`ConteudoController::regrasPrerequisitos()` que essas 3 referências só
podem apontar pra dentro do MESMO sistema -- por isso zerar tudo do
próprio sistema antes de apagar é suficiente, nunca existe referência
vinda de fora que precisaria ser preservada.

`SistemaController::destroy()` e `SistemasIndex::excluir()` (Livewire)
agora só chamam `ExcluidorDeSistema::excluir()` e repassam a mensagem
de erro quando ela vier, em vez de duplicar a mesma checagem
`modulos()->exists() || campanhas()->exists()` nos dois lugares (como
era antes).

**Aviso na UI antes de confirmar**: `x-modal-confirm` (componente
compartilhado por sistemas/módulos/campanhas/conteúdos) ganhou 2
campos opcionais no `x-data` (`modulos`, `itens`, default 0) e um
`<template x-if="modulos > 0 || itens > 0">` mostrando quantos módulos
e itens somem junto -- só aparece pra quem disparar o evento
`confirm-delete` passando esses campos (só a tela de Sistema faz isso
por enquanto); os outros usos do modal continuam idênticos, sem o
aviso extra. A versão Livewire da lista "Meus Sistemas"
(`sistemas-index.blade.php`) ganhou o mesmo aviso no modal próprio dela
(não usa `x-modal-confirm`), usando os `modulos_count`/`conteudos_count`
que a query já carregava via `withCount()`.

**Verificação:** 13 testes novos em `ExcluirSistemaTest.php` -- caso
simples sem módulo (baseline), cascata apaga módulo+campo+item,
CASO CRÍTICO: campo tipo=referencia de um módulo pro outro do mesmo
sistema (exatamente o padrão real de D&D/Krigers/Tormenta, "classes"
referenciando "magias") não trava por FK, pré-requisito tipo=item
entre dois conteúdos do catálogo não trava por FK, bloqueio por
campanha vinculada (nada é apagado), bloqueio por ficha vinculada
mesmo sem módulo/campanha (cobre o bug latente), colaboradores somem
junto, fluxo HTTP completo (dono exclui com módulos/itens, bloqueio
por campanha mostra erro, não-dono recebe 403), fluxo Livewire
completo (contagens guardadas pro aviso, exclusão com módulos/itens,
bloqueio por ficha). `php artisan test` completo -- 508 passed (1464
assertions), sem regressão em nenhum sistema. Verificado também ao
vivo no banco de dev via tinker, com um sistema descartável replicando
o padrão real de referência cruzada (criado e apagado só pra esse
teste, sem tocar nos sistemas D&D/Tormenta/Krigers de verdade): exclui
sem erro de FK; e um segundo sistema descartável com campanha
vinculada confirma o bloqueio com a mensagem certa.

## 2026-09-25 -- Mensagem de bloqueio de exclusão (campanha/ficha vinculada) agora aparece de verdade na tela

Pedido do usuário logo depois da mudança acima: "só quando tiver
personagem ou campanha vinculada faça ter uma mensagem avisando
porque o sistema não pode ser excluído". A mensagem já existia e já
era específica (`ExcluidorDeSistema::excluir()` retorna o motivo
certo), mas `resources/views/criador/sistemas/edit.blade.php` só
tinha o bloco `@if (session('success'))` -- faltava o `@if
(session('erro'))` correspondente. Resultado: quem tentava excluir um
sistema com campanha/ficha vinculada a partir da tela de edição via o
`back()->with('erro', ...)` acontecer, mas a mensagem nunca aparecia
em lugar nenhum (a versão Livewire da lista "Meus Sistemas" já exibia
`session('erro')` corretamente, só a tela de edição individual estava
faltando isso).

Corrigido acrescentando o bloco que faltava, no mesmo padrão do
`success` logo acima.

**Verificação:** novo teste em `ExcluirSistemaTest.php` --
`exclusão bloqueada por campanha ou ficha aparece de verdade na tela
de edição do sistema` -- cobre os 2 motivos de bloqueio (campanha E
ficha), fazendo o fluxo HTTP completo com `->from()` pra simular vir
da própria tela de edição, e depois um `GET` de verdade na página
confirmando que o texto da mensagem aparece no HTML (`assertSee`) --
esse teste teria pego o bug (antes dele, só existia
`assertSessionHas('erro')`, que passa mesmo se a mensagem nunca for
exibida). `php artisan test` completo -- 509 passed (1470 assertions).

## 2026-09-25 -- Painel do Jogador: borda "branca" das campanhas era um bug do Tailwind, e cartão de personagem virou link de verdade

Pedido do usuário: as campanhas em andamento no painel do jogador
tinham uma borda branca (destoando do resto do tema escuro/dourado), e
clicar num personagem não levava a lugar nenhum.

**Causa raiz da borda branca**, descoberta rodando o app de verdade
num browser (Playwright) e inspecionando o CSS computado, não só lendo
o código: o cartão de campanha usava `border-accent/12`, mas `12` NÃO
é um degrau válido da escala de opacidade padrão do Tailwind v3
(múltiplos de 5 -- 5, 10, 15, 20...). Um valor bruto fora da escala
sem colchetes (`border-accent/[0.12]` seria válido, `border-accent/12`
sem colchetes não é) simplesmente não gera CSS nenhum -- sobra o
`border-color` padrão do preflight do Tailwind (cinza-200,
`rgb(229,231,235)`), que contra o fundo escuro do tema aparece como
uma borda branca/acinzentada. Os cartões de "Meus Personagens" usavam
`border-accent/15` (válido) e por isso sempre tiveram a cor dourada
correta.

**Corrigido** em `resources/views/jogador/painel.blade.php`: cartão de
campanha passou de `border-accent/12`/`hover:border-accent/35` pra
`border-accent/15`/`hover:border-accent/40` -- exatamente os mesmos
valores já usados no cartão de personagem, deixando as duas seções
visualmente idênticas (era literalmente o pedido do usuário: "parecido
com a borda de meus personagens").

**Cartão de personagem** tinha `href="#"` (nunca tinha sido ligado a
lugar nenhum). `jogador.personagens` usa `Route::resource(...)
->except(['show', 'update'])` -- não existe rota "show" separada, a
tela de edição (`jogador.personagens.edit`) já cumpre esse papel (ficha
de D&D é sempre "ao vivo", não tem uma versão só-leitura à parte),
mesmo padrão que `jogador/personagens/index.blade.php` já usava.
Trocado `href="#"` por `route('jogador.personagens.edit', $ficha)`.

**Verificação:** rodei o app de verdade (`php artisan serve` +
instância já existente do `npm run dev`, login como
`test@example.com`) via Playwright, comparando o `getComputedStyle()`
antes/depois e clicando de fato no cartão do Aldric pra confirmar que
chega na ficha dele. 2 testes novos em `JogadorPainelTest.php` -- o
link do cartão de personagem aponta pra rota de edição de verdade, e o
cartão de campanha usa `border-accent/15` (não `/12`) no HTML
renderizado. `php artisan test` completo -- 511 passed (1475
assertions). Nenhum arquivo de node_modules/playwright ou processo de
servidor temporário sobrou depois da verificação.

## 2026-09-25 -- Campo ganha "largura" própria na ficha (1º passo do layout, editor visual completo fica pra depois)

Usuário lembrou do pedido de 2026-09-21 ("Módulo ganha `ordem` própria")
-- na época só a ORDEM dos módulos foi resolvida, e ficou registrado
como pendência "deixar o layout visual completo pra depois". Usuário
confirmou agora que quer começar pela opção mais barata (largura por
campo), mas avisou que pode querer o editor visual completo (arrastar
e soltar) depois -- então o modelo de dados escolhido aqui (um inteiro
`largura`, não um enum fechado tipo "pequeno/médio/grande") já é
compatível com uma extensão futura pra x/y de posição livre, sem
precisar migrar de novo.

**Migration `add_largura_a_campos`:** `campos.largura`
(unsignedTinyInteger, default 3) -- número de colunas ocupadas num
grid de 12. Backfill dos 258 campos já existentes (D&D, Krigers,
Tormenta) por `tipo`: texto vira largura 12 (linha inteira -- nome,
"Perícias: ...", "Modificadores de Atributo: ..." precisam de mais
espaço), lista/dado ficam em 4 (1/3), referência em 6 (metade),
número/booleano continuam no default de 3 (1/4 -- é o tipo mais comum
em blocos de atributo, e o valor que já ficava visualmente parecido
com o grid antigo).

**`App\Models\Campo`:** 6 constantes `LARGURA_*` (quarto=3, terço=4,
metade=6, dois_terços=8, três_quartos=9, inteira=12) -- só um conjunto
fechado de frações "redondas" é oferecido no seletor do criador
(evita combinações tortas tipo largura=5 ou =7, que não se alinham
bem com o resto). `larguras()` (mapa valor => rótulo, pro `<select>`)
e `larguraPadraoParaTipo()` (sugestão ao trocar de tipo -- o criador
pode sobrescrever).

**`CamposManager`:** `novaLargura`/`editLargura` (default
`LARGURA_QUARTO`), resetados pra sugestão do tipo em
`updatedNovoTipo()`/`updatedEditTipo()` (mesmo padrão já usado pros
outros campos "extras" dependentes de tipo), validados com
`in:3,4,6,8,9,12`, persistidos em `adicionar()`/`salvarEdicao()`. Novo
`<select>` de "Largura" nos dois formulários (novo campo e edição
inline), ao lado do checkbox "Obrigatório".

**`ficha-editor.blade.php` (só módulos papel=ficha -- catálogo não
muda):** grid trocou de `auto-fill,minmax(180px,1fr)` (sem controle
nenhum) pra `grid-cols-12` fixo, com cada campo envolto num `<div>`
cuja classe de `col-span` vem de um `match($campo->largura)` --
DELIBERADAMENTE um `match` com os 6 valores escritos por extenso
(`'col-span-6 sm:col-span-3'` etc.), não uma classe montada por
concatenação (`"col-span-{$largura}"`). Motivo: o scanner de conteúdo
do Tailwind lê o TEXTO LITERAL dos arquivos pra decidir quais classes
gerar -- uma classe montada em tempo de execução a partir de um valor
vindo do banco nunca aparece como texto no arquivo fonte, então o
Tailwind não gera CSS nenhum pra ela e o elemento fica sem estilo
nenhum. Essa é EXATAMENTE a mesma causa raiz do bug da "borda branca"
do painel do jogador corrigido mais cedo hoje (`border-accent/12` não
é um degrau válido da escala padrão -- ver seção anterior); aqui o
risco era pior ainda, porque `largura` É um valor dinâmico vindo do
banco por campo, não um número fixo escrito no Blade. Resolvido
escrevendo as 6 classes por extenso dentro do `match`, garantindo que
o scanner as veja como texto de verdade. Responsivo: abaixo do
breakpoint `sm` (640px) tudo colapsa pra no máximo metade da linha
(`col-span-6`), exceto o que já era linha inteira -- evita um campo de
1/4 (3 colunas de 12) virar ~90px de largura numa tela de celular.

**Verificação:** 5 testes novos em `LarguraDeCampoTest.php` -- campo
novo nasce com a largura padrão do tipo, criador sobrescreve a largura
sugerida, editar um campo muda a largura salva, largura fora do
conjunto permitido (`5`) é rejeitada na validação, e a ficha renderiza
o `col-span` certo pra cada largura (`col-span-12 sm:col-span-6` pra
metade, `col-span-6 sm:col-span-3` pra quarto, `col-span-12` pra
inteira). `php artisan test` completo -- 516 passed (1486 assertions).
Aplicado ao banco de dev via `php artisan migrate` -- conferido que o
backfill por tipo bateu certo (`texto=12, numero=3, lista=4,
booleano=3, dado=4, referencia=6` em todos os 258 campos). Conferido
também num browser de verdade (Playwright, sistema D&D, ficha do
Aldric): grid de 4 colunas por linha em tela de desktop (1280px),
colapsando pra 2 colunas em tela de celular (375px) sem nenhum campo
espremido.

Editor visual completo (arrastar/soltar, posição x/y livre) continua
fora do escopo desta rodada -- usuário confirmou que é só uma
possibilidade futura, não um pedido agora.

## 2026-09-25 -- CamposManager ganha Prévia da Ficha ao vivo (pra editar largura/ordem vendo o resultado)

Pedido do usuário logo depois da largura por campo: "teria como fazer
na tela de criador ter uma prévia da ficha para conseguir editar
melhor?" -- até aqui o criador escolhia a largura de cada campo às
cegas, sem ver o grid resultando de verdade, precisando abrir uma
Ficha de jogador de verdade (se existisse alguma) só pra conferir.

**Novo parcial `resources/views/livewire/criador/_ficha-preview.blade.php`:**
mesmo grid de 12 colunas e o mesmo mapa `largura -> col-span` de
`ficha-editor.blade.php` (literal, não montado por concatenação --
motivo documentado na seção anterior: o Tailwind precisa ver a classe
como texto no arquivo fonte). Cada campo aparece como uma caixa
"fantasma" (rótulo + placeholder do tipo: "0" pra número, "1d6" pra
dado, toggle cinza pra booleano, "Selecione..." pra lista/referência,
"texto" pro resto) -- não é uma ficha funcional, é só um espelho visual
do TAMANHO/POSIÇÃO de cada campo, já que não existe uma Ficha de
verdade sendo editada aqui (é o Criador desenhando o MÓDULO). Só
aparece pra módulo `papel=ficha` -- catálogo não usa esse grid.

**`CamposManager::previewCampos()`:** monta a lista campo a campo, na
mesma ordem de `camposQuery()`. Diferença importante: um campo em
edição inline usa os valores AO VIVO do formulário
(`editNome`/`editTipo`/`editLargura`), não os que já estão salvos no
banco -- assim o Criador vê o efeito de mudar a largura ANTES de
clicar em "Salvar". O formulário de "novo campo" também entra na
prévia (como uma caixa extra, com borda tracejada e "· novo" no
rótulo) assim que ganha um nome, permitindo comparar a largura
escolhida com os campos que já existem antes mesmo de criar o campo.

**Reatividade:** `novaLargura`/`editLargura` (já existiam da rodada
anterior) e `novoNome`/`editNome` passaram de `wire:model` deferido pra
`wire:model.live`/`wire:model.live.debounce.300ms` -- sem isso a
prévia só atualizaria no próximo request disparado por OUTRA coisa
(ex: trocar o tipo), não a cada letra digitada ou toda vez que a
largura muda. Mesmo padrão de debounce já usado nos campos de busca
(`NotasIndex`, `CampanhasIndex`).

**Verificação:** 4 testes novos em `LarguraDeCampoTest.php` -- prévia
mostra os campos já salvos na largura/ordem certas, só aparece pra
módulo papel=ficha (não catálogo), reflete ao vivo o campo novo sendo
composto (com o nome/largura escolhidos, sem nada salvo no banco
ainda), e reflete ao vivo a largura sendo editada de um campo já
salvo (banco continua com o valor antigo até confirmar). `php artisan
test` completo -- 520 passed (1496 assertions). Conferido também num
browser de verdade (Playwright, módulo "Combate" do D&D): a prévia já
mostra os 6 campos existentes no grid de 4-por-linha; digitar "Sorte"
+ escolher tipo Texto + largura Metade faz aparecer instantaneamente
uma caixa tracejada "SORTE · NOVO" de meia-linha na prévia, antes de
clicar em "Adicionar".

Continua fora do escopo: reordenar campos ARRASTANDO direto na prévia
(hoje só dá pra reordenar pelas setas ↑/↓ na lista abaixo, e a prévia
só reflete a ordem já salva) -- isso seria parte do editor visual
completo (drag-and-drop) que ficou registrado como possibilidade
futura, não pedido ainda.

## 2026-09-25 -- Editor visual completo da ficha (arrastar/redimensionar) substitui a largura por dropdown

Usuário, depois de ver a largura por campo funcionando: "acho que faz
do outro jeito livre que você tinha falado antes que era mais
complexo" -- a opção "Editor visual completo (arrastar e soltar)" da
pergunta de mais cedo hoje, registrada como possibilidade em aberto.
Substitui o `<select>` de largura (2026-09-25, "1º passo") por um
editor de arrastar/redimensionar de verdade.

**GridStack.js** (`npm install gridstack`, MIT, sem dependência de
jQuery/framework) -- biblioteca nova no projeto, escolhida por ser
literalmente feita pra isso (dashboard de widgets arrastáveis/
redimensionáveis num grid), com resolução de colisão embutida e um
formato de dado ({x,y,w,h} por item) que já bate com o modelo que a
"largura por campo" já tinha começado.

**Migration `add_posicao_a_campos`:** `campos.largura` (já existia)
continua sendo a LARGURA; somam `posicao_x`, `posicao_y` (onde o campo
começa no grid de 12 colunas) e `altura` (quantas linhas ocupa -- novo,
não existia antes, precisa pra um campo poder ficar mais alto, não só
mais largo). Backfill reproduz o fluxo visual que já existia (esquerda
pra direita, quebra de linha) como ponto de partida do editor livre,
rastreando a MAIOR altura entre os campos da linha corrente pra saber
quanto pular ao quebrar (não um "+1" fixo -- ver bug do rastreia_atual
abaixo).

**`CamposManager`**: `novaLargura`/`editLargura` e os 2 `<select>`
correspondentes foram REMOVIDOS -- quem controla posição/tamanho agora
é só o grid arrastável. `adicionar()` posiciona o campo novo embaixo
de tudo que já existe (`proximaPosicaoLivre()`, x=0, y=maior
`posicao_y+altura` de todos, largura sugerida pelo tipo) -- o Criador
arrasta pra posição final depois. `salvarEdicao()` (editar nome/tipo/
fórmula/etc.) NÃO mexe mais em posição/tamanho -- isso evita uma
mudança de nome resetar um layout já arrumado. Novo método
`salvarLayout(array $posicoes)`: recebe a posição de TODOS os campos
de uma vez (é o que `grid.save()` do JS devolve), valida posse via
`$this->modulo->campos()->where('id', ...)` (um payload adulterado
tentando mexer em campo de outro módulo é ignorado silenciosamente) e
trava x/largura pra nunca ultrapassar as 12 colunas.

**Integração Livewire + GridStack (`resources/js/ficha-layout-editor.js`
+ `_ficha-layout-editor.blade.php`)**: em vez de sincronizar add/remove/
resize via eventos JS separados (complexo e frágil), o wrapper tem um
`wire:key` que é um hash de `id:x:y:w:h:nome:tipo` de TODOS os campos
-- muda sempre que algo relevante muda (arrastar, redimensionar, criar,
editar nome/tipo, excluir), o que faz o Livewire SUBSTITUIR o nó
inteiro (não só atualizar atributos), remontando o `x-data` do zero a
partir do HTML mais novo do servidor. O Blade renderiza cada campo com
`gs-x`/`gs-y`/`gs-w`/`gs-h`/`gs-id` -- o GridStack detecta e monta os
itens sozinho ao inicializar em cima do container, sem precisar passar
a lista de novo em JS.

**3 bugs reais encontrados rodando um arrasto de verdade num browser**
(nenhum foi pego só lendo o código -- só apareceram testando a
interação de fato, por isso vale registrar):
1. **`init()` chamado 2x**: `x-data="window.fichaLayoutEditor()"` no
   MESMO elemento que `x-init="init()"` -- Alpine já chama sozinho
   qualquer método chamado `init` que exista no objeto de `x-data`
   (convenção documentada), então declarar os dois juntos inicializa o
   GridStack DUAS vezes no mesmo elemento. Resultado: arrasto
   quebrado/instável. Corrigido removendo o `x-init` explícito.
2. **`this.$cleanup is not a function`**: a build do Alpine embutida
   no bundle do Livewire (não o pacote `alpinejs` avulso do
   `package.json`) não expõe esse magic nesta versão -- `if (typeof
   this.$cleanup === 'function')` degrada pra "sem cleanup explícito"
   em vez de quebrar o `init()` inteiro.
3. **`h` sumindo do payload**: `grid.save(false)` OMITE x/y/w/h quando
   o valor bate com o DEFAULT da biblioteca (x=0,y=0,w=1,h=1) -- como
   nenhum campo tinha altura ≠ 1 ainda, TODO item chegava sem a chave
   `h` nenhuma. `salvarLayout()` original exigia `isset($p['id'],
   $p['x'], $p['y'], $p['w'], $p['h'])` -- SEMPRE falso, então TODO
   arrasto era descartado em silêncio (sem erro nenhum, só não
   salvava). Corrigido com `?? 0`/`?? 1` dos dois lados (JS ao montar
   o payload, PHP ao ler) -- defesa dupla, não confia que o outro lado
   sempre manda as 5 chaves completas.

**4º bug, também só visível testando com dado real**: campo com
`rastreia_atual` (ex: "Pontos de Vida") renderiza um bloco "Atual/
Máximo" ABAIXO do input normal (ver `_campo-input-ficha.blade.php`) --
com `altura=1` esse bloco extra vazava visualmente por cima da linha
seguinte do grid. Corrigido em 2 lugares: `proximaPosicaoLivre()`
(campo novo com rastreia_atual nasce com altura=2) e o backfill da
migration (mesmo raciocínio, retroativo -- PV/PM de D&D e Tormenta20
foram re-migrados com altura=2 depois de achar o bug).

**Ficha do jogador (`ficha-editor.blade.php`)**: grid de 12 colunas
fixo (`grid-cols-12`), cada campo com `style="grid-column: {x+1} / span
{largura}; grid-row: {y+1} / span {altura};"` em `style` INLINE, não
classe Tailwind -- x/y/largura/altura são genuinamente dinâmicos por
campo (vindos do banco), diferente da largura sozinha (conjunto
fechado de 6 valores) que dava pra resolver com um `match` de classes
literais. `auto-rows-[70px]` casa com o `cellHeight:70` do GridStack,
pra ficha real parecer com o que o Criador desenhou. Abaixo de 640px
(`.ficha-grid-livre` em `app.css`, `!important` pra vencer o `style`
inline) tudo empilha numa coluna só -- mesmo breakpoint do
`oneColumnSize` do editor.

**Verificação:** 10 testes em `LarguraDeCampoTest.php` (reescrito --
os testes antigos do `<select>` de largura não existem mais):
auto-posicionamento de campo novo (com e sem rastreia_atual),
`salvarLayout` atualiza vários campos de uma vez / trava x+largura
em 12 / ignora campo de outro módulo, editar nome não mexe em
posição/tamanho, ficha do jogador usa grid-column/grid-row a partir
da posição salva, editor só aparece em papel=ficha com os atributos
gs-* certos. `php artisan test` completo -- 521 passed (1509
assertions). Testado ao vivo num browser de verdade (Playwright,
D&D "Combate"): arrastei "Pontos de Vida" de verdade com o mouse,
conferido tanto o estado interno do GridStack (`engine.nodes`) quanto
o banco de dados depois -- posição batendo exatamente com onde
larguei o mouse, incluindo resolução de colisão empurrando o campo
que já estava lá. Aplicado ao banco de dev (`php artisan migrate`,
com rollback+remigração depois de corrigir o bug do rastreia_atual)
-- conferido que os 258 campos existentes (D&D/Krigers/Tormenta) têm
posição sã, e que os 3 campos rastreia_atual (Pontos de
Vida/Vida/Mana) ficaram com altura=2.

Reordenar campos na LISTA de edição (setas ↑/↓, `ordem`) continua
existindo -- é uma sequência diferente e independente da posição
visual no grid (afeta em que ordem os campos aparecem naquela lista
administrativa, não onde aparecem na ficha).

## 2026-09-25 -- "Layout da Ficha" vira tela própria, separada de Editar Módulo

Usuário, logo depois do editor visual (GridStack) ficar pronto dentro de
"Editar Módulo": "não coloque no módulo pra alterar, faça uma nova tela
pra layout ficha que daí aparece como ficaria uma ficha e pode ser
alterada". Duas mudanças: (1) tirar o grid de dentro de CamposManager/
Editar Módulo, (2) uma tela nova que mostra a ficha COMPLETA (todos os
módulos papel=ficha do sistema, um atrás do outro, igual a ficha de
verdade do jogador already agrupa) em vez de um módulo isolado por vez.

**Nova rota** `criador.sistemas.layout-ficha` (`GET
sistemas/{sistema}/layout-ficha`) e `SistemaController::layoutFicha()`
-- autorização dono OU colaborador (`Sistema::podeEditarConteudo()`,
mesma régua de `ModuloController`), não a checagem mais estrita
"só dono" que `SistemaController::autorizarCriador()` usa pra
excluir/renomear o sistema em si.

**Novo componente `App\Livewire\Criador\LayoutFichaEditor`** (recebe
`Sistema`, não `Modulo`) -- busca TODOS os módulos papel=ficha do
sistema com os campos já carregados, e `salvarLayout(array $posicoes)`
mudou de escopo: antes validava posse contra UM módulo
(`$this->modulo->campos()`), agora contra QUALQUER módulo papel=ficha
DO SISTEMA (`Campo::whereIn('modulo_id', $idsModulosFicha)`) -- cada
módulo tem seu próprio grid GridStack na tela (uma seção por módulo,
mesmo agrupamento visual que `FichaEditor` do jogador já usa), então o
payload de cada `change` só contém ids daquele módulo, mas a validação
cobre o sistema inteiro por segurança.

**`CamposManager`**: `salvarLayout()` REMOVIDO de lá (só a tela nova
usa isso agora) -- `proximaPosicaoLivre()` continua (um campo novo
ainda nasce com uma posição inicial sã, só não dá mais pra
arrastar/redimensionar ALI; o Criador faz isso na tela nova depois).
O que antes era o grid embutido virou um aviso/link: "Pra arrastar/
redimensionar como estes campos aparecem na ficha, use a tela de
Layout da Ficha" -- só aparece quando o módulo é papel=ficha E já tem
algum campo (nada pra arrastar antes disso).

**Partial `_ficha-layout-editor.blade.php`** virou reutilizável --
antes assumia `$modulo`/`$campos` vindos implicitamente do escopo de
CamposManager (um só por página); agora recebe os dois explicitamente
e é incluído UMA VEZ POR MÓDULO dentro de
`layout-ficha-editor.blade.php` (a view do componente novo), cada
inclusão com seu próprio `wire:key`/grid GridStack independente. O
título "Layout da Ficha" (antes fixo dentro do partial) virou o nome
de cada MÓDULO (ex: "Atributos", "Combate", "Perícias"), já que agora
tem vários na mesma tela; o título da página em si ("Layout da
Ficha") subiu pra `criador/sistemas/layout-ficha.blade.php`.

**Verificação:** `LarguraDeCampoTest.php` reorganizado -- os testes de
`salvarLayout()` migraram de `Livewire::test(CamposManager::class,
['modulo' => ...])` pra `Livewire::test(LayoutFichaEditor::class,
['sistema' => ...])`; 2 testes novos confirmam que CamposManager
mostra o link (não o grid) pra papel=ficha e nada pra papel=catalogo;
2 testes novos confirmam que a tela nova mostra um grid POR módulo
(seção com o nome certo) e ignora módulo catálogo; 1 teste confirma o
aviso quando o sistema não tem nenhum módulo de ficha ainda; 3 testes
de autorização (dono/colaborador entram, criador sem relação nenhuma
toma 403). `php artisan test` completo -- 527 passed (1520
assertions). Conferido também num browser de verdade: "Editar Módulo"
(Combate, D&D) mostra só o aviso/link, sem grid nenhum; a tela nova
(`/criador/sistemas/1/layout-ficha`) mostra as 3 seções papel=ficha do
D&D (Atributos, Combate, Perícias) cada uma com seu próprio grid,
"Pontos de Vida" corretamente com 2 linhas de altura dentro da seção
Combate.

## 2026-09-25 -- Bug real: backfill de largura por tipo quebrava a ficha de Krigers

Usuário: "Reveja o layout de ficha ele está meio quebrado". Rodando a
tela "Layout da Ficha" ao vivo pros 3 sistemas (D&D, Tormenta20,
Krigers), D&D e Tormenta20 estavam certos, mas Krigers mostrava a
seção "Perícias" como 23 linhas INTEIRAS empilhadas (uma por perícia),
em vez do grid compacto de 4-por-linha que os outros sistemas têm.

**Causa raiz**: a migration `add_largura_a_campos` (mais cedo hoje, 1º
passo do "layout da ficha") dava largura=12 (linha inteira) de cara
pra TODO campo `tipo=texto` já existente, com a lógica "texto tende a
precisar de mais espaço (nome, descrição...)". Parecia razoável em
teoria, mas Krigers modela as 23 perícias do módulo papel=ficha
"pericias" como `tipo=texto` (guardam um valor livre tipo "+2", não um
número) -- então TODAS viraram linha inteira de uma vez, transformando
um grid compacto numa parede de campos empilhados. Conferido que
NENHUM outro campo papel=ficha de D&D/Tormenta é `tipo=texto` (só
Krigers tinha esse padrão) -- por isso só esse sistema quebrou.

**A lição**: o TIPO de um campo não diz nada sobre se o VALOR dele
costuma ser curto ou longo -- só o Criador sabe disso pro caso de uso
dele. Uma heurística "por tipo" pode fazer sentido como SUGESTÃO pra
CAMPO NOVO (o Criador vê o resultado na hora e corrige se achar
errado, é exatamente o que `Campo::larguraPadraoParaTipo()` continua
fazendo em `CamposManager::adicionar()` -- ISSO não mudou), mas é
perigosa como mudança RETROATIVA em campos que o Criador nunca
escolheu largura nenhuma pra começo de conversa -- ele nunca pediu
aquele valor, só herdou de uma regra genérica que não sabia nada sobre
o caso dele.

**Corrigido**: `add_largura_a_campos` (a migration em si, já que ainda
não tinha sido commitada) teve as 3 atualizações por tipo
(texto→12, referencia→6, lista/dado→4) REMOVIDAS -- agora todo campo
pré-existente nasce em 1/4 (`Campo::LARGURA_QUARTO`), sem exceção,
igual ao grid auto-fill antigo (~180px por caixa, do mesmo jeito pra
qualquer tipo). Rollback + remigração das duas migrations de layout
(`add_largura_a_campos` + `add_posicao_a_campos`, nessa ordem -- a
segunda lê a largura já definida pela primeira pra calcular x/y)
aplicada ao banco de dev.

**Verificação:** nenhum teste quebrou (a suposição por tipo nunca foi
coberta por Pest -- `RefreshDatabase` roda as migrations num banco
vazio, então o backfill nunca tinha linha nenhuma pra atualizar durante
os testes; só aparecia rodando contra dado de verdade). `php artisan
test` completo -- 527 passed (1520 assertions), sem mudança. Conferido
ao vivo nos 3 sistemas depois da remigração: D&D e Tormenta20
continuam idênticos a antes (não tinham campo texto nenhum em
papel=ficha pra começo de conversa); Krigers agora mostra as 23
perícias no mesmo grid compacto de 4-por-linha que os outros dois já
tinham.

## 2026-09-28 -- Bug real: mexer num módulo colapsava os campos dos OUTROS módulos na tela

Usuário: "Quando eu vou mexer em um módulo o outro esconde porém ele
parece agrupar todos os campos daquele módulo e deixar um em cima do
outro acredito que deva ser apenas visual o bug" -- correto, era só
visual (o banco nunca corrompia nada), mas o bug era real e sério:
reproduzido de propósito num browser antes de mexer em qualquer
código (arrastar "Iniciativa" no módulo "Combate" do D&D), os módulos
"Atributos" e "Perícias" (que eu nem toquei) tiveram TODOS os campos
deles colapsados uns em cima dos outros na tela.

**Causa raiz**: a tela "Layout da Ficha" (2026-09-25) tem um grid
GridStack POR módulo na mesma página, cada um dentro de um
`wire:key="layout-editor-{id}-{hash}"` que muda quando aquele módulo
específico é alterado -- a ideia era: módulo que mudou, o Livewire
troca o nó inteiro (o `x-data` reinicializa o GridStack do zero);
módulo que não mudou, o `wire:key` bate igual e o Livewire "não mexe".
Só que `salvarLayout()` de QUALQUER módulo re-renderiza o componente
INTEIRO (`LayoutFichaEditor`), que inclui TODOS os módulos de novo --
e pra módulos com `wire:key` IGUAL ao anterior, o Livewire não troca o
nó, mas ainda ENTRA nele pra comparar atributo por atributo contra o
HTML puro recém-renderizado. Como o GridStack tinha adicionado estilo
inline (`transform`/posição) que o Blade puro nunca gera, o Livewire
"corrigia" isso removendo o estilo -- todos os campos daquele módulo
perdiam a posição calculada e colapsavam pro canto superior esquerdo,
uns em cima dos outros.

**Corrigido**: `wire:ignore` no wrapper de cada grid de módulo (em
`_ficha-layout-editor.blade.php`) -- impede o Livewire de sequer olhar
pra dentro do elemento depois do primeiro render. Continua
coexistindo com o `wire:key` que já existia: quando o PRÓPRIO módulo
muda, a chave diferente faz o Livewire trocar o nó inteiro (criação
de um elemento novo, não uma correção dentro de um existente --
`wire:ignore` não impede isso, só impede PATCH dentro de um nó cuja
identidade não mudou).

**Verificação:** reproduzido ANTES da correção com Playwright de
verdade (arrastar um campo de "Combate", conferir visualmente que
"Atributos"/"Perícias" colapsaram) e confirmado CORRIGIDO depois
(mesmo arrasto, os outros 2 módulos continuam intactos, e o campo
arrastado persistiu certo no banco). 1 teste novo (trava que
`wire:ignore` continua no HTML -- o comportamento dinâmico de verdade
só dá pra confirmar num browser, documentado no próprio teste). `php
artisan test` completo -- 528 passed (1521 assertions).

## 2026-09-28 -- Puxador de redimensionar invisível por padrão (bug de descoberta, não de funcionamento)

Usuário: "Não estou conseguindo redimensionar só arrastar as coisas".
Investigado num browser de verdade: o redimensionamento em si FUNCIONA
(GridStack já suportava, sem nenhum código extra necessário) -- o
problema é que o puxador (canto inferior direito) usa o comportamento
padrão `autohide` do GridStack: fica com `display:none` o tempo
inteiro, e só vira visível com o mouse parado exatamente em cima do
pixel dele (uma área de ~20x20px, sem nenhuma pista visual de que
existe ali) -- na prática, indistinguível de "não existir".

**Corrigido**: `alwaysShowResizeHandle: true` nas opções do
`GridStack.init()` (`resources/js/ficha-layout-editor.js`) -- o
puxador fica sempre visível, não só no hover preciso. Também
restilizado (`_ficha-layout-editor.blade.php`) -- o ícone cinza padrão
do GridStack (feito pra um fundo claro) virou um quadradinho pequeno
na cor de destaque do tema, com uma seta em vez do ícone original,
pra ficar claramente clicável sem competir visualmente com o resto da
caixa.

**Verificação:** só dá pra confirmar num browser de verdade (é
puramente JS/CSS, Pest não executa nada disso) -- testado ANTES da
correção (handle só aparecia com hover pixel-perfeito, confirmado via
`getComputedStyle().display` mudando de `none` pra `block` só depois
de posicionar o mouse exatamente ali) e DEPOIS (handle já `visible:
true` assim que a página carrega, redimensionar funciona de primeira
sem precisar de hover nenhum antes -- testado arrastando o puxador de
"Classe de Armadura" de w=3,h=1 pra w=5,h=2 direto). `php artisan
test` completo -- 528 passed (1521 assertions), sem mudança (nada
aqui é testável por Pest).

## 2026-09-28 -- "Layout da Ficha" mostra TODOS os módulos, com setas pra reordenar

Usuário: "No layout da ficha quero que apareça também os outro módulos
e o criador possa alterar qual aparece primeiro" -- até aqui a tela só
mostrava os módulos papel=ficha (Atributos/Combate/Perícias); os de
catálogo (Classes, Raças, Magias, Antecedentes etc.) ficavam de fora,
e não existia nenhum jeito de mudar a ORDEM das seções direto dali
(precisava ir em "Módulos" separadamente).

**`LayoutFichaEditor`**: `modulosFicha()` virou `modulos()`, sem o
filtro `where('papel', ...)` -- agora traz TODOS os módulos do
sistema, na mesma ordem (`Sistema::modulos()` já ordena por `ordem`)
que a ficha de verdade do jogador usa pra mostrar as seções. Novo
`mover(int $id, string $direcao)` -- CÓPIA do mesmo mecanismo de
`ModulosIndex::mover()` (troca a `ordem` com o vizinho na lista
completa), só que acessível direto desta tela, e operando nos módulos
de ficha E catálogo juntos (reordenar um de catálogo em relação a um
de ficha é válido -- ambos aparecem na mesma tela do jogador, só o
CONTEÚDO de cada seção é diferente).

**`layout-ficha-editor.blade.php`**: cada seção ganhou as mesmas
setas ↑/↓ que `ModulosIndex`/`CamposManager` já usam (desabilitadas
nas pontas via `$loop->first`/`$loop->last`), e um selo "atributos da
ficha"/"catálogo" pra deixar claro o tipo de cada uma. Módulo
papel=ficha continua mostrando o grid GridStack de sempre; módulo
papel=catalogo agora mostra uma PRÉVIA (não funcional -- não existe
Ficha nenhuma aqui) com a contagem de itens públicos e um mockup do
"Selecione.../Adicionar" que a ficha de verdade usa, só pra dar noção
do formato/tamanho da seção -- o que dá pra mexer ali é só a ORDEM,
não o conteúdo (isso continua em "Catálogo de Itens").

**Por que reaproveitar `wire:key`/`wire:ignore` sem problema**: cada
seção já tinha `wire:key="modulo-{{ $modulo->id }}"` (chave estável,
baseada só no id, não muda quando a ORDEM muda) -- reordenar só faz o
Livewire REPOSICIONAR o nó existente na lista (mesma chave = mesmo
elemento, só troca de lugar), não recriar nem repatchar o conteúdo. O
`wire:ignore` que já protegia o grid de cada módulo (ver a correção
de 2026-09-28 mais cedo) continua funcionando igual, porque mover um
módulo de posição nunca dispara um patch de ATRIBUTOS dentro dele.

**Verificação:** testes atualizados em `LarguraDeCampoTest.php` -- o
teste que antes afirmava "não mostra módulo de catálogo" foi reescrito
pra "mostra módulo de catálogo com prévia, sem grid" (contagem de
itens públicos, só os módulos de ficha têm `grid-stack`); novo teste
confirma que `mover()` troca a ordem de um módulo de catálogo com um
de ficha; teste do "sistema vazio" ajustado pro texto genérico ("nenhum
módulo", não mais "nenhum módulo de ficha"). `php artisan test`
completo -- 529 passed (1524 assertions). Conferido também ao vivo
(D&D): as 3 seções de ficha + as 8 de catálogo aparecem todas juntas,
na sequência certa; clicar "mover pra cima" em "Classes" troca de
lugar com "Antecedentes" corretamente, e os 3 grids de ficha acima
continuam intactos (nenhuma regressão da correção anterior de
`wire:ignore`).

## 2026-09-28 -- Layout da Ficha esconde módulo inativo/só-pro-mestre, igual a ficha de verdade

Usuário, logo depois de "mostrar todos os módulos": "Faltou esconder
os módulos que é só para o mestre ver". Correto -- a versão anterior
mostrava TODOS os módulos do sistema, sem levar em conta `ativo` nem
`visivel_para_jogador` (flag que `ModulosIndex::
alternarVisivelParaJogador()` já deixava o Criador marcar num módulo
de catálogo, tipo "Criaturas" sendo um bestiário só de referência do
mestre) -- inconsistente com a PRÓPRIA proposta da tela ("é assim que
a ficha vai aparecer pra quem estiver jogando"), já que
`Ficha::modulosFicha()`/`FichaEditor::modulosCatalogo()` (a ficha de
verdade) sempre filtraram por esses 2 campos.

**`LayoutFichaEditor::modulos()`**: ganhou `where('ativo',
true)->where('visivel_para_jogador', true)` -- as mesmas 2 condições
que a ficha de verdade já aplicava, unificadas numa query só (papel=
ficha nunca tem `visivel_para_jogador=false` de qualquer jeito, esse
flag só é alternável em módulo papel=catalogo, então não precisa de
`if` separado por papel).

**`mover()`**: passou a operar na lista JÁ FILTRADA (`$this->
modulos()`), não mais na lista completa do sistema -- senão "subir" um
módulo visível poderia trocar de `ordem` com um vizinho OCULTO
(inativo ou só-mestre) sem nenhuma mudança aparecer na tela, parecendo
que o botão não fez nada.

**Aviso novo**: quando existe módulo escondido, aparece uma linha no
fim da tela ("N módulo(s) inativo(s) ou só pro mestre não aparece(m)
aqui -- o jogador também não veria"), com link pra "Módulos" --
evita o Criador estranhar "cadê meu módulo de Criaturas?" sem
explicação nenhuma.

**Verificação:** 3 testes novos em `LarguraDeCampoTest.php` -- módulo
inativo some da tela (com o aviso aparecendo), módulo catálogo
"visivel_para_jogador=false" some da tela, e `mover()` PULA um módulo
oculto no meio da lista ao trocar de posição dois módulos visíveis.
`php artisan test` completo -- 532 passed (1531 assertions).
Conferido também ao vivo (D&D): marquei "criaturas" como só-mestre
via tinker, confirmei que sumiu da tela com o aviso aparecendo, e
desmarquei de novo depois.

## 2026-09-28 -- Bug real: cada campo do editor de Layout da Ficha tinha uma barrinha de scroll própria, sempre visível

Usuário reportou "fica com o negócio de scrollar do lado" nas caixas
de campo da tela "Layout da Ficha" -- pedindo que só aparecesse
quando realmente necessário.

**Causa raiz:** o CSS do próprio GridStack.js (importado via
`gridstack/dist/gridstack.min.css` em `ficha-layout-editor.js`) já
define `.grid-stack>.grid-stack-item>.grid-stack-item-content` com
`overflow-y: auto` -- 3 classes de especificidade. A regra própria
deste projeto, em `_ficha-layout-editor.blade.php`, usava
`.ficha-layout-grid .grid-stack-item-content { overflow: hidden; }`
-- só 2 classes, MENOS específica -- então a regra do GridStack
sempre ganhava, mesmo o código dando a entender que `overflow:
hidden` estava valendo. Resultado: como o mockup de cada campo
(rótulo + placeholder) é uns 14px mais alto do que a caixa de altura
1 linha (52px de área útil depois de descontar margin/border do
GridStack), TODO campo de altura 1 (ou seja, a maioria) mostrava
uma barra de scroll vertical embutida -- sem nenhuma necessidade real
de rolar nada, era só o conteúdo levemente maior que a caixa.
Confirmado ao vivo via Playwright: os 28 campos de Krigers (Atributos
+ Perícias) tinham `overflow-y: auto` computado e `scrollHeight` 14px
maior que `clientHeight`.

**Fix em 2 partes** (mesmo arquivo,
`_ficha-layout-editor.blade.php`): (1) `overflow: hidden !important`
na regra -- mesmo padrão que esse arquivo já usa pra vencer outros
estilos padrão do GridStack (`.grid-stack-placeholder-content` e
`.ui-resizable-se` já usavam `!important` por esse mesmo motivo). (2)
Como `!important` sozinho trocava "scroll" por "conteúdo cortado"
(a caixa "0"/"texto" aparecia com o rodapé cortado -- print
confirmado pelo usuário), enxuguei o espaçamento vertical do mockup
pra caber sem cortar nada: padding do wrapper `.5rem`->`.375rem`,
margem do rótulo `mb-1`->`mb-0.5`, padding vertical da caixa de valor
`py-1.5`->`py-1`, e `leading-tight` no rótulo e na caixa de valor
(ambos usavam `leading` normal do navegador, que sobra espaço
desnecessário numa fonte pequena de uma linha só).

**Verificação:** reconferido ao vivo via Playwright -- os mesmos 28
campos de Krigers agora têm `scrollHeight === clientHeight` (nenhum
overflow, logo nenhuma barra e nenhum corte), print comparado antes/
depois confirmando visualmente que "0"/"texto" aparecem completos.
`php artisan test --filter=LarguraDeCampoTest` -- 21 passed (56
assertions), sem mudança de comportamento funcional (fix é 100%
visual/CSS).

## 2026-09-28 -- Krigers ganha a tabela de equipamento mundano (armas, armaduras, munições, poções)

Usuário mandou um documento HTML (itens.html) com a tabela de
equipamento do Krigers -- armas corpo-a-corpo e à distância, armaduras
leves/médias/pesadas, escudos, munições e poções, cada categoria com
mecânica própria (dano/CA/efeito) -- pedindo pra cadastrar no sistema
(banco de dev) e no seeder.

**Por que os 3 campos de `itens` (Tipo/Raridade/Valor (PO)) não
bastavam**: esse conjunto foi pensado pra ITEM MÁGICO avulso (mesmo
modelo usado em `DndSistemaSeeder::seedItens()` -- "Espada Longa +1",
"Anel de Proteção" etc., cada um só com um valor em PO e uma
raridade). A tabela nova é OUTRA COISA -- equipamento mundano de
combate, onde o que importa é a MECÂNICA (dano de cada arma, CA de
cada armadura, efeito de cada poção), não characteristics de item
mágico raro.

**`KrigersSistemaSeeder::seedItens()`** ganhou 3 campos novos, todos
`Campo::TIPO_TEXTO` de propósito (mesma decisão já tomada em
2026-09-22 pra "Perícias treinadas" -- não compensa o esforço de um
campo estruturado à parte quando o valor já é auto-suficiente como
texto):
- **Preço** -- substitui `Valor (PO)` (`Campo::TIPO_NUMERO`) pra estes
  itens porque o documento usa 2 moedas diferentes lado a lado ("5
  PP", "1 PO") sem definir taxa de conversão entre elas -- forçar tudo
  num único número exigiria inventar uma taxa que a fonte não dá.
- **Mecânica** -- dano de arma ("1d8 cortante"), fórmula de CA de
  armadura ("14 + Agilidade (máx. +2)") ou efeito de poção ("Recupera
  2d4+2 Pontos de Vida") -- 3 conceitos diferentes, mas todos "o
  número/dado que esse item concede", por isso um campo só.
- **Detalhes** -- características de arma ("Acuidade, Leve"),
  propriedades de armadura ("Força 1"), ou pra qual arma serve uma
  munição ("Para: Arcos") -- peso da arma, quando informado no
  documento, foi embutido no fim deste campo ("... Peso: 3 T.") em vez
  de virar uma coluna própria só pra isso (a maioria das linhas do
  documento não informa peso -- "-").

`Tipo` ganhou a opção **"Munição"** (não existia -- as 3 opções mais
próximas, "Arma"/"Outro", não descrevem bem flecha/bala).

**Novo arquivo `database/seeders/KrigersItensSeeder.php`** (conteúdo,
mesma separação estrutura/conteúdo de sempre -- este seeder só usa
`item()` com os ids de Campo que `KrigersSistemaSeeder::seedItens()`
já criou, não define nenhum Campo novo): as 54 entradas da tabela
(21 armas corpo-a-corpo, 13 à distância, 3 armaduras leves, 5 médias,
4 pesadas, 3 escudos, 3 munições, 2 poções), com pequenas
normalizações de nomenclatura na hora de transcrever pra "Detalhes"
(ex: "2M" virou "Duas Mãos", "D.Longa" virou "Distância Longa",
"D-F" virou "Desvantagem em Furtividade") -- mais legível sem mudar o
efeito mecânico.

`database/seeders/DatabaseSeeder.php`: nova chamada
`(new KrigersItensSeeder())->seed($krigers, $criador, $krigersModulos['itens'])`,
logo depois de `KrigersClassesAdicionaisSeeder`.

**Verificação:** 7 testes novos em `KrigersItensSeederTest.php` --
estrutura ganha os 3 campos novos + opção "Munição", as 54 entradas
existem, arma grava dano/características certos (sem tentar usar
`Valor (PO)`), armadura grava a fórmula de CA mesmo não sendo um
número puro, munição grava pra qual arma serve, poção grava o
efeito, idempotência (rodar duas vezes não duplica). `php artisan
test` completo -- 539 passed (1568 assertions). Aplicado ao sistema
"Krigers" já existente no banco de dev (id=26) via tinker -- conferido
que os 54 itens aparecem certos na tela "Catálogo de Itens" do
Criador (`/criador/sistemas/26/modulos/24/conteudos`), com "54 itens
no catálogo" no topo da lista.

## 2026-09-28 -- Layout da Ficha: o próprio MÓDULO ganha posição/tamanho livres, não só os campos dentro dele

Usuário: "Teria como o criador controlar quanto de espaço cada modulo
vai ocupar exemplo deixar as pericias do lado direito de atributos e
deixar ela mais comprida do que larga?" -- até aqui, "Layout da Ficha"
só deixava arrastar/redimensionar CAMPOS dentro de um módulo; os
MÓDULOS entre si só podiam ser reordenados verticalmente (setas pra
cima/baixo), sempre um embaixo do outro, sempre largura inteira.
Perguntado se queria posição livre pros módulos (igual já existe pra
campo) ou só um controle de largura simples com encaixe automático
por ordem -- escolheu **livre**.

**Escopo: só módulo papel=ficha entre si.** Um módulo papel=catalogo
(classes, magias, itens...) é um SELETOR de item, não um grid de
campo -- não tem "conteúdo interno" que ganhe algum sentido novo ao
virar mais largo/estreito/alto. Unificar os dois tipos no mesmo
mecanismo de arrasto seria um retrabalho bem maior (a tela de
catálogo do jogador tem fluxo de adicionar/remover totalmente
diferente da seção de atributos, um formulário só com "Salvar
Atributos") sem ganho real pro pedido feito -- o exemplo do próprio
usuário (Perícias do lado de Atributos) já é 100% papel=ficha.
Catálogo continua exatamente como estava (setas pra cima/baixo,
`LayoutFichaEditor::mover()`).

**Migration `add_layout_a_modulos.php`**: `modulos` ganha
`layout_x`/`layout_y`/`layout_largura`/`layout_altura` -- MESMO grid
de 12 colunas e MESMA unidade de altura (cellHeight 70px) que o grid
de campo já usa, de propósito: 1 linha de módulo vale visualmente o
mesmo que 1 linha de campo, uma unidade mental só pra tela inteira.
Backfill: reproduz o empilhamento vertical de largura inteira que já
existia (um módulo embaixo do outro, na ordem de `ordem`) -- ponto de
partida idêntico ao visual de antes; altura de cada módulo = o quanto
os campos dele já ocupavam (`MAX(posicao_y + altura)` dos seus
campos) + 1 linha pro cabeçalho da seção.

**`App\Models\Modulo`**: 4 colunas novas em `$fillable`+casts;
`layout_x`/`layout_largura`/`layout_altura` (mas não `layout_y`)
entram em `$attributes` (mesmo gotcha do Eloquent já documentado ali
pra `papel`/`visivel_para_jogador` -- um `create()` que omite a coluna
fica `null` em memória até um refresh, e `null` vira `gs-x=""` no
HTML, quebrando o GridStack). `layout_y` fica de fora dos defaults
estáticos de propósito -- `ModuloController::store()` sempre calcula
e passa esse explicitamente (`MAX(layout_y + layout_altura)` dos
módulos ficha já existentes), pra um módulo novo nascer EMBAIXO dos
que já existem, não sobrepondo em y=0. `ClonadorDeSistema` também
passou a copiar os 4 campos ao duplicar um Sistema (preserva o layout
que o criador já tinha desenhado).

**`LayoutFichaEditor`**: `modulos()` virou 2 métodos --
`modulosFicha()` (só papel=ficha) e `modulosCatalogo()` (só
papel=catalogo). `mover()` agora só opera em `modulosCatalogo()` (não
existe mais pra ficha). Novo `salvarLayoutModulos(array $posicoes)`
-- exatamente o mesmo formato/limites de `salvarLayout()` (campo):
clampa x/largura pra nunca passar de 12 colunas, escopado a
`papel=ficha` DESTE sistema (ignora payload adulterado tentando
mexer em módulo catálogo ou de outro sistema).

**Grid dentro de grid**: `layout-ficha-editor.blade.php` ganhou um
GridStack EXTERNO (`layoutModulosEditor()`, novo
`resources/js/layout-modulos-editor.js`) que arranja os MÓDULOS entre
si; o grid de CAMPOS de cada módulo (já existente,
`_ficha-layout-editor.blade.php`) continua exatamente igual, só que
agora incluído DENTRO de cada item do grid externo. GridStack suporta
isso nativamente (".grid-stack" aninhado dentro de
".grid-stack-item-content", cada instância só enxerga
".grid-stack-item" filho DIRETO do seu próprio container) --
confirmado ao vivo que os dois níveis não competem pelo mesmo gesto
de arrastar. `handle: '.modulo-drag-handle'` no grid externo restringe
o arraste de módulo ao cabeçalho da seção (nome + badge) -- sem isso,
o mousedown pra arrastar um CAMPO lá dentro seria capturado pelo grid
de fora também, já que os dois ocupam a mesma região da tela.

`wire:ignore` no item do grid EXTERNO também (mesmo raciocínio já
documentado pro grid de campo, 2026-09-28 mais cedo: sem isso, mexer
NUM módulo re-renderiza o componente inteiro e o Livewire entra nos
módulos que não mudaram pra "corrigir" atributos, apagando o estilo
inline que o GridStack aplicou). Como o wire:key do módulo (hash de
`id:layout_x:layout_y:layout_largura:layout_altura:nome`) só muda
quando o PRÓPRIO módulo se move/redimensiona -- nunca quando um CAMPO
dele se move -- o wire:ignore externo não atrapalha o mecanismo já
existente do grid de campo (que segue reagindo normalmente a mudanças
nos seus próprios campos; só fica "adormecido" nesse cenário
específico, que de qualquer forma só importava pra uma navegação nova
de página, não pra uma ação ao vivo na mesma sessão).

**Overflow do módulo: diferente do campo, de propósito.** Os
MOCKUPS de campo (na tela de layout) usam `overflow: hidden` -- são
só placeholders visuais, não tem nada de real pra esconder. O MÓDULO
guarda um grid de campo de VERDADE lá dentro -- se o Criador deixar
um módulo baixo/estreito demais pro que cabe (ex: "Perícias" apertada
com muitos campos), esconder sem aviso faria parecer que um campo
sumiu. Por isso o módulo usa `overflow-y: auto` (o próprio default do
GridStack, deixado de propósito) -- aparece uma barra de rolagem
DENTRO da caixa do módulo nesse caso, sinalizando "precisa de mais
altura" em vez de esconder dado de verdade.

**Ficha de verdade do jogador** (`ficha-editor.blade.php`): a seção
de atributos (que antes só empilhava `@foreach ($modulosFicha ...)`)
virou um grid `.ficha-grid-livre grid grid-cols-12` também, com cada
módulo posicionado via `grid-column`/`grid-row` inline a partir de
`layout_x/y/largura/altura` -- mesmo raciocínio de estilo inline (não
dá pra virar classe Tailwind, valores genuinamente dinâmicos) já
usado um nível abaixo pro grid de CAMPO dentro de cada módulo. Um
módulo catálogo continua renderizando exatamente como antes (card
próprio, empilhado, com seletor/adicionar funcional).

**Verificação**: 8 testes novos em `LarguraDeCampoTest.php` (total
agora 28 nesse arquivo) -- grid externo mostra gs-x/gs-y/gs-w/gs-h
certos pros módulos, `salvarLayoutModulos` atualiza múltiplos módulos
de uma vez / clampa em 12 colunas / ignora módulo catálogo / ignora
módulo de outro sistema, `mover()` só mexe em catálogo (novo teste
confirma que um id de módulo ficha não faz nada), ficha do jogador
usa grid-column/grid-row a partir do layout do módulo (Perícias
literalmente do lado de Atributos, mais alta que larga, no teste),
módulo novo nasce embaixo dos que já existem via
`ModuloController::store()`. `php artisan test` completo -- 546
passed (1587 assertions).

Testado ao vivo (Krigers, sistema id=26) via Playwright: redimensionar
um módulo (arrastando o canto) e mover outro (arrastando o cabeçalho)
persistem corretamente no banco a cada ação, sem erro de console.
Depois de posicionar "pericias" ao lado de "Atributos" (mais estreita
e bem mais alta) diretamente no banco pra um print limpo, conferido
que TANTO a tela "Layout da Ficha" quanto a ficha de verdade do
personagem "Nihil" (jogador/personagens/11) mostram o mesmo arranjo
lado a lado -- a ficha real com os campos funcionais (inputs de
verdade, com os valores salvos do personagem), a tela do criador com
os mockups. Revertido pro empilhamento padrão (largura inteira, um
embaixo do outro) depois do teste, pra não deixar uma decisão de
layout arbitrária no sistema Krigers sem o usuário ter pedido.

## 2026-09-28 -- Layout da Ficha: módulo catálogo também vira arrastável/redimensionável (não só ficha)

Usuário, logo depois de ganhar posição livre pros módulos papel=ficha:
"Faça poder alterar os outros módulos" -- pedindo pra estender o MESMO
mecanismo (arrastar/redimensionar no grid de 12 colunas) pros módulos
papel=catalogo (classes, magias, itens...), que até aqui continuavam só
reordenáveis por setas pra cima/baixo.

**Por que topar isso agora e não antes**: na primeira rodada (mesmo dia,
mais cedo), catálogo tinha ficado de fora de propósito -- "é um seletor
de item, não um grid de campo, não tem conteúdo interno que ganhe
sentido novo ficando mais largo/estreito". Isso continua verdade (o
CONTEÚDO de um catálogo não é arrastável), mas o usuário deixou claro
que quer controlar aonde CADA seção cai na página, catálogo incluso --
não só as de atributos. `layout_x/y/largura/altura` já existiam no
schema pra TODO módulo (a migration de mais cedo criou a coluna sem
filtrar por papel, só o backfill é que era só pra ficha) -- não precisou
mexer em schema, só terminar o backfill e ligar o mecanismo.

**Migration `backfill_layout_catalogo_a_modulos.php`** (pura de dados,
não mexe em coluna): até aqui todo módulo catálogo estava com
`layout_x=0, layout_y=0` (o default cru da coluna, nunca populado) --
juntar todos no MESMO grid livre sem corrigir isso faria todos os
catálogos nascerem exatamente empilhados um em cima do outro (x=0,y=0).
Empilha cada catálogo (largura inteira, um embaixo do outro, na ordem
de `ordem`) começando logo ABAIXO de onde os módulos ficha daquele
sistema já terminam -- mesmo ponto de partida visual que a tela já
tinha (ficha primeiro, catálogo depois), só que agora como coordenadas
de verdade em vez de fluxo automático.

**`LayoutFichaEditor`**: `mover()` foi REMOVIDO (não sobrou nenhum tipo
de módulo que ainda precise de "subir"/"descer" por seta -- os dois
usam posição livre agora). `salvarLayoutModulos()` perdeu o
`->where('papel', Modulo::PAPEL_FICHA)` -- passa a aceitar qualquer
módulo do sistema, ficha ou catálogo.

**`layout-ficha-editor.blade.php`**: as 2 seções separadas (grid livre
só pra ficha + lista com setas só pra catálogo) viraram UMA seção só --
um único `.grid-stack.layout-modulos-grid` com TODOS os módulos
visíveis, ficha e catálogo, cada um com seu próprio cabeçalho-alça
("arraste pra mover, puxe o canto pra redimensionar"). O que difere
dentro de cada caixa continua sendo só o CONTEÚDO: papel=ficha mostra o
grid de campo (arrastável, já existia); papel=catalogo mostra a mesma
prévia de mentirinha de antes (nota + Selecione.../Adicionar
desabilitados), só que agora dentro de uma caixa que TAMBÉM se arrasta/
redimensiona.

**Ficha de verdade do jogador também precisou mudar** (não só o
editor) -- senão vira uma promessa quebrada ("é exatamente assim que a
ficha vai aparecer", texto que já existe na tela do Criador desde o
início desta feature). Antes, `ficha-editor.blade.php` tinha DOIS
blocos bem separados: um card só pra atributos (grid livre, com
"Salvar Atributos" no rodapé DELE) e uma lista de cards individuais
empilhados pro catálogo (cada um com seu próprio seletor/adicionar).
Unificados num SÓ grid livre (`.ficha-grid-livre`) com um módulo POR
caixa (ficha e catálogo agora ficam visualmente idênticos -- borda,
fundo, padding -- só o conteúdo interno muda), posicionados por
`layout_x/y/largura/altura` igual o editor. "Salvar Atributos" SAIU de
dentro do grid -- não faz mais sentido "no fim da seção de atributos"
quando um módulo ficha pode estar em QUALQUER canto da página,
intercalado com catálogo -- virou uma barra fixa logo ACIMA do grid,
sempre visível (ação global, salva todos os campos de todos os módulos
ficha de uma vez, independente de onde cada um foi desenhado).

**Verificação**: testes atualizados/novos em `LarguraDeCampoTest.php`
(total 27 nesse arquivo -- os 2 testes de `mover()` que dependiam do
método removido viraram 1 teste confirmando que módulo catálogo entra
no MESMO grid externo com gs-x/gs-y/gs-w/gs-h próprios; o teste que
confirmava "catálogo é ignorado por salvarLayoutModulos" foi invertido
pra confirmar o oposto; 2 testes novos pra ficha do jogador --
catálogo ao lado de um ficha, com grid-column/grid-row certos E
continuando 100% funcional, select com item de verdade escolhível).
`php artisan test` completo -- 546 passed (1594 assertions).

Testado ao vivo (Krigers) via Playwright: confirmado que nenhum botão
de mover() sobrou na tela; redimensionar um módulo catálogo ("Caminhos",
de largura inteira pra 7 colunas) persiste no banco imediatamente,
restaurado pra largura inteira depois do teste. Ficha de verdade do
personagem "Nihil" conferida com screenshot -- "Salvar Atributos" numa
barra fixa no topo, "Classes" (catálogo, com "Caçador" já escolhido)
renderizando 100% funcional na nova estrutura de grid, mesmo visual de
caixa que os módulos de atributos.

## 2026-09-29 -- Bug real: expandir um item de catálogo na ficha do jogador quebrava o layout

Usuário: "Quando o jogador mexe na ficha e coloca para expandir um item
esta expandindo fora da coisa e esta quebrando o layout".

**Causa raiz**: o grid de MÓDULOS da ficha do jogador (`ficha-editor.
blade.php`, unificado no dia anterior pra caber ficha+catálogo lado a
lado) usava `auto-rows-[70px]` -- linha de altura FIXA, mesma unidade
do grid de CAMPO um nível abaixo (onde faz sentido, casa com o
cellHeight do editor GridStack do Criador). Só que um módulo catálogo
tem conteúdo que EXPANDE em tempo real -- o botão "ver tudo" de um item
escolhido (`x-show="expandido"`) mostra descrição + todos os campos do
item, crescendo a altura de verdade da caixa. Como a linha do grid
CSS ficava travada em 70px e a caixa não tinha nenhum `overflow`
definido (default `visible`), o conteúdo expandido vazava por cima do
que vinha depois na página -- exatamente o que o usuário relatou.

**Fix**: só a linha do grid de MÓDULOS virou `[grid-auto-rows:
minmax(70px,auto)]` (sintaxe de propriedade arbitrária do Tailwind,
suportada desde 3.1 -- projeto usa 3.4.19). Uma linha do CSS Grid com
`minmax(min,auto)` cresce pra caber o maior conteúdo que a toca, e
como os módulos são posicionados por NÚMERO DE LINHA (não por pixel
fixo), tudo que vem em linhas seguintes automaticamente desce pra dar
espaço -- sem sobrepor nada. O grid de CAMPO (dentro de um módulo
ficha) continua fixo em 70px, de propósito -- não tem esse tipo de
conteúdo que expande, então não precisa desse comportamento (e mudar
lá poderia fazer a altura de um módulo ficha divergir do que o
Criador viu no editor GridStack, que usa cellHeight fixo).

**Verificação**: teste novo em `LarguraDeCampoTest.php` confirma a
classe `[grid-auto-rows:minmax(70px,auto)]` no grid de módulos e
`auto-rows-[70px]` continuando fixo no de campo. `php artisan test`
completo -- 554 passed. Testado ao vivo (Krigers, personagem "Nihil"):
expandi o "ver tudo" de "Caçador" (12 campos, texto longo) e conferi
via JS que nenhuma caixa de módulo do grid externo colide com outra
depois -- tudo que vinha após "Classes" desceu ~5600px pra dar espaço,
sem sobreposição nenhuma.

## 2026-09-29 -- Módulo catálogo ganha "escolha única" (o jogador só pode ter 1 item por vez)

Usuário: "faça com que no modulo o criador pode colocar a opção de
escolher apenas um". Até aqui TODO módulo catálogo deixava o jogador
escolher quantos itens quisesse, sem limite -- correto pra "Classes"
(multiclasse é uma feature de propósito, ver `Ficha::classesAtuais()`
e a soma de nível de todas as classes escolhidas), mas sem sentido
nenhum pra algo como "Raça" ou "Antecedente", onde só faz sentido ter
um só -- e nada impedia o jogador de escolher dois hoje.

**Migration**: `modulos` ganha `selecao_unica` (boolean, default
false). Opt-in por módulo, decisão do Criador -- não é automático por
`papel_catalogo` (raça/classe), porque mesmo "genérico" pode ser
único (Antecedente) ou múltiplo (Magias, Itens) dependendo do
sistema.

**`Modulo`**: `selecao_unica` em `$fillable`+cast+`$attributes`
(mesmo gotcha do Eloquent já documentado ali -- `create()` que omite
a coluna fica `null` em memória até um refresh).

**`ModuloController::update()`**: mesma trava de `visivel_para_
jogador` -- só módulo papel=catalogo pode ser `selecao_unica`;
marcar como papel=ficha via update sempre volta pra `false` (um
módulo ficha nem tem o conceito de "item escolhido").

**Tela de edição do módulo + lista de módulos**: novo toggle "Escolha
única (só 1 item por ficha)" no form de editar módulo (visível só
quando papel=catalogo, mesmo padrão do toggle de visibilidade ao
lado) e um badge de troca rápida na listagem de módulos
(`ModulosIndex::alternarSelecaoUnica()`, mesmo mecanismo de
`alternarVisivelParaJogador()`).

**`FichaEditor::adicionarConteudo()`**: se o módulo é `selecao_unica`
e a ficha já tem QUALQUER item dele, a chamada não faz nada (return
cedo) -- trava de verdade no servidor, não só na tela (a tela já
esconde o seletor, ver abaixo, mas isso sozinho não impede um
wire:click reenviado ou uma chamada direta via devtools).

**`ficha-editor.blade.php`**: com `selecao_unica` e já tendo 1 item
escolhido, o bloco "Selecione.../Adicionar" desse módulo some, no
lugar aparece "Escolha única -- remova o item acima pra escolher
outro." -- pra trocar de escolha, o jogador remove o atual primeiro
(mesmo padrão de qualquer seletor único: desmarcar antes de marcar
outro). A prévia do Criador na tela "Layout da Ficha" também reflete
isso ("o jogador escolhe só 1 item daqui" em vez de "um ou mais").

**Verificação**: 7 testes novos em `ModuloReferenciaEFichaTest.php`
(default false, volta a false ao virar papel=ficha, toggle não
funciona em módulo ficha, toggle liga/desliga em catálogo, bloqueia
um segundo item mesmo chamando `adicionarConteudo` direto, permite
escolher outro DEPOIS de remover o atual, tela esconde o seletor com
1 item já escolhido). `php artisan test` completo -- 554 passed
(1608 assertions). Testado ao vivo: liguei "Escolha única" no módulo
"antecedentes" do Krigers via a tela de editar módulo (persistiu após
reload), escolhi "Acolito" pra "Nihil" na ficha de verdade e conferi
que o seletor sumiu com a mensagem certa -- revertido (antecedente
removido, módulo voltado pra `selecao_unica=false`) depois do teste,
já que a escolha de QUAL módulo do Krigers vira único não foi pedida,
só a capacidade em si.

## 2026-09-29 -- Habilidades do Krigers ganham o Pré-requisito de classe -- e um bug real de perda de dado foi corrigido no caminho

Usuário: "Nas habilidades que foram criadas faltou colocar o requisito
da classe ajeite isso e no seeder tbm". "habilidades" é um catálogo
independente (visivel_para_jogador=true, igual qualquer outro),
exposto direto ao jogador -- nada impedia escolher uma habilidade de
uma classe que a ficha nem tinha.

**Descoberta no caminho (não fazia parte do pedido original, mas
bloqueava resolvê-lo direito)**: `ModuloConteudo` é único por NOME
dentro do módulo, não por classe. As 18 classes do Krigers (Caçador +
17 adicionais) foram escritas por transcrição de documentos
separados, e ~22 nomes de habilidade se repetem em mais de uma classe
(ex: "Ataque Extra", "Resistência em Agilidade") -- `updateOrCreate`
faz a SEGUNDA classe com aquele nome SOBRESCREVER a primeira. Pra
maioria desses 22 nomes isso era inofensivo (a mesma habilidade
universal, texto idêntico, em várias classes -- "Ataque Extra" nível
5 é igual e palavra-por-palavra nas 18). Mas pelo menos 2 casos
perdiam dado de verdade: "Armadura Natural" do Furioso (CA baseada em
Vigor) e a do Lutador (CA baseada em Agilidade) são mecanicamente
DIFERENTES -- uma vinha apagando a outra silenciosamente, sem log,
sem erro, há quem sabe quanto tempo.

Perguntado como tratar isso, usuário escolheu a opção recomendada:
separar TODA habilidade colidida por classe (não só as com mecânica
diferente) -- consistente e sem precisar inventar um mecanismo de
Pré-requisito "OU" (um item só aceita hoje uma lista de pré-requisitos
em E, não em OU -- deixar "Ataque Extra" como uma linha só, exigindo
UMA classe específica, deixaria as outras 16 sem acesso a uma
habilidade que é delas por direito).

**`nomeUnicoHabilidade(string $nome, string $classe)`** (duplicado nos
2 arquivos de seeder, mesma convenção já estabelecida de não
compartilhar helper entre eles): "Nome" -> "Nome (Classe)" só pros ~22
nomes na constante `NOMES_HABILIDADE_COLIDENTES` -- a esmagadora
maioria das ~767 habilidades já tinha nome único, não precisa do
sufixo. Aplicado em `KrigersSistemaSeeder::seedHabilidades()`
(Caçador) e via `itemClasse()` em `KrigersClassesAdicionaisSeeder.php`
(lendo `$dados['Habilidades']`, já montado por cada `seedXXX()` --
zero mudança nos 17 pontos de chamada além de passar o nome da classe
pra `seedListaHabilidades()`).

**`exigirClasseNasHabilidades(array $idsHabilidades, ModuloConteudo
$classe)`** (idem, duplicado): pra cada id de habilidade, cria/
atualiza um `ModuloConteudoPrerequisito` tipo=item apontando pra
classe -- mesmo mecanismo já existente/testado (a "Condição" de
atributo mínimo pra pegar a classe já usava isso, só que tipo=
atributo em cima da classe em si; agora as habilidades DELA também
ganham o próprio, tipo=item, em cima da classe). Chamado de dentro de
`itemClasse()`/logo depois de criar `$cacador`, então acontece
automaticamente pra toda classe nova, sem precisar lembrar de chamar
em cada uma.

**Bug lateral também corrigido**: `KrigersSistemaSeeder::seedClasses()`
montava a lista de ids do campo "Habilidades" do Caçador com
`ModuloConteudo::where('modulo_id', $habilidades->id)->pluck('id')`
sozinho -- pegava TODAS as habilidades do catálogo inteiro (de
qualquer classe), não só as do Caçador. Inofensivo só enquanto Caçador
era a única classe seedada antes desse método rodar (seed inicial,
banco vazio); rodar este seeder de novo depois das outras 17 classes
já cadastradas (ex: pra aplicar este mesmo fix) faria o campo
"Habilidades" do Caçador vazar 700+ ids alheios. Agora filtra por
`whereIn('nome', ...)` usando os nomes (já desambiguados) de
`habilidadesDoCacador()`.

**Verificação**: 4 testes novos + 1 teste existente ajustado em
`KrigersClassesAdicionaisSeederTest.php` (12 no arquivo agora) --
cada habilidade ganha o Pré-requisito tipo=item certo, Caçador não
vaza habilidade de outra classe (e seu campo "Habilidades" tem menos
itens que o total do catálogo), as duas "Armadura Natural" sobrevivem
INTACTAS com suas mecânicas distintas (Vigor vs Agilidade) depois da
desambiguação, jogador só consegue escolher uma habilidade depois de
ter a classe dona dela (`prerequisitosNaoAtendidosPor()` -- vai de 1
pra 0 depois de adicionar a classe na ficha), idempotência (rodar duas
vezes não duplica o pré-requisito). `php artisan test` completo -- 559
passed (1624 assertions).

Aplicado ao vivo no sistema Krigers já existente (id=26): apaguei as
23 linhas antigas ainda com nome colidido (nenhuma delas estava
escolhida em ficha nenhuma nem referenciada como pré-requisito de
outra coisa -- conferido antes de apagar) e rodei os dois seeders de
novo por cima do banco real. Catálogo "habilidades" foi de 659 pra 767
itens (a diferença = as habilidades que estavam mescladas
desmembradas certas). Testado ao vivo via Playwright na ficha do
personagem "Nihil" (que já tem a classe Caçador): tentar adicionar
"Armadura Natural (Furioso)" mostrou "Pré-requisito não atendido:
Furioso." na hora; adicionar "Fôlego do Caçador" (habilidade da
classe que ele TEM) funcionou normalmente -- revertido depois do
teste.

## 2026-09-29 -- Painel do token "Personagem" na Mesa Virtual ganha os módulos catálogo (Habilidades, Itens, Classes...)

Usuário, depois de conferir que o painel só mostrava "Atributos da
ficha": "Poderia fazer aparecer os outros modulos tbm como
habilidades, itens, etc...". Até então `$dadosFichaToken` só calculava
os campos de módulo papel=ficha (Atributos) -- nada de papel=catalogo.

**Escopo: só leitura, mesma regra de visibilidade da ficha de
verdade.** Este painel é referência rápida de combate (rolar dado,
ajustar PV), não um editor -- escolher/remover item de catálogo
continua sendo coisa exclusiva da ficha de verdade
(`Jogador\FichaEditor`). Por isso nenhum "Selecione.../Adicionar" foi
replicado aqui, só a lista do que o personagem JÁ tem escolhido, com
o mesmo "ver tudo" expansível (descrição + campos, reaproveitando
`criador.conteudos.campo-valor`, a mesma partial que a ficha de
verdade e a tela do Criador já usam). Módulo sem NENHUM item
escolhido não aparece (evita poluir o painel com 6 seções vazias);
módulo catálogo marcado "só pro mestre"
(`visivel_para_jogador=false`) também não aparece -- mesmas 2 regras
que `FichaEditor::modulosCatalogo()` já usa, pra esse painel mostrar
exatamente o que a ficha de verdade mostraria.

**`MesaVirtualBoard::render()`**: `$dadosFichaToken` ganhou
`modulosCatalogo` (módulos papel=catalogo ativos e visíveis ao
jogador, na ordem de `ordem`) e `conteudosEscolhidosPorModulo`
(conteúdos que a ficha já tem, agrupados por módulo e ordenados com
`Modulo::ordenarConteudos()` -- mesmo critério de ordenação que a
ficha de verdade usa, ex: Habilidades por Nível quando configurado).

**Verificação**: 3 testes novos em `SessoesCampanhaTest.php` -- painel
mostra módulo catálogo com item escolhido (nome + descrição + campo
no HTML, já que o "ver tudo" só fica escondido por CSS/x-cloak, não
sai do DOM), módulo sem item escolhido nenhum não aparece, módulo "só
pro mestre" não aparece mesmo com item escolhido. `php artisan test`
completo -- 562 passed (1631 assertions).

Testado ao vivo (Krigers, personagem "Nihil", que tem Antecedente/
Classe/Caminho/Habilidade escolhidos de verdade): painel mostrou as 4
seções (Antecedentes, Classes, Caminhos, Habilidades) certinhas,
"Itens"/"Magias" ficaram de fora por não terem nada escolhido; cliquei
pra expandir "Predador" (Caminhos) e a descrição completa + o campo
"Classe: Caçador" (referência resolvida) apareceram corretamente.

---

## 2026-10-01 -- Cinco funcionalidades que estavam na lista de "o que falta" (foto, condições, JSON, PDF, histórico)

Depois de escrever `docs/explicacao-tecnica-tcc.md` (documento de apoio
pra explicação técnica do TCC) com uma seção "Limitações atuais e
possíveis extensões futuras", o usuário pediu pra implementar as 5 de
uma vez: **"Adicione a opção de colocar foto do personagem, pode
adicionar condições/algo para ligar na mesa, exporatar e importar json
tbm, exportar ficha em pdf e o historico de rolagens"**.

### 1. Foto do personagem

`fichas` ganhou coluna `imagem` (nullable, mesmo padrão de
`MesaToken.imagem` -- caminho no disco `public`, não um BLOB).
`App\Livewire\Jogador\FichaEditor` ganhou `WithFileUploads` +
`enviarImagemFicha()`/`removerImagemFicha()`, copiados quase
literalmente de `MesaVirtualBoard::enviarImagemToken()`/
`removerImagemToken()` (mesmo cuidado de apagar o arquivo antigo do
disco antes de trocar, pra não acumular órfão). UI: um avatar
circular no cabeçalho da ficha que abre um popover de upload ao
clicar (Alpine, `x-data="{ editandoFoto: false }"`).

**Token "personagem" nasce com a foto da ficha, se ela tiver uma** --
`MesaVirtualBoard::criarToken()` (tipo "jogador") e
`adicionarMeuToken()` agora passam `'imagem' => $vinculo->ficha->imagem`
na criação. É só o PONTO DE PARTIDA: a imagem do token continua sendo
uma cópia independente, editável depois sem afetar a ficha (mesmo
desacoplamento que `atributos_json` de um token "criatura" já tinha
em relação ao catálogo).

### 2. Condições ligadas a um token da Mesa Virtual

Novo `Modulo::PAPEL_CATALOGO_CONDICAO = 'condicao'` +
`Modulo::ehCondicao()`, exatamente no molde de `ehClasse()`/`ehRaca()`:
marcação explícita vence, sem marcação cai pro nome `"condicoes"` --
convenção que os seeders de D&D/Krigers/Tormenta já usavam antes
desta marcação existir, então o fallback funciona nos sistemas
seedados sem precisar de backfill.

Nova tabela pivot `mesa_token_condicoes` (`mesa_token_id`,
`modulo_conteudo_id`, `unique` no par) -- um token (livre, criatura ou
personagem, QUALQUER tipo) pode ter várias condições ligadas ao mesmo
tempo; a condição é sempre o item de catálogo de VERDADE, nunca uma
cópia (diferente de `atributos_json`), porque não faz sentido "editar"
uma condição por token -- é só ligada ou desligada.
`MesaToken::condicoes()` (belongsToMany).

`MesaVirtualBoard::alternarCondicaoToken(int $conteudoId)` -- mesma
régua de autorização de `enviarImagemToken()`
(`$token->podeSerMovidoPor(Auth::user())`: mestre sempre, jogador só
no PRÓPRIO token), `toggle()` no pivot. `render()` monta
`$condicoesDisponiveis` (itens do módulo `ehCondicao()` do sistema da
campanha, uma vez só, reaproveitado tanto pro checklist do painel
quanto pros badges no token) e inclui `'condicoes'` no eager-load de
`$tokens`.

UI: no painel do token (qualquer tipo), uma fileira de badges
toggle-áveis por condição; no círculo do token em si, uma faixinha de
bolinhas na base (dentro do próprio círculo -- evita ter que repetir a
conta de zoom/pan de `estiloToken()` só pra posicionar um elemento por
fora dele) com `title` listando os nomes pra hover.

`ModuloController` (`store`/`update`) e as duas telas de módulo
(`create`/`edit`) ganharam `'condicao'` na lista de `papel_catalogo`
aceitos, com uma opção nova no `<select>`.

### 3. Exportar/Importar Sistema em JSON

Duas classes novas em `App\Support`, companheiras de
`ClonadorDeSistema` (que já clona ESTRUTURA entre sistemas da MESMA
instalação pro "Baseado em"):

- `ExportadorDeSistema::exportar(Sistema): array` -- serializa
  Módulo+Campo+ModuloConteudo+Prerequisito pra um array pronto pra
  `json_encode()`. Cada registro carrega um `_id` (o id de verdade no
  banco ORIGINAL) só como CHAVE DE REFERÊNCIA local dentro do próprio
  arquivo (ex: `Campo.referencia_modulo_id`, `data_json` chaveado por
  `campo_id`) -- não tem nenhum significado fora dele.
- `ImportadorDeSistema::importar(array, Criador): Sistema` -- sempre
  cria um Sistema NOVO (nunca mescla), dono = quem importou,
  `publico=false` (nasce privado de propósito, pra revisar antes de
  publicar). Mesmo mecanismo de "várias passadas + mapa id-antigo =>
  id-novo" que `ClonadorDeSistema` já usa pra `Campo`, estendido pra
  cobrir o que só existe aqui: **duas** passadas de `ModuloConteudo`
  (a 1ª cria tudo com `data_json` já traduzido por `campo_id`; só numa
  2ª passada, depois que TODO conteúdo de TODO módulo já tem id novo,
  dá pra traduzir o VALOR de um campo `TIPO_REFERENCIA` -- que aponta
  pra outro CONTEÚDO, possivelmente de um módulo criado só depois) e
  `ModuloConteudoPrerequisito.prerequisito_conteudo_id` (mesma
  dependência, resolvida na mesma passada final).

Rotas fora do `Route::resource` de sempre (mesmo padrão de
`sistemas-explorar`): `GET sistemas/{sistema}/exportar` (dono ou
colaborador, baixa o `.json`), `GET/POST sistemas-importar` (form +
upload, 10MB de limite). Erro de arquivo mal formado (`InvalidArgumentException`
de `ImportadorDeSistema::validar()`) vira `back()->with('erro', ...)`,
nunca um 500.

**Verificado com um sistema de verdade do banco dev** (D&D 5e, 11
módulos, 367 itens de catálogo, 90 campos) -- exportar + reimportar
bateu 11/11 módulos, 367/367 conteúdos, 90/90 campos, zero campo
vazando `referencia_modulo_id` pro sistema original.

### 4. Exportar ficha em PDF

Nova dependência: `barryvdh/laravel-dompdf` (nenhuma lib de PDF
existia no projeto antes). `FichaController::pdf()` monta os MESMOS
dados que `MesaVirtualBoard::render()` já monta pro painel do token
"personagem" (`modulosFicha`, valores resolvidos por campo,
`modulosCatalogo`, conteúdos escolhidos por módulo) e manda pra uma
view NOVA, dedicada (`jogador.personagens.pdf`).

**Por que um layout linear (tabela campo/valor), não um "print" do
grid livre da tela:** dompdf não lida bem com CSS Grid/flexbox
moderno (o motor de layout é de um nível parecido com um navegador de
~2010), e replicar pixel a pixel o posicionamento arrastável do editor
visual não é o objetivo de uma ficha pra imprimir/levar pra mesa de
verdade -- legibilidade vence fidelidade visual aqui. A view do PDF
não usa nenhum componente Blade/Tailwind do resto do site, só HTML +
`<style>` inline simples (tabela por módulo, campo numa coluna/valor
na outra).

Campo `TIPO_DADO` mostra a notação crua (ex: "1d8+3", sem rolar);
`TIPO_NUMERO` com fórmula travada usa `Ficha::maximoEfetivo()` (mesmo
cálculo ao vivo que a ficha de verdade usa); `rastreia_atual` mostra
"atual / máximo"; `TIPO_BOOLEANO` vira "Sim"/"Não"; `TIPO_REFERENCIA`
resolve pro(s) nome(s) do(s) item(ns) referenciado(s) em vez do id
cru.

**Testado com uma ficha de verdade do banco dev** ("Enzio", D&D 5e) --
PDF de 2 páginas gerado, acentuação em português (Força, Inteligência,
Percepção...) renderizada corretamente, fórmulas calculadas aparecendo
("Modificador de Força: -5" a partir de Força vazia), tabela legível.

### 5. Histórico de rolagens

Nenhuma tabela nova -- `ChatMensagem` já guarda `tipo=rolagem`
separado de `tipo=mensagem` desde sempre, só nunca tinha uma TELA
dedicada (o chat normal já mistura os dois tipos, limitado às 200
mensagens mais recentes de QUALQUER tipo). Painel novo
"Histórico" (`$verHistoricoRolagens`, botão na barra de ferramentas
FORA da divisão mestre/jogador -- rolar dado não é privilégio de
ninguém) mostra só `tipo=rolagem` desta sessão, mais recente primeiro,
limite de 500 (não paginação de verdade -- decisão pragmática, mesmo
espírito do `limit(200)` do chat normal), com um `<select>` opcional
pra filtrar por autor quando tem mais de um rolando na sessão.
Continua respeitando `oculta` (rolagem oculta do mestre nunca aparece
pro jogador, nem aqui).

### Verificação

`php artisan test` -- 585 passed (1692 assertions), incluindo 27
testes novos (`FichaEditorFotoTest`, `FichaPdfTest`, `SistemaJsonTest`
novos; condições e histórico somados em `SessoesCampanhaTest`).
Migrations rodadas contra o banco DEV de verdade (não só o de teste);
export/import e PDF testados contra dados reais do banco dev (sistema
D&D 5e completo, ficha "Enzio") além dos testes automatizados.

**Achado lateral, não um bug de produção:** enquanto investigava uma
falha estranha ao testar condições pelo papel de jogador
(`Invalid Livewire snapshot structure`), descobri que era só um erro
na MINHA fixture de teste -- criei a sessão com `status=PREPARANDO`
(modo privado do mestre, jogador recebe 404 de propósito em
`MesaVirtualBoard::autorizar()`) e depois tentava agir como jogador
nela. Nada de errado no código do app; só documentando aqui porque a
mensagem de erro do Livewire nesse caso (abort 404 no `mount()`) é
enganosa -- não aponta pra causa real, some como se fosse corrupção de
estado em vez de uma autorização simplesmente negada.

---

## 2026-10-06 -- `app/Livewire/jogador` tinha case errado (quebraria em produção, Linux)

Usuário percebeu, mexendo no deploy, que Windows ignora
maiúscula/minúscula em caminho de arquivo mas Linux não -- pediu pra
caçar TODO lugar do projeto com esse risco antes de ir pra produção de
verdade (servidor Linux).

**O que estava errado:** a pasta `app/Livewire/jogador/` existia com
"j" minúsculo, mas as 3 classes lá dentro (`CampanhasIndex`,
`FichaEditor`, `SessaoPainel`) sempre se declararam
`namespace App\Livewire\Jogador;` ("J" maiúsculo) -- o `composer dump-
autoload` já vinha avisando isso desde a instalação do `barryvdh/
laravel-dompdf` (ver entrada de 2026-10-01), só que o aviso passou
batido na hora porque o autoload continua funcionando normalmente no
Windows (sistema de arquivo não diferencia caixa) -- é um bug
"invisível" localmente, que só aparece ao rodar num Linux de verdade
(ext4 diferencia `jogador` de `Jogador` como duas pastas distintas; o
autoload PSR-4 do Composer monta o caminho a partir do NAMESPACE
declarado, não existe arquivo nenhum em `app/Livewire/jogador/
FichaEditor.php` do ponto de vista do Linux). Também achei
`ModulosGlobalindex.php` (minúsculo no final) pro `class
ModulosGlobalIndex` -- mesma causa raiz, outro arquivo.

**Verificação -- não confiei só no aviso do composer.** Escrevi um
script (`scratchpad`, descartado depois) que varreu TODO `app/`,
`database/factories`, `database/seeders` comparando namespace
declarado × pasta real, e nome de classe × nome de arquivo; depois um
segundo script comparando TODO `use ...;` e toda referência
totalmente qualificada (`App\Models\Ficha::`) em `app/`, `routes/`,
`tests/`, `database/`, `resources/views` contra um mapa de "nome real
de cada classe" -- confirmando que, fora os 2 arquivos achados, mais
nenhum lugar do projeto referencia uma classe com a caixa errada
(inclusive os `use App\Livewire\Jogador\FichaEditor;` espalhados em 16
arquivos já estavam certos -- só a pasta física é que estava errada).

**Correção:** `git mv app/Livewire/jogador app/Livewire/Jogador` (em
duas etapas -- renomear pra um nome temporário e depois pro final --
porque um `git mv` direto entre nomes que só diferem de caixa não
registra a mudança corretamente num sistema de arquivo que não
diferencia caixa) e o mesmo pro arquivo `ModulosGlobalIndex.php`.
Também corrigidos 4 comentários de código (PHPDoc) em
`MesaVirtualBoard.php`, `CamposManager.php` e `Ficha.php` que citavam
`App\Livewire\jogador\FichaEditor` (minúsculo) só como texto de
documentação -- não afetava execução, mas ficaria errado pra sempre se
não corrigisse junto.

`composer dump-autoload` limpo (zero avisos) e os 585 testes
continuam passando depois da mudança.

---

## 2026-10-06 -- Layout da ficha dos 3 sistemas seedados passa a viver no seeder

**Problema:** nenhum dos três seeders (`DndSistemaSeeder`,
`TormentaSistemaSeeder`, `KrigersSistemaSeeder`) gravava
`layout_x/y/largura/altura` (Modulo) nem `posicao_x/y/largura/altura`
(Campo) -- o layout bonito que D&D 5e e Tormenta20 já tinham no banco
dev tinha sido montado à mão, uma vez, pelo editor visual (seção 6 de
`docs/explicacao-tecnica-tcc.md`), e um `migrate:fresh --seed` do zero
perderia tudo (todo módulo nasceria em `layout_x=layout_y=0`
sobrepondo os outros, todo campo em `posicao_x=posicao_y=0` dito
mesmo). Krigers nem tinha o layout bom -- os módulos "Atributos" e
"pericias" (nome em minúsculo) ficavam lado a lado em meia largura
cada, e a primeira linha de "pericias" saía fora de ordem (Arcanismo
antes de Acrobacia).

**Correção:** `moduloFicha()` nos três seeders ganhou um parâmetro
`$layout` opcional -- além de entrar no `firstOrCreate` de criação,
corrige explicitamente um módulo que já existia de antes (mesmo
espírito do ajuste de `papel`/`papel_catalogo` que `moduloCatalogo()`
já fazia). Um novo helper `posGrid(int $ordem, int $porLinha = 4, int
$largura = 3)` calcula `posicao_x/y` a partir do `ordem` 1-based que
cada campo já recebe (preenche um grid de N colunas, linha por linha,
na ordem de criação) -- cobre os módulos "Atributos" e "Perícias" dos
3 sistemas, que são grids uniformes. O módulo "Combate" (D&D/Tormenta)
é irregular de propósito (Pontos de Vida/Mana ganham um bloco maior,
por serem os números mais consultados durante o jogo), então ficou
com `posicao_x/y/largura/altura` escritos à mão por campo, copiados
exatamente do layout que já existia e funcionava bem.

Krigers virou full-width (igual D&D/Tormenta) em vez de meio-a-meio, e
o módulo "pericias" foi renomeado pra "Perícias" -- com um
`Modulo::where(...)->update(['nome' => 'Perícias'])` logo antes de
chamar `moduloFicha()`, pra RENOMEAR o módulo que já existia em vez de
criar um "Perícias" novo duplicado (`moduloFicha()` casa por nome
exato; sem esse passo o antigo "pericias" ficaria órfão no banco).

**Verificação:** rodei `seed()` dos três seeders direto contra os
sistemas reais do banco dev (ids 1, 2, 26) -- script conferiu
matematicamente que não sobra nenhum campo se sobrepondo dentro de
nenhum módulo (0 encontradas), e `Livewire::test(FichaEditor::class,
['ficha' => $ficha])->html()` renderizou as 3 fichas sem erro,
com os valores de `grid-column`/`grid-row` exatamente como esperado.
585 testes continuam passando (as duplicidades de seeders --
`DndSistemaSeederTest`/`TormentaSistemaSeederTest`, que rodam o seed()
duas vezes e conferem idempotência -- não quebraram).

---

## 2026-10-09 -- Cabeçalho da foto do personagem ficava atrás dos cards de módulo

**Problema:** no editor de ficha (`ficha-editor.blade.php`), o popover de
trocar/remover a foto do personagem (dentro do cabeçalho com nome/foto)
às vezes renderizava ATRÁS dos cards de módulo da grade, em vez de por
cima -- mesmo o popover tendo `z-20`.

**Causa:** o cabeçalho usa `backdrop-blur-sm` (Tailwind), e
`backdrop-filter` cria um novo *stacking context* no CSS. Um `z-index`
num descendente só compete dentro do PRÓPRIO stacking context local --
não contra elementos IRMÃOS que têm o seu próprio stacking context
separado. Os cards de módulo, mais abaixo no DOM e também com
`backdrop-blur-sm`, acabavam pintando por cima do cabeçalho inteiro
(incluindo o popover `z-20` preso lá dentro), porque o stacking context
do cabeçalho em si não tinha nenhum `z-index` pra competir com o dos
cards.

**Correção:** `relative z-30` no próprio `<div>` do cabeçalho (não só
no popover interno) -- isso eleva o stacking context inteiro, popover
incluso, acima dos cards.

**Verificação:** `Livewire::test(FichaEditor::class, ['ficha' =>
$ficha])->html()` confirma a classe presente no HTML renderizado; `php
artisan test --filter=FichaEditor` (6/6) sem regressão.

---

## 2026-10-09 -- `MesaVirtualBoard` dividido em traits por assunto

**Problema:** `app/Livewire/MesaVirtualBoard.php` tinha crescido pra
2161 linhas, 80+ métodos, misturando ~10 assuntos diferentes (layout da
mesa, névoa de guerra, paredes/portas/janelas, tokens, régua/desenho
livre, combate/iniciativa, chat/rolagens, mapas salvos/estruturas) numa
única classe -- difícil de navegar e de revisar mudança isolada de um
assunto sem rolar o arquivo inteiro.

**Decisão:** dividir em 8 *traits* (`App\Livewire\Concerns\Gerencia*`),
uma por assunto, cada uma com suas próprias propriedades públicas e
métodos, copiados verbatim (nenhuma lógica mudou). Trait, não um
Livewire component separado de propósito -- trait faz parte da MESMA
instância de classe (`$this` dentro de qualquer trait é o mesmo
`MesaVirtualBoard`), preservando 100% da reatividade de propriedade e
da descoberta de `#[On(...)]` do Livewire sem precisar reconectar nada
entre as partes (um component separado arriscaria quebrar o estado
grande do Alpine.js compartilhado -- câmera, pan/zoom -- e o padrão de
evento→render() em tempo real que a Mesa Virtual inteira depende).

Traits criadas: `GerenciaLayoutDaMesa`, `GerenciaNevoaDeGuerra`,
`GerenciaParedes`, `GerenciaTokens`, `GerenciaDesenhos`,
`GerenciaCombate`, `GerenciaChatERolagens`,
`GerenciaMapasEEstruturas`. A classe principal ficou só com
autorização/ciclo de vida da sessão (`mount()`, `autorizar()`,
`confirmarPresenca()`, controle de status) e `render()` (que precisa
montar dados de todos os assuntos de uma vez só, então continua
referenciando praticamente todos os models). As duas constantes
(`RAIO_VISAO_JOGADOR`, `ALCANCE_PORTA_JOGADOR`) ficaram na classe
principal porque são usadas via `self::` dentro de traits diferentes
(`GerenciaTokens`/`GerenciaParedes`) -- `self::` dentro de uma trait
resolve contra a classe que a usa em tempo de execução, então isso
funciona sem nenhum ajuste extra.

Resultado: arquivo principal caiu de 2161 pra 504 linhas; as 8 traits
somam ~1850 linhas organizadas por assunto.

**Verificação:** `composer dump-autoload` limpo e `php artisan test`
-- 585 testes passando, zero regressão de comportamento.

---

## 2026-10-09 -- Largura/altura da mesa passam a travar de verdade (token, não câmera)

**Problema:** largura/altura (App\Models\MesaVirtual) sempre foram só
uma referência VISUAL -- um contorno tracejado marcando onde o mapa
"deveria" acabar, sem travar token nem câmera (ver migration
`2026_09_17_120000_add_largura_altura_a_mesas_virtuais.php`, decisão
original de manter a mesa genuinamente infinita). O usuário pediu pra
virar um limite de verdade: token não pode mais ser criado, arrastado
ou redimensionado pra fora da área definida.

**Correção:** `MesaVirtual` ganhou `dentroDoLimite(x, y, tamanho)` e
`clampDentroDoLimite(x, y, tamanho)` -- testam/empurram o FOOTPRINT
inteiro do token (centro +/- metade do tamanho), não só o ponto
central, senão um token grande encostando na borda contaria como
"dentro" com metade dele pra fora. Sem largura/altura definidos (null),
os dois continuam de boa (sempre dentro, nunca empurra) -- mesa
continua infinita por padrão. `GerenciaTokens::criarToken()`/
`moverToken()`/`adicionarMeuToken()`/`salvarToken()` (resize) passaram
a clampar a posição final contra o limite -- silenciosamente (empurra
pra dentro, não rejeita com 422), igual o reencaixe na célula mais
próxima que esses métodos já faziam. A câmera continua livre pra rolar
além do contorno, de propósito -- só não tem pra onde arrastar um token
até lá.

**Conflito ao ENCOLHER uma mesa já em uso:** se o mestre definir (ou
diminuir) largura/altura e algum token que já existe ficaria fora da
nova área, `GerenciaLayoutDaMesa::salvarLayout()` BLOQUEIA o
salvamento (não aplica largura/altura/grid_tipo nenhum) e preenche
`$tokensForaDoLimiteIds` -- o blade mostra um aviso com a contagem e 3
opções de resolução, nunca perde ou prende um token silenciosamente:
- **Mover manualmente** (`dispensarAvisoLimiteTokens()`) -- só descarta
  o aviso, sem salvar nada; o painel continua aberto e a mesa continua
  clicável por trás dele, o mestre arrasta os tokens indicados e clica
  "Salvar" de novo.
- **Mover pra borda mais próxima** (`moverTokensParaBorda()`) -- aplica
  `clampDentroDoLimite()` em cada token fora, depois chama
  `salvarLayout()` de novo (agora sem ninguém de fora, aplica normal).
- **Excluir os tokens de fora** (`excluirTokensForaDoLimite()`) --
  reaproveita `removerToken()` (GerenciaTokens) token por token, herdando
  de graça os mesmos cuidados que ele já tem (passar a vez se for quem
  está no turno, apagar imagem do disco), depois salva de novo.

**Dificuldade encontrada:** a sintaxe curta `@php($var = expr)` no
Blade, dentro de um `@if` que o `Livewire\Mechanisms\ExtendBlade`
instrumenta pra suporte a `wire:key`, compilava pra PHP quebrado (sem
`?>` de fechamento), corrompendo a compilação de TUDO que vinha depois
no arquivo -- só estourava um erro de sintaxe lá embaixo, no loop de
tokens, longe de onde estava o problema de verdade. Resolvido evitando
essa sintaxe (usando `count($tokensForaDoLimiteIds)` inline em vez de
uma variável `@php`).

**Verificação:** `php artisan test` -- 591 testes passando (6 novos
cobrindo clamp em criar/mover/redimensionar token, bloqueio ao
encolher, e as 3 opções de resolução; 1 teste antigo que afirmava
"largura/altura não trava o token" foi reescrito pra afirmar o
contrário, intencional).

---

## 2026-10-09 -- Régua e "N quadrados" do arraste de token mediam o pixel cru, não a célula

**Problema:** usuário reportou que a régua (linha/cone/círculo) e o
rótulo "N quadrados" que aparece arrastando um token estavam errados.
Causa: os dois media a distância entre o PIXEL CRU do cursor do mouse
(`telaParaMundo()`, posição contínua, sem nenhum encaixe de grade) em
vez da célula onde a régua/token de fato vai ficar. O encaixe na célula
só acontecia depois, ao SOLTAR (`calcularCelula()`, usado em
`soltar()`/`finalizarDesenhoForma()`) -- então, durante o arraste, o
número mostrado carregava ruído de fração de célula dependendo de
exatamente onde dentro da célula o mouse estava (ex: um arraste que
visualmente cobre 5 quadrados certinhos podia mostrar "4.87 quadrados"
só porque o cursor não pousou no centro exato de cada célula).

Passou despercebido porque o único teste "ao vivo" dessa feature até
então era via Playwright com coordenadas de mouse calculadas pra cair
EXATAMENTE no centro de cada célula (ver entrada de 2026-09-17 sobre a
decisão de distância em linha reta) -- um mouse de verdade quase nunca
acerta esse centro exato, então o bug não aparecia no teste automatizado.

**Correção:** nova função `pontoReguaEncaixado(mundo, ferramenta)` --
encaixa o ponto na célula mais próxima via `calcularCelula()` (a mesma
já usada ao soltar), só para as ferramentas de MEDIÇÃO (linha/cone/
círculo); 'livre' e 'borracha' continuam em pixel cru de propósito
(são anotação/apagador, não medição -- encaixar travaria o desenho
livre) e `sem_grid` também continua cru (não existe célula nenhuma pra
encaixar). `iniciarDesenhoForma()`/`atualizarDesenhoForma()` passam a
encaixar `desenhoInicio`/`desenhoAtual` nesse ponto já na origem --
régua, destaque de "atingidos" e contagem de tamanho (todos lidos de
`montarDesenhoEmAndamento()`) ficam certos de graça, sem precisar
mexer em mais nada.

Pro contador "N quadrados" do arraste de token, `distanciaArrasteAtual()`
passou a encaixar só o ponto ATUAL (via `calcularCelula()`) antes de
medir contra `arrasteInicioMundo` (que já chega encaixado, é a posição
confirmada pelo servidor) -- sem mexer em `posicoesLocais` (que
continua em pixel cru de propósito, é o que faz o TOKEN seguir o mouse
suavemente na tela durante o arraste; só o NÚMERO mostrado precisava
encaixar, não o rastro visual).

**Dificuldade encontrada (regressão própria, corrigida antes de
terminar):** os comentários novos usaram aspas duplas literais dentro
do bloco `x-data="{ ... }"` -- quebrou o atributo HTML no meio e
travou a inicialização do Alpine inteiro (sintoma: dezenas de erros
"X is not defined" no console, um por propriedade/método, porque o
`x-data` inteiro falhou silenciosamente). Mesmo cuidado que já estava
documentado no próprio arquivo (`celulaIndiceGenerica()`,
`verticeHexMaisProximo()`) -- só não foi respeitado nos comentários
novos desta rodada. Corrigido trocando por aspas simples.

**Verificação:** Playwright contra um usuário/mesa de teste descartável
(criado e removido via tinker, nunca tocando os dados do usuário) --
arraste de régua e de token, cada um com 5 células de distância E um
deslocamento deliberado de ~35% de célula nos dois pontos (pra expor o
ruído antigo), mostrou "5 quadrados" limpo nos dois casos. `php artisan
test` -- 591 passando, sem teste novo (mudança pura de JS/Alpine no
cliente, mesmo padrão da entrada de 2026-09-17 sobre distância em
linha reta).

---

## 2026-10-09 -- Botão "x" de apagar token atrapalhava com zoom bem afastado

**Problema:** usuário reportou que, com o zoom bem afastado, aparecia
um "x" pra apagar o token em cima dele. Causa: o botão de apagar tem
tamanho FIXO em CSS (`h-4 w-4` = 16px), que nunca acompanha o zoom; o
token, por sua vez, tem um raio com piso de 7px (tamanho=1) quando bem
afastado (`raioTokenPx()`, `Math.max(14, Math.min(80, escala * 0.7))`
-- nunca fica menor que isso, de propósito, pra continuar clicável bem
de longe). Resultado: nesse zoom, o botão (e a área invisível dele que
reage a hover, já que fica `opacity-0` até passar o mouse) fica do
tamanho do token inteiro ou MAIOR -- qualquer clique/arraste normal
perto do token acaba passando por cima dessa área e revelando o "x" à
toa, cobrindo o próprio token.

**Correção:** `x-show="raioTokenPx(tamanho) >= 16"` no botão -- some
da tela (não só fica transparente) quando o token está pequeno demais
pra esse badge de canto não dominar ele. Threshold de 16 escolhido pra
bater com o próprio tamanho do botão (diâmetro do token pelo menos 2x
o badge). Reativo ao zoom automaticamente (Alpine rastreia a leitura de
`this.zoom` que acontece dentro de `raioTokenPx()`, mesmo chamada
indireta). Apagar continua funcionando normalmente -- só precisa
aproximar o zoom o bastante pra ter espaço pro botão aparecer de novo.

**Verificação:** Playwright contra um usuário/mesa de teste descartável
(criado e removido via tinker) -- zoom normal: botão presente no DOM;
depois de rolar a roda do mouse pra afastar bastante: botão desaparece
(mesmo com o mouse em cima do token); voltando o zoom pra perto: botão
reaparece. `php artisan test` -- 591 passando, sem teste novo (mudança
pura de JS/Alpine no cliente).

---

## 2026-10-09 -- Fileira de botões de texto vira barra lateral de ícones

**Problema:** a Mesa Virtual tinha acumulado, feature por feature ao
longo do projeto, ~9 botões de texto (Régua, Desenhar, Histórico,
Layout, Iniciativa, Névoa, Paredes, Carregar Mapa, Estruturas) numa
única fileira horizontal no cabeçalho -- quebrava linha numa tela
comum, e piorava numa estreita.

**Decisão (levantadas 4 opções com o usuário, escolhida):** virar uma
barra lateral fixa de ícones ao lado do tabuleiro (estilo Roll20/
Foundry VTT), em vez da fileira de texto -- igual em QUALQUER tamanho
de tela (confirmado explicitamente: não é só-desktop com fallback pro
texto no mobile, a barra de ícones vale também no celular). Cada botão
mostra só o ícone, com `title="..."` (tooltip nativo do navegador, já
usado em `components/sidebar.blade.php`). Os botões de CICLO DE VIDA
da sessão (+ Token, Abrir para Jogadores/Iniciar Sessão/Encerrar
Sessão, + Adicionar meu token do jogador) continuam no cabeçalho --
são ações de estado da sessão, não ferramentas que se liga/desliga.

Escopo deliberadamente contido: só os BOTÕES mudaram de lugar/forma.
Os painéis que cada um abre continuam exatamente como eram (mesmos
`wire:click`/`@click`, mesmas condições Livewire, mesma posição --
ainda uma barra que empurra o tabuleiro pra baixo quando abre).
Nenhuma mudança em `app/Livewire/MesaVirtualBoard.php` nem nas traits
em `app/Livewire/Concerns/` -- 100% Blade/Tailwind.

**Estrutura:** a barra (`shrink-0`, coluna vertical de botões 9x9) fica
num novo wrapper `flex flex-row items-start gap-3` que ENVOLVE (sem
alterar por dentro) o `lg:flex-row` que já existia pra dividir
tabuleiro x painel-direito (token selecionado/chat) -- essa divisão é
uma preocupação DIFERENTE (empilha abaixo de 1024px, lado a lado
acima) da barra de ícones (nunca empilha, fica ao lado do tabuleiro em
qualquer largura).

**Ícones:** 4 reaproveitados de SVGs que já existiam no projeto (Layout
= grade de `mestre/nav.blade.php`, Paredes = 2 retângulos, Carregar
Mapa = lupa, mesma convenção `viewBox 16x16`/`stroke="currentColor"`);
Histórico manteve o emoji 🎲 que já estava em uso; Régua, Desenhar,
Iniciativa, Névoa e Estruturas ganharam SVGs novos desenhados na mesma
convenção (régua diagonal com marcações, lápis, lista numerada,
nuvem, carimbo).

**Verificação:** `php artisan test` -- 591 passando (mudança é só
Blade/Tailwind, nenhum teste depende de texto/ícone de botão de
ferramenta). Playwright contra um usuário/mesa de teste descartável
(criado e removido via tinker): os 9 ícones aparecem na barra lateral
com os `title` certos; clicar em "Paredes" abre o painel normalmente
(confirmado pelo botão "Porta" aparecendo) e o ícone muda pro estado
ativo (borda/fundo accent); reduzindo a viewport pra tamanho de
celular (390px), a barra continua ao lado do tabuleiro sem estourar a
largura da tela (`scrollWidth === clientWidth`). Screenshots conferidos
visualmente nos dois tamanhos antes de considerar concluído.

---

## 2026-10-09 -- Barra de ícones desalinhada do topo do tabuleiro

**Problema:** usuário reportou a barra de ícones (ver entrada acima)
um pouco desalinhada do topo do tabuleiro -- o primeiro ícone (Régua)
ficava mais alto que a borda de cima da grade, porque a coluna ao lado
da barra começa com a barrinha de zoom (botões `h-7`=28px + `mb-2`=8px
de margem, 36px no total) ANTES do tabuleiro de verdade, e a barra
(`items-start` no flex row) alinhava com o topo da COLUNA inteira, não
com o tabuleiro em si.

**Correção:** `mt-[29px]` no container da barra -- 36px (altura da
barrinha de zoom) menos 7px (padding `p-1.5` + borda do próprio
container da barra, que empurram o ÍCONE pra baixo em relação ao topo
do container). Confirmado via Playwright medindo a posição em pixel
real dos dois elementos (`boundingBox().y`) até bater exatamente
(diferença 0, era 7px antes do ajuste fino).

**Sobre a régua "quebrada de novo" (reportado na mesma mensagem):**
investigado a fundo (painel abre, ferramenta seleciona, arraste
calcula e desenha a distância corretamente -- testado linha/cone/
círculo com `php artisan test` limpo e Playwright numa mesa nova, sem
nenhum bug reproduzido na matemática/renderização). A suspeita mais
provável é a MESMA barra desalinhada tendo dado a impressão de "tá
tudo errado" -- não uma regressão separada na régua em si. Achado
colateral digno de registro: a ferramenta "Some sozinho" (apaga
sozinha ~5s depois de soltar) depende inteiramente de um
`setTimeout()` no CLIENTE -- se a aba fechar/recarregar antes dos 5s,
o desenho fica órfão no banco pra sempre (visto de primeira mão
testando: desenhos de execuções de teste anteriores, fechadas rápido
demais, voltavam a aparecer a cada novo carregamento da página). Não é
uma regressão desta rodada, mas é uma limitação real que vale lembrar
se o sintoma for "réguas antigas acumulando na mesa".

**Verificação:** `php artisan test` -- 591 passando. Playwright: topo
do primeiro ícone e topo do tabuleiro na mesma coordenada Y exata;
arraste de régua numa mesa limpa mostra "3 quadrados" certinho.

**Correção (ida e volta):** o ajuste acima (`mt-[29px]`) alinhava o
ÍCONE (botão) com o CONTEÚDO do tabuleiro -- mas comparei a coordenada
errada. Usuário mandou print mostrando a BORDA da barra (container
com `rounded border`, não o botão em si) visivelmente mais alta que a
BORDA do tabuleiro -- exatamente o par que o olho humano compara,
porque são as duas caixas com contorno visível. O container da barra
tem padding+borda próprios (`p-1.5` + `border` = 7px) ANTES do botão,
então alinhar "botão com conteúdo do tabuleiro" deixa a BORDA da barra
7px mais alta que a borda do tabuleiro -- o desalinhamento residual
que o usuário viu.

Revertido pra `mt-9` (36px cru, sem descontar o padding/borda do
container) -- isso alinha as DUAS BORDAS exatamente (confirmado via
Playwright comparando `boundingBox()` do container pai do botão
Régua contra o `boundingBox()` do tabuleiro: mesma coordenada Y,
diferença zero) e bate com o print recortado que o usuário mandou,
reproduzido e comparado lado a lado.

---

## 2026-10-09 -- Zoom/Centralizar viram o último grupo da barra de ícones

**Problema/pedido:** usuário perguntou onde mais daria pra colocar os
botões de zoom (−/100%/+/Centralizar), que viviam numa barrinha
própria acima do tabuleiro -- essa barrinha era, por sinal, a mesma
coisa que forçava o ajuste `mt-9` na barra de ícones (entrada
anterior). Levantadas 2 opções (continuar no final da barra de ícones,
ou virar um overlay flutuante num canto do tabuleiro); escolhida a
primeira.

**Correção:** zoom/Centralizar entraram como o ÚLTIMO grupo da mesma
barra lateral (depois de um separador, mesmo padrão que já separa
Régua/Desenhar/Histórico das ferramentas exclusivas do mestre) --
fora da divisão por papel (`@if papel===mestre`), porque jogador
também precisa dar zoom/centralizar. `−`/`+` viraram botões `h-9 w-9`
iguais aos outros; o "100%" virou um `<span>` de texto simples (sem
borda, não é botão); "Centralizar" ganhou um ícone de mira (círculo +
4 tracinhos) em vez do texto, consistente com o resto da barra.

A barrinha de zoom antiga (acima do tabuleiro) foi REMOVIDA por
completo -- com ela fora, não sobra mais nada entre o topo da coluna e
o tabuleiro de verdade, então o `mt-9` da barra de ícones também saiu:
agora dock e tabuleiro simplesmente começam no mesmo Y sem nenhum
ajuste de margem, o alinhamento fica "de graça" em vez de depender de
um número calculado à mão.

**Verificação:** `php artisan test` -- 591 passando. Playwright:
`boundingBox()` do dock e do tabuleiro na mesma coordenada Y (diferença
zero, sem nenhum `mt-*`); clicar 3x em "+" muda de 100% pra 160%;
clicar em "Centralizar" volta pra 100%; nenhum vestígio da barra de
zoom antiga sobrando na página.

---

## 2026-10-09 -- Painéis de ferramenta viram flutuantes em vez de empurrar o tabuleiro

**Problema/pedido:** usuário perguntou se havia outro jeito de mostrar
os painéis de ferramenta (Régua, Desenhar, Layout, Criar Token,
Iniciativa, Histórico, Névoa, Paredes, Carregar Mapa, Estruturas) sem
ser "em cima da mesa" -- hoje cada um era um `<div>` irmão em fluxo de
documento normal, empurrando o tabuleiro (e tudo abaixo) pra baixo
toda vez que abria. Levantadas 2 opções (flutuante ancorado ao lado do
dock de ícones, ou dentro da coluna direita junto do chat); escolhida
a primeira -- a maioria dessas ferramentas (Paredes, Névoa, Régua)
precisa que o usuário veja e clique no tabuleiro ENQUANTO o painel
está aberto, então um modal cobrindo tudo não serviria.

**Correção:** os 10 painéis passaram de `position` normal (fluxo) pra
`absolute left-[62px] top-0 z-30 w-80 max-w-[calc(100vw-5rem)]
max-h-full overflow-y-auto` -- flutuam sobre o canto esquerdo do
tabuleiro, ancorados ao lado do dock de ícones, sem empurrar mais
nada. Fundo trocou de `bg-ink/60 backdrop-blur-sm` (desenhado pra
ficar em cima de um fundo só escuro) pra `bg-[#14141c]` sólido (mesma
cor já usada nos painéis da coluna direita) -- legibilidade por cima
da grade/tokens do tabuleiro embaixo. `max-h-full` + `overflow-y-auto`
é a rede de segurança pros painéis com lista (Carregar Mapa,
Estruturas, Histórico): se o conteúdo crescer além da altura
disponível, o painel rola por dentro em vez de vazar da tela.

**`left-[62px]` explicado:** largura real do dock (36px dos botões +
12px de padding `p-1.5` + 2px de borda = 50px) mais os 12px do `gap-3`
entre dock e tabuleiro no wrapper = 62px -- o flyout começa exatamente
onde o tabuleiro começaria, overlapping o canto esquerdo dele.

**Por que precisou MOVER os painéis no arquivo (não só trocar
classe):** `position: absolute` sempre resolve contra o ancestral
posicionado (`relative`/`absolute`/`fixed`) mais próximo na árvore do
DOM -- os painéis eram irmãos do CABEÇALHO (vinham ANTES do wrapper
dock+tabuleiro no documento), então só adicionar `absolute` neles
posicionaria relativo a algum ancestral mais distante (ou nenhum),
nunca encostado no dock. Os 603 linhas dos 10 painéis foram realocadas
pra dentro do wrapper `<div class="relative flex flex-row items-start
gap-3">` (mesmo wrapper do dock, que ganhou `relative` de propósito),
logo depois do dock fechar -- movido via `sed` com offsets de linha
exatos (extração + remoção + reinserção), não reescrito à mão, pra
eliminar risco de erro de transcrição num bloco desse tamanho.

**Fora do escopo, deixados como estavam:** a barra "Clique na mesa pra
carimbar [estrutura]" (dica contextual transitória, não uma
ferramenta) e o HUD "Rodada N" do combate ativo (status sempre visível
durante combate, não um painel que se liga/desliga) -- nenhum dos dois
é "ferramenta" no sentido que o usuário perguntou, continuam no fluxo
normal.

**Verificação:** `php artisan test` -- 591 passando (mudança 100%
Blade/Tailwind, nenhuma mudança em PHP/Livewire). Playwright contra um
usuário/mesa de teste descartável: testados 7 dos 10 painéis
(Paredes, Névoa, Layout, Carregar Mapa, Estruturas, Régua, Histórico)
-- em TODOS, `boundingBox()` do tabuleiro ficou idêntico antes/depois
de abrir (zero deslocamento, confirmando que não empurra mais nada);
conteúdo do painel visível e legível por cima da grade; ícone
correspondente no dock acende o estado ativo; abrir um painel diferente
fecha o anterior automaticamente (mesma `fecharPaineisLaterais()` de
sempre). Mobile (390px): painel aberto não estoura a largura da tela
(`scrollWidth === clientWidth`), cobre boa parte do tabuleiro (esperado
-- é overlay) mas o botão "Fechar" continua alcançável.

---

## 2026-10-09 -- Clicar de novo no ícone já selecionado agora desmarca (toggle)

**Problema:** Régua e Desenhar (`@click` puro em Alpine) já alternavam
entre abrir/fechar clicando no próprio ícone de novo. Os outros 7
(Layout, Iniciativa, Histórico, Névoa, Paredes, Carregar Mapa,
Estruturas -- todos `wire:click="iniciarXxx"`) não: cada `iniciarXxx()`
só fazia `fecharPaineisLaterais()` (fecha qualquer OUTRO painel aberto)
seguido de `$this->flag = true` incondicional -- clicar de novo no
mesmo ícone com o painel já aberto não tinha efeito nenhum (continuava
aberto). Usuário pediu consistência: clicar no ícone já selecionado
deve desmarcar.

**Correção:** padrão idêntico nos 7 métodos --
```php
$jaAberto = $this->editandoLayout;   // guarda ANTES de fechar tudo
$this->fecharPaineisLaterais();       // fecha qualquer outro painel
$this->editandoLayout = ! $jaAberto;  // nega o que já estava: fecha se já tava aberto, abre se tava fechado
```
Guardar `$jaAberto` ANTES de `fecharPaineisLaterais()` é essencial --
esse método zera a PRÓPRIA flag também (é o que fecha todo mundo), lendo
depois sempre daria `false` e a negação nunca fecharia nada.
`iniciarHistoricoRolagens()` manteve a particularidade de não ter
`autorizarMestre()` (histórico é dos dois papéis) e de sempre resetar
`filtroAutorHistorico` independente do toggle.

**Verificação:** `php artisan test` -- 591 passando. Playwright: os 8
ícones (7 corrigidos + Régua como controle, que já funcionava) testados
em sequência de 3 cliques -- abre, fecha, reabre -- confirmado certo em
todos; trocar de painel clicando num ícone DIFERENTE continua fechando
o anterior e abrindo o novo, sem regressão.

---

## 2026-10-09 -- Nem todo ícone acendia laranja quando selecionado

**Problema:** usuário notou que, na barra de ícones, uns acendiam
laranja quando o painel deles estava aberto e outros não. Causa: cada
ícone foi escrito em momentos diferentes copiando o botão de texto
original, e dois deles (Layout, Iniciativa) nunca ganharam a classe
condicional de estado ativo -- ficavam sempre cinza, abertos ou não.
Um terceiro (Névoa) tinha classe condicional, mas presa a
`$mesa->fog_ativo` (névoa LIGADA) em vez de `$editandoFog` (painel
ABERTO) -- então abrir o painel da Névoa sem ainda ter ligado a névoa
não acendia nada, diferente de Paredes/Carregar Mapa/Estruturas/
Histórico/Régua/Desenhar, que todos acendem por estarem SELECIONADOS,
não por outro estado interno.

**Correção:** Layout e Iniciativa ganharam a mesma classe condicional
`$editandoXxx ? 'border-accent/40 bg-accent/10 text-accent/80' : ...`
que os outros já tinham. Névoa trocou o gatilho de `$mesa->fog_ativo`
pra `$editandoFog` (consistência: laranja = selecionado, igual todo
mundo) -- mas sem perder a informação de "névoa está ligada": virou um
pontinho verde (`bg-emerald-400`) no canto do ícone, visível
independente do painel estar aberto ou fechado, já que `fog_ativo` e
"painel aberto" são dois estados diferentes que valem a pena mostrar
separados.

**Verificação:** `php artisan test` -- 591 passando. Playwright: os 6
ícones mestre-only testados um por um, `getComputedStyle(...).
borderColor` idêntico (`rgba(192, 68, 26, 0.4)`, o ember de
`--accent` pro papel mestre) em todos quando selecionados.

---

## 2026-10-09 -- Barra "Rodada N" ganha opção de aparecer acima ou abaixo do tabuleiro

**Pedido:** usuário perguntou se seria difícil deixar o rastreador de
turno ("Rodada N", que aparece com combate ativo) móvel pra outro
lugar da mesa. Arrastar livre (like os painéis flutuantes) é bem mais
trabalho -- combinamos uma versão mais simples primeiro: escolher
entre "acima" ou "abaixo" do tabuleiro.

**Decisão de onde guardar a escolha:** é uma preferência de EXIBIÇÃO
de cada PESSOA olhando a mesa (mestre ou jogador, cada um pode querer
diferente), não um dado da sessão/mesa -- guardada só no
`localStorage` do navegador via Alpine (`posicaoIniciativa`), nunca
enviada pro servidor. Com `try/catch` -- `localStorage` pode falhar em
aba anônima/cookies bloqueados; nesse caso só cai no padrão 'cima' sem
travar a página.

**Correção:** o conteúdo da barra (que só existia numa posição fixa
antes) virou `resources/views/livewire/partials/mesa-combate-hud.
blade.php`, incluído DUAS vezes em `mesa-virtual-board.blade.php`
(antes do tabuleiro e depois dele), cada cópia dentro de um `<div
x-show="posicaoIniciativa === 'cima'|'baixo'">` -- um arquivo de
verdade só, nunca duas cópias que podem divergir com o tempo. A
própria barra ganhou um botão novo (ícone de setas opostas) que chama
`alternarPosicaoIniciativa()` -- visível pra mestre E jogador (é
preferência pessoal, não ação de jogo).

**Verificação:** `php artisan test` -- 591 passando. Playwright contra
uma mesa de teste com combate ativo: posição inicial "cima" (padrão);
clicar no botão move pra "baixo" (confirmado comparando a posição em
pixel real da barra contra o tabuleiro); RECARREGAR A PÁGINA mantém
"baixo" (confirma que o `localStorage` persistiu de verdade, não só
estado de sessão); clicar de novo volta pra "cima".

**Ajuste rápido (usuário não achava o botão):** o botão de alternar
posição nasceu só com um ícone pequeno (setas opostas, `text-
parchment/40`) -- baixo contraste, sem rótulo nenhum, fácil de se
perder no meio do resto da barra (nome dos combatentes, "Próximo
Turno" bem chamativo do lado). Ganhou texto ("Pra baixo"/"Pra cima",
já reativo ao estado atual) e contraste mais alto (`text-parchment/60`
parado, igual ao botão "‹" de turno anterior, que já era visível o
bastante). Confirmado com um screenshot recortado da barra inteira --
agora aparece claramente no canto direito.

---

## 2026-10-09 -- Revertido: barra "Rodada N" volta a ficar só em cima

**Decisão do usuário:** depois de ver a opção cima/baixo funcionando,
pediu pra descartar essa parte e deixar a barra só em cima, como
sempre foi -- mais simples, sem precisar de botão extra pra algo que
na prática não ia usar.

**Revertido:** `posicaoIniciativa`/`alternarPosicaoIniciativa()`
saíram do `x-data` raiz; a segunda inclusão da partial (abaixo do
tabuleiro) foi removida; a primeira (acima) perdeu o `x-show` que a
condicionava (agora incondicional, sempre visível com combate ativo,
igual era antes de qualquer uma dessas duas últimas rodadas); o botão
de alternar saiu de `mesa-combate-hud.blade.php` e o `:class` condicional
de margem voltou a ser `mb-4` fixo. A partial em si (`resources/views/
livewire/partials/mesa-combate-hud.blade.php`) foi MANTIDA -- mesmo
sem precisar mais de duas inclusões, continua sendo um arquivo mais
organizado do que colar as ~30 linhas de volta direto em
`mesa-virtual-board.blade.php`.

**Verificação:** `php artisan test` -- 591 passando (1 falha transiente
nessa rodada por um `rename()` de cache de view no Windows -- some
sozinha, não é código, reproduzida limpa em seguida). `grep` por
`posicaoIniciativa`/`alternarPosicaoIniciativa` no projeto inteiro --
zero ocorrências, confirma que não sobrou nada órfão da reversão.

---

## 2026-10-09 -- `.env.example` exigia edição manual pra mesa virtual funcionar

**Problema:** usuário clonou o projeto num notebook novo e precisou
editar o `.env` na mão pra funcionar -- a mesa virtual (tempo real)
depende do Reverb, e `REVERB_APP_ID`/`REVERB_APP_KEY`/`REVERB_APP_SECRET`
vinham em branco no `.env.example`, só com um comentário dizendo pra
rodar `php artisan reverb:install`. O guia "Como rodar localmente" do
README também nunca mencionava subir o servidor Reverb nenhuma vez --
mesmo com as credenciais certas, sem `php artisan reverb:start`
rodando o WebSocket simplesmente não tem servidor do outro lado.

**Correção:**
- `.env.example` ganhou as MESMAS credenciais que já funcionavam no
  `.env` local do usuário -- são valores fixos de dev (nunca saem do
  `localhost`, só precisam bater entre o servidor Reverb e o cliente
  JS na mesma máquina, não é segredo de verdade que precise ser único
  por ambiente). `cp .env.example .env` já deixa a mesa virtual
  funcionando sem precisar gerar nem editar nada.
- `composer.json`: script `dev` (`composer run dev`) ganhou
  `php artisan reverb:start` na lista de processos que sobem junto
  (servidor web, fila, logs, Vite -- e agora Reverb); script `setup`
  ganhou o passo de criar `database/database.sqlite` que estava
  faltando (só existia no `post-create-project-cmd`, que não dispara
  num `git clone` + `composer install` comum).
- README: troca o passo-a-passo manual pelo par `composer run setup` +
  `composer run dev` como caminho recomendado (um comando só cada),
  com o passo-a-passo antigo preservado num `<details>` colapsável pra
  quem quiser entender/rodar cada parte na mão -- agora incluindo o
  `php artisan reverb:start` que faltava.

**Verificação:** `php artisan list | grep reverb` confirma
`reverb:start` registrado; `composer.json` validado como JSON (`php -r
"json_decode(...)"`); credenciais copiadas são as mesmas já em uso no
`.env` local do usuário (comprovadamente funcionais, não inventadas).

---

## 2026-10-10 -- LayoutEditor e EstruturaEditor ganham a mesma barra de ícones da mesa de sessão

**Pedido:** "altere todas as telas que tem mesa virtual para ficar
igual a do preparar sessão/jogar". `LayoutEditor` e `EstruturaEditor`
(editores "soltos" de mapa/estrutura, sem sessão nem jogadores) usam o
MESMO motor Alpine de câmera/pan/zoom/desenho de parede da mesa de
sessão (`mesa-virtual-board.blade.php`), mas foram portados de uma
versão ANTERIOR da UI e nunca atualizados quando a mesa ganhou a barra
de ícones lateral + painéis flutuantes (ver as entradas de 2026-10-09
acima) -- cada um ainda tinha uma caixa de ferramentas de texto
(grade/fundo/ferramenta/paredes-ou-salas tudo misturado numa única
`<div>` fixa, empurrando o tabuleiro pra baixo). Pesquisa confirmou que
não existe uma tela separada "preparar sessão" -- é um só board de
sessão (`MesaVirtualBoard`) -- então o pedido na prática é: alinhar
esses dois editores ao MESMO padrão visual que o board já tem.

**Correção:** mesmo wrapper `relative flex flex-row items-start gap-3`
+ barra `flex shrink-0 flex-col gap-1.5 ... h-9 w-9` por botão, só que
com o conjunto de ferramentas de CADA editor (não uma cópia 1:1 dos 9
ícones do board):
- **LayoutEditor**: Configurações (grade + upload de fundo, ícone novo
  de "sliders"), Mover câmera (ícone novo, cruz com setas), Parede
  (reaproveita o ícone de 2 retângulos do board), Sala (ícone novo,
  retângulo tracejado) -- zoom/Centralizar reaproveitados do board
  (`−`/`%`/`+`/mira) no mesmo grupo final da barra.
- **EstruturaEditor**: só Configurações (grade -- SEM upload de fundo,
  estrutura não tem), Mover câmera, Parede (reaproveitado) -- sem Sala
  (estrutura não tem conceito de névoa/sala). O seletor Parede/Porta/
  Janela e "Limpar tudo" que já existiam viraram o conteúdo do painel
  flutuante de Parede, inalterados.
- Painel "Editar detalhes" (já existia, `$editandoDetalhes` do
  Livewire) virou flutuante igual os outros, na mesma posição
  `absolute left-[62px] top-0`. Como agora tem MAIS de um painel
  disputando essa mesma posição (Editar detalhes / Configurações /
  Parede / Sala-só-no-Layout), cada botão que abre um fecha os outros
  dois estados (`@click="configXxxAberta = false"` + `wire:click="...;
  $set('editandoDetalhes', false)"` combinados), e os painéis de
  ferramenta (Parede/Sala) ganharam `x-show="! configXxxAberta"` pra
  não sobrepor o painel de Configurações quando os dois "poderiam"
  aparecer ao mesmo tempo.
- `iniciarEdicaoDetalhes()` em `LayoutEditor.php`/`EstruturaEditor.php`
  virou toggle (`$this->editandoDetalhes = ! $this->editandoDetalhes`)
  -- antes só abria, nunca fechava clicando de novo, mesmo bug já
  corrigido no board em 2026-10-09.
- "Salas salvas" (lista de grupos/névoa do Layout) saiu da caixa fixa
  antiga e virou parte do painel flutuante de Sala -- antes ficava
  sempre visível, agora só quando a ferramenta Sala está selecionada
  (mudança de comportamento pequena e deliberada: a lista é sobre a
  ferramenta Sala, faz sentido morar junto dela).
- Preservado sem alteração: formato de `$paredesJson` POSICIONAL
  (`parede[0]`, `parede[1]`...) no Layout vs. ASSOCIATIVO (`parede.x1`,
  `parede.ehPorta`...) na Estrutura -- são modelos de dados diferentes,
  não deveriam convergir só porque a UI convergiu.

**Verificação:** `php artisan test` -- 591 passando (mudança é só
Blade/Tailwind/Alpine, nenhum teste depende de texto/classe de botão).
Playwright num usuário/layout/estrutura descartáveis (criados e
removidos via tinker): confirmado nos dois editores -- ícones certos
na barra (4 no Layout, 3 na Estrutura), toggle-ao-reclicar funcionando
em Configurações, trocar de ferramenta abre o painel certo e fecha o
anterior, abrir "Editar detalhes" fecha Configurações e vice-versa,
zero erros no console (sem corrupção do `x-data`), sem overflow
horizontal em viewport de celular (390px).

---

## 2026-10-10 -- Última parede desenhada em LayoutEditor/EstruturaEditor ficava "presa na tela"

**Problema:** usuário reportou que a última parede desenhada aparecia
certa na mesa, mas também deixava uma cópia fantasma travada no
tamanho/posição de quando foi criada -- não acompanhava zoom/pan
depois. Reproduzido com Playwright (arrastando mouse de verdade, não
`Livewire::test()` -- é por isso que os 591 testes nunca pegaram isso):
o `<template x-for="parede in {{ json_encode($paredesJson) }}">`
reconstrói esse array como um literal NOVO a cada morph do Livewire
(disparado pelo `$wire.criarParede(...)` ao soltar o mouse). O servidor
só manda o HTML do `<template>` em si -- os `<div>`/`<button>` que o
Alpine gera a partir dele (os "clones" de cada parede) só existem no
DOM vivo, nunca no HTML que o Livewire recebe de volta. O morph não
tem como saber que aqueles elementos soltos são clones do Alpine; às
vezes ele deixa um órfão pra trás, sem o escopo `parede` do x-for mais
associado a ele -- daí o erro `parede is not defined` no console toda
vez que zoom/pan tentava recalcular o `:style` dele, e o elemento
travava pra sempre no último valor que conseguiu calcular. Confirmado
com `page.evaluate` + dump de HTML bruto: depois de desenhar a segunda
parede, existiam 2 `<div>` idênticos na posição dela (um reativo, um
morto). Tentativa inicial de embrulhar o `<template>` numa `<div>`
sempre-presente (recomendação oficial do próprio guia de morphing do
Livewire pra esse tipo de ambiguidade) **não resolveu** -- reproduzido
de novo, duplicata idêntica.

**Correção:** tirou o array de paredes da mão do Livewire. Agora
`paredes` é um array só do Alpine (`paredes: {{ json_encode($paredesJson) }}`
dentro do `x-data`, que só roda UMA VEZ na primeira carga -- morphs
seguintes do Livewire preservam o estado vivo do componente Alpine, não
reavaliam o `x-data` de novo). O `x-for` virou `parede in paredes`, uma
expressão que NUNCA muda de texto entre renders -- sem literal novo
pra comparar, o morph não tem nada pra bagunçar nesse trecho.
`criarParede()` (nos dois componentes PHP) passou a `return` a parede
recém-criada (formato posicional no Layout, associativo na Estrutura,
preservando a mesma distinção de sempre) pro Alpine dar `push()` direto
no array local, via `$wire.criarParede(...).then(novaParede => ...)`.
Pelo mesmo motivo, `removerParede` ganhou `.then(() => paredes =
paredes.filter(...))` e "Limpar tudo/Limpar paredes" trocou
`wire:confirm` por um `confirm()` manual em JS encadeado com
`$wire.limparParedes().then(() => paredes = [])` -- preserva o mesmo
diálogo nativo, só que agora o Alpine só limpa a lista DEPOIS que o
usuário confirma e o servidor realmente apaga (antes, `wire:confirm`
dependia só do morph do servidor pra refletir a limpeza, que é
exatamente o mecanismo que não é mais confiável aqui).

**Efeito colateral encontrado e não corrigido agora:** testando com
Playwright, percebi que desenhar uma parede numa região da mesa
coberta por um painel flutuante ABERTO (ex: o painel "Parede" sobre o
canto superior esquerdo do tabuleiro) simplesmente não funciona -- o
clique é capturado pelo painel, não chega no `<canvas>`. Isso é uma
consequência direta dos painéis flutuantes terem virado overlay (ver
entrada "Painéis de ferramenta viram flutuantes" acima) em vez de
empurrar o tabuleiro como antes. Não mexi nisso agora porque não foi o
que o usuário pediu nem é o bug reportado -- mas vale avisar: o mesmo
desenho existe no board de sessão (`mesa-virtual-board.blade.php`), que
não foi tocado hoje.

**Verificação:** `php artisan test` -- 591 passando. Playwright
reproduzindo o cenário exato do bug original (2+ paredes desenhadas em
sequência, zoom/pan depois) nos dois editores: contagem de elementos
bate exatamente com o array (sem duplicata), zero erros `parede is not
defined` no console, zoom/pan reposiciona TODAS as paredes
corretamente, criar/apagar/limpar testados em sequência (inclusive
teste de stress com 4 paredes seguidas) sem deixar nada órfão.

---

## 2026-10-30 -- Clicar num token "quebrava" a mesa (paredes/botões saíam do lugar)

**Problema:** usuário reportou que clicar num token pra ver os
detalhes dele deixava a mesa "quebrada" -- coisas não apareciam onde
deveriam, parecia ter uma diferença entre onde clicava e onde
aparecia. Causa raiz: `viewportW`/`viewportH` (tamanho em pixel do
`<div x-ref="viewport">`, usado por `pontoTelaParede()` -- e por tudo
que é construído em cima dela: paredes, botão de porta, marcador de
excluir parede, rótulos da régua/desenho, contorno do limite do mapa)
só eram recalculados em dois momentos: no carregamento da página
(`x-init`) e no evento `resize` da JANELA do navegador. Abrir o painel
de detalhes do token (`$tokenSelecionado`, uma coluna `lg:w-80` que
entra ao lado do tabuleiro, encolhendo o `flex-1` dele) é um reflow
INTERNO da página -- a janela do navegador não mudou de tamanho
nenhum, então `@resize.window` nunca disparava, e `viewportW` ficava
preso no valor de ANTES do painel abrir. Toda parede (e tudo que usa
`pontoTelaParede()`) é posicionada em pixel cru a partir desse valor
(`left: ${viewportW/2 + ...}px`, não em `calc(50% + Npx)` como
`estiloToken()`/`estiloFundo()`/`estiloCelulaFog()` -- ver o comentário
grande em `estiloFundo()` que já explicava esse mesmo tipo de bug e por
que aquelas três foram corrigidas assim). Resultado: o tabuleiro
encolhe, o token acompanha certinho (`calc(50%)`, sempre correto), mas
as paredes ficam "grudadas" no centro ANTIGO, agora deslocadas em
relação ao resto -- confirmado com Playwright medindo a tela: o
viewport encolheu de 710px pra 374px, mas a parede continuou com
`left: 163px` idêntico, quando o certo seria recalcular pro novo
centro.

**Correção:** em vez de caçar e corrigir um por um os pontos que leem
`viewportW`/`viewportH` (parede, porta, marcador de excluir, rótulo de
régua, contorno do mapa, faixas de névoa oculta -- e qualquer painel
novo que algum dia mude o layout de novo), trocou `@resize.window` por
um `ResizeObserver` de verdade no PRÓPRIO elemento do viewport
(`iniciarObservadorViewport()`, chamado uma vez no `x-init`). Um
`ResizeObserver` dispara sempre que o elemento observado muda de
tamanho de fato, não importa a causa -- janela, painel de token, painel
de chat, ou qualquer painel flutuante que vier a existir no futuro --
sem precisar que ninguém lembre de ligar `atualizarTamanhoViewport()`
na mão em cada novo gatilho.

**Verificação:** `php artisan test` -- 591 passando. Playwright
reproduzindo o bug exato: criada uma mesa de sessão descartável com 1
parede e 1 token (via tinker), medido o `left` renderizado da parede e
a posição do marcador de excluir ANTES e DEPOIS de abrir o painel do
token -- confirmado que a parede e o marcador continuam exatamente
centrados no viewport (offset 0px entre o meio da parede e o centro do
marcador) tanto encolhido quanto voltando ao tamanho original ao
fechar o painel. Zero erros no console. Os editores soltos (Layout/
Estrutura) não precisaram do mesmo ajuste -- os painéis flutuantes
deles são `position: absolute` (fora do fluxo normal), não encolhem o
viewport de verdade como o painel de token faz; continuam só com
`@resize.window`, suficiente pro único gatilho real que eles têm.

---

## 2026-10-30 -- Imagem de fundo (mapa) aparecia repetida em cada célula, não como um mapa só

**Problema:** usuário perguntou se a imagem de fundo só aparecia "em
cada célula". Sim -- `estiloFundo()` (board e LayoutEditor, mesma
origem) tratava a imagem como mais uma camada de `background-image` do
viewport, com `background-size` igual ao tamanho de 1 célula
(`escala`px). CSS repete `background-image` por padrão: o resultado
era a imagem enviada inteira espremida e REPETIDA em mosaico, uma
cópia por célula -- nunca um mapa único cobrindo o tabuleiro.

**Correção:** a imagem saiu do `background-image` do viewport e virou
um `<img>` próprio, com `left`/`top`/`width`/`height` calculados em
JS (`estiloImagemFundo()`), SEM repetição. Calibração (o quanto a
imagem cobre e onde) fica em dois números guardados no `config_json`
(coluna JSON que já existia em `mesas_virtuais` e `mesa_layouts`, sem
migração nova): `escala` (quantos pixels da imagem ORIGINAL valem 1
célula do jogo -- menor = imagem aparece maior) e `offsetX`/`offsetY`
(deslocamento da imagem em unidade de mundo, independente da câmera).
Pedido explícito do usuário (confirmado via pergunta: arrastar+rolar
em vez de campos numéricos): um modo "Ajustar posição/tamanho" dentro
do painel que já tinha o upload -- enquanto ativo, arrastar no
tabuleiro move SÓ a imagem (`fundoOffsetX/Y`, não `camX/camY` da
câmera) e a roda do mouse muda SÓ a escala dela (não o zoom da
câmera); "Salvar ajuste" manda pro servidor (`salvarCalibracaoFundo()`,
um método novo nos dois componentes), "Cancelar" descarta e volta pro
último valor salvo. Nada disso soma requisição por pixel de arraste --
só client-side (Alpine) até o clique em "Salvar ajuste", mesmo
cuidado de performance do resto da mesa. Enviar uma imagem NOVA reseta
a calibração pra um valor neutro (`escala: 64`, igual `CELULA_PX`,
sem deslocamento) -- a calibração antiga quase certamente não serve
pra uma imagem diferente. Estrutura (`EstruturaEditor`) não tem fundo,
não foi tocado.

**Bug à parte achado e corrigido no caminho:** a primeira versão do
código quebrou a página inteira (`Alpine Expression Error: Unexpected
token ')'`) -- usei aspas duplas literais dentro de comentários `//`
(JS) no meio do bloco `x-data="..."`, violando a regra já documentada
no topo do próprio arquivo (comentário `{{-- --}}` é removido pelo
Blade antes de chegar no navegador, `//` não é -- uma aspa dupla ali
fecha o atributo HTML no meio). Reproduzido com Playwright: o
`x-data` virava uma string curta e truncada, todo método do
componente sumia (`estiloImagemFundo is not defined`). Corrigido
tirando as aspas dos comentários `//` afetados.

**Verificação:** `php artisan test` -- 591 passando. Playwright nos
dois editores (upload de uma imagem de teste 800x800 com um X
desenhado, pra ficar óbvio se repete ou não): confirmado exatamente 1
`<img>` com `width`/`height` cobrindo várias células (não mais um
`background-image` repetido no viewport), arrastar move só a imagem
(câmera continua em 0,0), rolar pra cima deixa a imagem maior (mesmo
sentido do zoom da câmera -- achado e corrigido um sinal invertido
nessa conta durante a verificação), "Salvar ajuste" grava no banco e
sobrevive a um reload da página, zero erros no console depois do
ajuste dos comentários.

---

## 2026-10-30 -- Imagem de fundo ganha alças de redimensionar e grade por cima; achado um jeito de travar TODO o mousedown da mesa

**Pedido:** além de arrastar/rolar pra ajustar a imagem (feature do dia
anterior), o usuário queria (1) redimensionar com alças visíveis nos
cantos/bordas -- cantos mantêm proporção, bordas esticam só um eixo,
igual qualquer editor de imagem -- e (2) com a imagem de fundo
presente, as linhas da grade (quadrada ou hexagonal) aparecerem POR
CIMA dela, não escondidas atrás.

**Correção (features em si):**
- Trocado o modelo de calibração de "escala em pixel da imagem
  original por célula" pra `fundoLargura`/`fundoAltura` guardados
  direto em UNIDADE DE MUNDO (célula) -- mais simples de combinar com
  alças que esticam só 1 eixo (não dava pra fazer isso só com um
  número de escala único). 8 alças (`nw`/`n`/`ne`/`e`/`se`/`s`/`sw`/`w`)
  desenhadas nos cantos/meio de cada borda do retângulo atual da
  imagem; cantos recalculam largura E altura pela mesma proporção
  (ancorados no canto OPOSTO), bordas mexem só 1 dimensão (ancoradas na
  borda oposta) -- mesmo padrão universal de qualquer caixa
  redimensionável.
- Grade virou uma `<div>` PRÓPRIA (`estiloGradeOverlay()`), separada da
  cor de fundo do viewport -- o `background` de um elemento SEMPRE
  pinta atrás de QUALQUER filho dele (a imagem é um `<img>`, um filho),
  não importa z-index nenhum; com os dois juntos no mesmo
  `background-image` do viewport (como estava), a grade ficava sempre
  escondida atrás de uma imagem de fundo presente. z-[0] = imagem,
  z-[1] = grade, resto (contorno do mapa, paredes, névoa, token) segue
  como já estava.
- Upload novo (`salvarImagemFundo()`) agora lê as dimensões reais do
  arquivo (`getimagesize()`) pra calcular um chute de largura/altura
  proporcional (10 células de largura, altura pela proporção), e
  centraliza a imagem onde a câmera já está (`offsetX/Y = -largura/2,
  -altura/2`) -- sem isso só o canto dela ficava visível de cara.

**Bug sério achado no caminho -- não era das alças, era de QUALQUER
interação com o tabuleiro depois de enviar uma imagem:**

Testando com Playwright, a mesa inteira "travava" assim que a
PRIMEIRA imagem de fundo era enviada -- nenhum `@mousedown` do
viewport funcionava mais depois disso, nem pra mover câmera (nada a
ver com a imagem em si: redimensionar, arrastar imagem, desenhar
parede, tudo igualmente surdo). Sem erro nenhum no console.
`mover()`/`soltar()` (ligados via `@mousemove.window`/`@mouseup.window`
no elemento raiz) continuavam sendo CHAMADOS (confirmado via log), mas
liam sempre os valores INICIAIS do `x-data` (nunca os atualizados por
outras ações, como clicar um botão) -- enquanto uma leitura via
`Alpine.$data()` chamada por fora, no MESMO elemento, no MESMO
instante, mostrava os valores certos. Ou seja: duas "instâncias" de
estado reativo pro mesmo componente, uma órfã (presa nos listeners de
`window`) e uma viva (a que os cliques em botão realmente afetam).

Isolado por eliminação (desligando um pedaço de cada vez: tag `<img>`
condicional, painel "Ajustar posição/tamanho" condicional,
`getimagesize()`, retorno em array + `.then()`, `$nextTick()` -- nada
disso sozinho resolvia) até sobrar UM denominador comum: `fundoLargura`
etc. no `x-data` do elemento RAIZ liam direto
`{{ $mesa->config_json['fundo']['largura'] ?? 10 }}` -- um valor que
MUDA exatamente nesse upload (primeira vez que `config_json['fundo']`
passa a existir). Confirmado trocando esses quatro números por
constantes fixas no `x-data` (sem ler `config_json` nenhum): o
travamento sumiu na hora. Comparado contra o código já commitado (via
`git stash`) pra confirmar que esse bug não existia antes de hoje --
não existia; é regressão de hoje mesmo.

Suspeita de causa raiz (não confirmada no código-fonte do Alpine, só
pelo comportamento observado): o morph do Livewire, ao notar que o
PRÓPRIO atributo `x-data` do elemento muda de TEXTO entre dois
renders, aciona uma reinicialização do componente inteiro -- mas sem
desligar direito os listeners já presos em `window` da instância
antiga primeiro, deixando-os pendurados e órfãos (sempre lendo os
valores de quando foram criados, nunca atualizados) ao lado de uma
instância nova (com os dados certos, mas sem os listeners de
`window`). Isso bate com o padrão já usado nesta mesma tela pra
`paredes`/token/etc. (nunca ler de `$mesa->algumaColuna` direto no
texto do `x-data`, só semear uma vez e deixar o Alpine dono depois) --
só que aqui, especificamente, uma prop de MODEL (`config_json`, não
uma property pública simples do Livewire) tinha escapado dessa regra
porque o VALOR em si não muda a cada render comum (só nesse upload
específico).

**Correção do bug:** `fundoLargura`/`fundoAltura`/`fundoOffsetX`/
`fundoOffsetY` (e as cópias `*Salva`) voltam a nascer com constantes
FIXAS no `x-data` (nunca mudam de texto, não importa o que `config_json`
tiver). O valor de verdade é lido de um `data-fundo-config` num
elemento FILHO (o próprio `<div x-ref="viewport">`, que não é o
elemento com `x-data`), via `carregarConfigFundoInicial()` chamado
UMA VEZ em `x-init`. Um `data-*` attribute mudar de texto num elemento
sem `x-data` não aciona reinicialização nenhuma -- só o Alpine
observando o PRÓPRIO atributo `x-data` do elemento dono é que
importava.

**Verificação:** `php artisan test` -- 591 passando. Playwright nos
dois editores, reproduzindo o cenário exato do bug (enviar imagem,
testar `@mousedown` imediatamente): câmera arrasta normal logo depois
do upload, arrastar o corpo da imagem funciona, as 8 alças
redimensionam (canto mantém proporção, borda estica 1 eixo), rolar
redimensiona uniforme, tudo isso junto numa sequência só sem perder
estado, "Salvar ajuste" grava e sobrevive a um reload completo da
página (inclusive confirmando que o `data-fundo-config` carrega o
valor certo de volta), grade aparecendo por cima da imagem confirmada
visualmente (zoom num recorte da tela). Zero erros no console.

---

## 2026-10-30 -- Grade hexagonal "quebrava o padrão" ao dar zoom rápido demais

**Problema:** usuário reportou que dar zoom in/out quebrava o padrão
(da grade). Reproduzido com Playwright rolando a rodinha várias vezes
seguidas sem pausa (como um scroll de verdade, não um clique isolado
no botão +/-): por um instante, a grade hexagonal aparecia visualmente
errada -- um padrão quase quadrado/distorcido, não hexágonos -- antes
de se corrigir sozinha fração de segundo depois. Conferido que NÃO é
erro de conta: o atributo `style` calculado (`background-size`,
`background-position`) sempre bateu certinho com o zoom atual, em
qualquer sequência de zoom testada (inclusive saindo e voltando pro
mesmo valor por caminhos diferentes) -- o valor CERTO sempre esteve lá
no DOM/CSSOM, só o NAVEGADOR demorava pra terminar de repintar.
Causa: rolar rápido (rodinha física dispara vários eventos por
segundo; trackpad dispara MUITOS mais) chamava `ajustarZoom()` --
e portanto recalculava e reaplicava o `background-size` da grade
hexagonal -- mais vezes do que o navegador conseguia REESCALAR o SVG
de fundo e repintar entre um quadro e outro. Isso é inerentemente mais
caro que escalar uma imagem raster comum: `background-size` força o
navegador a re-rasterizar o SVG daquele tamanho (não é um
`transform: scale()`, que só reposiciona um bitmap já pronto na GPU).
Com a imagem de fundo (feature de ontem) dando mais contraste visual
pro fundo, esse atraso -- que já existia antes, só pouco perceptível
contra o fundo escuro padrão -- ficou bem mais visível.

**Correção:** `ajustarZoom()` (board, LayoutEditor e EstruturaEditor --
os três têm grade hexagonal) passou a acumular o delta de cada
chamada e só aplicar de verdade uma vez por quadro, via
`requestAnimationFrame()` -- mesma técnica padrão de debounce/throttle
de handler de scroll. Clicar um `+`/`-` isolado continua instantâneo
(1 chamada = 1 atualização, só adiada ~16ms pro próximo quadro,
imperceptível); rolar rápido agora soma os deltas de várias chamadas
intermediárias numa SÓ atualização de verdade por repintura do
navegador, nunca mais rápido do que ele consegue acompanhar. Resultado
final idêntico (mesma soma, mesmo clamp 0.2-8) -- só muda a frequência
de quando `zoom` realmente muda, não o valor final nem a lógica de
nenhuma outra função (`estiloGradeOverlay()`, `estiloImagemFundo()`
etc. continuam exatamente iguais).

**Verificação:** `php artisan test` -- 591 passando. Playwright: botão
`+` isolado chega em 1.2 exato, dois cliques em `-` chegam em 0.8
exato (zero regressão nos cliques discretos), 60 eventos de rodinha
disparados sem pausa nenhuma entre eles convergem pro clamp máximo
(8) corretamente. Repetido o cenário de zoom rápido ida-e-volta (6
ciclos completos, 72 capturas de tela no total, inspecionado cada
ponto de troca de direção) sem reproduzir o padrão quebrado nenhuma
vez -- antes da correção, o mesmo cenário quebrava de forma
intermitente (não em 100% das tentativas, mas reproduzível).

---

## 2026-11-04 -- Modo "Alto contraste" pra apresentar em projetor

**Problema:** usuário apresentou o TCC e, no projetor da banca, o site
não ficava nítido -- o tema inteiro é construído em cima de opacidade
baixa (`border-accent/15`, `text-parchment/50`, `bg-white/[.03]` etc,
usados aos milhares em telas por todo o projeto) + `backdrop-blur` +
textura de ruído + partículas flutuantes (`x-brasas`) + grade da mesa
virtual desenhada a 12%/40% de opacidade -- tudo pensado pra uma tela
de monitor de perto, com luz ambiente controlada. Na luz de sala de
aula/auditório e na perda de nitidez de projetor, borda e texto nessa
faixa de opacidade praticamente somem.

**Correção:** um modo "alto contraste" liga/desliga por um botão novo
no topo da sidebar (`components/sidebar.blade.php`, abaixo do logo),
pensado pra ligar ANTES de começar a apresentar (não durante). É
puramente visual, guardado em `localStorage` (não precisa ir pro
servidor nem sincronizar entre abas/dispositivos/usuários -- é uma
preferência de QUEM ESTÁ VENDO a tela, não um dado da conta).

Arquitetura, em 3 partes:

1. **CSS (`resources/css/app.css`)** -- cobre a esmagadora maioria da
   UI (painéis, cards, texto, botões, nav) sem precisar tocar em
   nenhuma tela Blade. Em vez de listar cada classe+opacidade (teria
   centenas de combinações -- só "text-parchment" tem mais de 1000 usos
   no projeto, com dezenas de opacidades diferentes, e cresceria toda
   vez que uma tela nova usasse uma opacidade que ainda não existisse),
   os seletores usam `[class*="token"]` -- casam qualquer elemento cujo
   atributo `class` CONTENHA aquele pedaço de texto (ex:
   `[class*="text-parchment"]` pega `text-parchment/30`,
   `text-parchment/70`, sei lá qual opacidade, sem precisar saber qual
   de antemão), e automaticamente cobrem qualquer tela nova escrita
   depois, sem precisar lembrar de "aplicar o alto contraste nela
   também". Fundo (`bg-ink/*`, `bg-black/*`) vira preto sólido; texto
   (`text-parchment`, `text-ink`) vira quase branco; bordas
   (`border-accent`, `border-white`, `border-ember`, etc) ficam sólidas
   na cor cheia em vez de translúcidas; `bg-white/*`/`bg-accent/*` (os
   "cards" com tinta quase invisível) ganham um fundo tingido bem mais
   visível. De propósito só pega variantes COM sufixo de opacidade
   (`[class*="bg-white/"]`, com a barra no final do texto buscado) pras
   cores de FUNDO -- uma classe tipo `bg-accent` sem sufixo já É sólida
   (ex: botão cheio), forçar isso pra uma tinta translúcida PIORARIA o
   contraste em vez de melhorar. E de propósito NÃO mexe em
   `border-width` -- a primeira versão forçava toda borda pra 2px, e
   isso transformava um sublinhado (`border-b`, só embaixo) numa caixa
   inteira ao redor do elemento (4 lados ficam com a MESMA largura
   forçada, já que o seletor não sabe distinguir "borda de um lado só"
   de "borda nos 4 lados") -- achado testando o botão "Sair" da
   sidebar, que ganhou uma caixa branca em vez do sublinhado discreto
   de sempre. A regra inteira fica DE PROPÓSITO fora de `@layer`
   (Tailwind trata tudo que sai de `@tailwind utilities` como a camada
   de MENOR prioridade do cascade; uma regra solta, sem `@layer`
   nenhum, sempre vence uma regra em `@layer`, mesmo com especificidade
   parecida) -- garante que sobrescreve qualquer utilitário do Tailwind
   sem precisar de `!important` em quase nada. Ruído de fundo
   (`.bg-noise::after`) e as brasas flutuantes (`.brasas-overlay`, nova
   classe marcadora em `components/brasas.blade.php`) somem de vez --
   só atrapalham leitura numa tela grande. `backdrop-filter: none`
   universal -- blur borra texto atrás de painel numa projeção.

2. **JS (`resources/js/alto-contraste.js`, novo módulo)** -- liga/
   desliga a classe `.alto-contraste` no `<html>`, grava/lê do
   `localStorage`, e dispara um `CustomEvent('alto-contraste-mudou')`
   no `window` (ver item 3). Exportado e pendurado em `window` (mesmo
   padrão já usado pra `copiarParaClipboard`/`fichaLayoutEditor` em
   `resources/js/app.js`) porque o Alpine inline nas blades roda no
   escopo global, não no escopo de módulo ES. Um `<script>` comum (não
   `type="module"`, sem `defer`) bem no topo do `<head>` de
   `components/layouts/app.blade.php`, ANTES do `@vite`, lê o
   `localStorage` e já aplica a classe antes do primeiro paint -- sem
   isso, cada navegação (este app não usa `wire:navigate`, é
   recarregamento de página normal a cada link) mostraria 1 frame no
   tema normal antes de trocar pro alto contraste, um "flash" feio.

3. **A grade da mesa virtual/LayoutEditor/EstruturaEditor é o ÚNICO
   pedaço que o CSS do item 1 não alcança** -- a cor/opacidade da linha
   vem de um SVG (hexagonal) ou `linear-gradient` (quadrado)
   *bakeados num `background-image` inline*, calculados em JS
   (`hexSvgDataUri()`/`estiloGradeOverlay()`/`estiloFundo()`, um trio
   quase idêntico repetido nos 3 arquivos, mesmo padrão já usado pro
   `ajustarZoom()` da entrada anterior deste documento). `[class*=...]`
   não enxerga dentro de um atributo `style` calculado por Alpine.
   Solução: as 3 funções agora leem `this.altoContraste` (uma
   propriedade NOVA, reativa, no x-data de cada arquivo) e desenham a
   linha bem mais grossa (1.5px -> 2.5px) e 100% opaca (0.4/0.12 -> 1)
   em vez da cor fraca de sempre, com cache do SVG por VARIANTE (um
   `_hexSvgCacheAC` ao lado do `_hexSvgCache` de sempre -- sem isso, a
   primeira variante gerada ficava presa no cache pro resto da sessão,
   já que o modo pode ligar/desligar em runtime sem recarregar a
   página). O x-init de cada arquivo lê o estado inicial direto de
   `document.documentElement.classList` (igual ao `<script>` do item 2,
   já está certo antes do Alpine montar) e escuta
   `@alto-contraste-mudou.window` pra se manter em dia se o botão for
   clicado com a página JÁ aberta -- precisa disso porque o botão vive
   num componente Alpine DIFERENTE (a sidebar), fora da árvore de
   x-data do board/editor; mudar uma classe do DOM por fora não avisa
   o Alpine de nada sozinho, e um `:style` só recalcula quando alguma
   propriedade REATIVA muda. `altoContraste: false` como valor
   LITERAL fixo no texto do x-data (nunca lendo de `$mesa`/Model
   nenhum) -- continua respeitando a regra grande da entrada de
   2026-10-29/30 deste documento sobre nunca deixar um valor que MUDA
   via ação do Livewire aparecer no texto do x-data/x-init da raiz.

**Verificação:** `php artisan test` -- 591 passando. `npm run build`
limpo. Playwright: painel do mestre em modo normal vs alto contraste
(fundo preto sólido, bordas cheias, texto no claro, brasas/ruído
sumidos, botão "CONTRASTE: LIGADO" refletindo o estado), toggle
sobrevive a F5 (lido do `localStorage` antes do paint, sem flash),
mesa virtual com grid quadrado E hexagonal confirmando a linha
passando de quase invisível pra bem grossa e 100% opaca ao clicar o
botão (inclusive com a página da mesa JÁ aberta -- testa exatamente o
caminho do `CustomEvent`), zero erros novos no console (só o
WebSocket do Reverb, que não roda no ambiente de teste temporário,
nada relacionado a esta mudança). Dados de teste (mestre/campanha/
sessão/mesa descartáveis) criados e removidos via tinker, como de
costume.

---

## 2026-11-04 -- Alto contraste estendido pras telas de ANTES do login

**Problema:** usuário perguntou se o alto contraste da entrada anterior
cobria TODAS as telas. Resposta era não -- só cobria o app autenticado
(tudo que usa `components/layouts/app.blade.php` + Tailwind). Achado
no processo: `welcome.blade.php` (página inicial), `visaoescolher.
blade.php` ("Escolha seu Caminho", aparece logo após logar) e as 4
telas de `auth/` (login, cadastro, esqueci senha, nova senha) são
páginas `<html>` TOTALMENTE avulsas -- cada uma com o próprio `<style>`
inline, sem Tailwind, sem `@vite` nenhum, sem nada em comum com
`app.css`/`components/layouts/app.blade.php`. `[class*="..."]` (a
técnica da entrada anterior) não serve aqui -- essas páginas não têm
classe Tailwind nenhuma pra casar.

**Correção:** 2 parciais novos, incluídos nas 6 telas (usuário pediu
cobertura completa: inicial, login, cadastro, esqueci senha -- e por
tabela recuperar-senha/nova-senha, mesmo fluxo de "esqueci senha" só
que o passo 2 -- e escolha de caminho):

- `partials/alto-contraste-estilo.blade.php` -- `<script>` de pré-paint
  (mesmo mecanismo da entrada anterior, lê `localStorage` antes do
  primeiro paint) + um `<style>` com os overrides, só que dessa vez
  listando as classes DIRETO (`.card`, `.btn`, `.links`, `.sparks`,
  `.steps`, `.role-label` etc) em vez de `[class*=...]` -- aqui o
  vocabulário de classes é pequeno, fixo e escrito à mão (as 6 telas
  foram claramente copiadas umas das outras, repetem quase as mesmas
  classes com pequenas variações -- `.sparks`/`.spark` em 4 delas,
  `.brasas`/`.brasa` só em `welcome.blade.php`, que usa nome diferente
  pro mesmo efeito), então dá pra listar direto sem susto. Uma classe
  que não existe numa tela específica simplesmente não casa com nada,
  por isso o MESMO parcial serve pras 6 sem precisar de variação por
  arquivo. Incluído logo depois de `<meta charset="UTF-8">`, antes de
  qualquer outra coisa no `<head>`.
- `partials/alto-contraste-botao.blade.php` -- o botão em si (essas
  páginas não têm sidebar nenhuma pra encaixar um botão como a entrada
  anterior fez) -- posição fixa no canto superior direito, JS puro
  (sem Alpine, sem `window.alternarAltoContraste()` -- essas páginas
  não carregam `app.js`, de propósito standalone, sem dependência do
  pipeline do Vite). Mesma CHAVE de `localStorage` (`altoContraste`) e
  mesma classe (`.alto-contraste` no `<html>`) do app autenticado --
  ligar aqui ou lá dentro do app conta como a MESMA preferência (mesmo
  navegador, mesma origem), então o estado atravessa o login inteiro
  sem precisar ligar de novo em cada etapa. Incluído logo depois de
  `<body>`.

Ficaram de fora, de propósito: `layouts/guest.blade.php` (usado só por
`auth/confirm-password.blade.php` e `auth/verify-email.blade.php`) --
essas duas telas são sobra do scaffolding padrão do Breeze, em inglês,
com classes Tailwind soltas (`text-gray-600 dark:text-gray-400`) que
nem chegam a ser processadas (o bundle carregado ali é `rpg.css`, CSS
escrito à mão, não Tailwind) -- já nasceram quebradas/fora do tema,
não fazem parte de nenhum fluxo normal de apresentação (só aparecem em
reautenticação sensível ou confirmação de e-mail), e não foram citadas
no pedido do usuário.

**Verificação:** `php artisan test` -- 591 passando (nenhuma mudança
em PHP, só Blade/CSS/JS novo). Playwright nas 6 telas (inicial, login,
cadastro, esqueci-senha, nova-senha, escolha-de-caminho): botão
aparece, clique liga (fundo preto sólido, bordas/texto cheios,
partículas e ruído somem, ícone dos cards de papel com anel de cor
visível em vez de quase invisível) e desliga de volta, zero erros novos
no console nas 6. `php artisan view:clear` rodado antes pra garantir
que o Blade recompilou os `@include` novos.
