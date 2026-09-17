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
