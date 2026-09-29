<?php

namespace Database\Seeders;

use App\Models\Criador;
use App\Models\Modulo;
use App\Models\ModuloConteudo;
use App\Models\ModuloConteudoPrerequisito;
use App\Models\Sistema;
use Illuminate\Database\Seeder;

/**
 * Popula o restante do catálogo do Krigers (17 classes adicionais além do
 * Caçador, já semeado por KrigersSistemaSeeder) + os 15 Antecedentes do
 * material "Livro" (regras gerais) -- conteúdo transcrito dos documentos
 * que o usuário compartilhou (Google Docs + PDFs do OneDrive), não
 * estrutura nova. Structure (módulos/campos) já existe, criada por
 * KrigersSistemaSeeder::seed() -- este seeder só usa os módulos/campos
 * que já foram passados pra ele.
 *
 * Decisões tomadas com o usuário antes de escrever isto (ver
 * docs/decisoes-estruturais.md pra detalhe completo):
 * - Habilidade com todos os campos em branco no documento original (rascunho
 *   inacabado) -- NÃO É CRIADA aqui, de propósito.
 * - Comentário de revisor entre colchetes (ex: "[a]Habilidade forte pra
 *   nível 1") -- viram uma "Nota de balanceamento" no fim da descrição,
 *   não são descartados.
 * - Magias do Mago vão pro módulo "magias" (Nível/Origem/Componentes/Ação/
 *   Alcance/Duração), não "habilidades" -- é uma lista de feitiços por
 *   nível de magia, não uma progressão de classe por nível de personagem.
 * - Tabelas genéricas de progressão do "Livro" (Perícias de Treinamento e
 *   Perícias Estudos/Atributos, 1-12) aplicadas nos campos "Treinamento" e
 *   "Estudo" das 12 classes do Google Docs (Caçador mantém os valores que
 *   o próprio usuário já tinha calibrado à mão -- não mexido). NÃO havia
 *   tabela genérica equivalente pra "Pontos de Habilidade" nem "Maestria"
 *   no material fornecido -- esses dois ficam em branco nas classes novas,
 *   mesma situação de qualquer campo sem dado disponível.
 * - "Maestrias de Ataques" (tabela própria de cada classe, ex: Furioso
 *   "+4,0,+2,0,+3,0,+2,+3") não tem campo dedicado (mesmo caso do
 *   Caçador) -- vai como texto dentro da descrição da classe.
 * - "Condição" (atributo mínimo pra pegar a classe) também não tem campo
 *   próprio -- descrição da classe, mesmo padrão do Caçador.
 */
class KrigersClassesAdicionaisSeeder extends Seeder
{
    /**
     * Nível 1-12 -> bônus TOTAL acumulado (mesma classe de decisão já
     * documentada pro "Maestria" do Caçador -- ver decisoes-estruturais.md).
     * O "Livro" descreve isso como pontos GANHOS a cada nível (+7 no 1,
     * +3 no 2, 0 no 3...), mas Campo::MODO_TABELA/TabelaPorNivel é uma
     * função DEGRAU (o valor de uma chave vale até a próxima), então
     * convertido aqui pra total acumulado: nível 2 = 7+3=10, nível 3
     * continua 10 (chave omitida seria equivalente, mas deixada explícita
     * pra bater 1:1 com a tabela do documento original), nível 4 =
     * 10+4=14, e assim por diante.
     */
    private const TABELA_TREINAMENTO_GENERICA = [1 => 7, 2 => 10, 3 => 10, 4 => 14, 5 => 14, 6 => 18, 7 => 18, 8 => 22, 9 => 27, 10 => 27, 11 => 32, 12 => 38];

    /** Idem (mesma conversão delta -> acumulado), pro campo "Estudo". */
    private const TABELA_ESTUDO_GENERICA = [1 => 6, 2 => 6, 3 => 9, 4 => 9, 5 => 12, 6 => 12, 7 => 16, 8 => 16, 9 => 20, 10 => 20, 11 => 24, 12 => 28];

    public function seed(Sistema $sistema, Criador $criador, Modulo $classes, Modulo $habilidades, Modulo $magias, Modulo $antecedentes): void
    {
        $this->seedAntecedentesDoLivro($antecedentes, $criador);

        $c = $classes->campos->keyBy('nome');
        $h = $habilidades->campos->keyBy('nome');
        $m = $magias->campos->keyBy('nome');

        $this->seedFurioso($criador, $classes, $habilidades, $c, $h);
        $this->seedBardo($criador, $classes, $habilidades, $c, $h);
        $this->seedGuerreiro($criador, $classes, $habilidades, $c, $h);
        $this->seedLider($criador, $classes, $habilidades, $c, $h);
        $this->seedMetamorfo($criador, $classes, $habilidades, $c, $h);
        $this->seedPaladino($criador, $classes, $habilidades, $c, $h);
        $this->seedPolvora($criador, $classes, $habilidades, $c, $h);
        $this->seedPsionico($criador, $classes, $habilidades, $c, $h);
        $this->seedNecromante($criador, $classes, $habilidades, $c, $h);
        $this->seedDruida($criador, $classes, $habilidades, $c, $h);
        $this->seedAlquimista($criador, $classes, $habilidades, $c, $h);
        $this->seedMago($criador, $classes, $habilidades, $magias, $c, $h, $m);
        $this->seedLutador($criador, $classes, $habilidades, $c, $h);
        $this->seedLadino($criador, $classes, $habilidades, $c, $h);
        $this->seedFeiticeiro($criador, $classes, $habilidades, $c, $h);
        $this->seedClerigo($criador, $classes, $habilidades, $c, $h);
        $this->seedArtifice($criador, $classes, $habilidades, $c, $h);
    }

    // ── helpers genéricos (mesmo padrão de DndSistemaSeeder/KrigersSistemaSeeder) ──

    private function item(Modulo $modulo, Criador $criador, string $nome, array $dataJson = [], ?string $descricao = null): ModuloConteudo
    {
        return ModuloConteudo::updateOrCreate(
            ['modulo_id' => $modulo->id, 'nome' => $nome],
            [
                'criador_id'   => $criador->id,
                'descricao'    => $descricao,
                'visibilidade' => ModuloConteudo::VISIBILIDADE_PUBLICO,
                'data_json'    => $dataJson,
            ]
        );
    }

    /**
     * Monta a descrição final de uma habilidade -- requisito e "tipo
     * original" (quando o Tipo do documento não batia com o vocabulário
     * Passiva/Ativa/Restrita) entram ANTES da descrição de verdade;
     * comentários de revisor (colchetes no documento original) entram
     * DEPOIS, como nota separada. Ver decisão no topo do arquivo.
     */
    private function descricaoHabilidade(array $h): string
    {
        $partes = [];

        if (! empty($h['requisito'])) {
            $partes[] = "Requisito: {$h['requisito']}.";
        }

        if (! empty($h['tipoOriginal'])) {
            $partes[] = "(Classificação original no documento: \"{$h['tipoOriginal']}\", ajustada aqui pro vocabulário Passiva/Ativa/Restrita.)";
        }

        $partes[] = $h['descricao'];

        foreach ((array) ($h['notas'] ?? []) as $nota) {
            $partes[] = "Nota de balanceamento (comentário do revisor no documento original): {$nota}";
        }

        return implode("\n\n", $partes);
    }

    /**
     * Nomes de habilidade que se repetem em mais de uma classe (ex: "Ataque
     * Extra", "Resistência em Agilidade") -- descoberto ao adicionar o
     * Pré-requisito de classe (pedido do usuário, 2026-09-29): como
     * ModuloConteudo é único por nome DENTRO do módulo (não por classe),
     * cadastrar a mesma "habilidade" pra uma segunda classe SOBRESCREVIA a
     * da primeira (`updateOrCreate` bate no mesmo nome) -- bug real de
     * verdade, não só cosmético: "Armadura Natural" do Furioso (CA baseada
     * em Vigor) e a do Lutador (CA baseada em Agilidade) são mecanicamente
     * DIFERENTES, e uma vinha apagando a outra silenciosamente. Ver
     * nomeUnicoHabilidade() -- cada nome aqui vira "Nome (Classe)" pra
     * nunca mais colidir (duplicado de KrigersSistemaSeeder pela mesma
     * convenção de não compartilhar helpers entre arquivos de seeder
     * diferentes -- MESMA lista nos dois arquivos, exatamente pra cobrir
     * colisão ENTRE Caçador e as 17 classes daqui).
     */
    private const NOMES_HABILIDADE_COLIDENTES = [
        'Ataque Extra', 'Resistência Treinada', 'Mais Habilidoso 2', 'Mais Habilidoso 1', 'Habilidades Aprimoradas',
        'Resistência em Espírito', 'Resistência em Agilidade', 'Resistência em Precisão', 'Escapada Ágil',
        'Conjurador Iniciante', 'Combate com Duas Armas', 'Resistência em Vigor', 'Resistência em Força',
        'Escudo Arcano', 'Crítico Aprimorado', 'Combate com duas Armas', 'Silêncio', 'Mobilidade Ágil', 'Luz',
        'Escudo da Fé', 'Desintegração Necrótica', 'Contra-Golpe Instintivo', 'Armadura Natural',
    ];

    private function nomeUnicoHabilidade(string $nome, string $classe): string
    {
        return in_array($nome, self::NOMES_HABILIDADE_COLIDENTES, true) ? "{$nome} ({$classe})" : $nome;
    }

    /**
     * Cadastra a lista de habilidades de uma classe no módulo "habilidades"
     * -- cada entrada de $lista é ['nome','nivel','tipo','gasto','acao',
     * 'alcance','duracao','descricao', 'requisito'?, 'tipoOriginal'?, 'notas'?].
     * Habilidade com todos os campos mecânicos vazios no documento original
     * (rascunho inacabado) simplesmente NÃO deve estar em $lista -- filtrado
     * na montagem de cada classe, não aqui. $nomeClasse desambigua nome
     * colidente (ver nomeUnicoHabilidade()).
     *
     * @return array<int, int> ids dos ModuloConteudo criados, na ordem de $lista
     */
    private function seedListaHabilidades(Modulo $habilidades, Criador $criador, \Illuminate\Support\Collection $camposHabilidades, array $lista, string $nomeClasse): array
    {
        $nivel = $camposHabilidades['Nivel'];
        $tipo = $camposHabilidades['Tipo'];
        $gasto = $camposHabilidades['Gasto'];
        $acao = $camposHabilidades['Ação'];
        $alcance = $camposHabilidades['Alcance'];
        $duracao = $camposHabilidades['Duração'];

        $ids = [];

        foreach ($lista as $h) {
            $conteudo = $this->item($habilidades, $criador, $this->nomeUnicoHabilidade($h['nome'], $nomeClasse), [
                $nivel->id => $h['nivel'] ?? null,
                $tipo->id => $h['tipo'],
                $gasto->id => $h['gasto'],
                $acao->id => $h['acao'],
                $alcance->id => $h['alcance'],
                $duracao->id => $h['duracao'],
            ], $this->descricaoHabilidade($h));

            $ids[] = $conteudo->id;
        }

        return $ids;
    }

    /**
     * Análogo a seedListaHabilidades(), mas pro módulo "magias"
     * (Nível/Origem/Componentes/Ação/Alcance/Duração) -- usado pelo Mago,
     * cuja mecânica é uma lista de feitiços por nível de magia (não uma
     * progressão de classe por nível de personagem, daí não entrar em
     * "habilidades"). $lista usa 'origem' em vez de 'tipo'/'gasto' -- o
     * texto de "Gasto: X / componentes" do documento original vai pro
     * campo "Componentes" (única forma de preservar o custo em PM, já que
     * o módulo magias não tem campo de mana dedicado).
     */
    private function seedListaMagias(Modulo $magias, Criador $criador, \Illuminate\Support\Collection $camposMagias, array $lista): array
    {
        $nivel = $camposMagias['Nível'];
        $origem = $camposMagias['Origem'];
        $componentes = $camposMagias['Componentes'];
        $acao = $camposMagias['Ação'];
        $alcance = $camposMagias['Alcance'];
        $duracao = $camposMagias['Duração'];

        $ids = [];

        foreach ($lista as $mg) {
            $partes = [$mg['descricao']];
            foreach ((array) ($mg['notas'] ?? []) as $nota) {
                $partes[] = "Nota de balanceamento (comentário do revisor no documento original): {$nota}";
            }

            $conteudo = $this->item($magias, $criador, $mg['nome'], [
                $nivel->id => $mg['nivel'] ?? null,
                $origem->id => $mg['origem'] ?? 'Arcana',
                $componentes->id => $mg['componentes'],
                $acao->id => $mg['acao'],
                $alcance->id => $mg['alcance'],
                $duracao->id => $mg['duracao'],
            ], implode("\n\n", $partes));

            $ids[] = $conteudo->id;
        }

        return $ids;
    }

    /**
     * Cadastra o item "classes" de uma classe -- $dados usa os NOMES dos
     * campos ('Pontos de Vida', 'Pontos de Mana', etc.) como chave, e $c é
     * a Collection de Campo do módulo classes (keyBy nome). Campos
     * omitidos em $dados ficam de fora do data_json (equivalente a "não
     * preenchido"). $dados['Habilidades'] (lista de ids, já montada por
     * seedListaHabilidades() em cada seedXXX()) também vira o Pré-requisito
     * de cada uma dessas habilidades -- ver exigirClasseNasHabilidades().
     */
    private function itemClasse(Modulo $classes, Criador $criador, \Illuminate\Support\Collection $c, string $nome, array $dados, string $descricao, string $condicaoAtributo, int $condicaoValorMinimo): ModuloConteudo
    {
        $dataJson = [];
        foreach ($dados as $nomeCampo => $valor) {
            $dataJson[$c[$nomeCampo]->id] = $valor;
        }

        $conteudo = $this->item($classes, $criador, $nome, $dataJson, $descricao);

        $this->condicao($conteudo, $condicaoAtributo, $condicaoValorMinimo);
        $this->exigirClasseNasHabilidades($dados['Habilidades'] ?? [], $conteudo);

        return $conteudo;
    }

    /**
     * Pedido do usuário: "habilidades" é um catálogo independente, exposto
     * direto ao jogador (visivel_para_jogador=true, igual qualquer outro) --
     * sem isso, nada impedia escolher uma habilidade de uma classe que a
     * ficha nem tem. Cada habilidade ganha um Pré-requisito tipo=item
     * apontando pra classe -- mesmo mecanismo já existente/testado de
     * ModuloConteudoPrerequisito (ver "Condição" acima, que usa tipo=
     * atributo pro mesmo fim em cima da classe em si; duplicado de
     * KrigersSistemaSeeder::exigirClasseNasHabilidades() pela mesma
     * convenção de não compartilhar helpers entre arquivos de seeder
     * diferentes). Checado ao vivo por ModuloConteudo::
     * prerequisitosNaoAtendidosPor() sempre que o jogador tenta adicionar
     * uma habilidade na ficha.
     */
    private function exigirClasseNasHabilidades(array $idsHabilidades, ModuloConteudo $classe): void
    {
        foreach ($idsHabilidades as $habilidadeId) {
            ModuloConteudoPrerequisito::updateOrCreate(
                ['conteudo_id' => $habilidadeId, 'tipo' => ModuloConteudoPrerequisito::TIPO_ITEM],
                ['prerequisito_conteudo_id' => $classe->id, 'ordem' => 0]
            );
        }
    }

    /**
     * "Condição" (atributo mínimo pra pegar a classe, ex: "2-Força") vira um
     * Pré-requisito tipo=atributo -- mesmo mecanismo já existente e testado
     * de ModuloConteudoPrerequisito (ver equivalente em
     * KrigersSistemaSeeder::condicao(), duplicado aqui pela mesma convenção
     * de não compartilhar helpers entre arquivos de seeder diferentes).
     */
    private function condicao(ModuloConteudo $conteudo, string $atributo, int $valorMinimo): void
    {
        $conteudo->prerequisitos()->updateOrCreate(
            ['tipo' => ModuloConteudoPrerequisito::TIPO_ATRIBUTO],
            ['atributo' => $atributo, 'valor_minimo' => $valorMinimo, 'ordem' => 0]
        );
    }

    /**
     * As 15 Antecedentes do documento "Livro" (regras gerais) -- mapeiam
     * direto pros campos já existentes do módulo antecedentes (Perícias
     * texto solto, Tesouro Inicial numero). A mecânica de "escolher 15
     * pontos entre 10 perícias + 3 livres, máx 3 por perícia" descrita no
     * documento não tem campo estruturado pra isso (o campo Perícias é só
     * texto) -- a lista de perícias disponíveis do antecedente vai como
     * texto solto, mesmo formato que DndSistemaSeeder já usa.
     */
    private function seedAntecedentesDoLivro(Modulo $antecedentes, Criador $criador): void
    {
        $c = $antecedentes->campos->keyBy('nome');
        $pericias = $c['Perícias'];
        $tesouro = $c['Tesouro Inicial'];

        $lista = [
            ['nome' => 'Acolito', 'pericias' => 'Percepção, Performance, História, Intuição, Investigação, Medicina, Natureza, Persuasão, Religião, Ocultismo', 'riqueza' => 2],
            ['nome' => 'Artesão', 'pericias' => 'Atletismo, Prestidigitação, Arcanismo, Ciência Mágica, Intuição, Investigação, Mecânica, Natureza, Persuasão, Sobrevivência', 'riqueza' => 3],
            ['nome' => 'Artista', 'pericias' => 'Acrobacia, Furtividade, Percepção, Prestidigitação, Enganação, Performance, História, Intimidação, Intuição, Persuasão', 'riqueza' => 2],
            ['nome' => 'Comerciante', 'pericias' => 'Percepção, Arcanismo, Enganação, Ciência Mágica, História, Intuição, Investigação, Mecânica, Persuasão, Natureza', 'riqueza' => 3],
            ['nome' => 'Estudioso', 'pericias' => 'Arcanismo, Ciência Mágica, História, Investigação, Lidar c/ Animais, Mecânica, Medicina, Natureza, Percepção, Religião', 'riqueza' => 3],
            ['nome' => 'Fora da lei', 'pericias' => 'Acrobacia, Furtividade, Percepção, Prestidigitação, Enganação, Intimidação, Intuição, Investigação, Persuasão, Sobrevivência', 'riqueza' => 2],
            ['nome' => 'Herói do povo', 'pericias' => 'Atletismo, Furtividade, Percepção, Intimidação, Intuição, Lidar c/ Animais, Medicina, Montaria, Persuasão, Sobrevivência', 'riqueza' => 2],
            ['nome' => 'Marinheiro', 'pericias' => 'Acrobacia, Atletismo, Percepção, Prestidigitação, Performance, Intimidação, Mecânica, Montaria, Natureza, Sobrevivência', 'riqueza' => 2],
            ['nome' => 'Mercenário', 'pericias' => 'Furtividade, Percepção, Enganação, História, Intimidação, Intuição, Investigação, Prestidigitação, Natureza, Sobrevivência', 'riqueza' => 2],
            ['nome' => 'Militar', 'pericias' => 'Acrobacia, Atletismo, Furtividade, Percepção, Intimidação, Intuição, Lidar c/ Animais, Medicina, Montaria, Sobrevivência', 'riqueza' => 3],
            ['nome' => 'Monge', 'pericias' => 'Acrobacia, Furtividade, Percepção, História, Intuição, Medicina, Natureza, Persuasão, Religião, Sobrevivência', 'riqueza' => 1],
            ['nome' => 'Nobre', 'pericias' => 'Percepção, Arcanismo, Enganação, Performance, Ciência Mágica, História, Intuição, Montaria, Persuasão, Religião', 'riqueza' => 4],
            ['nome' => 'Trabalhador', 'pericias' => 'Atletismo, Prestidigitação, Ciência Mágica, Investigação, Lidar c/ Animais, Mecânica, Montaria, Natureza, Persuasão, Sobrevivência', 'riqueza' => 1],
            ['nome' => 'Tribal', 'pericias' => 'Atletismo, Furtividade, Percepção, Intuição, Lidar c/ Animais, Medicina, Montaria, Natureza, Sobrevivência, Ocultismo', 'riqueza' => 1],
            ['nome' => 'Viajante', 'pericias' => 'Percepção, História, Intuição, Lidar c/ Animais, Medicina, Montaria, Natureza, Persuasão, Sobrevivência, Ocultismo', 'riqueza' => 2],
        ];

        foreach ($lista as $a) {
            $this->item($antecedentes, $criador, $a['nome'], [
                $pericias->id => $a['pericias'],
                $tesouro->id => $a['riqueza'],
            ]);
        }
    }

    // ── Furioso ──────────────────────────────────────────────────────────────

    private function seedFurioso(Criador $criador, Modulo $classes, Modulo $habilidades, \Illuminate\Support\Collection $c, \Illuminate\Support\Collection $h): void
    {
        $ids = $this->seedListaHabilidades($habilidades, $criador, $h, $this->habilidadesFurioso(), 'Furioso');

        $descricao = <<<'TEXT'
O Furioso é a força bruta em sua forma mais pura. Não luta por técnica, honra ou disciplina, luta porque algo dentro dele desperta, algo visceral, primitivo e impossível de conter.
Quando a batalha começa, seu sangue ferve, sua visão estreita e seus músculos ardem com um poder que parece maior do que o próprio corpo.
Ele é o trovão antes da tempestade, o rugido que antecede o impacto, a manifestação viva da fúria convertida em força.
Cada Furioso encontra uma fonte diferente para essa potência interna: alguns mergulham na própria raiva, outros são guiados por espíritos ancestrais, e alguns poucos carregam o legado colossal dos gigantes em sua linhagem.

Tipos de Fúria (nível 8, EM ANÁLISE no documento original): ao entrar em Fúria, pode gastar PM extra pra adicionar efeitos ao próprio corpo (limite de efeitos = Vigor): CA +1 a cada 2PM (máx 2), PVs Temporários +10 a cada 1PM (máx 3), Acerto +1 a cada 1PM (máx 2), Dano +1d6 a cada 2PM (máx 2), Movimento +1q a cada 1PM (máx 3).
TEXT;

        $ramificacoes = <<<'TEXT'
O Furioso possui Três Ramificações, sendo elas:

Berserk — O Furor Desenfreado:
O Berserk é a fúria encarnada. Ele entra em batalha como uma besta solta de suas correntes, sem temer ferimentos, consequências ou limites.

Foarâlden — O Chamado dos Ancestrais:
O Foarâlden carrega a voz dos antigos em cada batida do coração. Espíritos guerreiros de sua linhagem, totêmicos, xamânicos ou tribais, respondem ao seu chamado, fortalecendo seu corpo, protegendo sua alma e guiando seus golpes.

Reuzen — O Sangue dos Gigantes:
(descrição de tema não detalhada no documento original -- só o nome da ramificação e a habilidade restrita "Crescimento Colossal".)
TEXT;

        $this->itemClasse($classes, $criador, $c, 'Furioso', [
            'Pontos de Vida' => '2d6+Vigor',
            'Pontos de Mana' => '3 por Nível.',
            'Habilidades' => $ids,
            'Perícias' => 'Acrobacia, Atletismo, Furtividade, Intimidação, Intuição, Lidar com Animais, Montaria, Percepção, Persuasão, Sobrevivência.',
            'Treinamento' => self::TABELA_TREINAMENTO_GENERICA,
            'Estudo' => self::TABELA_ESTUDO_GENERICA,
            'Ramificações' => $ramificacoes,
            'Atributo' => null,
            'Maestrias de Ataques' => [1 => 4, 2 => 0, 3 => 2, 4 => 0, 5 => 3, 6 => 0, 7 => 2, 8 => 3],
        ], $descricao, 'Força', 2);
    }

    private function habilidadesFurioso(): array
    {
        return [
            // habilidades restritas de ramificação (fora dos níveis 1-8, ligadas a uma ramificação específica)
            ['nome' => 'Ódio Indomável / Berserk', 'nivel' => null, 'tipo' => 'Ativa', 'gasto' => '', 'acao' => 'Padrão', 'alcance' => 'Pessoal', 'duracao' => '5 turnos',
                'descricao' => 'Habilidade restrita da ramificação Berserk -- o documento original não chegou a escrever a descrição dela.'],
            ['nome' => 'Totem da Fera Ancestral / Foarâlden', 'nivel' => null, 'tipo' => 'Restrita', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => '5 turnos',
                'notas' => ['(REVER, marcado assim pelo próprio usuário no documento original)'],
                'descricao' => 'Você invoca o espírito de sua linhagem, totêmicos, xamânicos ou tribais através de um totem. Sendo assim, invoca um espírito aliado para te ajudar em combate, sendo um reflexo de algum antepassado seu. Esse espírito se envolve em você, aumentando sua CA em +2, além de reforçar, causando +3d6 adicional.'],
            ['nome' => 'Crescimento Colossal / Reuzen', 'nivel' => null, 'tipo' => 'Ativa', 'gasto' => '', 'acao' => 'Padrão', 'alcance' => 'Pessoal', 'duracao' => '5 turnos',
                'descricao' => 'Seu sangue gigante desperta. Você aumenta de tamanho, ganhando 10*Nível PVs temporários, +1 de alcance para ataques e além disso, todos os efeitos da ramificação do Reuzen tem seu custo reduzido em 1PM.'],
            // Nível 1
            ['nome' => 'Armadura Natural', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Enquanto não estiver vestindo nenhuma armadura sua CA se torna 10 + Vigor + Atributo dos Ataques.'],
            ['nome' => 'Instinto de Combate', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você age antes de perceber. Recebe +2 em para teste de Iniciativa e no seu primeiro turno ganha +2 de deslocamento.'],
            ['nome' => 'Fúria Calculada', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Ao receber dano em combate, você ganha +1 no acerto. Acumula até no máximo +3 de acerto.'],
            ['nome' => 'Fúria', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => '5 Turnos',
                'descricao' => 'Você entra em um estado de raiva total. Qualquer dano que receber terá seu dano reduzido pela metade.'],
            ['nome' => 'Golpe Selvagem', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Corpo a Corpo', 'duracao' => 'Uso',
                'descricao' => 'Você canaliza toda sua força em um golpe devastador. Realize um ataque corpo a corpo com +2 no acerto. Se acertar, o golpe causa um dado adicional de dano da arma.'],
            ['nome' => 'Ataque Descuidado', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => 'Corpo a Corpo', 'duracao' => 'Uso',
                'descricao' => 'Você realiza um ataque sem se preocupar com sua defesa. Assim, o seu próximo ataque tem vantagem, mas o próximo ataque feito contra você tem vantagem também.'],
            ['nome' => 'Espírito Guardião', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Movimento', 'alcance' => 'Pessoal', 'duracao' => '5 turnos',
                'notas' => ['Sou mais a favor de resistência ser fixa ao invés de um dado.'],
                'descricao' => 'Um ancestral protetor envolve você. Receba +1 de CA e reduz 1d6 de dano.'],
            // Nível 2
            ['nome' => 'Olhar Assassino', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Seu olhar carrega intenção de morte. Você recebe +2 em Intimidação e, contra inimigos com menos da metade dos PV, ganha +1 em testes de acerto.'],
            ['nome' => 'Sede Incontrolável / Berserk', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => '1 Turno',
                'notas' => ['Habilidade não muito forte -- seria interessante ao eliminar você se deslocar ao inimigo mais próximo igual ao seu movimento, e depois fazer um upgrade se chegar em corpo a corpo com um inimigo faz um ataque.'],
                'descricao' => 'Ao eliminar um inimigo, você recebe +2q de deslocamento até o fim do próximo turno.'],
            ['nome' => 'Pele Endurecida / Reuzen', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'notas' => ['Habilidade muito forte -- se o personagem tiver 3 de vigor resiste na média 5,5 de dano e ganha mais 1 de CA.'],
                'descricao' => 'Seu corpo se adapta ao combate constante. Você recebe +1 de CA e reduz 1d4+vigor de dano físico de qualquer ataque que o acerte.'],
            ['nome' => 'Caminho do Ancestral / Foarâlden', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Seus ancestrais guiam seus passos. Recebe +3 em testes de Percepção e não pode ser surpreendido.'],
            ['nome' => 'Sede de Sangue / Berserk', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Seus olhos enlouquecem com o cheiro do combate. Sempre que causar dano crítico, você recupera 2d6+vigor de PV.'],
            ['nome' => 'Contra-Golpe Instintivo', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Reação', 'alcance' => 'Corpo a Corpo', 'duracao' => 'Constante',
                'descricao' => 'Quando sofre um ataque corpo a corpo e o inimigo errar, você pode fazer um ataque simples contra ele como reação.'],
            ['nome' => 'Rugido Intimidante', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => '6m', 'duracao' => '3 turno',
                'notas' => ['Acho interessante deixar criaturas amedrontadas não poderem usar movimento para se aproximar de você.'],
                'descricao' => 'Você solta um rugido feroz que abala o moral dos inimigos. Todas as criaturas à sua escolha em alcance devem realizar um teste de Espírito. Em caso de falha, ficam amedrontadas, sofrendo –2 em Acerto.'],
            ['nome' => 'Golpes Descontrolados / Berserk', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Corpo a Corpo', 'duracao' => 'Instantânea',
                'descricao' => 'Você realiza um ataque devastador sem se preocupar em se defender. Faça dois ataques corpo a corpo contra o mesmo alvo, causando +1d8 adicional por ataque, mas cada ataque sofre –2 no acerto.'],
            ['nome' => 'Pisada Sísmica / Reuzen', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Adjacente / 3m', 'duracao' => 'Instantânea',
                'descricao' => 'Você pisa com força colossal. Todas as criaturas adjacentes ou em uma direção devem realizar um teste de Agilidade. Em falha, sofrem 2d6 de dano e ficam caídos.'],
            // Nível 3
            ['nome' => 'Frenesi Impiedoso', 'nivel' => 3, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Cena',
                'descricao' => 'Seu ódio alimenta sua força. Sempre que você reduzir um inimigo a 0 PV, ganha imediatamente +1d4 de dano até o final do combate. Esse bônus acumula até 3 vezes.'],
            ['nome' => 'Corpo Resiliente', 'nivel' => 3, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'notas' => ['Cara, a ideia é boa, porém está muito forte -- em média resiste 5,5 + Vigor, e sinto que já tem muita habilidade que dá resistência a dano.'],
                'descricao' => 'Quanto menos PVs você tem, mais você aguenta. Ao ficar com 50% a menos dos seus PVs, você ganha 1d10+vigor de redução de dano.'],
            ['nome' => 'Afiar Arma', 'nivel' => 3, 'tipo' => 'Passiva', 'tipoOriginal' => 'Casual / Passiva', 'gasto' => 'Nulo', 'acao' => 'Padrão', 'alcance' => 'Pessoal', 'duracao' => '24h',
                'descricao' => 'Você cuida de sua arma como se fosse uma parte de você. Assim, você sempre mantém ela em bom estado, adicionando +1d4 ao dano.'],
            ['nome' => 'Braço Forte', 'nivel' => 3, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Corpo a Corpo', 'duracao' => 'Constante',
                'descricao' => 'Seu braço ganha força descomunal. Sempre que acertar um ataque, você soma novamente seu atributo.'],
            ['nome' => 'Mais gente, Mais mortes', 'nivel' => 3, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Mais inimigos significa mais abates. Quando você estiver em desvantagem numérica, você recebe +1d8 de dano. Quando o número de inimigos for igual, você recebe +1d6. Quando estiverem na vantagem numérica, você tem -1d4 de dano.'],
            ['nome' => 'Golpe Quente', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Movimento', 'alcance' => 'Pessoal', 'duracao' => '3 Turnos',
                'descricao' => 'Você concentra parte de sua mana na lâmina de sua arma, tornando-a incandescente. Por causa disso, ela tem +1d6 de dano de fogo.'],
            ['nome' => 'Passo de Gigante / Reuzen', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => '5 Turnos',
                'descricao' => 'Você avança com passos largos e pesados. Seu deslocamento aumenta em +1q e você pode atravessar terrenos difíceis sem penalidade.'],
            ['nome' => 'Músculos de Ferro', 'nivel' => 3, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Fúria', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => '5 Turnos',
                'descricao' => 'Seus músculos são mais resistentes que armaduras convencionais. Quando você entrar no estado de fúria você recebe +1 de CA.'],
            ['nome' => 'Fúria Devastadora', 'nivel' => 3, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Fúria', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => '5 turnos',
                'descricao' => 'Sua fúria se torna ainda mais destrutiva. Enquanto estiver em Fúria, você recebe +1d6 de dano em ataques corpo a corpo.'],
            ['nome' => 'Marca Espiritual / Foarâlden', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Movimento', 'alcance' => 'Médio', 'duracao' => '5 turnos',
                'descricao' => 'Você marca um inimigo com energia ancestral. Ele sofre -3 em testes de acerto contra qualquer alvo que não seja você.'],
            ['nome' => 'Avanço Brutal', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Movimento', 'alcance' => 'Movimento', 'duracao' => 'Uso',
                'descricao' => 'Você atropela um inimigo com uma explosão de força. Sendo assim, ele deve fazer um teste de força para ser arrastado pela metade do seu movimento. Caso você consiga imprensar ele contra algo similar a uma parede, ele ficará atordoado por 1 turno. Além disso, esse movimento causa 2d6+força.'],
            // Nível 4
            ['nome' => 'Mais Habilidoso 1', 'nivel' => 4, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Habilidades Aprimoradas', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Acerto e CD das Habilidades, assim somando +3 nas Rolagens e na Dificuldade proposta.'],
            ['nome' => 'Resistência Treinada', 'nivel' => 4, 'tipo' => 'Passiva', 'requisito' => 'Alguma Habilidade de Resistência', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você melhora o Bônus nos testes de Resistência, assim somando +3 nas Rolagens.'],
            ['nome' => 'Carnificina / Berserk', 'nivel' => 4, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você se sente revigorado ao derramar sangue durante um combate. Sendo assim, toda vez que matar um inimigo você recupera 1d6+vigor.'],
            ['nome' => 'Inabalável', 'nivel' => 4, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você não recua diante da dor. Você recebe vantagem em testes de resistência de Força, Agilidade e Vigor.'],
            ['nome' => 'Fúria Persistente', 'nivel' => 4, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Fúria', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => '5 Turnos',
                'descricao' => 'Sua fúria demora a se apagar. A duração da sua Fúria aumenta em +2 turnos.'],
            // Nível 5
            ['nome' => 'Ataque Extra', 'nivel' => 5, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Quando realizar a Ação de ataque com a Ação P, pode realizar um segundo ataque com ela.'],
            ['nome' => 'Fúria Incontrolável', 'nivel' => 5, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Fúria Devastadora', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => '5 turnos',
                'descricao' => 'Sua fúria está cada vez menos sob seu controle, mal conseguindo controlar sua força. Enquanto estiver em Fúria, você recebe +1 dado de dano da arma em ataques corpo a corpo.'],
            ['nome' => 'Dor Revigorante', 'nivel' => 5, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Fúria', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => '5 Turnos',
                'descricao' => 'Sua fúria faz com que a dor seja algo prazeroso. Sempre que sofrer dano, enquanto estiver em estado de fúria, você ganha 10 PVs temporários.'],
            // Nível 7
            ['nome' => 'Mais Habilidoso 2', 'nivel' => 7, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Mais Habilidoso 1', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Acerto e CD das Habilidades, assim somando +4 nas Rolagens e na Dificuldade proposta.'],
        ];
    }

    // ── Bardo ────────────────────────────────────────────────────────────────

    private function seedBardo(Criador $criador, Modulo $classes, Modulo $habilidades, \Illuminate\Support\Collection $c, \Illuminate\Support\Collection $h): void
    {
        $ids = $this->seedListaHabilidades($habilidades, $criador, $h, $this->habilidadesBardo(), 'Bardo');

        $descricao = <<<'TEXT'
O Bardo é a voz que vence o silêncio, o ritmo que move corações e o encanto vivo que transforma simples momentos em lendas eternas.
Ele é artista, aventureiro e narrador da própria história, alguém que enxerga o mundo como um grande palco onde cada batalha é uma coreografia, cada aliado é parte da melodia e cada gesto pode se tornar magia.
Seus talentos não se limitam a músicas ou danças: o Bardo inspira, confunde, acalma ou inflama com a mesma facilidade com que respira.
Quando um Bardo ergue a voz ou move o corpo, até a mana parece inclinar-se para assistir.
TEXT;

        $ramificacoes = <<<'TEXT'
O Bardo possui três Ramificações, sendo elas:

Eloquência (EL):
O Bardo da Eloquência usa histórias como armas e palavras como feitiços.

Fandango (FN):
O Bardo do Fandango transforma movimento em arte e arte em poder. Cada passo é um encanto, cada giro é um golpe, cada ritmo é um convite para a confusão ou para a inspiração.

Musicista (MS):
O Musicista vê a música em tudo: no vento, no metal, no coração das pessoas. Ele usa instrumentos como extensões de sua própria alma, canalizando mana e emoção através de notas perfeitas.
TEXT;

        $this->itemClasse($classes, $criador, $c, 'Bardo', [
            'Pontos de Vida' => '2d3+Vigor',
            'Pontos de Mana' => '6 por Nível.',
            'Habilidades' => $ids,
            'Perícias' => 'Acrobacia, Arcanismo, Enganação, Furtividade, História, Intimidação, Intuição, Performance, Persuasão, Prestidigitação.',
            'Treinamento' => self::TABELA_TREINAMENTO_GENERICA,
            'Estudo' => self::TABELA_ESTUDO_GENERICA,
            'Ramificações' => $ramificacoes,
            'Atributo' => null,
            'Maestrias de Ataques' => [1 => 2, 2 => 0, 3 => 2, 4 => 0, 5 => 2, 6 => 0, 7 => 2, 8 => 2],
        ], $descricao, 'Espírito', 2);
    }

    private function habilidadesBardo(): array
    {
        return [
            // Nível 1
            ['nome' => 'Resistência em Espírito', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Resistência do Atributo Espírito, assim somando +2 nas Rolagens.'],
            ['nome' => 'Resistência em Agilidade', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Resistência do Atributo Agilidade, assim somando +2 nas Rolagens.'],
            ['nome' => 'Habilidades Aprimoradas', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Acerto e CD das Habilidades, assim somando +2 nas Rolagens e na dificuldade proposta.'],
            ['nome' => 'Combate com Duas Armas', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Quando estiver usando duas armas pode adicionar o bônus de acerto em ambos os ataques.'],
            ['nome' => 'Sabedoria de Boteco', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'notas' => ['Habilidade forte para nível 1, seria melhor nível 2.'],
                'descricao' => 'Você ouviu muitas histórias. Você ganha +2 em História e Ocultismo (Intuição?!). Uma vez por dia, você pode perguntar ao Mestre um rumor sobre um local ou pessoa, e o Mestre deve te dar uma informação útil.'],
            ['nome' => 'Malandro é malandro, mané é mané / EL', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'notas' => ['Como assim? Na minha cabeça não faz muito sentido.', 'Nem ideia, essa não tá na minha conta.'],
                'descricao' => 'Suas mentiras são indistinguíveis da verdade. Você ganha +3 em testes de enganação e, mesmo se falhar, o alvo não percebe imediatamente que você mentiu.'],
            ['nome' => 'Verso Improvisado', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => 'Voz', 'duracao' => 'Instantâneo',
                'descricao' => 'Você solta um verso rápido no calor do momento. Um aliado recebe +1 em um teste recém realizado.'],
            ['nome' => 'Riso Desconcertante', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Curto', 'duracao' => '1 turno',
                'notas' => ['Teria que criar a condição desorientado, para poder avaliar ao certo essa magia. Sugestão: tirando alcance corporal, todos os outros são considerados 1 a mais (curto vira médio, médio vira longo, e assim vai).'],
                'descricao' => 'Você solta uma piada ou gesto inesperado que quebra o foco do alvo. Ele deve passar em Espírito (CD de Bardo) ou ficará desorientado e não poderá realizar reações até o fim do turno.'],
            ['nome' => 'Melodia Inspiradora / MS', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => 'Médio', 'duracao' => '3 turnos',
                'descricao' => 'Você toca um tema heroico. Até 2 (3?) aliados escolhidos ganham +2 em testes de Acerto ou +2 em Dano Físico, a escolha do alvo.'],
            ['nome' => 'Fora do Tom / MS', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => 'Curto - Cone', 'duracao' => 'Instantâneo',
                'descricao' => 'Você golpeia seu instrumento ou solta uma nota aguda que reverbera. Inimigos na área sofrem 1d6 + Espírito de dano sonoro e devem passar em Vigor (CD de Bardo) ou ficarão Desorientados (avaliar condição aplicada).'],
            ['nome' => 'Nota de Repúdio / MS', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Reação', 'alcance' => 'Médio', 'duracao' => 'Instantâneo',
                'descricao' => 'Quando um aliado é atacado, você toca uma nota súbita que distorce o ar. O aliado recebe +3 na CA contra aquele ataque específico.'],
            ['nome' => 'Pagode do Descarrego / MS', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Completa', 'alcance' => 'Médio', 'duracao' => 'Instantâneo',
                'notas' => ['Habilidade muito forte para ser nível 1.'],
                'descricao' => 'Uma música suave que fecha cortes leves. Todos os aliados em alcance médio recuperam 2d4 + Espírito.'],
            ['nome' => 'Baticum Arromba-Porta / MS', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => 'Corporal', 'duracao' => 'Instantâneo',
                'descricao' => 'Você encosta seu instrumento ou a mão em um objeto inanimado (fechadura, corda, vidro). A vibração interna do objeto aumenta, quebrando ou destrancando mecanismos simples.'],
            ['nome' => 'Vem pra cá, mas não agora / EL', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => 'Alvo, Voz', 'duracao' => '1 Turno',
                'descricao' => 'Sua voz carrega uma autoridade mágica. O alvo deve passar em Espírito (CD de Bardo) ou ficará paralisado.'],
            ['nome' => 'Foi você quem disse / EL', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Conversa', 'duracao' => '1 Cena',
                'descricao' => 'Durante uma conversa, você planta uma ideia na mente de um NPC. Ele deve passar em um teste de espírito. Se falhar, ele acreditará que a ideia foi dele.'],
            ['nome' => 'Já acabou Jéssica? / EL', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Médio', 'duracao' => '2 Turnos',
                'notas' => ['Deixaria somente a desvantagem em atacar outros alvos.'],
                'descricao' => 'Você tece insultos tão precisos que ferem o orgulho do inimigo. O alvo deve passar em Espírito (CD de Bardo) ou será forçado a atacar apenas você, recebendo desvantagem se tentar atacar qualquer outro aliado.'],
            ['nome' => 'Veja Bem / EL', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Reação', 'alcance' => 'Curto', 'duracao' => 'Instantâneo',
                'notas' => ['Muito forte para nível 1.'],
                'descricao' => 'Quando você ou um aliado falha em um teste de Persuasão ou Intimidação, você intervém com uma frase lógica ou intimidadora, permitindo que o teste seja refeito.'],
            ['nome' => 'Gospel', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Voz', 'duracao' => 'Uso',
                'descricao' => 'Sua voz soa em um tom calmo e confortante. Até 2 aliados que estiverem ao alcance da sua voz recebem 2d4 PVs.'],
            // Nível 2
            ['nome' => 'Improviso Genial', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'notas' => ['É uma boa ideia, mas acho que teria que colocar algo a mais, porque desse jeito isso é basicamente a de clérigo -- talvez adicionar um +1 no bônus já que é só pra você, ou talvez o bônus aumente para 1d6 ou 1d8 caso não tenha proficiência com a perícia.'],
                'descricao' => 'Você sabe se virar em qualquer situação. Uma vez por turno, pode adicionar +1d4 em um teste de perícia que realizar.'],
            ['nome' => 'Encanto Casual', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Sua presença naturalmente chama atenção. Você recebe +3 em Persuasão e Performance. Em interações sociais neutras, NPCs tendem a te ouvir antes de reagir negativamente.'],
            ['nome' => 'Ritmo Contagiante / MS / FN', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Movimento', 'alcance' => 'Curto (3x3)', 'duracao' => '3 turnos',
                'descricao' => 'Você cria um ritmo envolvente. Aliados na área recebem +2 em testes de Agilidade e deslocamento aumentado em +2q.'],
            ['nome' => 'Passo Fantasma / FN', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Movimento', 'alcance' => 'Pessoal', 'duracao' => '1 Turno',
                'descricao' => 'Seus movimentos se tornam quase irreais. Você recebe vantagem em testes de Furtividade e pode atravessar espaços ocupados sem provocar reações. Assim que usar a habilidade, você pode se deslocar seu movimento completo.'],
            // Nível 3
            ['nome' => 'Presença de Palco', 'nivel' => 3, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você domina qualquer ambiente. Sempre que inicia combate, aliados recebem +2 em Iniciativa e você recebe +2 em testes sociais durante a cena.'],
            ['nome' => 'Nem senti', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '3PM', 'acao' => 'Reação', 'alcance' => 'Médio', 'duracao' => 'Uso',
                'notas' => [
                    'Entendo que a inspiração aqui é a magia "silvery barbs" de D&D, mas essa custa 3PM e é reação -- ou seja, nível 3, não dá pra gastar mana pra poder usar isso; acho que dá pra tirar essa parte.',
                    'Talvez dê pra colocar que o alvo vai dar metade do dano; caso seja crítico, faz um teste de resistência, e se falhar causa metade do dano.',
                ],
                'descricao' => 'Você entoa palavras que fazem o seu oponente hesitar no momento do ataque. Assim, o inimigo deve realizar um teste de resistência de espírito; caso falhe, tem o dano do ataque reduzido pela metade, podendo ser utilizado uma vez por alvo. Caso seja um crítico, o inimigo tem vantagem no teste.'],
            ['nome' => 'O que é aquilo? / EL', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Médio / Visão', 'duracao' => '1 turno',
                'notas' => ['Acho que não faz muito sentido tirar a ação de movimento -- talvez tirar a reação já que ele se distraiu, ou outra coisa, mas gostei da habilidade.'],
                'descricao' => 'Em um momento de desespero, você aponta para uma direção e cria uma ilusão para chamar atenção. Inimigos devem passar em Intuição contra sua Enganação. Se falharem, você pode escolher entre o próximo ataque contra ele ter vantagem, ou tirar uma ação de movimento dele.'],
            ['nome' => 'Olhar Persuasivo / EL', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '1PM | 2PM', 'acao' => 'Movimento | Livre', 'alcance' => 'Curto', 'duracao' => '1 turno',
                'descricao' => 'Você fixa o olhar em um alvo e reforça suas palavras com mana. O alvo sofre -2 em testes de resistência contra suas habilidades até o fim do próximo turno.'],
            ['nome' => 'Calma, eu posso explicar melhor / EL', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Movimento', 'alcance' => 'Curto', 'duracao' => 'Instantâneo',
                'descricao' => 'Você sabe recuperar o controle de uma conversa, só precisa adicionar alguns detalhes a mais. Transforma qualquer rolagem de persuasão ou enganação em um 10.'],
            ['nome' => 'Solo Crescente / MS', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Completa -> Movimento', 'alcance' => 'Médio', 'duracao' => '3 turnos - Concentração',
                'descricao' => 'Você inicia uma performance que cresce em intensidade. No primeiro turno aliados recebem +1 em acerto, no segundo +2, no terceiro +3. Você deve manter a habilidade ativa, gastando sua ação de movimento nos próximos turnos. Caso seja interrompido o efeito acaba.'],
            // Nível 4
            ['nome' => 'Mais Habilidoso 1', 'nivel' => 4, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Habilidades Aprimoradas', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Acerto e CD das Habilidades, assim somando +3 nas Rolagens e na Dificuldade proposta.'],
            ['nome' => 'Resistência Treinada', 'nivel' => 4, 'tipo' => 'Passiva', 'requisito' => 'Alguma Habilidade de Resistência', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você melhora o Bônus nos testes de Resistência, assim somando +3 nas Rolagens.'],
            ['nome' => 'Eco Persistente', 'nivel' => 4, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'notas' => ['Meio fraca para nível 4, talvez colocar +2 no acerto tá bom.'],
                'descricao' => 'Suas habilidades deixam rastros de energia. Sempre que conjurar uma habilidade de suporte, o alvo ganha +1 de acerto até o fim do seu próximo turno.'],
            // Nível 5
            ['nome' => 'Ataque Extra', 'nivel' => 5, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Quando realizar a Ação de ataque com a Ação P, pode realizar um segundo ataque com ela.'],
            // Nível 7
            ['nome' => 'Mais Habilidoso 2', 'nivel' => 7, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Mais Habilidoso 1', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Acerto e CD das Habilidades, assim somando +4 nas Rolagens e na Dificuldade proposta.'],
        ];
    }

    // ── Guerreiro ────────────────────────────────────────────────────────────

    private function seedGuerreiro(Criador $criador, Modulo $classes, Modulo $habilidades, \Illuminate\Support\Collection $c, \Illuminate\Support\Collection $h): void
    {
        $ids = $this->seedListaHabilidades($habilidades, $criador, $h, $this->habilidadesGuerreiro(), 'Guerreiro');

        $descricao = <<<'TEXT'
O Guerreiro é a base de toda tropa, o combatente versátil que transforma disciplina, técnica e coragem em pura eficiência no campo de batalha.
Carrega experiência, treino e uma vontade inabalável de sobreviver e proteger.
Cada Guerreiro desenvolve seu estilo ao longo de anos de combate real: alguns se tornam especialistas em lâminas, outros dominam o arco como extensão do próprio braço, enquanto certos veteranos moldam armadura e escudo como muralhas vivas.
Essas ramificações representam as filosofias que surgem da vida no campo de batalha.

Habilidades do Guerreiro
O Bônus de Acerto é igual à sua Força + Habilidades.
CD das Habilidades: 8 + Força + Habilidades.

Modificações de GuiMM válidas para mesa de Levan.
TEXT;

        $ramificacoes = <<<'TEXT'
O Guerreiro possui três Ramificações, sendo elas:

Mestre de Armas (MA):
O Guerreiro mestre de armas transforma elas em uma extensão de sua alma. Cada estocada, cada corte e porrada, demonstram o fruto de centenas de horas de repetição, erro e aperfeiçoamento.

Franco Atirador (FA):
Especialista no combate à distância, o franco atirador transforma flechas, virotes ou projéteis de pólvora em ameaças fatais. Ele conhece o vento, mede o momento, e dispara com a frieza de um atirador experiente.

Guardião de Ferro (GF):
O guardião de ferro é uma muralha viva que sustenta a linha de frente. Armaduras pesadas e escudos robustos tornam-se extensões naturais de seu corpo, e sua presença inspira aliados enquanto desanima inimigos.
TEXT;

        $this->itemClasse($classes, $criador, $c, 'Guerreiro', [
            'Pontos de Vida' => '1d6+1d4+Vigor',
            'Pontos de Mana' => '4 por Nível.',
            'Habilidades' => $ids,
            'Perícias' => 'Acrobacia, Atletismo, Furtividade, Intimidação, Intuição, Lidar com Animais, Montaria, Percepção, Persuasão, Sobrevivência.',
            'Treinamento' => self::TABELA_TREINAMENTO_GENERICA,
            'Estudo' => self::TABELA_ESTUDO_GENERICA,
            'Ramificações' => $ramificacoes,
            'Atributo' => null,
            'Maestrias de Ataques' => [1 => 4, 2 => 0, 3 => 2, 4 => 0, 5 => 3, 6 => 0, 7 => 2, 8 => 3],
        ], $descricao, 'Força', 2);
    }

    private function habilidadesGuerreiro(): array
    {
        return [
            // habilidades restritas de ramificação
            ['nome' => 'Sequência Letal / Mestre de Armas', 'nivel' => null, 'tipo' => 'Restrita', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => '5 Turnos',
                'descricao' => 'Durante 5 turnos, sempre que acertar um ataque corpo a corpo, pode fazer um ataque adicional; a cada novo ataque tem -2 no Acerto (máx. 3 vezes por turno).'],
            ['nome' => 'Centaurus / Franco Atirador', 'nivel' => null, 'tipo' => 'Restrita', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => '5 Turnos',
                'notas' => ['Achei bem fraca para uma restrita.'],
                'descricao' => 'Você estabiliza sua respiração e ganha uma concentração inabalável, o que estabiliza e melhora muito a sua precisão. Todo ataque a distância recebe +5 no acerto e +1d4 de dano.'],
            ['nome' => 'Fortaleza de Aço / Guardião de Ferro', 'nivel' => null, 'tipo' => 'Restrita', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => '5 Turnos',
                'descricao' => 'Você personifica o conceito da palavra inabalável. Todo dano físico recebido é reduzido pela metade. Além disso, aliados atrás de você recebem cobertura total e você não pode ser derrubado ou deslocado contra sua vontade.'],
            // Nível 1
            ['nome' => 'Aparar Ataque', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Reação', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Usando seus reflexos apurados pode tentar evitar um ataque de ser perigoso, desse modo diminuindo o dano em 1d8+Vigor. (Rolagem de força ou agilidade contra o atacante: se perder toma metade do dano, se ganhar não toma dano.)'],
            ['nome' => 'Ataque Destruidor', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'notas' => ['Do jeito que está, se o personagem tiver uma arma que dá 1d8 ou mais essa habilidade é melhor que divine smite, porque pela escrita tá pra usar várias vezes no mesmo ataque.'],
                'descricao' => 'Você canaliza sua força em um golpe devastador. Assim, somando mais um dado de dano da arma.'],
            ['nome' => 'Ataque Transplacente', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Quando realizar um ataque com êxito em um alvo e tiver outro inimigo adjacente, desse modo você passa o dano para o outro alvo, desse é subtraído 5 pontos. O dano passará somente se atingir a CA do outro alvo também. Se a CA for a mesma ou menor, toma o ataque; caso contrário a criatura adjacente faz uma salvaguarda de agilidade.'],
            ['nome' => 'Combate com duas Armas', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Quando estiver utilizando duas Armas pode adicionar o bônus de acerto em ambos os ataques.'],
            ['nome' => 'Contra Ataque', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Reação', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Quando um inimigo adjacente errar um ataque você pode revidar, realizando um ataque de oportunidade.'],
            ['nome' => 'Curativos', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Padrão', 'alcance' => 'Corporal', 'duracao' => 'Uso',
                'notas' => ['Não sei se eu gosto de deixar uma habilidade de cura para guerreiro, isso parece muito mais uma habilidade genérica do que de guerreiro.'],
                'descricao' => 'Você faz curativos em um aliado, recuperando ele em 1d6+2, pode ser usada uma vez por dia no alvo. Gasta um uso do kit de medicina.'],
            ['nome' => 'Escapada Ágil', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Você usa a ação de desengajar como uma ação livre.'],
            ['nome' => 'Habilidades Aprimoradas', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Acerto e CD das Habilidades, assim somando +2 nas Rolagens e na Dificuldade proposta.'],
            ['nome' => 'Investida Poderosa', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Você realiza uma disparada e no final da ação um ataque normal, desse modo podendo aproximar e atacar no mesmo turno.'],
            ['nome' => 'Mestre do Armamento / MA', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'notas' => ['Uma habilidade fraca, a ideia é interessante porém não muito útil.'],
                'descricao' => 'Você domina com excelência todos os tipos de armas, incluindo armas a distância. Sempre que estiver usando uma arma na qual não possui maestria, você recebe +2 no Acerto, mas não adiciona o modificador de atributo ao dano.'],
            ['nome' => 'Mestre em Armaduras', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Como um mestre no uso de armaduras, quando estiver vestindo uma ganha +1 de CA.'],
            ['nome' => 'Mira Aguçada / FA', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Seus ataques à distância ignoram penalidades de vento, cobertura leve e desvantagens causadas por longa distância.'],
            ['nome' => 'Nem tão Pesado / GF', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Quando estiver vestindo uma armadura que traz diminuição de movimento e desvantagem em furtividade, esses efeitos são anulados graças a sua força. (Ganha mais 3 quadrados de movimento, mas continua com desvantagem em furtividade.)'],
            ['nome' => 'No Alvo / FA', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Movimento', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'notas' => ['Faria mais sentido vantagem, não?'],
                'descricao' => 'Você prende a respiração e não se move durante o turno, mirando da melhor forma possível no alvo, assim causando +1d4 de dano nos ataques a distância.'],
            ['nome' => 'Proteger Aliado / Guerreiro', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => '1PM', 'acao' => 'Reação', 'alcance' => 'Corporal', 'duracao' => 'Uso',
                'descricao' => 'Você pode infligir desvantagem a um ataque corpo a corpo realizado em aliado no seu alcance.'],
            ['nome' => 'Resistência em Força', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Resistência do Atributo Força, assim somando +2 nas Rolagens.'],
            ['nome' => 'Resistência em Precisão', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Resistência do Atributo Precisão, assim somando +2 nas Rolagens.'],
            // Nível 2 (inclui "Saraivada de Flechas" e "Tomar Fôlego", marcadas "(LVL 2)" no documento original apesar de aparecerem fisicamente antes do cabeçalho "Nível 2")
            ['nome' => 'Saraivada de Flechas (Frenesi de ataques)', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Arma à distância', 'duracao' => 'Uso',
                'descricao' => 'Você dispara rapidamente contra múltiplos alvos. Escolha até 3 criaturas diferentes no alcance da arma. Faça um ataque separado contra cada uma, com -2 no acerto. Cada ataque causa o dano normal da arma. Realiza 3 ataques distintos: o primeiro não possui desvantagem, os outros têm -2 no acerto.'],
            ['nome' => 'Tomar Fôlego', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Movimento', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Você pode se recuperar no meio dos combates, respirando fundo e seguindo em frente, recuperando 1d10+Vigor.'],
            ['nome' => 'Determinação de Ferro', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Sua força de vontade sobre-humana permite resistir ao impossível. Uma vez por combate, ao falhar em um teste de resistência, você pode rolar novamente, ficando com o novo resultado.'],
            ['nome' => 'Duelo Inquebrável', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Quando estiver enfrentando apenas um inimigo corpo a corpo e ninguém mais estiver no alcance, você recebe +1 de CA e +2 de acerto contra esse único inimigo.'],
            ['nome' => 'Golpe Impiedoso', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Corpo a corpo', 'duracao' => '1 Turno',
                'descricao' => 'Você desfere um golpe brutal visando incapacitar o alvo. O inimigo deve realizar um teste de força; caso ele falhe, você pode escolher entre desarmar ou reduzir seu movimento pela metade. (Em caso de falha ele perde uma de suas armas; se obtiver sucesso, fica com sua movimentação debilitada pela metade.)'],
            ['nome' => 'Impacto Trovejante', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Corpo a corpo', 'duracao' => 'Uso',
                'notas' => ['E se ele falhar por menos que cinco, nada acontece? Não faz muito sentido -- seria melhor escrever "o inimigo faz um teste de vigor com +5, se falhar fica atordoado".'],
                'descricao' => 'Um golpe concentrado e pesado que reverbera pelo corpo do alvo. Causa +2d6 de dano adicional e exige um teste de Vigor; se falhar por 5 ou mais, o inimigo fica atordoado por 1 turno.'],
            ['nome' => 'Incansável', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Quando você derrota um inimigo em combate corpo a corpo, ganha 3PMs (1PM) temporários. Uma vez por turno. (Sem limite por turno para testar.)'],
            ['nome' => 'Instinto de Batalha', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'A experiência o torna mais atento aos perigos. Você recebe +2 em testes de iniciativa e não fica surpreso no primeiro turno de combate.'],
            ['nome' => 'Parede de Aço / GF', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Completa', 'alcance' => 'Pessoal', 'duracao' => 'Até o início do seu próximo turno',
                'descricao' => 'Você se cobre completamente com sua arma e escudo, ganhando +2 na Defesa e reduzindo todo dano recebido pela metade até realizar alguma ação que desfaça sua defesa. Você não pode se mover enquanto estiver sob efeito.'],
            ['nome' => 'Quebra-Guarda', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => 'Corpo a corpo', 'duracao' => '1 turno',
                'descricao' => 'Você desfere um ataque com força e precisão para quebrar a postura defensiva do inimigo. Se acertar, além do dano, o inimigo fica com -2 de CA até o início do seu próximo turno.'],
            ['nome' => 'Rodopio Cortante', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => '2m ao redor', 'duracao' => 'Uso',
                'descricao' => 'Você gira com sua arma, golpeando todos os inimigos em alcance corpo a corpo. Os alvos devem realizar um teste de Agilidade; caso falhem, recebem +1d6 adicional de dano.'],
            ['nome' => 'Surto de Ação', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Você é tomado por uma vontade sobre-humana e ganha mais uma ação padrão nesse turno. Pode ser usada uma vez por turno.'],
            ['nome' => 'Pele Treinada', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Seu corpo é resistente como couro endurecido pela batalha. Você recebe +1d4 de redução de dano físico. (Fixo em -3 de dano físico, no dano final recebido.)'],
            ['nome' => 'Técnica Mortal / MA', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Sempre que rolar um 20 natural, adicione +1 dado de dano da arma.'],
            // Nível 3
            ['nome' => 'Mestre da Lâmina / MA', 'nivel' => 3, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Reação', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você domina qualquer arma de lâmina com maestria absoluta. Sempre que realizar um ataque crítico com espadas, adagas ou machados, pode realizar um segundo ataque como reação, sem custo de PM.'],
            ['nome' => 'Muralha Viva / GF', 'nivel' => 3, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Adjacente', 'duracao' => 'Constante',
                'descricao' => 'Aliados adjacentes recebem +1 de CA enquanto você estiver consciente.'],
            ['nome' => 'Corpo Inamovível / GF', 'nivel' => 3, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você tem vantagem em testes para resistir a empurrões, quedas e agarrões.'],
            ['nome' => 'Robusto', 'nivel' => 3, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Seus pontos de vida máximos aumentam em +2 por nível e você recebe +2 em testes para resistir a efeitos físicos contínuos.'],
            ['nome' => 'Ritmo de Batalha', 'nivel' => 3, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'A cada turno em que você acerta um ataque corpo a corpo, recebe +1 de acerto cumulativo (máx. +3). Se passar um turno sem atacar ou errar, o bônus é perdido.'],
            ['nome' => 'Postura Impecável', 'nivel' => 3, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Seu treinamento em combate é refinado. Você não sofre penalidade por lutar cercado ou em terreno difícil. Além disso, ganha +3 em testes para resistir a derrubar, desarmar ou ser agarrado.'],
            ['nome' => 'Golpe Preciso / MA', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Você sempre busca causar dano aos pontos fracos de seus inimigos. Assim, você pode diminuir 2 de acerto para obter +1d10 de dano.'],
            ['nome' => 'Escudo Inquebrável / GF', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Reação', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Quando um inimigo acertar você, você pode erguer seu escudo no último instante. Reduza o dano recebido em 2d6 + Vigor.'],
            ['nome' => 'Quebra Armadura', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Reação', 'alcance' => 'Corporal', 'duracao' => 'Combate',
                'descricao' => 'Após acertar um ataque, você pode fragilizar a armadura do inimigo. O inimigo fica com –1 de CA pelo resto do combate (máx. -3 de CA por alvo).'],
            ['nome' => 'Chamado à Luta', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Movimento', 'alcance' => '10m', 'duracao' => '3 turnos',
                'descricao' => 'Você provoca um inimigo à luta. Ele deve realizar um teste de Espírito, caso falhe, o alvo tem desvantagem em ataques que não sejam direcionados a você.'],
            ['nome' => 'Moral de batalha', 'nivel' => 3, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'notas' => ['O próprio autor anotou: "se bem que poderia ser de líder, mas tá aí".'],
                'descricao' => 'Ao realizar o golpe final em um inimigo é realizada a proclamação da glória em campo de batalha, onde a moral dos aliados sobe por 1 turno onde todos os aliados agora ganham +1d4 no acerto.'],
            // Nível 4
            ['nome' => 'Mais Habilidoso 1', 'nivel' => 4, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Habilidades Aprimoradas', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Acerto e CD das Habilidades, assim somando +3 nas Rolagens e na Dificuldade proposta.'],
            ['nome' => 'Resistência Treinada', 'nivel' => 4, 'tipo' => 'Passiva', 'requisito' => 'Alguma Habilidade de Resistência', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você melhora o Bônus nos testes de Resistência, assim somando +3 nas Rolagens.'],
            ['nome' => 'Defesa Intuitiva / GF', 'nivel' => 4, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você se adapta aos sinais de perigo do campo de batalha. Sempre que estiver com menos da metade dos seus PVs, recebe +1 de CA.'],
            ['nome' => 'Golpe de Repetição', 'nivel' => 4, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Reação', 'alcance' => 'Corpo a corpo', 'duracao' => 'Uso',
                'descricao' => 'Após acertar um ataque, você pode realizar outro golpe imediatamente contra o mesmo alvo, usando sua reação. Se acertar o segundo ataque, o alvo tem movimento reduzido pela metade até o próximo turno.'],
            // Nível 5
            ['nome' => 'Ataque Extra', 'nivel' => 5, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Quando realizar a Ação de ataque com a Ação P, pode realizar um segundo ataque com ela.'],
            ['nome' => 'Ameaça Constante / GF', 'nivel' => 5, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Adjacente', 'duracao' => 'Constante',
                'descricao' => 'Você impõe sua presença com autoridade e perigo. Inimigos adjacentes a você sofrem desvantagem em ataques contra outros alvos.'],
            ['nome' => 'Sequência Letal / MA', 'nivel' => 5, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Ao acertar dois ataques consecutivos no mesmo alvo, o terceiro ataque tem vantagem.'],
            ['nome' => 'Treinamento Perfeito', 'nivel' => 5, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Sua técnica refinada reduz brechas. Uma vez por turno, quando rolar um 1 natural em um ataque corpo a corpo, você pode rolar novamente, ficando com o novo resultado.'],
            ['nome' => 'Combate Incansável', 'nivel' => 5, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ignora os efeitos negativos de estar exausto. Além disso, quando chega a 0PM, recupera 1PM automaticamente após 3 turnos (uma vez por descanso curto/longo).'],
            ['nome' => 'Mestre da Guerra', 'nivel' => 5, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você é um combatente experiente. Sempre que fizer um ataque corpo a corpo com vantagem, além de rolar dois dados, causa desvantagem no próximo ataque do alvo.'],
            // Nível 6
            ['nome' => 'Sangue Frio', 'nivel' => 6, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você não sofre penalidades por estar gravemente ferido. Enquanto estiver abaixo de metade dos PV, recebe +2 em acerto.'],
            ['nome' => 'Avanço Implacável', 'nivel' => 6, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Movimento', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Você se move até metade do seu deslocamento ignorando ataques de oportunidade e pode realizar um ataque corpo a corpo ao final do movimento.'],
            // Nível 7
            ['nome' => 'Mais Habilidoso 2', 'nivel' => 7, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Mais Habilidoso 1', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Acerto e CD das Habilidades, assim somando +4 nas Rolagens e na Dificuldade proposta.'],
            // Nível 8
            ['nome' => 'Avatar da Guerra', 'nivel' => 8, 'tipo' => 'Ativa', 'gasto' => '4PM', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => '10 Turnos',
                'descricao' => 'Você entra em um estado absoluto de foco marcial. Durante a duração você recebe +2 em Acerto e sempre que derrubar um inimigo, pode realizar 1 ataque adicional (1 vez por turno).'],
        ];
    }

    // ── Líder ────────────────────────────────────────────────────────────────

    private function seedLider(Criador $criador, Modulo $classes, Modulo $habilidades, \Illuminate\Support\Collection $c, \Illuminate\Support\Collection $h): void
    {
        $ids = $this->seedListaHabilidades($habilidades, $criador, $h, $this->habilidadesLider(), 'Líder');

        $descricao = <<<'TEXT'
Uma voz forte que inspira os outros, um guerreiro forte e resistente.
Conceitos que a classe segue: resistência e liderança natural (estilo "tanque" inspirador); buffs simples e úteis para aliados próximos; controle leve de campo, baseando-se em presença ou comando.

Maestrias de Defesa: Todas as Armaduras e Escudos.

O Líder não possui Ramificações no material original (seção "Caminhos:" deixada em branco no documento-fonte).
TEXT;

        $this->itemClasse($classes, $criador, $c, 'Líder', [
            'Pontos de Vida' => '1d6+1d4+Vigor',
            'Pontos de Mana' => '4 por Nível.',
            'Habilidades' => $ids,
            'Perícias' => 'Atletismo, História, Intimidação, Intuição, Medicina, Montaria, Percepção, Performance, Persuasão, Sobrevivência.',
            'Treinamento' => self::TABELA_TREINAMENTO_GENERICA,
            'Estudo' => self::TABELA_ESTUDO_GENERICA,
            'Ramificações' => null,
            'Atributo' => null,
            'Maestrias de Ataques' => [1 => 3, 2 => 0, 3 => 2, 4 => 0, 5 => 2, 6 => 0, 7 => 2, 8 => 3],
        ], $descricao, 'Espírito', 2);
    }

    private function habilidadesLider(): array
    {
        return [
            // Nível 1
            ['nome' => 'Resistência em Espírito', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Resistência do Atributo Espírito, assim somando +2 nas Rolagens.'],
            ['nome' => 'Resistência em Vigor', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Resistência do Atributo Vigor, assim somando +2 nas Rolagens.'],
            ['nome' => 'Habilidades Aprimoradas', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Acerto e CD das Habilidades, assim somando +2 nas Rolagens e na dificuldade proposta.'],
            ['nome' => 'Postura Inabalável', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Sua presença firme inspira confiança. Sempre que estiver usando armadura completa ou escudo, você recebe +3 em testes de resistência. Aliados a até 3 metros também ganham +1 nesses testes.'],
            ['nome' => 'Presença Imponente', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Sua autoridade natural se impõe mesmo no campo de batalha. Inimigos que tentarem emboscar deverão realizar um teste de Espírito, caso falhem terão desvantagem em seu primeiro ataque.'],
            ['nome' => 'Aura de Defesa', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => '3 metros', 'duracao' => 'Constante',
                'descricao' => 'Enquanto estiver usando armadura pesada ou escudo, todos os aliados próximos recebem +1 na Defesa. Esse bônus não se acumula com outras fontes similares.'],
            ['nome' => 'Palavra de Comando', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => '9 metros', 'duracao' => '5 turnos',
                'descricao' => 'Com um grito de ordem, você força um inimigo a focar em você. A criatura deve realizar um teste de Espírito. Se falhar, ela recebe desvantagem para atacar alvos que não sejam você até o fim da duração.'],
            ['nome' => 'Escudo do Povo', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Reação', 'alcance' => '3 metros', 'duracao' => 'Instante',
                'descricao' => 'Quando um aliado a até 3 metros for alvo de um ataque, você pode usar sua reação para se mover até ele (se possível) e interpor seu escudo ou corpo, tomando o dano no lugar dele. Caso esteja com escudo, o dano recebido é reduzido em 1d10.'],
            ['nome' => 'Proteger o Comandante!', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Reação', 'alcance' => '2 metros', 'duracao' => 'Instantâneo',
                'descricao' => 'Quando for alvo de um ataque, você pode ordenar que um aliado próximo intercepte o golpe. Ele troca de lugar com você e sofre metade do dano do ataque.'],
            ['nome' => '"Avançar, Irmãos!"', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => '6 metros', 'duracao' => '1 turno',
                'descricao' => 'Você motiva um aliado a agir mais rápido. Um aliado à sua escolha pode se mover imediatamente até metade de seu deslocamento sem provocar ataques de oportunidade.'],
            ['nome' => 'Grito de Ordem', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => '6 metros', 'duracao' => '2 turnos',
                'descricao' => 'Com um comando firme e preciso, você faz com que um aliado seu tenha uma vantagem em atacar um oponente por 2 turnos.'],
            ['nome' => 'Formação Defensiva', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Movimento', 'alcance' => '3 metros', 'duracao' => '3 turnos',
                'descricao' => 'Você reorganiza seus aliados próximos em posição defensiva. Todos dentro do alcance ganham +2 na Defesa e Resistência durante a duração.'],
            ['nome' => 'Marcha Imparável', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => '3 turnos',
                'descricao' => 'Você e seus aliados ignoram efeitos de terreno difícil e recebem +1 metro de deslocamento durante a duração.'],
            ['nome' => 'Ataque Coordenado', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => '2 metros', 'duracao' => 'Instantâneo',
                'descricao' => 'Você ataca um inimigo e grita para que um aliado aproveite a abertura. Faça um ataque normal, se acertar, um aliado adjacente ao inimigo pode realizar um ataque corpo a corpo como reação.'],
            ['nome' => 'Corte Intimidador', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => 'Corpo a corpo', 'duracao' => '1 turno',
                'descricao' => 'Você realiza um ataque feroz mirando a moral do inimigo. Causa dano normal, e o alvo deve passar em um teste de Espírito ou terá –1d6 no próximo ataque.'],
            // Nível 2
            ['nome' => 'Zona de Comando', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Movimento', 'alcance' => '3 metros', 'duracao' => 'Constante',
                'descricao' => 'Sempre que um inimigo dentro da sua zona (3m) tenta se mover ou atacar um aliado, você pode aplicar uma intimidação tática. Assim, rolando um teste de Intimidação contra o Espírito do inimigo, se for bem-sucedido, ele sofre desvantagem no ataque.'],
            ['nome' => 'Mandato do Guerreiro', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => '3 metros', 'duracao' => 'Constante',
                'descricao' => 'Sempre que você acerta um inimigo, aliados que o atacarem recebem +1d6 no dano contra esse alvo até o final do seu próximo turno.'],
            ['nome' => 'Ordem de Supressão', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => '9 metros', 'duracao' => '1 turno',
                'descricao' => 'Você ordena seus aliados a focarem fogo ou pressão em um inimigo. O alvo tem desvantagem para atacar até o início do seu próximo turno. Se for atingido fica desorientado, caso seja atingido por mais ataques o efeito aumenta em 1 turno por ataque de aliado.'],
            ['nome' => 'Golpe Estratégico', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => 'Corpo a corpo', 'duracao' => '1 turno',
                'descricao' => 'Você atinge um inimigo mirando em pontos de desequilíbrio. Se o ataque causar dano, o alvo não pode usar reações ou realizar ataques de oportunidade até o fim do próximo turno.'],
            // Nível 3
            ['nome' => '"Levanta-te, Guerreiro!"', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Reação', 'alcance' => '6 metros', 'duracao' => 'Instantâneo',
                'descricao' => 'Quando um aliado cair inconsciente, você pode gritar palavras de incentivo tão poderosas que o fazem resistir. O aliado imediatamente volta com 1d4 PVs e pode se levantar como parte da reação.'],
            // Nível 4
            ['nome' => 'Mais Habilidoso 1', 'nivel' => 4, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Habilidades Aprimoradas', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Acerto e CD das Habilidades, assim somando +3 nas Rolagens e na Dificuldade proposta.'],
            ['nome' => 'Resistência Treinada', 'nivel' => 4, 'tipo' => 'Passiva', 'requisito' => 'Alguma Habilidade de Resistência', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você melhora o Bônus nos testes de Resistência, assim somando +3 nas Rolagens.'],
            // Nível 5
            ['nome' => 'Ataque Extra', 'nivel' => 5, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Quando realizar a Ação de ataque com a Ação P, pode realizar um segundo ataque com ela.'],
            // Nível 7
            ['nome' => 'Mais Habilidoso 2', 'nivel' => 7, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Mais Habilidoso 1', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Acerto e CD das Habilidades, assim somando +4 nas Rolagens e na Dificuldade proposta.'],
        ];
    }

    // ── Metamorfo ────────────────────────────────────────────────────────────

    private function seedMetamorfo(Criador $criador, Modulo $classes, Modulo $habilidades, \Illuminate\Support\Collection $c, \Illuminate\Support\Collection $h): void
    {
        $ids = $this->seedListaHabilidades($habilidades, $criador, $h, $this->habilidadesMetamorfo(), 'Metamorfo');

        $descricao = <<<'TEXT'
Possui a habilidade de mudar partes do corpo pelas de animais.

Maestrias de Defesa: Armaduras Leves e Escudos.

Transformação Inata: os metamorfos têm a capacidade de transformar partes de seus corpos em animais para fortalecer-se. A sua primeira transformação no turno é uma ação livre, e a segunda em diante uma ação de movimento. A cada transformação o custo para a próxima aumenta em 1PM, e assim acumulativo.
TEXT;

        $ramificacoes = <<<'TEXT'
O Metamorfo possui três Ramificações, sendo elas:

Bestial:
O Bestial abandona o racional e se aproxima da essência primitiva que habita seu coração. Ele não apenas copia características de animais, ele se torna o predador, o caçador, a selvageria viva.

Quimera:
O Quimera não se limita às regras da natureza. Enquanto outros metamorfos escolhem algumas feras por vez, ele combina múltiplas partes, criando híbridos únicos.

Zoomonstro:
O Zoomonstro ultrapassa qualquer limite natural, seja humano ou animal. Enquanto outros metamorfos se inspiram em animais, o Zoomonstro incorpora criaturas de lendas, pesadelos e monstros ancestrais.
TEXT;

        $this->itemClasse($classes, $criador, $c, 'Metamorfo', [
            'Pontos de Vida' => '2d4',
            'Pontos de Mana' => '5 por Nível.',
            'Habilidades' => $ids,
            'Perícias' => 'Acrobacia, Atletismo, Furtividade, Intimidação, Lidar com Animais, Natureza, Percepção, Persuasão, Sobrevivência.',
            'Treinamento' => self::TABELA_TREINAMENTO_GENERICA,
            'Estudo' => self::TABELA_ESTUDO_GENERICA,
            'Ramificações' => $ramificacoes,
            'Atributo' => null,
            'Maestrias de Ataques' => [1 => 3, 2 => 0, 3 => 1, 4 => 0, 5 => 2, 6 => 0, 7 => 2, 8 => 3],
        ], $descricao, 'Espírito', 2);
    }

    private function habilidadesMetamorfo(): array
    {
        return [
            // Nível 1
            // "Força do Gorila" e "Precisão de Águia" (Nível 1, descrição em branco no
            // documento original) foram puladas -- rascunho inacabado, mesma decisão já
            // aplicada às demais classes.
            ['nome' => 'Resistência em Espírito', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Resistência do Atributo Espírito, assim somando +2 nas Rolagens.'],
            ['nome' => 'Resistência em Agilidade', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Resistência do Atributo Agilidade, assim somando +2 nas Rolagens.'],
            ['nome' => 'Habilidades Aprimoradas', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Acerto e CD das Habilidades, assim somando +2 nas Rolagens e na dificuldade proposta.'],
            ['nome' => 'Combate com Duas Armas', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Quando estiver utilizando duas armas pode adicionar o bônus de acerto em ambos os ataques.'],
            ['nome' => 'Pele de Rinoceronte', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Sua pele se torna agora uma armadura natural, sua CA agora parte de 16.'],
            ['nome' => 'Armadura Bestial', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Uma defesa sem armadura natural, sendo ela 13+Agilidade.'],
            ['nome' => 'Olfato de Lobo', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Seu olfato é extremamente aguçado, permitindo detectar presenças próximas e rastrear alvos com facilidade. Você ganha +3 de bônus em percepção ao usar o olfato para rastreamento ou detecção de criaturas.'],
            ['nome' => 'Brânquias', 'nivel' => 1, 'tipo' => 'Casual / Passiva', 'gasto' => 'Nulo', 'acao' => 'Movimento', 'alcance' => 'Pessoal', 'duracao' => '10 minutos',
                'descricao' => 'Você consegue respirar embaixo da água por um tempo.'],
            ['nome' => 'Força da Formiga', 'nivel' => 1, 'tipo' => 'Casual', 'gasto' => 'Nulo', 'acao' => 'Movimento', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Vantagem em testes de força de perícias.'],
            ['nome' => 'Pele de Camaleão', 'nivel' => 1, 'tipo' => 'Casual / Ativa', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => '5 turnos em combate ou 1 hora',
                'descricao' => 'Você consegue se camuflar no ambiente com mais facilidade graças a sua pele, ganha +5 de bônus de furtividade.'],
            ['nome' => 'Olhos de Águia', 'nivel' => 1, 'tipo' => 'Casual / Ativa', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => '5 turnos em combate ou 10 minutos',
                'descricao' => 'Seus olhos se transformam nos de uma águia, permitindo uma visão aguçada. Você ganha +5 de bônus em percepção e pode enxergar detalhes a uma distância maior.'],
            ['nome' => 'Vigor do Urso', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Movimento', 'alcance' => 'Pessoal', 'duracao' => null,
                'descricao' => 'Ganha 15 PVs temporários.'],
            ['nome' => 'Presas de Serpente', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => '10 turnos',
                'descricao' => 'Seus ataques agora criam presas como serpentes, causando +1d6 de dano de veneno.'],
            ['nome' => 'Olhos de Coruja', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => 'Médio', 'duracao' => '10 turnos',
                'descricao' => 'Você enxerga na escuridão normalmente.'],
            ['nome' => 'Cuspe de Lhama', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => 'Médio', 'duracao' => 'Uso',
                'descricao' => 'Você cospe em um alvo, causando 1d12+Precisão de dano.'],
            ['nome' => 'Porco Espinho', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Reação', 'alcance' => 'Corporal', 'duracao' => 'Uso',
                'descricao' => 'Quando realizado um ataque em você, devolve parte do dano com espinhos, causando 2d6 no atacante.'],
            ['nome' => 'Teia de Aranha', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Médio', 'duracao' => '5 turnos',
                'descricao' => 'Você lança uma teia que prende inimigos num raio de 2x2. O teste para escapar da teia é de força.'],
            // Nível 2
            ['nome' => 'Carapaça de Errante / BE', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Aumenta sua CA em +1.'],
            ['nome' => 'Agilidade Felina', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha uma agilidade sobre-humana, desse modo seu movimento aumenta em +2.'],
            ['nome' => 'Picada de Escorpião', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Movimento', 'alcance' => 'Pessoal', 'duracao' => '5 turnos',
                'descricao' => 'Você cria uma cauda com um veneno letal na ponta; a cauda ataca com a ação de movimento. Teste para acertar com Precisão + desarmado, dano 3d6 de veneno + Precisão.'],
            ['nome' => 'Regeneração Réptil', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '1-X PM', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => '5 turnos',
                'descricao' => 'Você recupera 2 PVs * PM gasto, por turno, até acabar ou ficar incapacitado.'],
            ['nome' => 'Casco de Tartaruga', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => '5 turnos',
                'descricao' => 'Você consegue um casco que dá +3 de CA, não funciona em armaduras médias e pesadas.'],
            // Nível 3
            ['nome' => 'Primeira Transformação', 'nivel' => 3, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Assim que a iniciativa for rolada você se transforma sem custos de PM. Mas todas as outras transformações têm seu custo somado normalmente.'],
            ['nome' => 'Garras de Golonhu / Z', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '3PM', 'acao' => 'Movimento', 'alcance' => 'Pessoal', 'duracao' => '10 turnos',
                'descricao' => 'Você ganha garras que causam 2d8 de dano. Sendo considerada arma leve.'],
            // Nível 4
            ['nome' => 'Mais Habilidoso 1', 'nivel' => 4, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Habilidades Aprimoradas', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Acerto e CD das Habilidades, assim somando +3 nas Rolagens e na Dificuldade proposta.'],
            ['nome' => 'Quebra Cabeça / Q', 'nivel' => 4, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Quando você for fazer o cálculo de preços nas transformações sempre desconte 1, assim permitindo a mais na primeira transformação.'],
            ['nome' => 'Força Atroz', 'nivel' => 4, 'tipo' => 'Ativa', 'gasto' => '3PM', 'acao' => 'Movimento', 'alcance' => 'Pessoal', 'duracao' => '10 turnos',
                'descricao' => 'Seu tamanho aumenta como uma besta atroz, desse modo todos os seus ataques corpo a corpo causam +1d6 de dano a mais.'],
            ['nome' => 'Tentáculos Protetores', 'nivel' => 4, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Reação', 'alcance' => 'Corporal', 'duracao' => 'Uso',
                'descricao' => 'Você garante uma proteção com tentáculos em você e mais um aliado próximo. Se for somente em si, +4 de CA; se for em conjunto, +2 de CA em ambos.'],
            ['nome' => 'Resistência Treinada', 'nivel' => 4, 'tipo' => 'Passiva', 'requisito' => 'Alguma Habilidade de Resistência', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você melhora o Bônus nos testes de Resistência, assim somando +3 nas Rolagens.'],
            // Nível 5
            ['nome' => 'Ataque Extra', 'nivel' => 5, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Quando realizar a Ação de ataque com a Ação P, pode realizar um segundo ataque com ela.'],
            // Nível 7
            ['nome' => 'Mais Habilidoso 2', 'nivel' => 7, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Mais Habilidoso 1', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Acerto e CD das Habilidades, assim somando +4 nas Rolagens e na Dificuldade proposta.'],
        ];
    }

    // ── Paladino ─────────────────────────────────────────────────────────────

    private function seedPaladino(Criador $criador, Modulo $classes, Modulo $habilidades, \Illuminate\Support\Collection $c, \Illuminate\Support\Collection $h): void
    {
        $ids = $this->seedListaHabilidades($habilidades, $criador, $h, $this->habilidadesPaladino(), 'Paladino');

        $descricao = <<<'TEXT'
Um poderoso combatente forte e resistente, que tem um propósito mais forte que si mesmo chamado de juramento.

Maestrias de Defesa: Todas as Armaduras e Escudos.

Habilidades do Paladino
O Bônus de Acerto é igual à sua Espírito + Habilidades.
CD das Habilidades: 8 + Espírito + Habilidades.
TEXT;

        $ramificacoes = <<<'TEXT'
O Paladino possui duas Ramificações, sendo elas:

Juramento da Devoção (JD):
O Paladino da devoção entrega sua vida, com o propósito de servir seja um Deus, ancião, rei ou qualquer ser. Onde sua fé inabalável, e cada ato provam essa dedicação.

Juramento da Vingança (JV):
O Paladino da vingança fez um voto diante do sofrimento, da perda ou da injustiça, jurando buscar retribuição a qualquer custo. Sua lâmina é guiada pela dor que passou, fé pela fúria e sua força pela lembrança do que foi tirado.
TEXT;

        $this->itemClasse($classes, $criador, $c, 'Paladino', [
            'Pontos de Vida' => '1d6+1d4',
            'Pontos de Mana' => '4 por Nível.',
            'Habilidades' => $ids,
            'Perícias' => 'Atletismo, História, Intimidação, Intuição, Medicina, Montaria, Ocultismo, Percepção, Persuasão, Religião.',
            'Treinamento' => self::TABELA_TREINAMENTO_GENERICA,
            'Estudo' => self::TABELA_ESTUDO_GENERICA,
            'Ramificações' => $ramificacoes,
            'Atributo' => null,
            'Maestrias de Ataques' => [1 => 3, 2 => 0, 3 => 2, 4 => 0, 5 => 2, 6 => 0, 7 => 2, 8 => 3],
        ], $descricao, 'Força', 2);
    }

    private function habilidadesPaladino(): array
    {
        return [
            // habilidades restritas de ramificação
            ['nome' => 'Juramento de Sacrifício / JD', 'nivel' => null, 'tipo' => 'Restrita', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Aura', 'duracao' => '5 Turnos',
                'descricao' => 'Aliados na sua aura recebem vantagem em resistências. Além disso, todo o dano que eles sofreriam é reduzido em 1d10, mas você sofre 1d6 de dano radiante por turno. Se cair a 0 PV durante o efeito, permanece consciente até o fim da duração.'],
            ['nome' => 'Juramento de Morte / Juramento da Vingança', 'nivel' => null, 'tipo' => 'Restrita', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Médio', 'duracao' => '5 turnos',
                'descricao' => 'Você jura a queda de um inimigo específico. Durante a duração, todos os ataques contra ele têm vantagem e, em caso de acerto, seus dados de dano são maximizados. Contudo, ataques contra outros alvos sofrem desvantagem.'],
            // Nível 1
            ['nome' => 'Resistência em Espírito', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Resistência do Atributo Espírito, assim somando +2 nas Rolagens.'],
            ['nome' => 'Resistência em Força', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Resistência do Atributo Força, assim somando +2 nas Rolagens.'],
            ['nome' => 'Habilidades Aprimoradas', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Acerto e CD das Habilidades, assim somando +2 nas Rolagens e na dificuldade proposta.'],
            ['nome' => 'Detectar o Bem ou Mal', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Padrão', 'alcance' => 'Extenso', 'duracao' => '10 Turnos',
                'descricao' => 'Seus olhos brilham, permitindo detectar Corruptores, Mortos-Vivos e Celestiais, além de saber se um local é consagrado ou corrompido.'],
            ['nome' => 'Couraça da Fé', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Movimento', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você imbuí sua armadura com uma aura de fé e proteção; quando sofrer o próximo ataque, reduza 1d6 de dano.'],
            ['nome' => 'Guardião Devoto / JD', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Reação', 'alcance' => 'Adjacente', 'duracao' => 'Uso',
                'descricao' => 'Sempre que um aliado adjacente sofrer dano, você pode reduzir esse dano em 1d4.'],
            ['nome' => 'Mão Divina', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => 'Toque', 'duracao' => 'Uso',
                'descricao' => 'Suas mãos ganham a habilidade de curar você e seus aliados, cura 5 PVs por PM gasto (máx. PM por turno).'],
            ['nome' => 'Proteger Aliado', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Reação', 'alcance' => 'Corporal', 'duracao' => 'Uso',
                'descricao' => 'Quando um inimigo tenta golpear um aliado ao seu alcance, você intervém e impõe desvantagem ao ataque corpo a corpo realizado contra ele.'],
            ['nome' => 'Zona da Verdade', 'nivel' => 1, 'tipo' => 'Ativa / Casual', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => 'Pessoal', 'duracao' => '3 minutos',
                'descricao' => 'O usuário expande sua aura em um raio de 3 metros; dentro desse espaço não é permitido mentir, as pessoas dentro devem realizar um teste contra sua CD para poder mentir, e ninguém de fora pode ouvir a conversa do lado de dentro.'],
            ['nome' => 'Luz Sagrada', 'nivel' => 1, 'tipo' => 'Ativa / Casual', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => 'Toque', 'duracao' => '5 turnos em combate ou 1 hora',
                'descricao' => 'O paladino pode canalizar a energia divina em um objeto para criar uma aura de luz sagrada que ilumina áreas escuras (pequena) e repele criaturas com energia sagrada; o objeto causa +1d4 de dano sagrado. Apenas um objeto encantado por vez.'],
            ['nome' => 'Escudo da Fé', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Movimento', 'alcance' => 'Pessoal', 'duracao' => '10 turnos',
                'descricao' => 'Uma couraça de energia divina envolve seu corpo, concedendo +2 de CA enquanto durar.'],
            // Nível 2
            ['nome' => 'Aura da Coragem', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => '5 quadrados', 'duracao' => 'Constante',
                'descricao' => 'Os seus companheiros são cheios de coragem na sua presença, eles têm vantagem contra serem amedrontados.'],
            ['nome' => 'Combate Justo', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Cena',
                'descricao' => 'Lutar combates justos deixa sua honra mais forte. Quando a iniciativa for rolada, a quantidade de inimigos irá afetar seu bônus de acerto: desvantagem numérica = +2 de bônus, igualdade = +1 de bônus, vantagem numérica = -1 de bônus. Contra calamidades o bônus é sempre igualdade.'],
            ['nome' => 'Aura da Proteção', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => '5 quadrados', 'duracao' => 'Constante',
                'descricao' => 'Uma aura constante envolve você, fortalecendo seus aliados próximos. Todos dentro do alcance recebem +2 em testes de resistência.'],
            ['nome' => 'Marcar Alvo / JV', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Movimento', 'alcance' => 'Visão', 'duracao' => '10 turnos',
                'descricao' => 'Como um vingador você marca um alvo, e desse modo o alvo escolhido leva +1d6 de dano do tipo de arma. Se o alvo morrer antes do fim da duração, você pode, com a mesma ação, marcar outro alvo.'],
            ['nome' => 'Destruição Divina', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Você imbuí sua arma com energia divina, assim seu próximo ataque causa +2d8 de dano adicional.'],
            // Nível 3
            ['nome' => 'Luz da Esperança / JD', 'nivel' => 3, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Corporal', 'duracao' => 'Uso',
                'descricao' => 'Sempre que curar um aliado, ele recebe +1d4 PV temporários.'],
            ['nome' => 'Ataque Poderoso', 'nivel' => 3, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Seus ataques corpo a corpo se tornam devastadores, causando 1d6 adicional.'],
            ['nome' => 'Chamas da Glória', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Pessoal', 'duracao' => '5 turnos',
                'descricao' => 'Sua arma é imbuída por uma chama espiritual, isso faz você causar +1d8 de dano radiante no primeiro ataque do turno.'],
            ['nome' => 'Boa Vontade', 'nivel' => 3, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Reação', 'alcance' => 'Corporal', 'duracao' => 'Uso',
                'descricao' => 'Quando usar habilidades para ajudar aliados, você recupera 3 PVs em si mesmo.'],
            ['nome' => 'Escudo da Retribuição', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Toque', 'duracao' => '5 turnos',
                'descricao' => 'Você envolve seu escudo ou armadura em energia divina. Sempre que um inimigo realiza um ataque corpo a corpo e atinge o item abençoado, ele sofre 5 de dano radiante.'],
            ['nome' => 'Prisão de Luz', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Médio', 'duracao' => '5 turnos',
                'descricao' => 'Escolha um alvo no alcance. Caso ele falhe em um teste de resistência de Força, correntes de luz surgem ao redor, deixando-o incapacitado. Ele pode refazer o teste no final do turno, e também sempre que receber um ataque.'],
            ['nome' => 'Martelo Divino', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Médio', 'duracao' => 'Uso',
                'descricao' => 'Você invoca um martelo espiritual imbuído de fé. Faça um ataque à distância; em caso de acerto, o alvo sofre 2d12 de dano e deve realizar um teste de resistência de Força. Se falhar, é derrubado.'],
            // Nível 4
            ['nome' => 'Mais Habilidoso 1', 'nivel' => 4, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Habilidades Aprimoradas', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Acerto e CD das Habilidades, assim somando +3 nas Rolagens e na Dificuldade proposta.'],
            ['nome' => 'Resistência Treinada', 'nivel' => 4, 'tipo' => 'Passiva', 'requisito' => 'Alguma Habilidade de Resistência', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você melhora o Bônus nos testes de Resistência, assim somando +3 nas Rolagens.'],
            ['nome' => 'Destruição Aumentada', 'nivel' => 4, 'tipo' => 'Passiva', 'requisito' => 'Destruição Divina', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Quando lançar uma Destruição Divina, você pode gastar mais PMs para aumentar o dano em +1d8 por PM.'],
            // Nível 5
            ['nome' => 'Ataque Extra', 'nivel' => 5, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Quando realizar a Ação de ataque com a Ação P, pode realizar um segundo ataque com ela.'],
            ['nome' => 'Postura do Mártir / JD', 'nivel' => 5, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Reação', 'alcance' => 'Adjacente / Aura', 'duracao' => 'Uso',
                'descricao' => 'Você pode escolher sofrer metade do dano que um aliado dentro da sua aura sofreria.'],
            // Nível 6
            ['nome' => 'Vontade Inabalável', 'nivel' => 6, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você possui vantagem em testes de Resistência contra Medo, Encantamento ou Dominação. Sempre que passar em um desses testes, recupera 5 PVs (1 vez por turno).'],
            ['nome' => 'Golpe da Convicção', 'nivel' => 6, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Corpo a Corpo', 'duracao' => 'Uso',
                'descricao' => 'Você realiza um ataque imbuído de propósito. Se acertar, causa o dano normal +2d10 de dano radiante. Se o alvo for Corruptor, Morto-Vivo ou Celestial hostil, o dano aumenta em +1d10.'],
            // Nível 7
            ['nome' => 'Mais Habilidoso 2', 'nivel' => 7, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Mais Habilidoso 1', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Acerto e CD das Habilidades, assim somando +4 nas Rolagens e na Dificuldade proposta.'],
        ];
    }

    // ── Pólvora ──────────────────────────────────────────────────────────────

    private function seedPolvora(Criador $criador, Modulo $classes, Modulo $habilidades, \Illuminate\Support\Collection $c, \Illuminate\Support\Collection $h): void
    {
        $ids = $this->seedListaHabilidades($habilidades, $criador, $h, $this->habilidadesPolvora(), 'Pólvora');

        $descricao = <<<'TEXT'
O caminho do Pólvora o torna mestre em armas de fogo e explosivos, sendo seguido apenas por aqueles que ousam desafiar os limites de engenhosidade e da destruição. Esses engenhoqueiros dedicam suas vidas a entender e dominar a arte da pólvora, transformando simples chamas em poderosas tempestades de fogo e aço.

Maestrias de Defesa: Armaduras Leves, Médias.

Equipamento inicial (rotulado como "Perícias treinadas" de novo no documento original, mas é claramente equipamento, não perícia): Um Rifle ou Escopeta, mais uma Pistola de Mão. Uma Armadura de Couro ou Armadura de Peles.

Habilidades do Pólvora
O Bônus de Acerto é igual à sua Precisão + Habilidades.
CD das Habilidades: 8 + Precisão + Habilidades.

Construções do Pólvora: a principal mecânica envolvendo o Pólvora é sua habilidade de manipular pólvora e projéteis de maneira engenhosa e letal. Esse domínio vai além de apenas atirar -- ele sabe criar, adaptar e potencializar armas de fogo, assim como fabricar explosivos para controlar o campo de batalha. Ele pode modificar armas de fogo para extrair o máximo de seu poder, compensando seu físico limitado com precisão, alcance e engenhosidade; pode fabricar munições especiais e explosivos improvisados usando recursos (moedas, pólvora, metais, químicos e materiais inflamáveis). Diferente do Artífice, suas "criações" não são artefatos mágicos complexos, mas engenhocas práticas, letais e geralmente de curta duração. Em combate, o Pólvora alterna entre tiros precisos e explosões estratégicas.
TEXT;

        $ramificacoes = <<<'TEXT'
O Pólvora possui duas Ramificações, sendo elas:

Bucaneiro (B):
O Bucaneiro é o aventureiro destemido que domina pistolas, mosquetes e armas de fogo leves com a destreza de um artista.

Detonador (D):
O Detonador não se contenta com tiros simples, ele quer explosões dignas de lendas. Ele cria bombas, cargas especiais, armadilhas incendiárias, projéteis modificados e dispositivos que estremecem o campo de batalha.
TEXT;

        $this->itemClasse($classes, $criador, $c, 'Pólvora', [
            'Pontos de Vida' => '2d3',
            'Pontos de Mana' => '6 por Nível.',
            'Habilidades' => $ids,
            'Perícias' => 'Acrobacia, Ciência Mágica, Furtividade, Intimidação, Intuição, Investigação, Mecânica, Percepção, Prestidigitação, Sobrevivência.',
            'Treinamento' => self::TABELA_TREINAMENTO_GENERICA,
            'Estudo' => self::TABELA_ESTUDO_GENERICA,
            'Ramificações' => $ramificacoes,
            'Atributo' => null,
            'Maestrias de Ataques' => [1 => 3, 2 => 0, 3 => 2, 4 => 0, 5 => 2, 6 => 0, 7 => 2, 8 => 3],
        ], $descricao, 'Precisão', 2);
    }

    private function habilidadesPolvora(): array
    {
        return [
            // habilidade restrita de ramificação
            ['nome' => 'Alvo Morto / Bucaneiro', 'nivel' => null, 'tipo' => 'Restrita', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Arma', 'duracao' => 'Constante',
                'descricao' => 'Escolha um alvo visível. Durante 3 turnos, seus ataques à distância contra ele têm vantagem e dados de dano maximizados. Ataques contra outros alvos sofrem desvantagem.'],
            // Nível 1
            // "obs1: Estou focando mais em habilidades que envolvam armas, não to afim de
            // fazer as de bombas ou coisas assim" e "obs2: Caguei pro balanceamento" --
            // notas soltas do autor sob o cabeçalho "Nível 1", não presas a nenhuma
            // habilidade específica -- não transcritas, mesmo tratamento já dado às
            // notas soltas equivalentes de Líder e Metamorfo.
            ['nome' => 'Munição Especializada', 'nivel' => 1, 'tipo' => 'Casual/Ativa', 'gasto' => 'Nulo', 'acao' => 'Completa', 'alcance' => 'Pessoal', 'duracao' => '1 turno',
                'notas' => [
                    'Comentário do próprio autor junto ao nome no documento original: "fica de ideia para add no pólvora, mas não sei como encaixar bem".',
                    'A duração do efeito Tranquilizante aparece como "3 turnos" no texto corrido e "dois turnos" na tabela do documento original -- mantido "3 turnos" aqui (valor da descrição textual principal).',
                ],
                'descricao' => 'Você tem a capacidade de modificar munições e flechas, dando características distintas conforme a modificação, usando diferentes materiais. Escolha um dos efeitos: Perfurante (ignora cobertura), Explosivo (+1d6 de dano em área), Envenenada (+1d4 de dano por 3 turnos) ou Tranquilizante (reduz a velocidade do alvo pela metade por 3 turnos).'],
            ['nome' => 'Resistência em Espírito', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Resistência do Atributo Espírito, assim somando +2 nas Rolagens.'],
            ['nome' => 'Resistência em Precisão', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Resistência do Atributo Precisão, assim somando +2 nas Rolagens.'],
            ['nome' => 'Construtor de Bombas / D', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Médio', 'duracao' => 'Constante',
                'descricao' => 'Você pode produzir bombas caseiras; essas bombas podem ser usadas à vontade como sua arma, o bônus de acerto é o das habilidades de arremesso usando sua Precisão, e o dano causado por essas bombas é de 2d4+Precisão de dano de fogo.'],
            ['nome' => 'Combate com Duas Armas', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Quando estiver utilizando duas armas pode adicionar o bônus de dano em ambos os ataques.'],
            ['nome' => 'No Alvo / B', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Movimento', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Você prende a respiração e não se move durante o turno, mirando da melhor forma possível no alvo, assim causando +1d4 de dano.'],
            ['nome' => 'Recarga Rápida / B', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Movimento', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'A ação de carregar uma arma é considerada ação de movimento agora.'],
            ['nome' => 'Armeiro', 'nivel' => 1, 'tipo' => 'Passiva / Casual', 'gasto' => 'Nulo', 'acao' => 'Padrão', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Para os testes de conserto de arma você pode realizá-lo com um bônus de +3 em Mecânica.'],
            ['nome' => 'Arremesso Treinado / D', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você é acostumado a arremessar bombas e para esses lançamentos terá um bônus de +2.'],
            ['nome' => 'Na Mira / B', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Com uma concentração absurda você realiza um disparo com +3 de acerto.'],
            ['nome' => 'Biribinha / D', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => 'Médio', 'duracao' => 'Uso',
                'descricao' => 'Lança uma pequena bomba em um alvo que causa 2d8 de dano de fogo; ele pode realizar um teste de resistência de Agilidade para tomar metade.'],
            ['nome' => 'Escapada Ágil', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Você usa a ação de desengajar como uma ação livre.'],
            ['nome' => 'Por um Flash / D', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Reação', 'alcance' => 'Curto', 'duracao' => 'Uso',
                'descricao' => 'Quando atacado, estoura uma luz que cega o oponente na hora do ataque, assim causando desvantagem no ataque do inimigo realizado em você.'],
            ['nome' => 'Ataque Explosivo', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => 'Corporal', 'duracao' => 'Uso',
                'descricao' => 'Quando um inimigo se aproxima, pode realizar um ataque para tomar distância dele novamente; em caso de acerto o alvo toma 1d6 de dano de fogo sendo empurrado 3 quadrados para trás.'],
            // Nível 2
            ['nome' => 'Gatilho Rápido', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Padrão', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você dispara o mais rápido que consegue, assim realizando dois disparos na mesma ação, porém estes disparos são realizados com desvantagem.'],
            ['nome' => 'Tiro Explosivo / B', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Seu tiro, além do dano normal, causa uma explosão em área, onde o alvo e todos adjacentes a ele devem realizar um teste de resistência de Agilidade; em caso de falha sofrem 1d6 de dano de fogo.'],
            ['nome' => 'Banana Explosiva / D', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Médio', 'duracao' => 'Uso',
                'descricao' => 'Lança um explosivo que causa 2d6 de dano de concussão em área de 3 quadrados ao redor do ponto de explosão. Esse dano é reduzido à metade para quem passar no teste de Agilidade.'],
            ['nome' => 'Flash de Pólvora / D', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => 'Médio', 'duracao' => '3 turnos',
                'descricao' => 'Você lança um explosivo de luz que ofusca os inimigos, deixando-os cegos, mas somente os que falharem no teste de Vigor. A área da explosão é de 5 quadrados, atingindo todos os seres ali capazes de ver o flash. Se houver algum aliado, ele terá vantagem no teste.'],
            ['nome' => 'Bala Perfurante / B', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Quando acertar um alvo com um disparo, a linha do tiro é afetada; se houver outras criaturas nessa direção, cada corpo após onde o acerto ainda passar a CA recebe o dano -5 por quantidade de criaturas já atravessadas.'],
            ['nome' => 'Tiro Estratégico / B', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Um disparo bem pensado que diminui a mobilidade pela metade ou dá desvantagem no próximo ataque do alvo.'],
            ['nome' => 'Corre e Atira', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Você pode disparar ou lançar enquanto se move, podendo se deslocar até metade de seu movimento e realizar um ataque com arma de fogo sem sofrer penalidades.'],
            ['nome' => 'Mobilidade Ágil', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Você consegue usar a Ação de Disparada como uma ação livre no turno.'],
            ['nome' => 'Demolidor', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Um mestre em destruição estratégica. Ao utilizar explosivos contra estruturas, barricadas ou coberturas, você dobra o dano causado e pode ignorar até 2 pontos de resistência da estrutura.'],
            ['nome' => 'Duelista', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Mestre em ataques rápidos e precisos. Quando atacar com apenas uma arma de fogo em mãos e superar a CA do alvo por 5 ou mais, role novamente o dano da arma e some ao total.'],
            // Nível 3
            ['nome' => 'Saque Rápido', 'nivel' => 3, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você possui reflexos sobre-humanos, tendo a capacidade de reagir rapidamente e sacar sua arma mesmo quando for pego de surpresa, podendo realizar um disparo nessa mesma ação.'],
            ['nome' => 'Engatilhado / Bucaneiro', 'nivel' => 3, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Quando um combate se inicia você ganha +2 na iniciativa.'],
            ['nome' => 'Oportunista', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Reação', 'alcance' => 'Arma', 'duracao' => 'Constante',
                'descricao' => 'Você pode realizar ataques de oportunidade com armas de fogo contra inimigos que entrem ou saiam do seu alcance de tiro.'],
            ['nome' => 'Estilos de Combate (Valdas)', 'nivel' => 3, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Variável', 'duracao' => 'Constante',
                'descricao' => "Você se especializa em um estilo de combate, refinando suas técnicas e tornando-se mais letal no campo de batalha. Ao adquirir esta habilidade, escolha um dos estilos abaixo:\n\nEscopeteiro: especialista no uso de armas de curto alcance e disparo disperso. Ao atacar com uma arma de fogo que possua a característica munição dispersa, você pode rolar um dado de dano adicional de menor valor.\n\nGatilheiro: um atirador veloz que prioriza cadência de fogo. Uma vez por turno, quando realizar um ataque com armas de fogo de disparo rápido (ex.: pistolas, revólver, rifle), você pode efetuar um ataque adicional com a mesma arma, mas com -2 no acerto."],
            ['nome' => 'Esquiva', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Reação', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Você ganha a capacidade de se desviar de ataques iminentes. Quando receber um ataque, diminui o dano em 2d6+Agilidade.'],
            ['nome' => 'Bala Marcada / B', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '3PM', 'acao' => 'Livre', 'alcance' => 'Arma de fogo', 'duracao' => '5 turnos',
                'descricao' => 'Ao acertar um alvo, você marca o ponto de impacto. Seu próximo ataque contra o mesmo alvo causa +1d8 de dano.'],
            ['nome' => 'Tiro Ricochete', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Arma de fogo', 'duracao' => 'Imediato',
                'descricao' => 'Você dispara mirando em uma superfície ou inimigo, fazendo a bala ricochetear e atingir outro alvo adjacente. Pode atingir até 2 alvos com metade do dano.'],
            // Nível 4
            // "Bombas Melhoradas / Detonador" (Nível 4, todos os campos em branco no
            // documento original) foi pulada -- rascunho inacabado, mesma decisão já
            // aplicada às demais classes.
            ['nome' => 'Mais Habilidoso 1', 'nivel' => 4, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Habilidades Aprimoradas', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Acerto e CD das Habilidades, assim somando +3 nas Rolagens e na Dificuldade proposta.'],
            ['nome' => 'Resistência Treinada', 'nivel' => 4, 'tipo' => 'Passiva', 'requisito' => 'Alguma Habilidade de Resistência', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você melhora o Bônus nos testes de Resistência, assim somando +3 nas Rolagens.'],
            ['nome' => 'Poker Face', 'nivel' => 4, 'tipo' => 'Casual/Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Sua expressão permanece impassível, ocultando qualquer emoção ou intenção. Você recebe vantagem em testes de Enganação e Persuasão que dependam de manter a compostura ou esconder suas reais motivações.'],
            ['nome' => 'Crítico Aprimorado', 'nivel' => 4, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Seus ataques tanto físicos quanto mágicos agora possuem a margem de crítico naturalmente em 19.'],
            ['nome' => 'Tiro Intimidante', 'nivel' => 4, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Reação', 'alcance' => 'Arma de Fogo', 'duracao' => '1 turno',
                'descricao' => 'Ao acertar, além do dano normal, o alvo deve passar em um teste de Espírito ou ficará amedrontado até o início do seu próximo turno, dando vantagem para quem for realizar um ataque contra esse mesmo alvo.'],
            ['nome' => 'Dois Canos, Dois Alvos', 'nivel' => 4, 'tipo' => 'Ativa', 'requisito' => 'Combate com Duas Armas', 'gasto' => '2PM', 'acao' => 'Movimento', 'alcance' => 'Arma de Fogo (até 4 quadrados)', 'duracao' => 'Imediato',
                'descricao' => 'Você dispara contra dois inimigos distintos em alcance curto. Cada ataque sofre -2 na rolagem, mas o dano é aumentado em +1d6 se ambos forem acertados.'],
            // Nível 5
            ['nome' => 'Mira Letal / Bucaneiro', 'nivel' => 5, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Na Mira', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => 'Arma de Fogo', 'duracao' => 'Imediato',
                'descricao' => 'Antes de atacar, você foca em um ponto vital. Recebe +3 no teste de ataque e, se acertar, o dano é aumentado em +1d8.'],
            ['nome' => 'Ataque Extra', 'nivel' => 5, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Quando realizar a Ação de ataque com a Ação P, pode realizar um segundo ataque com ela.'],
            ['nome' => 'Acerto Consecutivo', 'nivel' => 5, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'A partir do 3º ataque consecutivo que acerte no mesmo combate, você passa a receber um bônus cumulativo de +1d4 de dano a cada novo acerto subsequente. Este bônus é reiniciado caso você erre um ataque ou mude de alvo.'],
            ['nome' => 'Bala Cravada', 'nivel' => 5, 'tipo' => 'Passiva', 'requisito' => 'Tiro Estratégico', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Sempre que você causar um acerto crítico com uma arma de fogo, a munição fica alojada no alvo, reduzindo o deslocamento dele em 50% até que a bala seja removida. A remoção requer uma ação padrão e provoca ataques de oportunidade.'],
            ['nome' => 'Fúria no Gatilho', 'nivel' => 5, 'tipo' => 'Ativa', 'gasto' => '3PM', 'acao' => 'Padrão', 'alcance' => 'Arma de Fogo', 'duracao' => 'Imediato',
                'descricao' => 'Você entra em um ritmo insano de disparos. Realiza um ataque contra cada inimigo no alcance de sua arma de fogo. Cada ataque após o primeiro sofre penalidade cumulativa de -2.'],
            ['nome' => 'Explosão de Pólvora', 'nivel' => 5, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Tiro Explosivo', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Arma de Fogo', 'duracao' => 'Imediato',
                'descricao' => 'Seu tiro causa uma explosão em área; ele e todos adjacentes a seu alvo devem realizar um teste de Agilidade contra sua CD, em caso de falha sofrem +2d6 de dano de fogo.'],
            // Nível 6
            ['nome' => 'Trapacear a Morte (Valdas)', 'nivel' => 6, 'tipo' => 'Passiva', 'gasto' => '1 dado de risco', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Uso (uma vez por descanso longo)',
                'descricao' => 'Você já esteve cara a cara com a morte mais vezes do que gostaria de admitir. Quando seus PVs chegarem a 0, você pode rolar um Dado de Risco. Você recupera PVs iguais ao resultado e permanece consciente, evitando o desmaio.'],
            ['nome' => 'Chuva de Balas / Bucaneiro', 'nivel' => 6, 'tipo' => 'Ativa', 'gasto' => '3PM', 'acao' => 'Completa', 'alcance' => 'Arma de Fogo', 'duracao' => 'Uso',
                'notas' => ['Marcado para revisão pelo próprio usuário no documento original ("Revisar").'],
                'descricao' => 'Você dispara uma sequência de tiros rápidos e descontrolados, criando uma zona de supressão em um cone de 6m à sua frente. Todos os inimigos dentro da área devem realizar um teste de Agilidade (CD = 10 + sua Precisão); em caso de falha, recebem metade do dano da arma e sofrem desvantagem em seus próximos ataques até o final do próximo turno. Para cada disparo além do primeiro realizado nesta ação, você recebe -1 na sua Precisão por disparo até o final do seu próximo turno (representando o recuo e a perda de foco). Efeitos que aumentem sua cadência de tiro também aumentam proporcionalmente a penalidade acumulada. O limite de disparos é igual à quantidade de balas que tiver em sua(s) arma(s).'],
            ['nome' => 'Última Bala', 'nivel' => 6, 'tipo' => 'Ativa', 'gasto' => '1 Dado de Risco', 'acao' => 'Padrão', 'alcance' => 'Arma de Fogo', 'duracao' => 'Imediato',
                'descricao' => 'Quando restar apenas uma munição na arma, você pode declarar este ataque. Ele causa o dobro do dano se acertar, mas caso erre, sua arma emperra e você perde 3PM ou 5PV.'],
            // Nível 7
            ['nome' => 'Mais Habilidoso 2', 'nivel' => 7, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Mais Habilidoso 1', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Acerto e CD das Habilidades, assim somando +4 nas Rolagens e na Dificuldade proposta.'],
            ['nome' => 'Mão Relâmpago / Bucaneiro', 'nivel' => 7, 'tipo' => 'Passiva', 'requisito' => 'Recarga Rápida e Saque Rápido', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você domina a recarga e o saque rápido. Pode sacar ou recarregar uma arma de fogo como ação livre uma vez por combate.'],
            ['nome' => 'Dedo Rápido', 'nivel' => 7, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Arma de fogo', 'duracao' => 'O tempo todo',
                'notas' => ['Variante alternativa deixada solta no documento original, sem indicação clara de como se combina com a regra principal: "Ou// gasta metade da ação de mov para atirar."'],
                'descricao' => 'Você é o gatilho mais rápido das redondezas; caso ataque com a ação de movimento, pode atacar novamente com ela.'],
            ['nome' => 'Evasão', 'nivel' => 7, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Esquiva', 'gasto' => '2PM', 'acao' => 'Reação', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'notas' => ['Marcado para revisão pelo próprio usuário no documento original ("Revisar").'],
                'descricao' => 'Seus reflexos aprimorados permitem não apenas evitar o pior de um ataque, mas também posicionar-se rapidamente. Ao ativar esta habilidade, você reduz o dano do ataque pela metade e pode se deslocar até metade do seu deslocamento. Este movimento não provoca ataques de oportunidade.'],
            ['nome' => 'Disparo Imparável', 'nivel' => 7, 'tipo' => 'Ativa', 'gasto' => '4PM', 'acao' => 'Completa', 'alcance' => 'Arma de fogo', 'duracao' => 'Uso (uma vez por descanso longo)',
                'descricao' => 'Um tiro carregado com toda sua precisão e técnica. Ignora metade da armadura do alvo e causa +1d8 dados de dano. Se o alvo for reduzido a 0PV com esse ataque, você pode realizar outro disparo contra um inimigo a até 9m sem gastar ação.'],
            // Nível 8 (branch: Bucaneiro)
            ['nome' => 'Munição Melhorada', 'nivel' => 8, 'tipo' => 'Passiva / Acampamento', 'gasto' => 'Nulo', 'acao' => 'Acampamento', 'alcance' => 'Pessoal', 'duracao' => 'Um dia',
                'descricao' => 'Você melhora 5 munições para o próximo dia. Essas munições se tornam munição +1.'],
            ['nome' => 'Além do Alcance', 'nivel' => 8, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Se seu alvo estiver no alcance extra da arma, o disparo não será com desvantagem.'],
            ['nome' => 'Sem Respirar', 'nivel' => 8, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Movimento', 'alcance' => 'Pessoal', 'duracao' => '5 turnos',
                'descricao' => 'Durante esses turnos você prende a respiração, melhorando suas chances de acerto, ganha bônus de +2 para acerto.'],
            // Nível 8 (branch: Detonador -- documento original termina aqui)
            ['nome' => 'Acidentes de Trabalho', 'nivel' => 8, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Você tem resistência a dano de fogo graças às inúmeras vezes que já se explodiu criando algo novo.'],
        ];
    }

    // ── Psiônico ─────────────────────────────────────────────────────────────

    private function seedPsionico(Criador $criador, Modulo $classes, Modulo $habilidades, \Illuminate\Support\Collection $c, \Illuminate\Support\Collection $h): void
    {
        $ids = $this->seedListaHabilidades($habilidades, $criador, $h, $this->habilidadesPsionico(), 'Psiônico');

        $descricao = <<<'TEXT'
Possuidor de poderes mentais, um telepata.

Maestrias de Defesa: Armaduras Leves.

Habilidades do Psiônico
O Bônus de Acerto é igual à sua Espírito + Habilidades.
CD das Habilidades: 8 + Espírito + Habilidades.
TEXT;

        $ramificacoes = <<<'TEXT'
O Psiônico possui três Ramificações, sendo elas:

Telecinético (T):
O telecinético domina a arte de mover o mundo com o pensamento. Armas flutuam ao seu redor, projéteis são desviados no ar, e inimigos são arremessados como se fossem meras folhas ao vento.

Tecedor de Ecos (TE):
O tecedor de ecos manipula percepções, criando imagens, sons e presenças ilusórias que confundem, distraem e destroem a lógica dos adversários.

Criador de Memórias (CM):
O criador de memórias é o mais temido entre os psiônicos. Ele caminha pelas mentes como quem percorre corredores familiares, moldando pensamentos, despertando lembranças ocultas ou apagando fragmentos inconvenientes.
TEXT;

        $this->itemClasse($classes, $criador, $c, 'Psiônico', [
            'Pontos de Vida' => '2d3',
            'Pontos de Mana' => '6 por Nível.',
            'Habilidades' => $ids,
            'Perícias' => 'Acrobacia, Arcanismo, Enganação, Furtividade, Intimidação, Intuição, Investigação, Medicina, Percepção, Persuasão.',
            'Treinamento' => self::TABELA_TREINAMENTO_GENERICA,
            'Estudo' => self::TABELA_ESTUDO_GENERICA,
            'Ramificações' => $ramificacoes,
            'Atributo' => null,
            'Maestrias de Ataques' => [1 => 2, 2 => 0, 3 => 1, 4 => 0, 5 => 2, 6 => 0, 7 => 1, 8 => 3],
        ], $descricao, 'Espírito', 2);
    }

    private function habilidadesPsionico(): array
    {
        return [
            // habilidade restrita de ramificação (só a Telecinético tem uma restrita
            // dedicada no documento original; Tecedor de Ecos e Criador de Memórias
            // não têm nenhuma restrita listada)
            ['nome' => 'Dominação Total / T', 'nivel' => null, 'tipo' => 'Restrita', 'gasto' => '3PM', 'acao' => 'Completa', 'alcance' => 'Curto', 'duracao' => '7 Turnos',
                'descricao' => 'Você assume controle total da mente de uma criatura. Enquanto durar, você decide suas ações (exceto auto aniquilação). O alvo pode tentar resistir novamente ao fim de cada turno.'],
            // Nível 1
            ['nome' => 'Resistência em Espírito', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Resistência do Atributo Espírito, assim somando +2 nas Rolagens.'],
            ['nome' => 'Resistência em Precisão', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Resistência do Atributo Precisão, assim somando +2 nas Rolagens.'],
            ['nome' => 'Habilidades Aprimoradas', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Acerto e CD das Habilidades, assim somando +2 nas Rolagens e na dificuldade proposta.'],
            ['nome' => 'Arremesso de Objetos / T', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo | 1PM', 'acao' => 'Padrão', 'alcance' => 'Médio | Curto', 'duracao' => 'Uso',
                'descricao' => 'Você pode levitar e arremessar objetos pequenos, causando 2d4 de dano por objeto. Caso arremesse um objeto médio, o dano passa para 2d6, custando 1PM por objeto.'],
            ['nome' => 'Levitar Objetos / T', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo | 1PM | 2PM', 'acao' => 'Padrão', 'alcance' => 'Longo | Médio | Curto', 'duracao' => 'Uso',
                'descricao' => 'Você pode levantar, mover ou puxar objetos com sua mente. O custo varia conforme peso e precisão exigida, permitindo desde ações simples até manobras delicadas.'],
            ['nome' => 'Detectar Mentira', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Curto', 'duracao' => 'Uso',
                'descricao' => 'Você percebe inconsistências mentais. Ao tentar descobrir mentiras, você tem vantagem nos testes de Intuição.'],
            ['nome' => 'Força Invisível / T', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você recebe +2 em testes envolvendo Força ou manobras feitas por telecinese (empurrar, puxar, desarmar, derrubar). Objetos arremessados por você causam +1d4 de dano adicional.'],
            ['nome' => 'Telepatia', 'nivel' => 1, 'tipo' => 'Ativa / Casual', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => 'Médio', 'duracao' => '1h',
                'descricao' => 'Você envia mensagens mentais curtas para um aliado. O alvo entende perfeitamente, mas não pode responder.'],
            ['nome' => 'Ilusão Mental / TE', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Reação', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Você cria uma imagem ilusória em sua mente e na do inimigo. O próximo ataque contra você é feito com desvantagem.'],
            ['nome' => 'Ataque Psíquico', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Médio', 'duracao' => 'Uso',
                'descricao' => 'Você ataca os pontos fracos da mente do alvo. Ele sofre desvantagem no próximo ataque.'],
            ['nome' => 'Perturbar Mentes / CM', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Movimento', 'alcance' => 'Médio', 'duracao' => 'Uso',
                'descricao' => 'Você distorce pensamentos sutis. Recebe +3 em testes de Enganação ou Persuasão até o fim do turno.'],
            // Nível 2
            ['nome' => 'Intuição Avançada', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Você possui um sexto sentido apurado que sempre o auxilia. Recebe +3 em testes de Intuição e Percepção.'],
            ['nome' => 'Barreira Invisível / T', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => '3 quadrados', 'duracao' => 'Uso',
                'descricao' => 'Você cria uma barreira de força telecinética invisível, capaz de bloquear a passagem de inimigos e projéteis. A barreira forma uma linha reta de até 3 quadrados. PV da barreira: (2 × seu nível) + Espírito.'],
            ['nome' => 'Vozes da Cabeça / CM', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Completa', 'alcance' => 'Médio', 'duracao' => 'Uso',
                'descricao' => 'Você implanta estímulos auditivos falsos na mente do alvo, fazendo-o ouvir sons inexistentes ou ignorar sons reais. O alvo deve realizar um teste de Resistência (Espírito). Em caso de falha, você decide o que ele escuta ou deixa de escutar até o fim do turno.'],
            // Nível 3
            ['nome' => 'Reflexo Distorcido / TE', 'nivel' => 3, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Reação', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Sempre que um inimigo errar um ataque contra você, você pode infligir nele uma confusão mental. Assim, causando desvantagem no seu próximo ataque contra você.'],
            ['nome' => 'Elo Mental', 'nivel' => 3, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Telepatia', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => 'Longo', 'duracao' => '3h',
                'descricao' => 'Você cria um elo telepático com até 2 criaturas voluntárias. Enquanto durar, vocês podem se comunicar mentalmente livremente. Para cada criatura adicional é 1PM.'],
            ['nome' => 'Fragmentar Memória / TE', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Movimento', 'alcance' => 'Médio', 'duracao' => '1 Turno',
                'descricao' => 'O alvo esquece momentaneamente como agir. Ele perde sua Ação de Movimento no próximo turno se falhar em um teste de Resistência (Espírito).'],
            ['nome' => 'Impacto Mental / T', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Médio', 'duracao' => 'Uso',
                'descricao' => 'Você concentra força telecinética em um ponto do corpo do alvo. Se acertar, causa 3d8 de dano e o alvo é empurrado 2 quadrados ou derrubado (sua escolha).'],
            ['nome' => 'Pressão Psíquica', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Médio', 'duracao' => '3 turnos',
                'descricao' => 'A mente do alvo é esmagada por pensamentos invasivos. Ele sofre -2 em Acerto e de CA enquanto durar.'],
            ['nome' => 'Roubar Pensamentos / CM', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Completa', 'alcance' => 'Médio', 'duracao' => 'Uso',
                'descricao' => 'Seus poderes psíquicos se tornam fortes ao ponto de conseguir puxar alguns pensamentos do seu alvo. O alvo realiza um teste de Resistência de Espírito; caso falhe, o alvo tem alguns pensamentos roubados, podendo ser informações importantes ou até mesmo memórias antigas.'],
            ['nome' => 'Força Gravitacional / T', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Médio', 'duracao' => '3 turnos',
                'descricao' => 'Agora você tem a capacidade de aumentar a gravidade para um alvo, podendo derrubá-lo caso falhe em um teste de Resistência de Força.'],
            // Nível 4
            ['nome' => 'Mais Habilidoso 1', 'nivel' => 4, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Habilidades Aprimoradas', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Acerto e CD das Habilidades, assim somando +3 nas Rolagens e na Dificuldade proposta.'],
            ['nome' => 'Resistência Treinada', 'nivel' => 4, 'tipo' => 'Passiva', 'requisito' => 'Alguma Habilidade de Resistência', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você melhora o Bônus nos testes de Resistência, assim somando +3 nas Rolagens.'],
            ['nome' => 'Mente Afiada', 'nivel' => 4, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Seus ataques e habilidades psíquicas recebem +2 na CD.'],
            ['nome' => 'Dominar Emoções', 'nivel' => 4, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Curto', 'duracao' => '3 turnos | 10 min (fora de combate)',
                'descricao' => 'Você altera o estado emocional do alvo. Escolha Medo, Confusão ou Fascinação. O alvo deve passar em um teste de Resistência (Espírito) ou sofre o efeito escolhido.'],
            ['nome' => 'Controle de Pensamentos / CM', 'nivel' => 4, 'tipo' => 'Ativa', 'requisito' => 'Vozes da Cabeça', 'gasto' => '2PM', 'acao' => 'Completa', 'alcance' => 'Médio', 'duracao' => 'Uso',
                'descricao' => 'Com sua influência na mente das pessoas aumentando, você ganha a capacidade de fazer com que um alvo escute coisas que não escutou, podendo manipular o que o alvo escuta ou deixa de escutar.'],
            ['nome' => 'Espelho da Alma', 'nivel' => 4, 'tipo' => 'Ativa', 'gasto' => '3PM', 'acao' => 'Reação', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Quando você for alvo de uma habilidade mental, pode refletir o efeito para o conjurador original, que deve realizar o teste de Resistência no seu lugar.'],
            ['nome' => 'Descarga Cerebral / T', 'nivel' => 4, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Médio', 'duracao' => '3 Turnos',
                'descricao' => 'Sua influência sobre o cérebro dos outros aumenta ao ponto de poder causar descargas elétricas nos neurônios, podendo travar os movimentos do seu alvo. O alvo deve realizar um teste de Espírito ou não conseguirá se movimentar.'],
            // Nível 5
            ['nome' => 'Ataque Extra', 'nivel' => 5, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Quando realizar a Ação de ataque com a Ação P, pode realizar um segundo ataque com ela.'],
            ['nome' => 'Colapso Mental', 'nivel' => 5, 'tipo' => 'Ativa', 'gasto' => '3PM', 'acao' => 'Padrão', 'alcance' => 'Médio', 'duracao' => 'Uso',
                'descricao' => 'Você causa um colapso na mente do alvo. Ele sofre 3d10 + Espírito de dano psíquico e fica atordoado por 1 turno se falhar na Resistência.'],
            ['nome' => 'Mente Coletiva', 'nivel' => 5, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Médio', 'duracao' => '10 Turnos',
                'descricao' => 'Todos os aliados que estiverem conectados mentalmente com você recebem +2 em Acerto e têm vantagem em testes mentais.'],
            // Nível 6
            ['nome' => 'Reescrever Identidade / CM', 'nivel' => 6, 'tipo' => 'Ativa', 'gasto' => '4PM', 'acao' => 'Completa', 'alcance' => 'Curto', 'duracao' => '4 Turnos',
                'descricao' => 'Você reescreve memórias centrais do alvo temporariamente. Ele passa a tratá-lo como um aliado confiável e sofre desvantagem para atacá-lo. Ao fim dos turnos, percebe que algo está errado.'],
            // Nível 7
            ['nome' => 'Mais Habilidoso 2', 'nivel' => 7, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Mais Habilidoso 1', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Acerto e CD das Habilidades, assim somando +4 nas Rolagens e na Dificuldade proposta.'],
        ];
    }

    // ── Necromante ───────────────────────────────────────────────────────────

    private function seedNecromante(Criador $criador, Modulo $classes, Modulo $habilidades, \Illuminate\Support\Collection $c, \Illuminate\Support\Collection $h): void
    {
        $ids = $this->seedListaHabilidades($habilidades, $criador, $h, $this->habilidadesNecromante(), 'Necromante');

        $descricao = <<<'TEXT'
O Necromante é o estudioso do proibido, o mensageiro do véu e o manipulador das forças que residem entre a vida e a morte.
Ele enxerga beleza na escuridão, lógica no fim e poder onde outros só vêem medo. Não teme o silêncio das tumbas nem os sussurros dos espíritos, são sua companhia, sua força e seu propósito.
O Necromante não é um vilão por essência, mas alguém que compreende que a força mais antiga do mundo pode ser dominada, moldada e utilizada como qualquer outra.

Maestrias de Defesa: Armaduras Leves.

Habilidades do Necromante: suas habilidades trabalham em torno de magias e rituais antigos que foram esquecidos ou proibidos pela humanidade. Acerto das habilidades: seu Espírito + Habilidades. CD das Habilidades do Necromante: 8 + Espírito + Habilidades.

Conjuração do Necromante: o Necromante possui o conhecimento de magias que normalmente não são usadas. Lista de Magias: 2º Nível + Espírito. Magias a custo zero: 2 no Nível 1. Bônus e CDs: bônus das magias +2, CD das magias 10 + Espírito + Habilidades.
TEXT;

        $ramificacoes = <<<'TEXT'
O Necromante possui três Ramificações, sendo elas:

Senhor dos Túmulos (ST):
O senhor dos túmulos domina as artes clássicas de necromancia: controlar ossos, erguer cadáveres e comandar legiões de mortos-vivos.

Lâmina Amaldiçoada (LA):
A lâmina amaldiçoada é o necromante que escolheu lutar na linha de frente, canalizando maldições e energia sombria diretamente através de sua arma e de seu próprio corpo.

Pactuado (P):
O pactuado se entrega a acordos com espíritos antigos, entidades sombrias, mortos ilustres e criaturas do abismo que oferecem poder em troca de favores, ecos de alma ou fragmentos de existência.
TEXT;

        $this->itemClasse($classes, $criador, $c, 'Necromante', [
            'Pontos de Vida' => '1d4',
            'Pontos de Mana' => '7 por Nível.',
            'Habilidades' => $ids,
            'Perícias' => 'Arcanismo, Enganação, Furtividade, História, Intimidação, Intuição, Investigação, Ocultismo, Percepção, Religião.',
            'Treinamento' => self::TABELA_TREINAMENTO_GENERICA,
            'Estudo' => self::TABELA_ESTUDO_GENERICA,
            'Ramificações' => $ramificacoes,
            'Atributo' => null,
            'Maestrias de Ataques' => [1 => 2, 2 => 0, 3 => 1, 4 => 0, 5 => 2, 6 => 0, 7 => 1, 8 => 3],
        ], $descricao, 'Espírito', 2);
    }

    private function habilidadesNecromante(): array
    {
        return [
            // habilidades restritas de ramificação
            ['nome' => 'Trono de Ossos / ST', 'nivel' => null, 'tipo' => 'Restrita', 'gasto' => 'Nulo', 'acao' => 'Padrão', 'alcance' => 'Pessoal', 'duracao' => '10 Turnos',
                'descricao' => 'Você assume o ápice do domínio necromântico. Assim, você desbloqueia a capacidade de comandar o dobro da sua capacidade de servos. Além disso, seus servos têm suas capacidades melhoradas, tendo dano adicional de 1d10 necrótico e +5 em seus testes gerais.'],
            ['nome' => 'Avatar da Carnificina / LA', 'nivel' => null, 'tipo' => 'Restrita', 'gasto' => '3PM', 'acao' => 'Padrão', 'alcance' => 'Pessoal', 'duracao' => '5 Turnos',
                'descricao' => 'Enquanto durar, sempre que causar dano, você ganha PVs temporários iguais ao seu dano necrótico e ignora resistência a dano físico e necrótico. Máximo de cura igual a nível × Espírito.'],
            ['nome' => 'Invocação Maior / P (versão escalável)', 'nivel' => null, 'tipo' => 'Restrita', 'gasto' => '3PM', 'acao' => 'Padrão', 'alcance' => 'Médio', 'duracao' => 'Até morrer',
                'notas' => ['O documento original lista duas versões desta habilidade, uma logo após a outra, com uma nota do autor entre elas propondo a segunda como alternativa ("Eu acharia mais interessante os demônios que forem evocar terem os atributos fixos e não escaláveis com ele, e os demônios seriam mais fortes porém com a chance de perder o controle") -- ambas as versões foram mantidas aqui, distinguidas pelo nome.'],
                'descricao' => 'Você invoca uma entidade demoníaca maior. Ela possui PV iguais ao dobro do seu nível + Espírito, causando 2d12 de dano. Você deve realizar um teste de Ocultismo para manter a criatura sob seu controle (DT 20).'],
            ['nome' => 'Invocação Maior / P (versão de atributos fixos)', 'nivel' => null, 'tipo' => 'Restrita', 'gasto' => 'Nulo', 'acao' => 'Padrão', 'alcance' => 'Médio', 'duracao' => 'Até morrer',
                'notas' => ['Versão alternativa proposta pelo próprio autor logo após a primeira "Invocação Maior" -- ver nota naquela entrada.'],
                'descricao' => 'Você invoca uma entidade demoníaca maior. Ela possui PV 40, CA 18, causando 2d12+5 de dano, bônus no acerto +8. Você deve realizar um teste de Ocultismo para manter a criatura sob seu controle (DT 20).'],
            // Nível 1
            ['nome' => 'Armadura Sombria', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => 'Pessoal', 'duracao' => '5 Turnos',
                'descricao' => 'Você se envolve em um manto de trevas, se tornando um com as sombras. Assim, ganha mais 2 de CA.'],
            ['nome' => 'Correntes Infernais / P', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => 'Médio', 'duracao' => '3 turnos',
                'descricao' => 'Correntes demoníacas emergem do chão e prendem o alvo; caso o alvo seja um demônio que o conjurador já teve controle, ele volta sob controle se falhar no teste. Teste de Força ou Agilidade -- Falha: fica preso, não podendo se mover. Sucesso: movimento reduzido pela metade.'],
            ['nome' => 'Essência Profana', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Sua conexão com a morte fortalece sua resistência. Você recebe +2 em testes contra efeitos negativos (debuffs como venenos, lentidão, fraqueza).'],
            ['nome' => 'Fratura Espectral', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => 'Médio', 'duracao' => '3 Turnos',
                'descricao' => 'Dispara uma energia espectral que atinge os ossos do inimigo, debilitando seus movimentos. Reduz o movimento do alvo pela metade.'],
            ['nome' => 'Resistência em Espírito', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Resistência do Atributo Espírito, assim somando +2 nas Rolagens.'],
            ['nome' => 'Resistência em Vigor', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Resistência do Atributo Vigor, assim somando +2 nas Rolagens.'],
            ['nome' => 'Habilidades Aprimoradas', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Acerto e CD das Habilidades, assim somando +2 nas Rolagens e na dificuldade proposta.'],
            ['nome' => 'Pacto Profano / P', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você firma um pacto com uma entidade demoníaca. Sempre que gastar PM, recebe +1 em CD de Habilidades até o final do turno.'],
            ['nome' => 'Lâmina Profanada / LA', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Seus ataques corpo a corpo causam +1d4 de dano necrótico. Uma vez por turno, você pode converter todo o dano da arma em dano necrótico.'],
            ['nome' => 'Levantar os Mortos', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Curto', 'duracao' => '24 horas',
                'descricao' => "Você levanta um morto-vivo, transformando-o em um zumbi ou esqueleto humanoide de tamanho médio. Quando o tempo estiver para acabar, pode ser usado 1PM por morto-vivo para mantê-lo em pé. A quantidade máxima de mortos sob seu comando ao mesmo tempo é igual a seu nível.\n\nEsqueletos -- Atributos: Força 1, Agilidade 2, Espírito -1, Vigor 0, Precisão -1. PVs: 5 + Nível × Espírito. CA: 8. Dano: 1d4+2. Acerto: 2 + Espírito.\n\nZumbis -- Atributos: Força 2, Agilidade 1, Espírito -1, Vigor 1, Precisão -1. PVs: 10 + Nível × Espírito. CA: 10. Dano: 1d6+2. Acerto: 2 + Espírito."],
            ['nome' => 'Invocação Menor / P', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => 'Curto', 'duracao' => '12 horas',
                'descricao' => 'Você rasga uma pequena fenda e invoca uma criatura infernal menor (como um Diabrete, Cão Infernal jovem, ou outra coisa). PV: 11. CA: 13. Bônus no Ataque: +4. Dano: 1d6 (alcance curto) / 1d8 (alcance corporal) +2 (dano de Fogo ou Necrótico). Controle: teste de Ocultismo (CD 10) para manter o controle; a criatura perde o controle se o conjurador ficar inconsciente, e caso fique fora de controle ataca a criatura mais próxima. A quantidade máxima é igual à metade do gasto máximo de mana por turno, arredondado para baixo.'],
            ['nome' => 'Roubo de Vida', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Reação', 'alcance' => 'Curto', 'duracao' => '24h',
                'descricao' => 'Você tem a capacidade de roubar vida de um alvo que morrer. Quando este alvo morre a um alcance curto, você rouba 1d6 de PVs temporários.'],
            ['nome' => 'Selo de Ossos', 'nivel' => 1, 'tipo' => 'Magia / Ativa', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => 'Médio', 'duracao' => '2 Turnos',
                'descricao' => 'Ossos surgem do chão para imobilizar inimigos próximos. O alvo deve realizar um teste de Força; caso falhe, ficará imobilizado por 2 turnos, não podendo andar.'],
            ['nome' => 'Fumaça Negra', 'nivel' => 1, 'tipo' => 'Magia / Ativa', 'gasto' => '1PM', 'acao' => 'Movimento', 'alcance' => 'Curto', 'duracao' => '5 turnos',
                'descricao' => 'Invoca uma névoa negra espessa em uma área de 5x5. Além disso, qualquer dano necrótico tem um bônus de +2 de dano/acerto.'],
            ['nome' => 'Toque da Morte', 'nivel' => 1, 'tipo' => 'Magia / Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Corpo a corpo', 'duracao' => 'Uso',
                'descricao' => 'Seu toque canaliza energia necromântica pura. Se acertar, causa 3d10 + Espírito de dano.'],
            ['nome' => 'Visão Infernal', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM | 2PM', 'acao' => 'Movimento | Livre', 'alcance' => 'Pessoal', 'duracao' => '10 Turnos',
                'descricao' => 'Seus olhos brilham em um tom amarelado, tornando-o capaz de enxergar através de magias que dificultem a visão (ex.: Fumaça Negra).'],
            // "Tomos Antigos" (Nível 1, todos os campos em branco no documento
            // original) foi pulada -- rascunho inacabado, mesma decisão já aplicada
            // às demais classes.
            // Nível 2
            ['nome' => 'Conjurador Iniciante', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Quando usar habilidades do tipo magia, seu Bônus de acerto e CD aumentam em +1.'],
            ['nome' => 'Saber Profano', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você carrega fragmentos de conhecimento proibido que marcaram sua mente. Esse saber se manifesta de forma instintiva, permitindo reconhecer e compreender símbolos, rituais e energias arcanas com familiaridade inquietante. Você recebe +3 em testes de Ocultismo e Arcanismo.'],
            ['nome' => 'Morto de Fome', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Seu paladar não é exigente. Sendo assim, você se torna capaz de ingerir alimentos podres ou envenenados (ex.: carne podre) sem penalidades, sendo considerado uma alimentação revigorante, fornecendo +1d4 PVs durante o descanso.'],
            ['nome' => 'Comando dos Mortos / ST', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você consegue comandar 2 mortos-vivos sem custo de mana para mantê-los, mas qualquer morto-vivo adicional tem o custo normal. Mortos-vivos sob seu comando recebem +1 em Acerto e Defesa.'],
            ['nome' => 'Alcance do Defunto / ST', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Variável', 'alcance' => 'Médio', 'duracao' => 'Variável',
                'descricao' => 'Você tem a capacidade de usar suas magias através de seus servos, tendo as mesmas características da magia escolhida.'],
            ['nome' => 'Corpo Resistente / LA', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha mais 1d4 de vida por nível.'],
            ['nome' => 'Sacrifício Profano / P', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Você sacrifica um de seus servos para receber pontos de vida temporários iguais aos PVs que ele possuía.'],
            ['nome' => 'Devorar Alma / P', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Reação', 'alcance' => 'Curto', 'duracao' => 'Uso',
                'descricao' => 'Quando uma criatura morre, você absorve parte de sua essência recuperando 1d8 PV e 1d4 PM temporário.'],
            ['nome' => 'Reconstrução da Carne', 'nivel' => 2, 'tipo' => 'Magia | Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Toque', 'duracao' => 'Uso',
                'descricao' => 'Você possui a capacidade de reviver mortos, mas não é o melhor em manter pessoas vivas. Assim, você aprende a suturar/cicatrizar rapidamente os ferimentos do seu alvo, mas tendo riscos no processo. Sendo assim, role 1d12: caso tire 1 ou 2, você causa sangramento no seu alvo (1d4 por 3 turnos); caso tire qualquer outro valor, você cura o número do dado + Espírito.'],
            ['nome' => 'Falar com os Mortos', 'nivel' => 2, 'tipo' => 'Magia / Ativa', 'gasto' => '2PM', 'acao' => 'Completa', 'alcance' => 'Curto', 'duracao' => '3 perguntas',
                'descricao' => 'Você ganha a capacidade de reviver temporariamente um cadáver para poder realizar três perguntas quaisquer. Assim, deve realizar um teste de habilidade, caso tenha sucesso (CD 15 para cadáveres frescos e CD 18 para cadáveres antigos).'],
            ['nome' => 'Sem Força', 'nivel' => 2, 'tipo' => 'Magia / Ativa', 'gasto' => '2PM', 'acao' => 'Movimento', 'alcance' => 'Médio', 'duracao' => '5 turnos',
                'notas' => ['Nome marcado como "(Rever nome)" pelo próprio autor no documento original.'],
                'descricao' => 'Você ganha a capacidade de enfraquecer os seus inimigos. Assim, se acertar, os próximos ataques do seu inimigo têm o dano reduzido em 1d10 + seu Espírito.'],
            ['nome' => 'Amaldiçoar / LA', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Movimento', 'alcance' => 'Visão', 'duracao' => '5 turnos',
                'descricao' => 'Você amaldiçoa um alvo, causando +1d6 de dano nele durante a duração.'],
            ['nome' => 'Escudo Arcano', 'nivel' => 2, 'tipo' => 'Magia / Ativa', 'gasto' => '1PM', 'acao' => 'Reação', 'alcance' => 'Pessoal', 'duracao' => 'Instantâneo',
                'descricao' => 'Ergue um escudo arcano em volta de si, aumentando sua CA em 3.'],
            ['nome' => 'Entrar nas Sombras', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Movimento', 'alcance' => 'Curto', 'duracao' => 'Indefinida',
                'descricao' => 'Você possui a capacidade de entrar nas sombras de qualquer um e de qualquer coisa, podendo ficar oculto nelas, mas só podendo atacar assim que sair.'],
            ['nome' => 'Esquiva Sombria', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Reação', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Conjura uma cópia sombria sua na hora do ataque. Quem for realizar um ataque contra você deve rolar 1d6: caso caia um número par, ele acerta a sombra; caso caia um número ímpar, ele acerta o alvo certo.'],
            ['nome' => 'Explosão de Peste / P', 'nivel' => 2, 'tipo' => 'Magia / Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Médio', 'duracao' => '3 Turnos',
                'descricao' => 'Lança uma esfera de energia pútrida que explode em uma área de 3x3 metros. Criaturas na área sofrem 3d6 de dano necrótico. O local fica contaminado: qualquer inimigo que terminar o turno dentro da área sofre 2d6 e deve repetir o teste de Vigor, em caso de sucesso sofre metade.'],
            ['nome' => 'Servo Macabro / ST', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => 'Curto', 'duracao' => '1PM por dia',
                'descricao' => 'Você anima restos menores (ossos ou carne morta), criando um servo macabro. Ele ocupa um espaço adjacente e pode realizar ações simples (atacar, bloquear passagem, carregar objetos). Status: PVs: Nível + Espírito. Dano: 1d4 + Espírito.'],
            ['nome' => 'Mão Infernal / P', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Médio', 'duracao' => '1 Turno',
                'descricao' => 'Uma mão demoníaca emerge do chão esmagando o alvo: causa 3d6 de dano necrótico; teste de resistência do alvo, caso falhe é agarrado ou pode ser movido até 3 quadrados; em sucesso sofre metade do dano e evita a condição.'],
            // "Invocação de Diabrete" (Nível 2, todos os campos em branco no
            // documento original) foi pulada -- rascunho inacabado, mesma decisão já
            // aplicada às demais classes.
            // Nível 3
            ['nome' => 'Trapacear a Morte', 'nivel' => 3, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Até ser usada',
                'descricao' => 'Seu corpo está mais próximo de um morto do que vivo. Assim, mesmo que chegue a 0 PVs, você mantém a consciência, conseguindo resistir. A cada turno recebe 1d6 de dano, e +1 dado por turno que passar; em caso de falha nos testes contra a morte ou fim da vida, negativa se transforma em um morto-vivo, em caso de sucesso nos testes retorna consciente com 1 PV.'],
            ['nome' => 'Rastro de Sangue / P', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Médio - 2x2', 'duracao' => '5 Turnos',
                'descricao' => 'Quanto mais sangue cai, mais forte você fica. Sendo assim, você se aproveita do sangue derramado no campo de batalha, tornando-o em espinhos. Escolha 4 áreas para criar espinhos de sangue, onde quem pisar sofre 3d4 de dano.'],
            ['nome' => 'Corte Vampírico / LA', 'nivel' => 3, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Roubo de Vida', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Corpo a corpo', 'duracao' => 'Uso',
                'descricao' => 'Faça um ataque corpo a corpo. Se acertar, causa o dano normal + 1 dado adicional de dano da arma e ganha PVs temporários iguais ao dano causado.'],
            ['nome' => 'Silêncio', 'nivel' => 3, 'tipo' => 'Magia / Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Curto', 'duracao' => '5 Turnos',
                'notas' => ['Marcado como "-> modificar" pelo próprio autor no documento original.'],
                'descricao' => 'Realiza um grito que causa silêncio imediato dentro da área; desse modo, nenhum som pode ser proferido no seu entorno durante a duração.'],
            ['nome' => 'Sentidos do Defunto / ST', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => null, 'duracao' => '10 Turnos',
                'descricao' => 'Você consegue ver, ouvir, falar e cheirar através de seus mortos-vivos.'],
            ['nome' => 'Aura Sepulcral / ST', 'nivel' => 3, 'tipo' => 'Magia / Ativa', 'gasto' => '2PM', 'acao' => 'Movimento', 'alcance' => 'Pessoal (3x3)', 'duracao' => '5 turnos',
                'descricao' => 'Você emana uma aura fúnebre. Inimigos na área sofrem -2 em testes de resistência e recebem 1d6 de dano necrótico no início do turno; mortos-vivos recebem +2 no acerto. Esse efeito não pode ser acumulado com a mesma habilidade.'],
            ['nome' => 'Invocação / P (PV 20)', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Curto', 'duracao' => '12 horas',
                'notas' => ['O documento original lista duas habilidades chamadas "Invocação / P" no Nível 3, com estatísticas diferentes (uma logo depois de "Aura Sepulcral", outra depois de "Pacto"). Ambas foram mantidas aqui, distinguidas pelos PVs.'],
                'descricao' => 'Você rasga uma fenda e invoca uma criatura infernal média. PV: 20. CA: 16. Acerto: +6. Dano: 1d8 (alcance curto) / 1d12 (alcance corporal) +3 (dano de Fogo ou Necrótico). Controle: teste de Ocultismo (CD 15) para manter o controle; a criatura perde o controle se o conjurador ficar inconsciente, e caso fique fora de controle ataca a criatura mais próxima.'],
            ['nome' => 'Explosão Cadavérica / ST', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Adjacente', 'duracao' => 'Uso',
                'descricao' => 'Você faz um morto-vivo sob seu controle explodir em energia necromântica. Criaturas adjacentes devem fazer um teste de Agilidade. Quem falhar sofre 3d8 + Espírito de dano necrótico, quem passa sofre metade.'],
            ['nome' => 'Transferir Dano', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Reação', 'alcance' => 'Longo', 'duracao' => 'Uso',
                'descricao' => 'Sempre que sofrer dano você pode transferi-lo para um de seus servos.'],
            ['nome' => 'Forma Demoníaca / P', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Movimento', 'alcance' => 'Pessoal', 'duracao' => '10 turnos',
                'descricao' => 'Você assume uma aparência demoníaca. Enquanto estiver transformado, recebe: Vitalidade Abissal (PV temporários iguais a 1d10 + seu Nível); Presença Aterrorizante (uma vez por turno, ao acertar um ataque físico ou mágico em uma criatura, pode forçá-la a um teste de Resistência de Espírito contra a CD do Necromante -- se falhar, fica amedrontada até o final do seu próximo turno, e a criatura amedrontada não pode ir em direção a quem a amedrontou); Mente Corrompida (você se torna imune à condição amedrontada enquanto a forma durar).'],
            ['nome' => 'Pacto / P', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => 'Variável', 'acao' => 'Movimento', 'alcance' => 'Corporal', 'duracao' => 'Indefinida',
                'descricao' => 'Sela um pacto com qualquer entidade que aceite, onde ambas as partes devem cumprir a sua parte, senão sofrem as consequências ditas no pacto.'],
            ['nome' => 'Invocação / P (PV 15)', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Curto', 'duracao' => '12 horas',
                'notas' => ['Ver nota em "Invocação / P (PV 20)" sobre a duplicação desta habilidade no documento original.'],
                'descricao' => 'Você rasga uma fenda e invoca uma criatura infernal média. PV: 15. CA: 14. Acerto: +5. Dano: 1d8 (alcance curto) / 1d12 (alcance corporal) +3 (dano de Fogo ou Necrótico). Controle: teste de Ocultismo (CD 15) para manter o controle; a criatura perde o controle se o conjurador ficar inconsciente, e caso fique fora de controle ataca a criatura mais próxima.'],
            ['nome' => 'Desintegração Necrótica', 'nivel' => 3, 'tipo' => 'Magia / Ativa', 'gasto' => '3PM', 'acao' => 'Padrão', 'alcance' => 'Médio', 'duracao' => 'Uso',
                'descricao' => 'Libera um raio de energia necrótica pura que desintegra parte da matéria, causando 4d8 de dano necrótico; o inimigo deve fazer um teste de Vigor, se passar toma metade.'],
            // Nível 4
            ['nome' => 'Mais Habilidoso 1', 'nivel' => 4, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Habilidades Aprimoradas', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Acerto e CD das Habilidades, assim somando +3 nas Rolagens e na Dificuldade proposta.'],
            ['nome' => 'Resistência Treinada', 'nivel' => 4, 'tipo' => 'Passiva', 'requisito' => 'Alguma Habilidade de Resistência', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você melhora o Bônus nos testes de Resistência, assim somando +3 nas Rolagens.'],
            ['nome' => 'Crítico Aprimorado', 'nivel' => 4, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Seus ataques tanto físicos quanto mágicos agora possuem a margem de crítico naturalmente em 19.'],
            ['nome' => 'Força do Defunto / ST', 'nivel' => 4, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Seus mortos-vivos ganham mais vitalidade. Assim, são capazes de portar escudos e armaduras médias. Além disso, seu bônus de acerto aumenta em +1. Mantém todas as penalidades da armadura que estiverem utilizando.'],
            ['nome' => 'Mais Servos', 'nivel' => 4, 'tipo' => 'Casual / Ativa', 'gasto' => '1PM por servo', 'acao' => 'Completa', 'alcance' => 'Pessoal', 'duracao' => '24h',
                'descricao' => 'Uma vez por dia, você pode gastar PMs para poder ter mais criaturas ao seu comando. Para cada criatura deve gastar 1PM, além do custo normal para convocá-la.'],
            ['nome' => 'Possessão de Cadáver', 'nivel' => 4, 'tipo' => 'Magia / Ativa', 'gasto' => '2PM', 'acao' => 'Completa', 'alcance' => 'Pessoal', 'duracao' => '1h por PM adicional',
                'descricao' => 'Você está mais próximo dos mortos do que dos vivos, sendo assim, você consegue colocar sua mente nos cadáveres, podendo controlá-los normalmente, mas seu corpo principal fica à mercê. Metade de qualquer dano que tomar será transferida para o seu corpo.'],
            ['nome' => 'Apodrecimento', 'nivel' => 4, 'tipo' => 'Magia / Ativa', 'gasto' => '2PM', 'acao' => 'Movimento', 'alcance' => 'Médio', 'duracao' => '5 Turnos',
                'descricao' => 'Você lança uma esfera de energia corrosiva, consumindo a vitalidade do alvo continuamente. A cada turno o valor do dano aumenta, iniciando em 1d6 e somando +1d6 por turno. O alvo, após sofrer o dano, pode realizar um teste de resistência de Vigor a cada turno para tentar parar o efeito de apodrecimento.'],
            ['nome' => 'Caveira Espectral', 'nivel' => 4, 'tipo' => 'Magia / Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Médio', 'duracao' => '5 Turnos',
                'descricao' => 'Você convoca caveiras espectrais que perseguem seu alvo durante a duração. A cada turno, elas atacam o alvo, causando 2d6 de dano individualmente. O acerto é seu Espírito + seu bônus de acerto. As caveiras podem ser destruídas por ataques.'],
            ['nome' => 'Fenda dos Mortos / ST', 'nivel' => 4, 'tipo' => 'Magia / Ativa', 'gasto' => '3PM', 'acao' => 'Padrão', 'alcance' => 'Médio', 'duracao' => '5 turnos',
                'descricao' => 'Você abre uma fenda necromântica no solo, de tamanho 5x1. Mãos espectrais emergem da abertura, tentando agarrar aqueles que se aproximam. Qualquer inimigo que entrar ou iniciar o turno na área deve realizar um teste de Agilidade: falha = fica preso (movimento 0); sucesso = terreno difícil. Enquanto estiver preso, o alvo sofre 1d8 de dano necrótico por turno. O alvo pode tentar se soltar com uma ação padrão realizando um teste de Força ou Agilidade.'],
            // Nível 5
            ['nome' => 'Ataque Extra', 'nivel' => 5, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Quando realizar a Ação de ataque com a Ação P, pode realizar um segundo ataque com ela.'],
            ['nome' => 'Guardar nas Sombras', 'nivel' => 5, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Entrar nas Sombras', 'gasto' => '1PM | 2PM', 'acao' => 'Padrão | Movimento', 'alcance' => 'Sua sombra', 'duracao' => 'Constante',
                'descricao' => 'Sua sombra se torna um espaço quase infinito de escuridão. Assim, você possui a capacidade de guardar coisas dentro dela, seja seus servos ou itens. Entretanto, você deve possuir força o suficiente para conseguir carregar esse peso adicional, caso contrário deverá gastar PMs para conseguir carregar.'],
            ['nome' => 'Remodelação de Corpos / ST', 'nivel' => 5, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Reconstrução de Corpos', 'gasto' => 'Variável', 'acao' => 'Completa', 'alcance' => 'Adjacente', 'duracao' => 'Variável',
                'notas' => ['O requisito no documento original diz "Reconstrução de Corpos", mas a habilidade equivalente do Nível 2 se chama "Reconstrução da Carne" -- mantido literal, provável inconsistência do próprio documento.'],
                'descricao' => 'Seus mortos-vivos são como blocos que você pode montar e desmontar. Assim, você consegue unir partes de diferentes cadáveres em seus servos, podendo tornar seus corpos mais fortes (+bônus de acerto), aumentar suas pernas (+movimento) ou até mesmo seu tamanho (+PVs).'],
            ['nome' => 'Ainda Vivo / ST', 'nivel' => 5, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Reação', 'alcance' => 'Visão', 'duracao' => 'Constante',
                'descricao' => 'Sempre que um morto-vivo sob seu controle for destruído, você pode gastar 1PM para criar um esqueleto menor no lugar, com PV iguais à metade do seu nível.'],
            ['nome' => 'Marca Infernal / P', 'nivel' => 5, 'tipo' => 'Ativa', 'gasto' => '3PM', 'acao' => 'Padrão', 'alcance' => 'Curto', 'duracao' => '5 turnos',
                'descricao' => 'Você marca uma criatura com um selo demoníaco. Sempre que ela sofrer dano, recebe +2d6 de dano adicional. Caso a criatura marcada não morra até o final dos 5 turnos, você tem desvantagem em todos os seus ataques por 2 turnos.'],
            ['nome' => 'Vermes de Sangue', 'nivel' => 5, 'tipo' => 'Ativa', 'gasto' => '2PM por verme', 'acao' => 'Movimento', 'alcance' => 'Médio', 'duracao' => '5 Turnos',
                'descricao' => 'Você consegue lançar vermes que sugam a vitalidade do alvo para você. Cada verme causa 1d4 de dano, e todo dano causado você recupera de PVs. Vermes podem ser removidos com ação de movimento.'],
            ['nome' => 'Chamado do Além', 'nivel' => 5, 'tipo' => 'Magia / Ativa', 'gasto' => '3PM', 'acao' => 'Padrão', 'alcance' => 'Médio', 'duracao' => 'Instantâneo',
                'descricao' => 'Você convoca espíritos vingativos que atravessam o campo de batalha. Todos os inimigos em uma linha de até 6 quadrados sofrem 4d10 + Espírito de dano necrótico. Caso passem em um teste de Agilidade, levam metade do dano.'],
            // Nível 6
            ['nome' => 'Executor do Além / LA', 'nivel' => 6, 'tipo' => 'Ativa', 'gasto' => '3PM', 'acao' => 'Completa', 'alcance' => 'Corpo a corpo', 'duracao' => 'Uso',
                'descricao' => 'Você desfere um golpe devastador imbuído com forças do além. Se acertar, causa duas vezes o dano da arma + 1d10 de dano necrótico. Se o alvo cair a 0 PV, você pode revivê-lo sem custo de mana.'],
            // Nível 7
            ['nome' => 'Mais Habilidoso 2', 'nivel' => 7, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Mais Habilidoso 1', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Acerto e CD das Habilidades, assim somando +4 nas Rolagens e na Dificuldade proposta.'],
            ['nome' => 'Legião dos Condenados / ST', 'nivel' => 7, 'tipo' => 'Ativa', 'gasto' => '3PM', 'acao' => 'Padrão', 'alcance' => 'Médio', 'duracao' => '24 horas',
                'descricao' => 'Você anima até 3 cadáveres simultaneamente, ignorando o limite normal. Esses mortos-vivos recebem PV adicionais iguais ao seu Espírito e causam +1d6 de dano necrótico adicional.'],
            // Nível 8
            ['nome' => 'Ainda Vivos / ST', 'nivel' => 8, 'tipo' => 'Ativa', 'requisito' => 'Levantar os Mortos', 'gasto' => 'Variável', 'acao' => 'Padrão', 'alcance' => 'Curto', 'duracao' => '24h',
                'descricao' => 'Seu domínio sobre os mortos está no ápice, conseguindo reanimar cadáveres com suas habilidades em vida. Assim, caso reanime um cadáver de um kriger, você tem a capacidade de utilizar esse morto-vivo com suas habilidades em vida.'],
        ];
    }

    // ── Druida ───────────────────────────────────────────────────────────────

    private function seedDruida(Criador $criador, Modulo $classes, Modulo $habilidades, \Illuminate\Support\Collection $c, \Illuminate\Support\Collection $h): void
    {
        $ids = $this->seedListaHabilidades($habilidades, $criador, $h, $this->habilidadesDruida(), 'Druida');

        $descricao = <<<'TEXT'
O Druida é o guardião vivo do equilíbrio, a ponte entre o selvagem e o sagrado, entre a terra antiga e o presente em mudança.
Ele carrega em seu espírito a respiração das árvores, a força silenciosa das raízes, o canto dos rios e o rugido distante das feras.
Seja caminhando como eremita, protegendo florestas esquecidas ou guiando tribos e viajantes, o Druida nunca está sozinho.
O mundo natural é seu aliado: a tempestade lhe responde, a terra lhe protege, os animais o reconhecem.

Maestrias de Defesa: Armaduras Leves e Escudos.
TEXT;

        $ramificacoes = <<<'TEXT'
O Druida possui três Ramificações, sendo elas:

Alma Animal (AA):
O Druida da Alma Animal abandona gradualmente as limitações humanas e se entrega ao espírito das feras, assim se transformando em uma.

Governante da Natureza (GN):
O Governante da Natureza não comanda apenas animais ou plantas, ele domina o próprio pulso do mundo. Seu poder vem das forças que moldam continentes: tempestades que rugem, ventos que rasgam montanhas, chuvas que alimentam civilizações e relâmpagos que desafiam deuses.

Guia das Estrelas (GE):
O Guia das Estrelas olha além da floresta, além da terra, além do próprio mundo. Ele enxerga nos céus um mapa de poder: constelações vivas, espíritos celestes e caminhos arcanos que conectam o natural ao cósmico.
TEXT;

        $this->itemClasse($classes, $criador, $c, 'Druida', [
            'Pontos de Vida' => '2d3',
            'Pontos de Mana' => '6 por Nível.',
            'Habilidades' => $ids,
            'Perícias' => 'Furtividade, Intuição, Lidar com Animais, Medicina, Montaria, Natureza, Ocultismo, Percepção, Religião, Sobrevivência.',
            'Treinamento' => self::TABELA_TREINAMENTO_GENERICA,
            'Estudo' => self::TABELA_ESTUDO_GENERICA,
            'Ramificações' => $ramificacoes,
            'Atributo' => null,
            'Maestrias de Ataques' => [1 => 2, 2 => 0, 3 => 1, 4 => 0, 5 => 2, 6 => 0, 7 => 1, 8 => 3],
        ], $descricao, 'Espírito', 2);
    }

    private function habilidadesDruida(): array
    {
        return [
            // Habilidade "Irrestrita" de ramificação (Governante da Natureza). O
            // documento original a repete integralmente duas vezes (uma junto à
            // introdução da ramificação, outra no fim do Nível 8) -- tratada aqui
            // como uma única habilidade. O próprio documento a rotula "Irrestrita"
            // (não "Restrita"), apesar de aparecer junto à descrição de uma
            // ramificação específica -- mantido literal, possível inconsistência do
            // documento original.
            ['nome' => 'Colapso da Gênese Primordial / GN', 'nivel' => null, 'tipo' => 'Ativa / Irrestrita', 'gasto' => 'Alto (canalização de 1 turno para acumular a mana necessária)', 'acao' => 'Completa', 'alcance' => 'Extenso (50 quadrados) / Área de 12 quadrados de raio', 'duracao' => 'Instantânea (impacto) / efeitos de terreno por 1 cena',
                'notas' => ['Rotulada "Irrestrita" no documento original, não "Restrita", apesar de descrita junto à ramificação Governante da Natureza -- mantido literal.'],
                'descricao' => "Você abre um rasgo na realidade para que as forças brutas da criação retornem ao mundo. O caos que se segue depende do elemento que você decide desestabilizar. Ao conjurar esta habilidade, escolha um dos Três Pilares do Colapso. Todos na área devem realizar um teste de Vigor ou Agilidade (o que for maior) contra a sua CD de Druida:\n\n1. Colapso Magnético (O Vácuo): a gravidade e o magnetismo se anulam. Criaturas de armadura de metal ou marcadas com polos sofrem 10d10 de dano de força. Todos os objetos e criaturas na área são puxados para o centro e esmagados uns contra os outros; a área torna-se um Ponto Zero, onde ninguém consegue voar ou usar teleporte por 1 dia.\n\n2. Colapso Tectônico (A Fenda): a terra se liquefaz e explode em lava e pedras, causando 8d10 de dano de impacto/fogo. O solo racha permanentemente -- criaturas que falharem no teste caem em fendas de 10 metros de profundidade, e a área torna-se Terreno Intransitável (exige escalada).\n\n3. Colapso Atmosférico (A Supercélula): a pressão do ar cai a zero e relâmpagos negros descem do céu, causando 8d10 de dano elétrico/trovão. Todos na área ficam Surdos e Cegos permanentemente (até serem curados por magia de nível alto); o oxigênio é drenado, e criaturas que precisam respirar começam a sufocar imediatamente se permanecerem na área."],
            // Nível 1
            ['nome' => 'Afinidade Natural', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você está em sintonia com o ambiente natural. Recebe +2 em testes de Natureza e Sobrevivência e pode identificar plantas, animais e fenômenos naturais comuns sem teste.'],
            ['nome' => 'Sentir Vida', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => '5 quadrados', 'duracao' => 'Constante',
                'notas' => ['Comentário do revisor no documento original: "Uma habilidade muito forte para nível 1 e uma área muito grande, tu basicamente com essa habilidade torna percepção inútil para notar criaturas."'],
                'descricao' => 'Você percebe a presença de criaturas vivas próximas, mesmo ocultas por vegetação, neblina ou escuridão natural (não atravessa paredes sólidas).'],
            ['nome' => 'Forma Selvagem Aprimorada / AA', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Sua Forma Selvagem concede +1d6 de dano nos ataques e deslocamento +2 quadrados.'],
            ['nome' => 'Afinidade Elemental / GN', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Seus ataques elementais causam +1d4 de dano.'],
            ['nome' => 'Mapa Celeste / GE', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você pode consultar as estrelas para receber vantagem em uma rolagem por descanso.'],
            ['nome' => 'Forma Selvagem (Base)', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Pessoal', 'duracao' => '5 turnos',
                'notas' => ['Comentário do revisor no documento original: "Acho que ganha bem pouco PV temporário."'],
                'descricao' => 'Você se transforma em um animal médio (lobo, urso, pantera). PV temporários: 2 × seu nível. Usa CA própria ou da forma (a maior). Não pode lançar magias, mas pode manter efeitos ativos.'],
            ['nome' => 'Raízes Enlaçantes', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => 'Médio', 'duracao' => '2 turnos',
                'descricao' => 'Raízes emergem do solo tentando prender uma criatura. O alvo deve passar em um teste de Agilidade ou ficará imobilizado. Em caso de sucesso, o movimento é reduzido pela metade.'],
            ['nome' => 'Pele de Casca', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Movimento', 'alcance' => 'Pessoal', 'duracao' => '5 turnos',
                'descricao' => 'Sua pele assume aspecto de madeira e folhas. Você recebe +2 de CA enquanto durar.'],
            ['nome' => 'Comunicação com Animais', 'nivel' => 1, 'tipo' => 'Ativa / Casual', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => 'Curto', 'duracao' => '10 minutos',
                'descricao' => 'Você pode se comunicar com animais, entendendo emoções simples, intenções e perigos próximos.'],
            // Nível 2
            ['nome' => 'Olho do Clima', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Regional', 'duracao' => 'Constante',
                'descricao' => 'Você sente mudanças climáticas iminentes e nunca é pego de surpresa por fenômenos naturais.'],
            ['nome' => 'Passos Silvestres', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ignora terreno difícil natural e recebe +2 em Furtividade enquanto estiver em ambientes naturais.'],
            ['nome' => 'Toque Revigorante', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Toque', 'duracao' => 'Uso',
                'descricao' => 'Energia vital flui de suas mãos. O alvo recupera 1d8 + Espírito PV. Se usado fora de combate, cura o valor máximo.'],
            ['nome' => 'Espinhos do Solo', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Movimento', 'alcance' => 'Médio', 'duracao' => '3 turnos',
                'descricao' => 'O terreno em uma área de 3x3 torna-se difícil. Inimigos que se moverem pela área sofrem 1d4 de dano perfurante por quadrado.'],
            // Nível 3
            ['nome' => 'Instinto Predador / AA', 'nivel' => 3, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Enquanto transformado, você tem vantagem em ataques contra alvos feridos.'],
            ['nome' => 'Névoa Curativa', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => '3x3', 'duracao' => '3 turnos',
                'descricao' => 'Uma névoa suave cobre a área. Aliados recuperam 1d6 + Espírito PVs no início de seus turnos enquanto permanecerem na área.'],
            ['nome' => 'Chamado da Matilha', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Médio', 'duracao' => 'Cena',
                'notas' => ['Comentário do revisor no documento original, posicionado imediatamente antes desta habilidade: "22 de cura média se usado fora de combate em área por 2PM." O conteúdo do comentário parece se referir a uma habilidade de cura em área (possivelmente Névoa Curativa, listada logo acima) e não bate exatamente com o efeito desta habilidade -- mantido aqui por ser a posição literal do comentário no documento original.'],
                'descricao' => 'Você convoca 2 animais espirituais menores que flanqueiam inimigos. Eles não causam dano direto, mas concedem vantagem ao primeiro ataque aliado contra o alvo por turno.'],
            ['nome' => 'Ira do Clima / GN', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Área 3x3', 'duracao' => 'Uso',
                'notas' => ['Comentário do revisor no documento original: "Faltou um teste de resistência."'],
                'descricao' => 'Causa 3d8 de dano elemental e reduz o deslocamento em 2 quadrados.'],
            ['nome' => 'Raio Astral / GE', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Área 3x3', 'duracao' => 'Uso',
                'notas' => ['Comentário do revisor no documento original: "Faltou colocar o teste de resistência."'],
                'descricao' => 'Você realiza um ataque com raios solares, causando 3d10 de dano radiante em uma área 3x3.'],
            ['nome' => 'Escudo de Lâminas Defletidas', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '3PM', 'acao' => 'Reação', 'alcance' => 'Pessoal', 'duracao' => '1 Rodada',
                'descricao' => 'O Druida cria um campo que torna armas de metal inúteis contra ele. Você inverte a polaridade ao seu redor instantaneamente. Qualquer ataque feito com armas de metal contra você recebe uma penalidade de -5 no acerto. Se o ataque errar por causa disso, você pode gastar +1 PM para desarmar o oponente, fazendo a arma voar 3 quadrados para longe.'],
            // Nível 4
            ['nome' => 'Mais Habilidoso 1', 'nivel' => 4, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Habilidades Aprimoradas', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Acerto e CD das Habilidades, assim somando +3 nas Rolagens e na Dificuldade proposta.'],
            ['nome' => 'Resistência Treinada', 'nivel' => 4, 'tipo' => 'Passiva', 'requisito' => 'Alguma Habilidade de Resistência', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você melhora o Bônus nos testes de Resistência, assim somando +3 nas Rolagens.'],
            ['nome' => 'Corpo da Fera / AA', 'nivel' => 4, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Enquanto em Forma Selvagem, reduz todo dano físico em 1d10.'],
            ['nome' => 'Campo Tempestuoso / GN', 'nivel' => 4, 'tipo' => 'Ativa', 'gasto' => '3PM', 'acao' => 'Padrão', 'alcance' => 'Médio', 'duracao' => '5 Turnos',
                'notas' => ['Comentário do revisor no documento original: "como assim, bem confusa a descrição da habilidade."'],
                'descricao' => 'Terreno em 5 quadrados causa 1d6 de dano elemental por turno a inimigos.'],
            // Nível 5
            ['nome' => 'Ataque Extra', 'nivel' => 5, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Quando realizar a Ação de ataque com a Ação P, pode realizar um segundo ataque com ela.'],
            ['nome' => 'Cura Natural Avançada', 'nivel' => 5, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Sempre que curar um aliado, ele recebe PV temporários iguais ao seu Espírito (não acumulam).'],
            ['nome' => 'Caminho Estelar / GE', 'nivel' => 5, 'tipo' => 'Ativa', 'gasto' => '3PM', 'acao' => 'Movimento', 'alcance' => 'Médio', 'duracao' => '3 Turnos',
                'descricao' => 'Você enxerga um caminho no meio do campo de batalha. Assim, você e aliados podem se deslocar sem provocar ataques de oportunidade uma vez por turno.'],
            // Nível 6
            ['nome' => 'Muralha de Cipós', 'nivel' => 6, 'tipo' => 'Ativa', 'gasto' => '3PM', 'acao' => 'Padrão', 'alcance' => 'Médio', 'duracao' => '5 turnos',
                'descricao' => 'Você cria uma barreira viva de 5 quadrados em linha, bloqueando visão e movimento. Criaturas que tentarem atravessar sofrem 2d6 de dano e ficam enredadas.'],
            // Nível 7
            ['nome' => 'Mais Habilidoso 2', 'nivel' => 7, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Mais Habilidoso 1', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Acerto e CD das Habilidades, assim somando +4 nas Rolagens e na Dificuldade proposta.'],
            // Nível 8
            ['nome' => 'Singularidade de Ferro', 'nivel' => 8, 'tipo' => 'Ativa (Magia)', 'gasto' => '4PM', 'acao' => 'Padrão', 'alcance' => 'Longo (20 quadrados)', 'duracao' => 'Concentração (até 3 turnos)',
                'descricao' => 'O ápice do controle magnético, transformando o solo em uma armadilha mortal. Você magnetiza um ponto no solo, criando um polo Sul artificial de extrema potência. Todas as criaturas com armadura de metal ou marcadas com o polo Norte num raio de 5 quadrados são puxadas para o centro. Alvos no centro ficam Imobilizados e sofrem 4d6 de dano por esmagamento a cada turno enquanto você mantiver a concentração. Sair da área exige um teste de Força (CD de Druida) com desvantagem.'],
        ];
    }

    // ── Alquimista ───────────────────────────────────────────────────────────

    private function seedAlquimista(Criador $criador, Modulo $classes, Modulo $habilidades, \Illuminate\Support\Collection $c, \Illuminate\Support\Collection $h): void
    {
        $ids = $this->seedListaHabilidades($habilidades, $criador, $h, $this->habilidadesAlquimista(), 'Alquimista');

        $descricao = <<<'TEXT'
O Alquimista é o estudioso da transformação, aquele que enxerga nas substâncias do mundo o segredo da criação e da destruição.
Para ele, cada raiz é uma bênção, cada mineral é um enigma e cada reação é um passo rumo ao domínio da própria essência do universo.
Ele manipula frascos, misturas, caldos ferventes, poeiras raras e líquidos brilhantes capazes de mudar destinos.
Seu poder não vem apenas da magia, mas também do conhecimento. É um artesão da ciência oculta, um pesquisador das energias naturais e um criador que domina aquilo que muitos temem manipular.

Maestrias de Defesa: Armaduras Leves.

Habilidades do Alquimista
O Bônus de Acerto é igual à sua Precisão + Habilidades.
CD das Habilidades: 8 + Precisão + Habilidades.

Modificações de GuiMM válidas para mesa de Levan.

Mecânicas base do Alquimista -- Construção de poções: o tempo gasto e a quantidade de recursos dependem da complexidade da receita. O tempo normal que leva uma receita Simples é de uma Ação Completa; esse tempo pode ser reduzido por testes ou Habilidades. Em caso de teste, será feito usando a Perícia Ciência Mágica. Além disso, você possui uma quantidade máxima de poções pré-prontas igual ao seu Nível.
TEXT;

        $ramificacoes = <<<'TEXT'
O Alquimista possui três Ramificações, sendo elas:

Herbalista (H):
O Herbalista é o mestre das plantas vivas, das ervas que curam, dos extratos que fortalecem e dos bálsamos que restauram até o mais exausto guerreiro.

Rúnico (R):
O Alquimista Rúnico enxerga o mundo como um grande equilíbrio, onde tudo que se recebe deve ser devolvido em igual medida. Através de runas antigas e fórmulas místicas, ele realiza trocas equivalentes com o próprio tecido do universo, manipulando a energia e matéria através da Mana.

Toxicólogo (T):
O Toxicólogo é o Alquimista que trilha o caminho mais sombrio: o veneno, a corrosão, as toxinas voláteis e as essências destrutivas. Ele cria poções que queimam, gases que cegam, ácidos que dissolvem armaduras e frascos que explodem em nuvens letais.
TEXT;

        $this->itemClasse($classes, $criador, $c, 'Alquimista', [
            'Pontos de Vida' => '1d4+Vigor',
            'Pontos de Mana' => '7 por Nível.',
            'Habilidades' => $ids,
            'Perícias' => 'Arcanismo, Ciência Mágica, História, Intuição, Investigação, Mecânica, Medicina, Natureza, Ocultismo, Prestidigitação.',
            'Treinamento' => self::TABELA_TREINAMENTO_GENERICA,
            'Estudo' => self::TABELA_ESTUDO_GENERICA,
            'Ramificações' => $ramificacoes,
            'Atributo' => null,
            'Maestrias de Ataques' => [1 => 2, 2 => 0, 3 => 1, 4 => 0, 5 => 2, 6 => 0, 7 => 1, 8 => 2],
        ], $descricao, 'Espírito', 2);
    }

    private function habilidadesAlquimista(): array
    {
        return [
            // habilidades restritas de ramificação
            ['nome' => 'Fonte dos Desejos / Herbalista', 'nivel' => null, 'tipo' => 'Restrita', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => '7 turnos',
                'descricao' => 'Suas poções têm o efeito dobrado em si mesmo e aliados, e agora você consegue empilhar +2 buffs no mesmo aliado ou em si mesmo.'],
            ['nome' => 'Equivalência / Rúnico', 'nivel' => null, 'tipo' => 'Restrita', 'gasto' => '1PM por efeito', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => '5 turnos',
                'descricao' => 'Suas poções agora podem ganhar aumento em um de seus efeitos ou mudança em suas características.'],
            ['nome' => 'Fonte do Desespero / Toxicólogo', 'nivel' => null, 'tipo' => 'Restrita', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => '7 turnos',
                'descricao' => 'Suas poções têm o efeito dobrado em inimigos, se tornando mais mortais e incapacitantes.'],
            // Nível 1
            // "obs1: analisar o nível das skills", "obs2: seria interessante ter um
            // limite de buffs que cada pessoa pode acumular..." e "obs3: fazer algo
            // com runas..." -- notas soltas do autor antes do cabeçalho "Nível 1",
            // não presas a nenhuma habilidade específica -- não transcritas, mesmo
            // tratamento já dado às notas soltas equivalentes de outras classes.
            ['nome' => 'Resistência em Espírito', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Resistência do Atributo Espírito, assim somando +2 nas Rolagens.'],
            ['nome' => 'Resistência em Agilidade', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Resistência do Atributo Agilidade, assim somando +2 nas Rolagens.'],
            ['nome' => 'Habilidades Aprimoradas', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Acerto e CD das Habilidades, assim somando +2 nas Rolagens e na dificuldade proposta.'],
            ['nome' => 'Arremessador de Poções', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'notas' => ['O próprio documento original marca o modificador de acerto como "em análise" ("obs em análise em campo").'],
                'descricao' => 'Você possui a capacidade de lançar suas poções; quando fizer um teste para acertar em alguém, possui o bônus de +1 (+1 + modificador à escolha, não podendo ser Vigor) nele.'],
            ['nome' => 'Estação de Alquimia', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Completa', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'notas' => ['Comentário do revisor no documento original: "Acho essa habilidade bem forte para nível 1, a ideia é interessante."'],
                'descricao' => 'Com sua oficina em mãos, você pode montar uma pequena estação de alquimia para criar e ajustar suas misturas alquímicas aonde você estiver, diminuindo o tempo necessário em um nível de ação (ex.: de 2 Ações Completas para apenas 1, ou de Ação Padrão para Ação de Movimento). A estação é uma bancada improvisada e fixa: para mudá-la de lugar deve gastar uma ação para recolher e se movimentar, para depois fixá-la em outro lugar.'],
            ['nome' => 'Poção Revigorante / H', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Suas receitas de poção restauradoras agora recuperam mais seu Espírito em PVs.'],
            ['nome' => 'Receita Simples: Bálsamos', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => '1 c/ ingredientes', 'acao' => 'Completa', 'alcance' => 'Corporal', 'duracao' => 'Constante',
                'notas' => [
                    'Comentário do revisor no documento original: "Acho essa habilidade fraca, vale a pena pensar que a maioria das habilidades de cura curam 1d8 e usam ação padrão; isso é uma ação completa e precisa de ingredientes, a menos que essa receita não gaste mana, aí tudo bem."',
                    'Comentário de resposta, também no documento original: "Até o momento não gasta, pelo que eu entendi."',
                ],
                'descricao' => 'Você aprende a receita de Bálsamos que curam seus aliados quando toca neles; eles curam 1d4+2 (modificador de Espírito).'],
            ['nome' => 'Receita Simples: Veneno', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => '1PM c/ ingredientes (ervas ou frutas venenosas, consumíveis)', 'acao' => 'Completa', 'alcance' => 'Médio', 'duracao' => '5 Turnos',
                'descricao' => 'Você aprende a receita de Veneno Simples, que causa náuseas em seus inimigos. Quando acertados, é preciso fazer um teste de Vigor no final de cada turno, ou terão -1d4 em seus testes.'],
            ['nome' => 'Veneno Perigoso / T', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Suas receitas de veneno agora causam +1d4 de dano por turno nos alvos.'],
            ['nome' => 'Poção Corrosiva / T', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Completa', 'alcance' => 'Médio', 'duracao' => 'Uso',
                'descricao' => 'Você lança uma poção de ácido corrosivo que explode ao contato, causando 2d4 de dano ácido em um inimigo. O alvo deve passar em um teste de Agilidade ou ficará com -1 de CA até o final do combate. Esse efeito é aplicado somente 1 vez por alvo.'],
            ['nome' => 'Elixir de Vigor Simples / H', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Completa', 'alcance' => 'Corporal', 'duracao' => '10 turnos / 2 minutos',
                'descricao' => 'Você produz um elixir capaz de conceder 10 PVs temporários durante a duração, sendo que, devido ao seu efeito, cada pessoa só consegue utilizar o elixir uma vez por combate.'],
            // Nível 2
            ['nome' => 'Perícia Alquímica', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'notas' => ['Comentário do próprio autor no documento original: "Acho que dá para colocar +3 em Ciência Mágica e outra perícia que faria sentido."'],
                'descricao' => 'Sua experiência com compostos permite identificar e produzir poções com muita habilidade. Você recebe +3 em testes de Ciência Mágica ou Prestidigitação quando o assunto envolve poções.'],
            ['nome' => 'Experimento Pessoal', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Após vários experimentos em si mesmo, você possui resistência a certos efeitos, como envenenamento, náuseas, dentre outros.'],
            ['nome' => 'Elixir de Potência', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Completa', 'alcance' => 'Corporal', 'duracao' => '5 turnos',
                'notas' => ['Comentário do revisor no documento original: "Acho que tudo bem ser 1d6 de dano colateral" (referente ao dano colateral de 2d6 descrito abaixo).'],
                'descricao' => 'Injeta um elixir que fortalece os músculos do alvo. O personagem afetado recebe 1d6 de dano adicional para ataques corpo a corpo durante a duração, porém no final do efeito ele precisa fazer um teste de Vigor e leva 2d6 de dano como efeito colateral, metade caso tenha sucesso.'],
            ['nome' => 'Coquetel de Precisão Simples', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Completa', 'alcance' => 'Corporal', 'duracao' => '5 turnos',
                'descricao' => 'Um composto especial que afia os sentidos e os reflexos de quem ingerir. Concede +2 de Acerto em ataques à distância.'],
            ['nome' => 'Fluido Ácido', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Curto', 'duracao' => '5 turnos',
                'descricao' => 'Você arremessa um fluido de ácido que se espalha no chão, cobrindo um raio de 2x3. Criaturas que entrarem ou terminarem o turno na área sofrem 1d4 de dano ácido e têm seu deslocamento reduzido pela metade até o final do próximo turno.'],
            ['nome' => 'Pele de Ferro Simples', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Toque', 'duracao' => '5 turnos',
                'notas' => ['Comentário do revisor no documento original: "Reduzir dano por 1d10 acho demais, poderia ser resistência fixa, ficaria melhor como 2 ou 3 de dano."'],
                'descricao' => 'Uma poção grossa e metálica reveste o corpo do alvo com uma camada endurecida. Ele recebe +1 de CA e resistência a danos físicos, reduzindo em 1d10.'],
            ['nome' => 'Frasco de Fumaça', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => '3x3', 'duracao' => '3 turnos',
                'descricao' => 'Você condensa vapor dentro de um frasco, pronto para liberá-lo quando preciso, criando uma nuvem de fumaça em uma área 3x3 onde quem está dentro enxerga quem está fora, mas quem está fora não enxerga quem está dentro.'],
            ['nome' => 'Infusão Elemental / R', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => 'Toque', 'duracao' => '3 turnos',
                'descricao' => 'Você infunde uma arma com uma runa de energia (fogo, gelo, eletricidade, etc.). Os ataques com essa arma causam +1d4 de dano elemental adicional; caso o alvo tenha alguma fraqueza ao elemento, o dano é aumentado para 1d6.'],
            // Nível 3
            ['nome' => 'Mistura Rápida', 'nivel' => 3, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você consegue misturar ingredientes rapidamente em combate. Reduz o tempo de preparo de poções simples para uma Ação Padrão, permitindo utilizá-las de forma mais eficiente em batalha.'],
            ['nome' => 'Efeito Prolongado', 'nivel' => 3, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'notas' => ['Comentário do revisor no documento original: "Acho que dá para colocar 2 turnos extras."'],
                'descricao' => 'Após vários experimentos, suas habilidades alquímicas ficam melhores, conseguindo aumentar a duração de poções com efeito contínuo em 1 turno extra.'],
            ['nome' => 'Estoque Melhorado', 'nivel' => 3, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'notas' => ['Comentário do revisor no documento original: "Dobrar poções preparadas acho demais, talvez adicionar mais metade do seu nível seria melhor."'],
                'descricao' => 'Seu estoque agora comporta 2 × seu Nível de poções pré-prontas.'],
            ['nome' => 'Fogo Alquímico', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => '5x5', 'duracao' => '3 turnos',
                'notas' => ['Comentário do revisor no documento original: "Pouco gasto de mana para algo tão bom, teria que ver se não seria 2PM ou até 3; tu basicamente soma +10 de dano para qualquer aliado mágico. Ou dá para colocar essa magia para um nível maior."'],
                'descricao' => 'Você cria um fogo que não queima fisicamente, mas que deixa vulnerável quem estiver nele. Qualquer ser que estiver dentro do fogo sofrerá +3d6 de dano adicional de qualquer fonte mágica/química.'],
            ['nome' => 'Sangue Enfurecido / T', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '3PM', 'acao' => 'Padrão', 'alcance' => 'Corporal', 'duracao' => '3 turnos',
                'descricao' => 'Um elixir que inflama a adrenalina do alvo. Ele recebe +2 em testes de Vigor e Força, podendo continuar lutando mesmo estando com 0 PV se passar num teste de Vigor CD 15 -- quando cair, já terá uma falha.'],
            ['nome' => 'Poção Volátil', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => '6 metros', 'duracao' => '1 turno',
                'descricao' => 'Você lança uma poção instável que explode ao contato, podendo causar 2d6 de dano de fogo em uma área de 2x2.'],
            ['nome' => 'Vapor Protetor', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Reação', 'alcance' => '3x3', 'duracao' => '3 turnos',
                'notas' => ['Comentário do revisor no documento original: "Talvez seria mais interessante dar dificuldade no acerto ou desvantagem no atacante."'],
                'descricao' => 'Libera um vapor denso com compostos alquímicos que reduz o dano de ataques à distância em 1d8 contra os aliados na área.'],
            // Nível 4
            ['nome' => 'Mais Habilidoso 1', 'nivel' => 4, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Habilidades Aprimoradas', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Acerto e CD das Habilidades, assim somando +3 nas Rolagens e na Dificuldade proposta.'],
            ['nome' => 'Resistência Treinada', 'nivel' => 4, 'tipo' => 'Passiva', 'requisito' => 'Alguma Habilidade de Resistência', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você melhora o Bônus nos testes de Resistência, assim somando +3 nas Rolagens.'],
            ['nome' => 'Aroma Tóxico / T', 'nivel' => 4, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Movimento', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você possui um odor forte que é oriundo de suas várias poções e ingredientes. Sempre que desejar, é capaz de direcionar esse aroma para um alvo; se ele falhar em um teste de Vigor, fica com náusea por 3 turnos e sofre 1d6 de dano.'],
            // Nível 5
            ['nome' => 'Ataque Extra', 'nivel' => 5, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Quando realizar a Ação de ataque com a Ação P, pode realizar um segundo ataque com ela.'],
            // Nível 7
            ['nome' => 'Mais Habilidoso 2', 'nivel' => 7, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Mais Habilidoso 1', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Acerto e CD das Habilidades, assim somando +4 nas Rolagens e na Dificuldade proposta.'],
        ];
    }

    // ── Mago ─────────────────────────────────────────────────────────────────

    /**
     * Único caso entre as classes novas em que a mecânica principal (o
     * "Grimório" de feitiços, representados como cartas -- ver descrição da
     * classe) é uma lista de magias por nível de MAGIA, não uma progressão
     * de habilidades por nível de PERSONAGEM. Por decisão já confirmada com
     * o usuário, essas magias vão pro módulo "magias" (Nível/Origem/
     * Componentes/Ação/Alcance/Duração), enquanto as poucas habilidades de
     * classe genéricas do Mago (Conjurador Iniciante, Início do Arcano,
     * etc.) continuam indo pro módulo "habilidades" de sempre.
     */
    private function seedMago(Criador $criador, Modulo $classes, Modulo $habilidades, Modulo $magias, \Illuminate\Support\Collection $c, \Illuminate\Support\Collection $h, \Illuminate\Support\Collection $m): void
    {
        $idsHabilidades = $this->seedListaHabilidades($habilidades, $criador, $h, $this->habilidadesMago(), 'Mago');
        $this->seedListaMagias($magias, $criador, $m, $this->magiasMago());

        $descricao = <<<'TEXT'
Estudioso de livros antigos, possui o conhecimento do arcano e usa magia através dele.

Maestrias de Defesa: Armaduras Leves.

Modificações de GuiMM/GA/ptolotti válidas para mesa de Levan.

Mecânica do Grimório: a mecânica principal envolve as Magias como as páginas do seu Grimório, representadas por Cartas. Durante jornada, todas as magias escritas no grimório estão disponíveis. Durante combate, o mago pode salvar até 2 magias com marca-páginas (que já estarão disponíveis para usar a todo momento); no início de cada turno o mago compra 5 cartas aleatórias de magias. As magias completas do grimório do Mago estão cadastradas no catálogo "magias" deste sistema (Origem "Arcana"); os feitiços marcados como incompletos/rascunho (sem Tipo, Gasto, Ação, Alcance e Descrição preenchidos) no documento original não foram cadastrados.
TEXT;

        $ramificacoes = <<<'TEXT'
O Mago possui três Ramificações, sendo elas:

Teurgo Arcano (T):
O mago que busca o controle absoluto. Para ele, a magia é ciência, estrutura e poder bruto. Nada escapa ao seu domínio: "A magia não é mistério. É matemática. E eu sei calcular melhor que qualquer um." Este caminho representa o mago estudioso, metódico e poderoso. O Teurgo Arcano não negocia com a magia -- ele a comanda. Suas conjurações são precisas, devastadoras e, quando necessário, tecidas com proteções impenetráveis.

Andarilho Mágico (A):
O mago que carrega sua biblioteca na cabeça e o mundo é seu laboratório. Para ele, magia não se aprende apenas em grimórios, ela se respira em ruínas esquecidas, se ouve no vento de planos distantes e se escreve com os próprios pés na estrada: "Não existe fenômeno mágico que não possa ser compreendido e replicado. E eu vou até o fim do mundo para provar isso." Este caminho representa a versatilidade da magia: pela compreensão dos fenômenos mágicos, o andarilho é capaz de recriar o efeito ou criar sua própria versão da magia. O andarilho mágico não replica a magia -- ele a compreende e a convence de se moldar e transformar à sua vontade.

Coração Arcano (C):
O mago que trata a magia como uma entidade viva. Ele não a força, não a estuda friamente, ele dialoga. Suas magias são mais flexíveis, mais "inteligentes", mas também têm vontade própria. "O que é a vida senão a própria magia? Ela está em todo lugar, pulsa, respira, cresce." Este caminho representa o amor pela magia e a dedicação de corpo e alma a todo um sistema vivo e mágico -- o biomágico não evoca magia, mas sim vida: ela a convida e ela sempre responde.
TEXT;

        $this->itemClasse($classes, $criador, $c, 'Mago', [
            'Pontos de Vida' => '1d4',
            'Pontos de Mana' => '7 por Nível.',
            'Habilidades' => $idsHabilidades,
            'Perícias' => 'Arcanismo, Ciência Mágica, Furtividade, História, Investigação, Natureza, Ocultismo, Percepção, Persuasão, Prestidigitação.',
            'Treinamento' => self::TABELA_TREINAMENTO_GENERICA,
            'Estudo' => self::TABELA_ESTUDO_GENERICA,
            'Origem de Magias' => 'Arcana',
            'Ramificações' => $ramificacoes,
            'Atributo' => null,
            'Maestrias de Ataques' => [1 => 1, 2 => 0, 3 => 1, 4 => 0, 5 => 2, 6 => 0, 7 => 1, 8 => 2],
        ], $descricao, 'Espírito', 2);
    }

    private function habilidadesMago(): array
    {
        return [
            // habilidades restritas de ramificação
            ['nome' => 'Além da Matéria / Teurgo Arcano', 'nivel' => null, 'tipo' => 'Restrita', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Visão', 'duracao' => '3 turnos',
                'descricao' => 'Você está totalmente em sintonia com o arcano; transcende a compreensão e todos os cálculos e lógica que eram necessários para realizar os feitiços acabam sendo assimilados como um sentido. Agora suas magias funcionam em um estado mais poderoso: magias de dano têm o adicional de +1d10 de dano por acerto e +1d6 no acerto; magias de "não dano" que antes eram pequenas passam a ser médias, e assim sucessivamente. O bônus aumenta por nível: Nível 5, +2d10 e +1d8; Nível 8, +3d10 e +1d10.'],
            ['nome' => 'Grimório do Andarilho / Andarilho Mágico', 'nivel' => null, 'tipo' => 'Restrita', 'gasto' => 'Nulo', 'acao' => 'Passiva', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Como a busca por aprender novas magias é uma característica constante desses magos, eles notaram que é ineficiente andar com uma biblioteca nas costas e acabam vinculando um grimório a eles. Esse grimório pode receber uma quantidade infinita de magias e anotações (apenas magias, não podendo adicionar habilidades de outras classes nem magias restritas), tendo o dobro de pontos por nível para pegar magias. Como o grimório está vinculado ao mago, quando ele falece o grimório também é destruído; porém, caso o grimório seja destruído, o choque da quebra de conexão é tão alto que o mago acaba perdendo todo seu poder e sua sanidade. O grimório não pode ser destruído por efeitos "naturais" (não molha, nem mofa, nem estraga de forma natural -- deve ser realizado "ataque" por terceiros) e possui a mesma quantidade de vida do mago.'],
            ['nome' => 'Vida que Pulsa / Coração Arcano', 'nivel' => null, 'tipo' => 'Restrita', 'gasto' => 'Nulo', 'acao' => 'Completa', 'alcance' => 'Toque', 'duracao' => 'Concentração',
                'descricao' => "Você transfere sua própria essência vital para dar vida temporária ao que deveria ser inanimado. Pode: dar vida temporária a uma construção, estátua ou objeto de até tamanho Grande (custa de 1 a 3 PV, por tamanho da construção); infundir um cadáver com magia vital, fazendo-o servir como um guardião temporário (custa 3 PV); ou criar uma manifestação de pura magia vital -- um ser feito de luz, planta ou energia que obedece a comandos simples (custa 1 PV). A criatura criada tem estatísticas definidas pelo mestre, dura até o fim da cena ou até ser destruída, e age no seu turno seguindo seus comandos verbais ou mentais.\n\nContrapartida: você perde 1d8 + gasto para dar vida ao inanimado de HP temporário por PM gasto (não pode ser curado até a criatura ser dissipada)."],
            // Nível 1
            // "obs1: analisar", "obs2: balancear" -- notas soltas do autor antes do
            // cabeçalho "Nível 1", não presas a nenhuma habilidade específica -- não
            // transcritas, mesmo tratamento já dado às notas soltas equivalentes de
            // outras classes.
            ['nome' => 'Conjurador Iniciante', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Quando usar habilidades do tipo magia, seu Bônus de acerto e CD aumentam em +1.'],
            ['nome' => 'Início do Arcano', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Permanente',
                'descricao' => 'Adiciona uma página extra no grimório do mago (espaço de magia aleatório).'],
            ['nome' => 'Meditação Arcana', 'nivel' => 1, 'tipo' => 'Magia ritual / Passiva', 'gasto' => 'Nulo', 'acao' => '1h', 'alcance' => 'Pessoal', 'duracao' => 'Imediato',
                'descricao' => 'Você está no início de sua jornada para se tornar um mago, e já sabe como a energia mágica é importante, portanto desenvolveu um círculo mágico que, junto com um método de concentração, permite recuperar até 4PM (1d4) -- desde que se alcance o "modo zen" durante a meditação; qualquer barulho alto ou movimento brusco interfere no processo e obriga a recomeçar.'],
            // Nível 3
            ['nome' => 'Memória Mágica', 'nivel' => 3, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Permanente',
                'descricao' => 'Com o passar do tempo vem a sabedoria e experiência: você deixa de ser um aprendiz de mago e pode começar a andar com suas próprias pernas e seguir seu próprio caminho. Agora você possui mais um marca-página (não é um espaço extra, apenas um espaço de magia aleatória se torna magia fixa).'],
            ['nome' => 'Páginas Mágicas / A', 'nivel' => 3, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Imediato',
                'descricao' => 'Por sempre estar buscando mais magias, parece que nunca há espaço suficiente; então, uma vez por descanso longo, é possível alterar até 3 magias conhecidas.'],
            // Nível 4
            ['nome' => 'Mais Habilidoso 1', 'nivel' => 4, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Habilidades Aprimoradas', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Acerto e CD das Habilidades, assim somando +3 nas Rolagens e na Dificuldade proposta.'],
            ['nome' => 'Resistência Treinada', 'nivel' => 4, 'tipo' => 'Passiva', 'requisito' => 'Alguma Habilidade de Resistência', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você melhora o Bônus nos testes de Resistência, assim somando +3 nas Rolagens.'],
            ['nome' => 'Na Ponta da Língua', 'nivel' => 4, 'tipo' => 'Passiva', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você já conhece suas magias de cabo a rabo, conseguindo acelerar o processo para utilizá-las: pode diminuir a ação necessária para usar determinada magia ao custo de PMs (ex.: Completa -> Padrão -> Movimento -> Reação -> Livre).'],
            // Nível 5
            ['nome' => 'Ataque Extra', 'nivel' => 5, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Quando realizar a Ação de ataque com a Ação P, pode realizar um segundo ataque com ela.'],
            ['nome' => 'Domínio do Arcano', 'nivel' => 5, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Permanente',
                'descricao' => 'Agora sim você pode ser chamado de "Mago"; com toda a experiência obtida em batalhas, a utilização do grimório ficou muito mais fácil, e você consegue excluir magias da seleção -- 1d6 (jogado no início do combate e mantido até o final).'],
            // Nível 7
            ['nome' => 'Mais Habilidoso 2', 'nivel' => 7, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Mais Habilidoso 1', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Acerto e CD das Habilidades, assim somando +4 nas Rolagens e na Dificuldade proposta.'],
            ['nome' => 'Arquimago', 'nivel' => 7, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Permanente',
                'descricao' => 'Agora você chegou a um patamar onde muitos sonham, poucos trilham esse caminho e quase ninguém alcança: é adicionado 2 páginas de magias e 1 marca-página.'],
            // Nível 8
            ['nome' => 'Mundo Arcano', 'nivel' => 8, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Permanente',
                'descricao' => 'Você se depara com o abismo e o abismo tenta lhe consumir, mas você já possui muito conhecimento e entende que isso é apenas o início de algo muito maior. Acaba preenchendo o abismo de energia mágica e conhecimento; quando volta a si, nota que o grimório está emanando muito mais magia que antes -- de todo esse tempo servindo como meio para manifestação de magias, ele já está praticamente lançando magias sozinho. Agora é possível utilizar até 3 magias simultaneamente (não aplicável a magias de concentração).'],
        ];
    }

    /**
     * As magias do grimório do Mago. Origem "Arcana" pra todas, exceto as
     * marcadas "nefasta" no próprio documento original (mantido literal).
     * Sufixos "/T", "/A", "/C" identificam magias associadas a uma
     * Ramificação específica (Teurgo Arcano, Andarilho Mágico, Coração
     * Arcano respectivamente), exatamente como o documento original já as
     * marcava ("- T", "- A", "- C"). Feitiços do documento original com
     * Tipo/Gasto/Ação/Alcance/Descrição todos em branco (rascunho
     * inacabado) NÃO foram cadastrados -- mesma decisão já aplicada às
     * habilidades em branco de outras classes.
     */
    // ── Lutador ──────────────────────────────────────────────────────────────

    private function seedLutador(Criador $criador, Modulo $classes, Modulo $habilidades, \Illuminate\Support\Collection $c, \Illuminate\Support\Collection $h): void
    {
        $ids = $this->seedListaHabilidades($habilidades, $criador, $h, $this->habilidadesLutador(), 'Lutador');

        $descricao = <<<'TEXT'
Mestre na porrada, tanto desarmada como com certas armas.

Maestrias de Defesa: Armaduras Leves.

Habilidades do Lutador
O Bônus de Acerto é igual à sua Força + Habilidades.
CD das Habilidades: 8 + Força + Habilidades.
TEXT;

        $ramificacoes = <<<'TEXT'
O Lutador possui três Ramificações -- Artista Marcial (AM), Punho Elemental (PE) e Mestre do Ki (MK) -- identificadas pelas próprias habilidades e restritas de nível 8 no documento original, que não trazia um texto de introdução em prosa para cada uma (diferente das demais classes).
TEXT;

        $this->itemClasse($classes, $criador, $c, 'Lutador', [
            'Pontos de Vida' => '1d6+1d4+Vigor',
            'Pontos de Mana' => '4 por Nível.',
            'Habilidades' => $ids,
            'Perícias' => 'Acrobacia, Atletismo, Furtividade, Intimidação, Intuição, Medicina, Percepção, Persuasão, Prestidigitação, Sobrevivência.',
            'Treinamento' => self::TABELA_TREINAMENTO_GENERICA,
            'Estudo' => self::TABELA_ESTUDO_GENERICA,
            'Ramificações' => $ramificacoes,
            'Atributo' => null,
            'Maestrias de Ataques' => [1 => 3, 2 => 0, 3 => 1, 4 => 0, 5 => 2, 6 => 0, 7 => 2, 8 => 3],
        ], $descricao, 'Agilidade', 2);
    }

    private function habilidadesLutador(): array
    {
        return [
            // Nível 1
            ['nome' => 'Resistência em Força', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Resistência do Atributo Força, assim somando +2 nas Rolagens.'],
            ['nome' => 'Resistência em Agilidade', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Resistência do Atributo Agilidade, assim somando +2 nas Rolagens.'],
            ['nome' => 'Habilidades Aprimoradas', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Acerto e CD das Habilidades, assim somando +2 nas Rolagens e na Dificuldade proposta.'],
            ['nome' => 'Ataques Desarmados', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Seus Ataques Desarmados agora causam 1d4+Atributo de dano, e são considerados como armas leves.'],
            ['nome' => 'Combate com duas Armas', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nada', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Livre',
                'descricao' => 'Quando estiver utilizando duas Armas pode adicionar o bônus de acerto em ambos os ataques.'],
            ['nome' => 'Rajada de Golpes', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Movimento', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Utilizando sua Ação de Movimento para atacar nesse turno, pode realizar dois ataques em sequência com a mesma ação, descendo a porrada no alvo.'],
            ['nome' => 'Armadura Natural', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Enquanto não estiver vestindo nenhuma armadura, sua CA se torna 10 + Agilidade + Atributo dos Ataques.'],
            ['nome' => 'Desviar Projétil', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Reação', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Quando estiver para ser atingido por um projétil, pode usar seus reflexos para desviá-lo, assim diminuindo o dano em 1d10+Agilidade.'],
            ['nome' => 'Pés Ágeis', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Graças a sua agilidade e treinamento intenso, você consegue se mover mais rapidamente, aumentando seu deslocamento em 1 quadrado.'],
            ['nome' => 'Guarda Alta', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Movimento', 'alcance' => 'Pessoal', 'duracao' => 'Turno',
                'descricao' => 'Usando sua ação de movimento, você assume Guarda Alta; todos os ataques realizados contra você até o início do seu próximo turno serão feitos com desvantagem.'],
            ['nome' => 'Rápido como o Vento', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Você consegue usar a Ação de Disparada como uma ação livre no turno.'],
            ['nome' => 'Incendiar Mãos / PE', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => 'Curto', 'duracao' => '5 Turnos',
                'descricao' => 'Seus ataques agora causam dano de fogo ao invés do padrão, e você pode arremessar socos de fogo a curta distância usando o acerto de habilidades, causando o mesmo dano do soco normal.'],
            ['nome' => 'Rasteira / AM', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Assim que acertar um ataque normal, você faz uma manobra para derrubar o alvo; ele deve fazer um teste de Agilidade para não cair.'],
            ['nome' => 'Ataque Energizado / MK', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Você concentra energia no seu ataque, causando um dano adicional no próximo soco igual a 1d4 de dano de Energia.'],
            // Nível 2
            ['nome' => 'Imobilizador / AM', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Corporal', 'duracao' => 'Constante',
                'descricao' => 'Você é muito bom em combate agarrado, por isso ganha um bônus de +2 nos testes de Atletismo quando for agarrar ou imobilizar um alvo.'],
            ['nome' => 'Concentração Marcial / AM', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '1PM | 2PM', 'acao' => 'Movimento | Livre', 'alcance' => 'Pessoal', 'duracao' => '1 Turno',
                'descricao' => 'Durante o combate você é tomado por um foco; enquanto o turno durar, você tem um bônus de +2 nos acertos.'],
            ['nome' => 'Escudo de Ki / MK', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Reação', 'alcance' => 'Pessoal', 'duracao' => 'Turno',
                'descricao' => 'Utilizando sua capacidade de moldar a Mana, você cria uma barreira em volta da sua pele, aumentando em +2 a sua CA até seu próximo turno.'],
            ['nome' => 'Queda Suave / MK', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Quando estiver caindo de uma altura de até 10 metros, pode usar sua força espiritual para anular qualquer dano de queda.'],
            ['nome' => 'Golpe de Lufada / PE', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Seu próximo ataque com êxito é carregado com os poderes do vento; assim, o alvo deve realizar um teste de Força ou será empurrado em até 3 quadrados.'],
            ['nome' => 'Rajada Flamejante / PE', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Corporal', 'duracao' => 'Uso',
                'descricao' => 'Uma série de fortes socos são desferidos no ar, causando uma combustão e lançando fogo nos seus inimigos numa área de 3 quadrados à sua frente. Quem estiver na área de efeito deve realizar um teste de Agilidade para escapar (em caso de sucesso, levando metade do dano); o dano total é 3d6 de fogo.'],
            // Nível 3
            ['nome' => 'Pés Ágeis 2', 'nivel' => 3, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Pés Ágeis', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Graças a sua agilidade e treinamento intenso, agora consegue se mover mais rapidamente, aumentando seu deslocamento em 2 quadrados.'],
            ['nome' => 'Chicote Elétrico / PE', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Curto', 'duracao' => 'Uso',
                'descricao' => 'Você transforma sua Mana em eletricidade, produzindo um chicote que ataca o alvo causando 2d8 + Atributo de Ataque de dano elétrico; em caso de acerto, o alvo deve fazer um teste de Força, e se falhar pode ser movido na sua direção.'],
            ['nome' => 'Revigorar-se / KI', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => 'Moldável', 'acao' => 'Padrão', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Você usa seus anos de treino para recuperar sua vitalidade através de sua força espiritual, curando 1d4 a cada ponto de mana gasto em PVs; soma também seu atributo de Vigor ao final, apenas uma vez.'],
            ['nome' => 'Impacto Rochoso / PE', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Corporal', 'duracao' => 'Uso',
                'descricao' => 'Você soca o chão causando uma onda de impacto que causa 2d8 + Atributo de Ataque de dano contundente em todos os quadrados adjacentes a você; os alvos devem fazer um teste de Força, em caso de sucesso levando metade do dano.'],
            ['nome' => 'Contrapeso / AM', 'nivel' => 3, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Reação', 'alcance' => 'Corporal', 'duracao' => 'Constante',
                'descricao' => 'Quando errarem um ataque corporal contra você, seus reflexos agem instintivamente, permitindo realizar um ataque normal no alvo como sua reação.'],
            ['nome' => 'Protege-se / AM', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '2PM | 3PM', 'acao' => 'Movimento | Livre', 'alcance' => 'Pessoal', 'duracao' => '3 Turnos',
                'descricao' => 'Seus instintos ficam afiados e seus treinamentos pesados lhe auxiliam a montar uma defesa melhor; durante esses turnos, aumenta sua CA em +3.'],
            ['nome' => 'Disparo de Energia / MK', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '3PM', 'acao' => 'Padrão', 'alcance' => 'Médio', 'duracao' => 'Uso',
                'descricao' => 'Lança uma rajada de energia concentrada que sai de suas mãos como um raio; o alvo recebe 4d6 de dano de energia em caso de acerto.'],
            // Nível 4
            ['nome' => 'Mais Habilidoso 1', 'nivel' => 4, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Habilidades Aprimoradas', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Acerto e CD das Habilidades, assim somando +3 nas Rolagens e na Dificuldade proposta.'],
            ['nome' => 'Resistência Treinada', 'nivel' => 4, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Alguma Habilidade de Resistência', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você melhora o Bônus nos testes de Resistência, assim somando +3 nas Rolagens.'],
            ['nome' => 'Ataque Atordoante / AM', 'nivel' => 4, 'tipo' => 'Ativa', 'gasto' => '3PM', 'acao' => 'Livre', 'alcance' => 'Corporal', 'duracao' => 'Uso',
                'descricao' => 'Você realiza seus ataques e, em caso de acerto, causa Atordoamento no alvo até o início do seu próximo turno.'],
            ['nome' => 'Suplex / AM', 'nivel' => 4, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Completa', 'alcance' => 'Movimento', 'duracao' => 'Uso',
                'descricao' => 'Você avança até um alvo, podendo se deslocar seu movimento normal; ao chegar, realiza uma manobra de Agarrar -- se acertar, o levanta e o joga no chão, derrubando-o e causando 4d6 + sua Força de dano.'],
            ['nome' => 'Prisão de Água / PE', 'nivel' => 4, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Completa', 'alcance' => 'Curto', 'duracao' => 'Mantida',
                'descricao' => 'Você controla uma massa de água que prende um adversário, imobilizando-o; ele deve fazer um teste de Força para escapar. Você pode gastar 1PM no seu turno para manter o efeito por mais um turno.'],
            // Nível 5
            // Três entradas rotuladas apenas "/AM", "/PE" e "/MK" (todos os campos em
            // branco no documento original) foram puladas -- rascunho inacabado,
            // mesma decisão já aplicada às demais classes.
            ['nome' => 'Punhos Melhorados', 'nivel' => 5, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Ataques Desarmados', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Seus Ataques Desarmados agora causam 1d6+Atributo de dano, e são considerados como armas leves.'],
            ['nome' => 'Ataque Extra', 'nivel' => 5, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Quando realizar a Ação de ataque com a Ação P, pode realizar um segundo ataque com a mesma.'],
            // Nível 7
            ['nome' => 'Mais Habilidoso 2', 'nivel' => 7, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Mais Habilidoso 1', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Acerto e CD das Habilidades, assim somando +4 nas Rolagens e na Dificuldade proposta.'],
            // habilidades restritas de ramificação (nível 8)
            ['nome' => 'Ataques Vitais / Artista Marcial', 'nivel' => null, 'tipo' => 'Restrita', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => '1 Turno',
                'descricao' => 'Enfim todos os pontos vitais ficam à mostra de seu inimigo, o momento perfeito para causar o máximo de dano chegou no combate. Durante esse turno, todos os seus ataques se tornam críticos naturais com 16 no dado.'],
            ['nome' => 'Fúria Elemental / Punho Elemental', 'nivel' => null, 'tipo' => 'Restrita', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => '5 turnos',
                'descricao' => 'Você entra em um estado de controle absoluto sobre todos os elementos; mana exala de seu corpo, seus olhos já não têm a mesma cor de antes. Você desperta o máximo do seu poder elemental, podendo transformar dano físico em elemental, ou elemental em físico. Além disso, suas habilidades do Punho Elemental que custam 2 ou mais PM custam 1 a menos.'],
            ['nome' => 'Golpe Divergente / Mestre do Ki', 'nivel' => null, 'tipo' => 'Restrita', 'gasto' => 'Nulo', 'acao' => 'Padrão', 'alcance' => 'Corporal', 'duracao' => 'Uso',
                'descricao' => 'Sua concentração atinge o ápice; durante esse ataque, é como se o tempo parasse para você, realizando uma enxurrada de ataques até o erro (o ataque para assim que não acertar uma única vez o alvo). Cada acerto causa 2d6 de dano (em caso de acerto crítico, apenas esse ataque maximiza), e as 3 primeiras rolagens têm vantagem.'],
        ];
    }

    // ── Ladino ───────────────────────────────────────────────────────────────

    private function seedLadino(Criador $criador, Modulo $classes, Modulo $habilidades, \Illuminate\Support\Collection $c, \Illuminate\Support\Collection $h): void
    {
        $ids = $this->seedListaHabilidades($habilidades, $criador, $h, $this->habilidadesLadino(), 'Ladino');

        $descricao = <<<'TEXT'
Especialista em matar e ser sorrateiro nisso.

Maestrias de Defesa: Armaduras Leves e Escudos.

Habilidades do Ladino
O Bônus de Acerto é igual à sua Agilidade + Habilidades.
CD das Habilidades: 8 + Agilidade + Habilidades.
TEXT;

        $ramificacoes = <<<'TEXT'
O Ladino possui três Ramificações, sendo elas Ladrão (L), Assassino (A) e Andarilho Sombrio (S) -- o documento original não trazia um texto de introdução em prosa para Ladrão nem para Assassino (apenas os cabeçalhos, com a restrita de Assassino logo abaixo); Andarilho Sombrio é descrito como "Foco: Magia sombria e movimentação sobrenatural" e ganha uma seção própria e mais extensa de habilidades, sem níveis de personagem atribuídos (ver habilidadesLadino() -- essas foram cadastradas com nível em branco).
TEXT;

        $this->itemClasse($classes, $criador, $c, 'Ladino', [
            'Pontos de Vida' => '2d4+Vigor',
            'Pontos de Mana' => '5 por Nível.',
            'Habilidades' => $ids,
            'Perícias' => 'Acrobacia, Arcanismo, Enganação, Furtividade, Intimidação, Intuição, Investigação, Percepção, Persuasão, Prestidigitação.',
            'Treinamento' => self::TABELA_TREINAMENTO_GENERICA,
            'Estudo' => self::TABELA_ESTUDO_GENERICA,
            'Ramificações' => $ramificacoes,
            'Atributo' => null,
            'Maestrias de Ataques' => [1 => 3, 2 => 0, 3 => 1, 4 => 0, 5 => 2, 6 => 0, 7 => 2, 8 => 3],
        ], $descricao, 'Agilidade', 2);
    }

    private function habilidadesLadino(): array
    {
        return [
            // habilidade restrita de ramificação (só Assassino tem uma restrita
            // claramente marcada "Tipo: Restrita" no documento original; o
            // cabeçalho "Ladrão" aparece sem nenhuma habilidade embaixo dele --
            // seção incompleta no documento original)
            ['nome' => 'Ataque Fatal / Assassino', 'nivel' => null, 'tipo' => 'Restrita', 'gasto' => 'Nulo', 'acao' => 'Completa', 'alcance' => 'Ataque', 'duracao' => 'Uso',
                'notas' => ['Existe uma habilidade de Nível 3 com o mesmo nome ("Ataque Fatal", ver lá) mas efeito diferente -- mantidas ambas, distinguidas pelo nome.'],
                'descricao' => 'Quando usar o Ataque Furtivo e seus derivados, pode usar de toda sua mortalidade para fazer um ataque; nesse golpe, todos os dados de dano serão maximizados.'],
            // Nível 1
            ['nome' => 'Ataque Furtivo', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Ataque', 'duracao' => 'Constante',
                'descricao' => 'Quando você tiver vantagem ou um aliado adjacente a um alvo, recebe o bônus de Ataque Furtivo, sendo ele +1d6 no dano.'],
            ['nome' => 'Combate com duas Armas', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nada', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Livre',
                'descricao' => 'Quando estiver utilizando duas armas pode adicionar o bônus de dano em ambos os ataques.'],
            ['nome' => 'Escapada Ágil', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Você usa a Ação de Desengajar como uma ação livre.'],
            ['nome' => 'Furtividade Inata', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Você pode usar a Ação de Furtividade como ação livre.'],
            ['nome' => 'Bate Esconde', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Após mostrar as garras, você é acostumado a esconder a mão: não possui desvantagem na rolagem de Furtividade logo após atacar.'],
            ['nome' => 'Preparar Armadilha / A', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Completa', 'alcance' => 'Corporal', 'duracao' => 'Uso',
                'descricao' => 'Monta uma pequena armadilha (1 quadrado) de pressão ou corda. O próximo inimigo que passar no local faz um teste de resistência de Agilidade; se falhar, leva 1d6 de dano e fica impedido por 1 turno ou até gastar a ação para sair.'],
            ['nome' => 'Sexto Sentido / S', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você possui um faro especialmente atento a emboscadas; testes para detectar armadilhas possuem vantagem, e você não pode ser surpreendido.'],
            ['nome' => 'Arrombador Nato / L', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você possui vantagem em testes para destrancar qualquer tipo de fechadura (não se aplica em caso de fechaduras mágicas).'],
            // Nível 2
            ['nome' => 'Mobilidade Ágil', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Você consegue usar a Ação de Disparada como uma ação livre no turno.'],
            ['nome' => 'Fraqueza Encontrada', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Movimento', 'alcance' => 'Longo', 'duracao' => 'Cena',
                'descricao' => 'Analisando o inimigo, você descobre as brechas na sua tática; desse modo pode somar o dano do Ataque Furtivo contra esse oponente mesmo sem cumprir as condições.'],
            ['nome' => 'Molhar Lâmina', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Movimento', 'alcance' => 'Pessoal', 'duracao' => 'Da substância',
                'descricao' => 'A prática leva à perfeição: você consegue aplicar rapidamente qualquer tipo de substância em sua lâmina.'],
            ['nome' => 'Ferramentas Improvisadas / L', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você pode utilizar praticamente qualquer objeto como ferramenta de ladrão, sempre ganhando o bônus de +3 nos testes que a ferramenta proporcionaria.'],
            ['nome' => 'Mão Silenciosa / L', 'nivel' => 2, 'tipo' => 'Ativa / Magia', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => 'Médio', 'duracao' => '5 turnos / 1 min',
                'descricao' => 'Você conjura uma mão mágica invisível a olhos humanos com o intuito de roubar ou se favorecer numa situação; ela pode carregar itens leves e interagir com objetos simples.'],
            ['nome' => 'Causar Ferida / A', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => 'Arma', 'duracao' => '3 Turnos',
                'descricao' => 'Seu próximo ataque com arma causa um leve sangramento no alvo, causando 1d4 de dano por turno (o alvo sofre no início de cada turno); após o primeiro turno, o alvo pode realizar um teste de Vigor para inibir o sangramento no final de seus turnos.'],
            ['nome' => 'Ataque Sombrio / S', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Médio', 'duracao' => 'Uso',
                'descricao' => 'Arremessa uma adaga de trevas na sombra do alvo, que sofre 3d6 de dano necrótico; ele deve realizar um teste de resistência de Espírito para sofrer metade do dano.'],
            // Nível 3
            ['nome' => 'Ataque Fatal', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => 'Ataque', 'duracao' => 'Uso',
                'notas' => ['Existe uma habilidade Restrita da ramificação Assassino com o mesmo nome ("Ataque Fatal / Assassino", ver acima) mas efeito diferente -- mantidas ambas, distinguidas pelo nome.'],
                'descricao' => 'Pode adicionar +1d6 no dano do Ataque Furtivo por ponto de mana gasto.'],
            ['nome' => 'Jogando Sujo', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '1PM/2PM', 'acao' => 'Movimento/Livre', 'alcance' => 'Curto', 'duracao' => 'Uso',
                'descricao' => 'Usando de sua malandragem, você tira a atenção do inimigo jogando sujeira em seus olhos; se ele falhar num teste de Agilidade, terá desvantagem no próximo ataque.'],
            ['nome' => 'Golpe de Sorte', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '3PM', 'acao' => 'Padrão', 'alcance' => 'Da arma', 'duracao' => 'Uso',
                'notas' => ['Existe uma habilidade com o mesmo nome na seção "Andarilho Sombrio" ("Golpe de Sorte / Andarilho Sombrio", ver mais abaixo) mas efeito diferente -- mantidas ambas, distinguidas pelo nome.'],
                'descricao' => 'Seu ataque é carregado de uma sorte que somente um grande salafrário conseguiria reproduzir: você tem vantagem na rolagem, e se acertar, seus dados do Ataque Furtivo são dobrados.'],
            ['nome' => 'Espiado', 'nivel' => 3, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Sempre alerta para possíveis problemas: quando rolar iniciativa, soma +2 no resultado.'],
            ['nome' => 'Mobilidade das Ruas / L', 'nivel' => 3, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Seus tempos de rua permitem que você se locomova nas vielas como ninguém: seu deslocamento de escalada é o mesmo que o normal na cidade.'],
            ['nome' => 'Mãos Ensanguentadas / A', 'nivel' => 3, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => '5 Turnos',
                'descricao' => 'Sempre que matar um inimigo, ganha um bônus temporário de +3 de dano; não é escalonável -- quando matar novamente, a contagem de turnos reseta.'],
            // Nível 4
            ['nome' => 'Esguio', 'nivel' => 4, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Liso como um peixe, os ataques às vezes não o acertam completamente: soma +1 na sua CA.'],
            ['nome' => 'Reflexos', 'nivel' => 4, 'tipo' => 'Mágica/Ativa', 'gasto' => '3PM', 'acao' => 'Movimento', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Cria duas cópias ilusórias suas; quando sofrer um ataque, faça uma rolagem de 1d20 -- caso seja 9 ou mais, o alvo do ataque muda para um dos reflexos, destruindo-o. No próximo ataque, faça a mesma rolagem com o objetivo sendo 11 ou mais.'],
            ['nome' => 'Crítico Aprimorado', 'nivel' => 4, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Seus ataques tanto físicos quanto mágicos agora possuem a margem de crítico naturalmente em 19.'],
            ['nome' => 'Chuva de Adagas', 'nivel' => 4, 'tipo' => 'Ativa', 'gasto' => '3PM', 'acao' => 'Padrão', 'alcance' => 'Curto', 'duracao' => 'Uso',
                'descricao' => 'Lança diversas adagas em até 3 alvos diferentes no alcance; eles devem fazer um teste de resistência de Agilidade, sofrendo 5d4 de dano ou metade em caso de sucesso.'],
            ['nome' => 'Ferida Danosa / A', 'nivel' => 4, 'tipo' => 'Passiva', 'requisito' => 'Causar Ferida', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => '5 Turnos',
                'descricao' => 'Um inimigo atingido por você que teve uma ferida aberta passa a sofrer 1d6 de dano por ela.'],
            // Nível 5
            ['nome' => 'Ataque Extra', 'nivel' => 5, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Quando realizar a Ação de ataque com a Ação P, pode realizar um segundo ataque com ela.'],
            ['nome' => 'Olhos das Sombras / S', 'nivel' => 5, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Sua Sombra é como mais um par de olhos: ganha +1 de CA, e fora de combate +3 de Percepção Passiva.'],
            ['nome' => 'Rolamento / L', 'nivel' => 5, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você pode se mover através de espaços ocupados por inimigos se passar num teste de Acrobacia CD 15.'],
            ['nome' => 'Alvo Debilitado / A', 'nivel' => 5, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Movimento', 'alcance' => null, 'duracao' => 'Constante',
                'descricao' => 'Quando um oponente estiver com menos da metade da vida, você tem a capacidade de direcionar seu ataque para essa ferida, adicionando +1d6 ao dano.'],
            ['nome' => 'Atravessar Sombras / S', 'nivel' => 5, 'tipo' => 'Ativa', 'gasto' => '4PM', 'acao' => 'Movimento', 'alcance' => 'Curto', 'duracao' => 'Uso',
                'descricao' => 'Você se move através das sombras, teleportando-se para um ponto em escuridão ou penumbra dentro do alcance. Se estiver próximo a um inimigo, realize um teste de Furtividade; em caso de sucesso, ele não o percebe.'],
            ['nome' => 'Execução Perfeita', 'nivel' => 5, 'tipo' => 'Ativa', 'gasto' => '3PM', 'acao' => 'Padrão', 'alcance' => null, 'duracao' => 'Imediato',
                'descricao' => 'Se atacar um inimigo que não tenha te percebido, fora de combate, o dano é dobrado e ele perde a chance de reagir no próximo turno.'],
            // Nível 6
            ['nome' => 'Mais Fatal', 'nivel' => 6, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Ataque Fatal', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => null, 'duracao' => 'Imediato',
                'descricao' => 'Sua letalidade fica cada vez maior: agora seu Ataque Fatal tem o dano aumentado para 1d8.'],
            ['nome' => 'Roubo da Sorte / L', 'nivel' => 6, 'tipo' => 'Ativa', 'gasto' => '3PM', 'acao' => 'Padrão', 'alcance' => 'Médio', 'duracao' => 'Uso',
                'descricao' => 'Sua capacidade de roubar é tão grande que sua vontade de possuir algo mais que alguém o faz tomar posse do objeto misteriosamente. O alvo deve falhar num teste de resistência de Espírito; você escolhe qualquer item em posse dele e rola um Dado de Sorte (1d20) -- em caso de 16 ou mais, toma posse dele; caso seja menor, o mestre escolhe o item que você consegue.'],
            ['nome' => 'Ferida Incurável / A', 'nivel' => 6, 'tipo' => 'Passiva', 'requisito' => 'Causar Ferida', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => '5 Turnos',
                'descricao' => 'Um inimigo atingido por você que teve uma ferida aberta agora sofre desvantagem no teste de Vigor para curá-la.'],
            // Nível 7
            ['nome' => 'Elusivo', 'nivel' => 7, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Reação', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Você se torna tão sagaz que raramente alguém encosta a mão em você. Nenhuma jogada de ataque tem vantagem contra você até o início de seu próximo turno, desde que você não esteja incapacitado.'],
            // Nível 8
            ['nome' => 'Ferida Exposta / A', 'nivel' => 8, 'tipo' => 'Passiva', 'requisito' => 'Causar Ferida', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Até o alvo passar no teste',
                'descricao' => 'Um inimigo atingido por você que teve uma ferida aberta também sofre dano da ferida todas as vezes que um aliado seu o atacar. Quando isso acontecer, o alvo tem direito a refazer o teste de Vigor após o dano.'],
            // "Níveis Além" (seção do documento original além do Nível 8, sem
            // level numérico atribuído -- cadastradas aqui com nível em branco;
            // "Corrente de Sangue /A", com Alcance/Duração/Descrição em branco, foi
            // pulada por ser rascunho inacabado)
            ['nome' => 'Mais Fatal 2', 'nivel' => null, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Nível 11 / Mais Fatal', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'notas' => ['Listada no documento original sob "Níveis Além", requerendo Nível 11 -- fora da faixa 1-8 padrão das demais classes.'],
                'descricao' => 'O dano do Ataque Furtivo passa a ser 1d10.'],
            ['nome' => 'Passo Sombrio / S', 'nivel' => null, 'tipo' => 'Magia / Ativa', 'gasto' => '4PM', 'acao' => 'Movimento', 'alcance' => 'Curto', 'duracao' => 'Imediato',
                'notas' => ['Listada no documento original sob "Níveis Além".'],
                'descricao' => 'Você se move através das sombras, teleportando-se para um ponto em escuridão ou penumbra dentro do alcance. Se estiver próximo a um inimigo e tiver êxito em um teste de Furtividade, recebe vantagem no próximo ataque.'],
            ['nome' => 'Fantoche das Sombras / AN (Valdas)', 'nivel' => null, 'tipo' => 'Magia / Ativa', 'requisito' => 'Liberar Sombra', 'gasto' => '4PM', 'acao' => 'Padrão', 'alcance' => 'Corporal', 'duracao' => '5 turnos',
                'notas' => ['Listada no documento original sob "Níveis Além".'],
                'descricao' => 'Sua sombra pode interagir com sombras de outras criaturas. Se sua sombra estiver adjacente à sombra de outra criatura, você pode usar sua ação padrão para imobilizá-la; o alvo deve falhar num teste de Espírito contra o seu.'],
            // Seção "Andarilho Sombrio" (Foco: Magia sombria e movimentação
            // sobrenatural) -- bloco visualmente destacado (texto colorido) no
            // documento original, sem níveis de personagem atribuídos a nenhuma
            // habilidade; cadastradas aqui com nível em branco. Sufixos /LA, /AN,
            // /ASS parecem indicar sub-especializações dentro dessa ramificação.
            ['nome' => 'Furtividade Natural', 'nivel' => null, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você se move com extrema discrição. Recebe +2 em testes de Furtividade se tiver pessoas próximas a você, podendo se esconder mesmo sendo perseguido ou observado.'],
            ['nome' => 'Talente Confiável', 'nivel' => null, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'notas' => ['Observação do próprio documento original: "só para perícias com Agilidade".'],
                'descricao' => 'Você refinou suas perícias beirando à perfeição. Toda vez que fizer um teste de habilidade no qual possa adicionar seu bônus de proficiência, você trata um resultado no d20 de 7 ou menor como um 8.'],
            ['nome' => 'Sentido Cego', 'nivel' => null, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Se você for capaz de ouvir, está ciente da localização de qualquer criatura escondida ou invisível a até 3 metros de você.'],
            ['nome' => 'Mestre da Fuga', 'nivel' => null, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => 'Pessoal', 'duracao' => 'Imediato',
                'descricao' => 'Pode escapar de amarras, algemas e restrições com facilidade.'],
            ['nome' => 'Último Suspiro', 'nivel' => null, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Reação', 'alcance' => null, 'duracao' => 'Imediato',
                'descricao' => 'Se estiver prestes a morrer, pode realizar um golpe final devastador antes de cair.'],
            ['nome' => 'Desarme Rápido / LA', 'nivel' => null, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Reação', 'alcance' => 'Curto', 'duracao' => 'Imediato',
                'descricao' => 'Quando um inimigo ataca corpo a corpo, você pode tentar desarmá-lo rapidamente com um movimento ágil. Faça um teste de Agilidade contra a Força do alvo; em caso de sucesso, ele solta a arma.'],
            ['nome' => 'Cortina de Trevas / AN', 'nivel' => null, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => '15 metros', 'duracao' => '2 turnos',
                'descricao' => 'Cria uma nuvem de escuridão mágica de 3 metros de raio que impede a visão dentro dela. Você pode ver normalmente no interior.'],
            ['nome' => 'Fuga Acrobática / LA', 'nivel' => null, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Reação', 'alcance' => 'Pessoal', 'duracao' => 'Instantâneo',
                'descricao' => 'Quando sofrer um ataque, você pode gastar 1PM para realizar um salto ou rolamento acrobático, movendo-se 3 metros na direção oposta e sofrendo metade do dano se passar em um teste de Acrobacia.'],
            ['nome' => 'Ataque Cirúrgico', 'nivel' => null, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => null, 'duracao' => '2 Turnos',
                'descricao' => 'Se acertar um golpe crítico, pode aplicar efeitos extras como sangramento ou paralisia momentânea.'],
            ['nome' => 'Golpe Mortal', 'nivel' => null, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => null, 'duracao' => 'Imediato',
                'descricao' => 'Se acertar um alvo já debilitado, o ataque se torna letal.'],
            ['nome' => 'Sangramento Interno', 'nivel' => null, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Corrente de Sangue', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => 'Corpo a corpo', 'duracao' => '3 turnos',
                'descricao' => 'Um corte preciso que afeta órgãos internos. O inimigo sofre 2d4 de dano por turno.'],
            ['nome' => 'Lâmina Escura / AN', 'nivel' => null, 'tipo' => 'Passiva', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => '10m', 'duracao' => '10 Turnos',
                'descricao' => 'Cria adagas sombrias que podem atravessar objetos; para cada 1PM gasto você consegue criar uma adaga. Ignora cobertura e armadura leve, tendo dano base de 1d6. Se usar suas adagas sombrias com "Dança de Lâminas", o dano individual das adagas aumenta para 1d8.'],
            ['nome' => 'Silêncio Mortal / ASS', 'nivel' => null, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Sempre que você eliminar um inimigo de forma furtiva, pode se mover até 3 metros sem desfazer sua furtividade.'],
            ['nome' => 'Ponto Vital / ASS', 'nivel' => null, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Corpo a corpo', 'duracao' => 'Imediato',
                'descricao' => 'Um ataque concentrado em um ponto vital. Se o alvo estiver com metade da vida ou menos, causa dano dobrado e precisa passar em um teste de Vigor ou ficará inconsciente por 1 turno.'],
            ['nome' => 'Invocar Trevas / AN', 'nivel' => null, 'tipo' => 'Magia / Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => '5x5', 'duracao' => '5 Turnos',
                'descricao' => 'Você conjura uma área de escuridão mágica, cobrindo a região em trevas impenetráveis. Diferente de outros, você consegue enxergar normalmente dentro dessa escuridão. Após usar esta habilidade, só pode ser utilizada novamente após um descanso curto ou longo.'],
            ['nome' => 'Golpe de Sorte / Andarilho Sombrio', 'nivel' => null, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Livre', 'alcance' => 'Da arma', 'duracao' => 'Uso',
                'notas' => ['Existe uma habilidade de Nível 3 com o mesmo nome ("Golpe de Sorte", ver acima) mas efeito diferente -- mantidas ambas, distinguidas pelo nome.'],
                'descricao' => 'Você adquire um dom incrível para ter sucesso nos momentos em que mais precisa. Se um ataque seu falhar contra um alvo ao seu alcance, você pode transformar essa falha em um acerto; ou, se falhar em um teste qualquer, pode tratar essa rolagem como 20 natural. Uma vez usada essa característica, você não pode fazê-lo de novo até terminar um descanso curto ou longo.'],
        ];
    }

    // ── Feiticeiro ───────────────────────────────────────────────────────────

    private function seedFeiticeiro(Criador $criador, Modulo $classes, Modulo $habilidades, \Illuminate\Support\Collection $c, \Illuminate\Support\Collection $h): void
    {
        $ids = $this->seedListaHabilidades($habilidades, $criador, $h, $this->habilidadesFeiticeiro(), 'Feiticeiro');

        $descricao = <<<'TEXT'
Nasceu com o dom mágico em seu sangue; ele tem uma facilidade para lançar magias e pode usá-las mais livremente.

Maestrias de Defesa: Armaduras Leves.

Habilidades do Feiticeiro
O Bônus de Acerto é igual ao seu Espírito + Habilidades.
CD das Habilidades: 8 + Espírito + Habilidades.

Nota sobre o documento original: os cabeçalhos "Nível 2" a "Nível 7" apareciam vazios (sem nenhuma habilidade listada embaixo); apenas Nível 1 e Nível 8 tinham conteúdo.
TEXT;

        $ramificacoes = <<<'TEXT'
O Feiticeiro possui três Ramificações, sendo elas:

Origem Dracônica (D):
Seu sangue esteve em contato com os primórdios da magia, os Dragões. Desse modo você tem a capacidade de moldar magias arcanas com facilidade e entender runas antigas e os elementos.

Origem Feérica:
Aparece apenas como um cabeçalho no documento original, sem nenhum conteúdo desenvolvido embaixo dele.

Origem Divina:
Concede dons como Celestial, Natureza, Nefasto ou Ser Arcano; permite modificar as magias mais livremente, ter talentos conforme o ancestral, e mecânicas de Caos e Sobrecarga. As habilidades listadas sob essa seção no documento original não tinham nível de personagem atribuído -- cadastradas aqui com nível em branco (ver habilidadesFeiticeiro()).
TEXT;

        $this->itemClasse($classes, $criador, $c, 'Feiticeiro', [
            'Pontos de Vida' => '1d4+Vigor',
            'Pontos de Mana' => '7 por Nível.',
            'Habilidades' => $ids,
            'Perícias' => 'Arcanismo, Ciência Mágica, Furtividade, História, Intuição, Natureza, Ocultismo, Percepção, Persuasão, Prestidigitação.',
            'Treinamento' => self::TABELA_TREINAMENTO_GENERICA,
            'Estudo' => self::TABELA_ESTUDO_GENERICA,
            'Ramificações' => $ramificacoes,
            'Atributo' => null,
            'Maestrias de Ataques' => [1 => 1, 2 => 0, 3 => 1, 4 => 0, 5 => 2, 6 => 0, 7 => 1, 8 => 2],
        ], $descricao, 'Espírito', 2);
    }

    private function habilidadesFeiticeiro(): array
    {
        return [
            // habilidade restrita de ramificação
            ['nome' => 'Espírito de Dragão / Origem Dracônica', 'nivel' => null, 'tipo' => 'Restrita', 'gasto' => 'Nulo', 'acao' => 'Completa', 'alcance' => 'Pessoal', 'duracao' => '5 turnos',
                'descricao' => 'Você assume a forma de um Dragão e, a partir do próximo turno, começa a agir como tal, tendo as características dele e não podendo usar habilidades e magias de Feiticeiro exceto pelas habilidades Dracônicas. Força: 4. Vigor: 4. HP: 10 × Nível de Feiticeiro. CA: 10 + Nível de Feiticeiro. Bônus de habilidade: igual ao do Feiticeiro. Movimento: 6 caminhada, 8 voo. Ataques -- Garras: ação padrão, acerto Força+Habilidade, dano 2d8+Força; Baforada: ação completa, CD igual à do Feiticeiro, dano 1d6 × Nível do Feiticeiro, alcance curto 3x3.'],
            // Nível 1
            ['nome' => 'Conjurador Iniciante', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Quando usar habilidades do tipo magia, seu Bônus de acerto e CD aumentam em +1.'],
            ['nome' => 'Acelerar Conjuração', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1/2', 'acao' => 'Movimento/Livre', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Graças a sua capacidade de controle de Mana acima do normal, você consegue acelerar a ação do lançamento da magia; quanto mais rápido, maior o custo (esse custo é somado se for de padrão para livre).'],
            ['nome' => 'Sopro Dracônico / D', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => 'Médio', 'duracao' => 'Uso',
                'descricao' => 'Lança um sopro de dragão; escolha um alvo, que deve fazer um teste de resistência de Agilidade (em caso de sucesso toma metade), sendo o dano 2d4.'],
            ['nome' => 'Escamas Dracônicas / D', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Possui escamas que o protegem do pior: quando sofrer dano, reduza-o em -2.'],
            ['nome' => 'Surto de Mana', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Usando da mana natural para potencializar uma magia, faça um teste para saber como isso se sai. Role 1d4: 4 = Potência Máxima, causa o dobro de dano na magia; 3 = Bom grado, aumenta em 1 dado o dano da magia; 2 = a magia sai de forma normal; 1 = Estouro de Mana, leva 5 pontos de dano e a magia falha.'],
            ['nome' => 'Origem da Mana', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Escolha uma das origens de magia à qual possui uma afinidade a mais; desse modo, magias dessa origem lançadas por você possuem o bônus de +1.'],
            ['nome' => 'Fúria Elemental', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Magias de dano elemental causam +1d4 de dano.'],
            ['nome' => 'Raio de Fogo', 'nivel' => 1, 'tipo' => 'Magia/Passiva', 'gasto' => 'Nulo', 'acao' => 'Padrão', 'alcance' => 'Médio', 'duracao' => 'Uso',
                'descricao' => 'Lança um ataque que conjura um raio de chamas em um alvo, causando 1d10 de dano de fogo caso acerte.'],
            ['nome' => 'Projéteis Arcanos', 'nivel' => 1, 'tipo' => 'Magia/Ativa', 'gasto' => '2PM', 'acao' => 'Principal', 'alcance' => '8 quadrados', 'duracao' => 'Instantâneo ou preparado',
                'descricao' => 'Você dispara 2 projéteis em direção ao alvo, causando 2d8 de dano mágico. O dano pode ser ampliado com aumento de mana, causando 1d8 para cada PM extra.'],
            ['nome' => 'Escudo Arcano', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Reação', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Ergue um escudo arcano em volta de si, aumentando sua CA em 3.'],
            ['nome' => 'Passagem Etérea', 'nivel' => 1, 'tipo' => 'Magia / Ativa', 'gasto' => '1PM', 'acao' => 'Movimento', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'O feiticeiro se dissolve em névoa feérica durante seu movimento, podendo atravessar objetos sólidos.'],
            ['nome' => 'Redemoinho Arcano', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => '6 quadrados', 'duracao' => '3 Turnos',
                'descricao' => 'Conjura um vórtice de energia mágica que puxa tudo para o centro em uma área de 4 quadrados, incluindo objetos e pessoas; inimigos afetados devem fazer um teste de resistência de Agilidade/Força para conseguir ficar no lugar.'],
            ['nome' => 'Luz', 'nivel' => 1, 'tipo' => 'Magia / Ativa', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => '4 quadrados', 'duracao' => '10 min',
                'descricao' => 'Cria uma esfera de luz que se move no seu alcance, iluminando até 4 quadrados à sua frente.'],
            ['nome' => 'Sobrecarga Arcana', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => 'Moldável', 'acao' => 'Livre', 'alcance' => '3x3', 'duracao' => 'Instantâneo',
                'descricao' => 'Pode gerar uma explosão em qualquer magia sua que esteja ativa. Essas explosões causam 1d10 de dano por PM gasto.'],
            ['nome' => 'Miasma da Névoa', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => '10 quadrados', 'duracao' => '6 turnos',
                'descricao' => 'Evoca uma nuvem de névoa espessa em uma área de 5 quadrados.'],
            ['nome' => 'Batatinha Explosiva', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Movimento', 'alcance' => '10 quadrados', 'duracao' => 'Cena',
                'descricao' => 'Você cria 3 pequenas batatinhas camufladas no chão; quando um inimigo pisar nela, ou um projétil for disparado na batatinha, ela explode, causando 2d6 de dano explosivo ao alvo.'],
            // Nível 8
            ['nome' => 'Experiência Arcana', 'nivel' => 8, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Seu primeiro feitiço por turno tem o gasto de PM reduzido em 1.'],
            ['nome' => 'Conjurador Artilharia', 'nivel' => 8, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => '+3 quadrados', 'duracao' => 'Constante',
                'descricao' => 'Aumenta o alcance de todas as suas magias em 3 quadrados.'],
            // Seção "Origem Divina" do documento original -- habilidades novas
            // listadas sem nível de personagem atribuído (cadastradas aqui com
            // nível em branco). Diversas outras entradas dessa mesma seção do
            // documento (Projéteis Arcanos, Experiência Arcana, Escudo Arcano,
            // Conjurador Artilharia, Passagem Etérea, Luz, Sobrecarga Arcana,
            // Redemoinho Arcano, Fúria Elemental [versão +1d4], Miasma da Névoa,
            // Batatinha Explosiva) são repetições literais de habilidades já
            // cadastradas acima (Nível 1/8) e não foram duplicadas aqui.
            ['nome' => 'Estilo Madeira: Caminho de Vinhas', 'nivel' => null, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Movimento', 'alcance' => 'Visão', 'duracao' => '10 turnos',
                'descricao' => 'Vinhas surgem a partir de você, ocupando um terreno de 3 quadrados para os lados e 5 quadrados para frente; esse terreno se torna difícil de andar, reduzindo o movimento pela metade. No turno em que a magia é evocada, os inimigos devem fazer um teste de resistência de Agilidade; caso falhem, só conseguirão atacar no seu próximo turno.'],
            ['nome' => 'Chuva de Trovões', 'nivel' => null, 'tipo' => 'Ativa', 'gasto' => '4PM', 'acao' => 'Principal', 'alcance' => 'Visão', 'duracao' => 'Instantâneo',
                'descricao' => 'Escolhe uma linha de 6 quadrados em que uma chuva de trovões se inicia e dura até o final do próximo turno. Os trovões causam individualmente 3d6 de dano; inimigos atingidos devem fazer um teste de Vigor, caso falhem ficarão atordoados até o final da magia. Inimigos que passarem pela magia enquanto ativa sofrerão o mesmo dano e o mesmo efeito.'],
            ['nome' => 'Cancelamento Arcano', 'nivel' => null, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Reação', 'alcance' => 'Visão', 'duracao' => 'Imediato',
                'descricao' => 'Cria um círculo arcano em volta de um inimigo que esteja conjurando qualquer magia/invocação. O alvo faz um teste de resistência de Espírito; caso falhe, sua magia é cancelada e ele não consegue usar mana no turno.'],
            ['nome' => 'Correntes Etéreas', 'nivel' => null, 'tipo' => 'Ativa', 'gasto' => '3PM', 'acao' => 'Principal', 'alcance' => '8 quadrados', 'duracao' => '1 minuto, ou até o alvo passar no teste',
                'descricao' => 'Escolhe até 3 alvos ao seu alcance; correntes mágicas surgem para tentar prender o alvo no chão. Os inimigos atingidos devem fazer um teste de Força; caso não passem, ficarão presos ao chão pela duração da magia, ou até passarem no teste.'],
            ['nome' => 'Desintegração Necrótica', 'nivel' => null, 'tipo' => 'Ativa', 'gasto' => '3PM', 'acao' => 'Principal', 'alcance' => '10 quadrados', 'duracao' => 'Instantâneo',
                'descricao' => 'Libera um raio de energia necrótica pura que desintegra parte da matéria, causando 4d8 de dano necrótico; o inimigo deve fazer um teste de Vigor, caso não passe o dano aumenta em 2d4.'],
            ['nome' => 'Caminho da Mana', 'nivel' => null, 'tipo' => 'Reação', 'gasto' => '2PM', 'acao' => 'Reação', 'alcance' => 'Pessoal', 'duracao' => 'Instantâneo',
                'descricao' => 'Ao ser engajado, o feiticeiro pode usar sua reação para se teleportar para até 8 quadrados de distância.'],
            ['nome' => 'Controle Arcano', 'nivel' => null, 'tipo' => 'Passiva', 'gasto' => 'N/A', 'acao' => null, 'alcance' => null, 'duracao' => null,
                'descricao' => 'Facilita o controle de magias complexas e conjurações, concedendo um bônus de +3 para testes e redução de custo para controle de magias.'],
            ['nome' => 'Caos Encarnado', 'nivel' => null, 'tipo' => 'Passiva', 'gasto' => 'Nenhum', 'acao' => null, 'alcance' => null, 'duracao' => null,
                'descricao' => 'O corpo do feiticeiro é uma fonte viva de magia selvagem. Sempre que lança um feitiço, há uma pequena chance de que um efeito aleatório ocorra, como uma onda de energia, um aumento repentino de poder ou uma inversão do feitiço lançado.'],
            ['nome' => 'Fúria Elemental 2', 'nivel' => null, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Fúria Elemental', 'gasto' => 'N/A', 'acao' => null, 'alcance' => null, 'duracao' => null,
                'descricao' => 'Magias de dano elemental causam +1d6 de dano (substitui o +1d4 de Fúria Elemental).'],
            ['nome' => 'Talento do Ser Arcano: Fluxo Arcano', 'nivel' => null, 'tipo' => 'Passiva', 'gasto' => 'Nenhum', 'acao' => 'Passiva', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Quando você usa Caos, o risco de efeitos negativos é reduzido.'],
            ['nome' => 'Caos: Tempestade Caótica', 'nivel' => null, 'tipo' => 'Ativa (Caos)', 'gasto' => '3PM', 'acao' => 'Principal', 'alcance' => 'Visão', 'duracao' => '3 turnos',
                'descricao' => 'Você invoca uma tempestade caótica em uma área de 6 quadrados. Role 1d6 para determinar o efeito: Fogo (4d8 de dano de fogo), Gelo (4d8 de dano de gelo e reduz o movimento pela metade), Relâmpago (4d8 de dano de relâmpago e atordoa os inimigos), Veneno (4d8 de dano de veneno e envenena os inimigos), Radiante (4d8 de dano radiante e cega os inimigos), ou Necrótico (4d8 de dano necrótico e drena a vida dos inimigos). Inimigos que permanecerem na tempestade recebem novamente o dano.'],
        ];
    }

    // ── Clérigo ──────────────────────────────────────────────────────────────

    private function seedClerigo(Criador $criador, Modulo $classes, Modulo $habilidades, \Illuminate\Support\Collection $c, \Illuminate\Support\Collection $h): void
    {
        $ids = $this->seedListaHabilidades($habilidades, $criador, $h, $this->habilidadesClerigo(), 'Clérigo');

        $descricao = <<<'TEXT'
Um excelente suporte e guerreiro; fiel a suas crenças, usa da sua ligação com o divino.

Os Clérigos são a ponte entre os mortais e o divino, guerreiros da fé que canalizam o poder dos deuses através de suas preces. Ele serve como um farol de esperança para seus aliados e uma sentença inevitável para os ímpios.

A força de um Clérigo não vem apenas de armas ou armaduras, mas de suas preces e crença. Através da sua devoção, eles são capazes de curar ferimentos, abençoar companheiros, expulsar criaturas profanas e invocar milagres.

Função no grupo: Suporte e combate. Capaz de curar, proteger e fortalecer aliados, mas também de punir inimigos com fervor sagrado.
Atributos-chave: Espírito e Vigor.
Estilo de jogo: O Clérigo equilibra defesa e suporte, alternando entre bênçãos e ataques sagrados conforme a situação. Ideal para jogadores que gostam de liderar pelo exemplo -- sustentando o grupo com fé e poder divino.

Maestrias de Defesa: Armaduras Leves, Médias e Escudos.

Habilidades do Clérigo
O Bônus de Acerto é igual ao seu Espírito + Habilidades.
CD das Habilidades: 8 + Espírito + Habilidades.

Nota sobre o documento original: logo após a introdução, o próprio texto trazia uma pergunta do autor não respondida ("Deseja que eu escreva uma versão mais narrativa... ou mais técnica...?") -- omitida aqui por não ser conteúdo de regras.
TEXT;

        $ramificacoes = <<<'TEXT'
O Clérigo possui três Ramificações, sendo elas:

Sacerdote (S):
O Sacerdote é o coração espiritual do grupo, o guardião das almas e o intérprete da vontade divina. Suas preces curam ferimentos, purificam males e fortalecem a coragem de seus companheiros. Enquanto o Cruzado ergue sua arma em nome dos deuses, o Sacerdote ergue suas mãos em súplica, canalizando o poder da fé para proteger e restaurar. Alguns seguem caminhos de luz e compaixão; outros, de penitência e sacrifício.

Cruzado (C):
O Cruzado é o braço armado do Clérigo, aquele que transforma orações em aço e convicção em chama. Ele marcha à frente de seus aliados, empunhando o símbolo de seu Deus com orgulho e coragem. Para o Cruzado, o campo de batalha é um altar, e cada inimigo derrotado é uma oferenda à sua divindade -- um paladino da justiça e da retidão, mas também um guerreiro implacável contra a heresia e a corrupção.

Eremita:
Aparece apenas como um cabeçalho no documento original, seguido de uma seção própria de "Rascunhos" com habilidades ainda em fase de esboço, sem níveis de personagem atribuídos (ver habilidadesClerigo() -- essas foram cadastradas com nível em branco).
TEXT;

        $this->itemClasse($classes, $criador, $c, 'Clérigo', [
            'Pontos de Vida' => '2d4+Vigor',
            'Pontos de Mana' => '5 por Nível.',
            'Habilidades' => $ids,
            'Perícias' => 'História, Intuição, Medicina, Montaria, Natureza, Ocultismo, Percepção, Persuasão, Religião, Sobrevivência.',
            'Treinamento' => self::TABELA_TREINAMENTO_GENERICA,
            'Estudo' => self::TABELA_ESTUDO_GENERICA,
            'Ramificações' => $ramificacoes,
            'Atributo' => null,
            'Maestrias de Ataques' => [1 => 3, 2 => 0, 3 => 1, 4 => 0, 5 => 2, 6 => 0, 7 => 2, 8 => 3],
        ], $descricao, 'Espírito', 2);
    }

    private function habilidadesClerigo(): array
    {
        return [
            // habilidades restritas de ramificação
            ['nome' => 'Consagrar Terreno / S', 'nivel' => null, 'tipo' => 'Restrita', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Longo', 'duracao' => '5 Turnos',
                'descricao' => 'Seus pés tocam o solo e nele jaz toda a sua santidade; desse modo, todo o terreno em seu torno é consagrado à sua divindade. Todas as magias de origem divina têm vantagem, e as de cura recuperam o máximo possível.'],
            ['nome' => 'Consagrar Armas / Cruzado', 'nivel' => null, 'tipo' => 'Restrita', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Médio', 'duracao' => '5 Turnos',
                'notas' => ['Existe uma habilidade de Nível 2 com o mesmo nome ("Consagrar Armas / C", ver lá) mas efeito diferente -- mantidas ambas, distinguidas pelo nome.'],
                'descricao' => 'Sua divindade abençoa o campo de batalha, transformando seus ataques e os de seus aliados em mágicos; durante o período você possui +10 de bônus no acerto com suas armas e seus aliados +5 de acerto.'],
            ['nome' => 'Dom da Cura / Eremita', 'nivel' => null, 'tipo' => 'Restrita', 'gasto' => 'Nulo', 'acao' => 'Completa', 'alcance' => 'Curto', 'duracao' => 'Uso',
                'descricao' => 'Uma quantidade de criaturas igual ao seu Espírito no alcance pode ser curada por você. Essa cura é 20 × seu Nível + Espírito, e deve ser dividida entre as criaturas escolhidas.'],
            // Nível 1
            ['nome' => 'Conjurador Iniciante', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Quando utilizar uma habilidade considerada magia, recebe um bônus de +1 nos testes de Acerto e CD das magias.'],
            ['nome' => 'Curandeiro / S', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Suas magias de cura agora somam seu Espírito no total também.'],
            ['nome' => 'Missa: Elevação do Espírito / S', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => '10 Minutos', 'alcance' => 'Perto', 'duracao' => 'Até o fim do dia',
                'notas' => ['Anotação do próprio autor junto ao nome no documento original: "* colocar mais tarde no Projeto."'],
                'descricao' => 'Você realiza uma oração elevando o espírito e a fé dos fiéis. Até seis criaturas que estejam ouvindo e orando durante a missa inteira recebem 2 Pontos de Mana temporários. Uma criatura só pode se beneficiar de uma missa uma vez por dia.'],
            ['nome' => 'Auxílio Divino', 'nivel' => 1, 'tipo' => 'Magia/Passiva', 'gasto' => 'Nulo', 'acao' => 'Padrão', 'alcance' => 'Corporal', 'duracao' => 'Uso',
                'descricao' => 'Você abençoa um aliado ou a si mesmo em uma ação, somando +1d4 na rolagem de alguma perícia.'],
            ['nome' => 'Chama Sagrada', 'nivel' => 1, 'tipo' => 'Magia/Passiva', 'gasto' => 'Nulo', 'acao' => 'Padrão', 'alcance' => 'Médio', 'duracao' => 'Uso',
                'descricao' => 'Conjura uma coluna de chamas divinas em um alvo; realize um ataque que, com sucesso, causa 1d8 de dano radiante.'],
            ['nome' => 'Estabilizar', 'nivel' => 1, 'tipo' => 'Magia/Passiva', 'gasto' => 'Nulo', 'acao' => 'Padrão', 'alcance' => 'Corporal', 'duracao' => 'Uso',
                'descricao' => 'Estabiliza o alvo automaticamente, tirando-o da situação de morrendo.'],
            ['nome' => 'Luz', 'nivel' => 1, 'tipo' => 'Magia/Passiva', 'gasto' => 'Nulo', 'acao' => 'Padrão', 'alcance' => 'Corporal', 'duracao' => 'Uso',
                'descricao' => 'Conjura uma luz em algum objeto; desse modo ele passa a irradiá-la em alcance curto.'],
            ['nome' => 'Treinamento de Combate / C', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Seus anos de treino em combate lhe trouxeram a capacidade de usar armaduras pesadas e outras armas: você possui proficiência em armaduras pesadas e mais 1 ponto de Maestria.'],
            ['nome' => 'Curar Ferimentos', 'nivel' => 1, 'tipo' => 'Magia/Ativa', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => 'Corporal', 'duracao' => 'Uso',
                'descricao' => 'Conjura uma energia divina capaz de curar; ela recupera 1d8 PVs de quem a receber.'],
            ['nome' => 'Benção', 'nivel' => 1, 'tipo' => 'Magia/Ativa', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => 'Curto', 'duracao' => '5 turnos',
                'descricao' => 'Realiza uma prece que ajuda no campo de batalha: escolha 3 alvos afetados por ela (podendo se incluir); em todos os testes de acerto de ataques ou magias realizados, some +1d4 no resultado final.'],
            ['nome' => 'Palavra Curativa', 'nivel' => 1, 'tipo' => 'Magia/Ativa', 'gasto' => '1PM', 'acao' => 'Movimento', 'alcance' => 'Médio', 'duracao' => 'Uso',
                'descricao' => 'Realiza uma prece capaz de curar; ela recupera 1d4 PVs de quem a receber.'],
            ['nome' => 'Escudo da Fé', 'nivel' => 1, 'tipo' => 'Magia/Ativa', 'gasto' => '1PM', 'acao' => 'Movimento', 'alcance' => 'Pessoal', 'duracao' => '5 Turnos',
                'descricao' => 'Conjura uma capa de energia divina sobre seu corpo; ela concede +2 de CA.'],
            ['nome' => 'Detectar Bem e Mal', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Padrão', 'alcance' => 'Extenso', 'duracao' => '10 Turnos',
                'descricao' => 'Seus olhos brilham e a capacidade de enxergar criaturas e o ambiente ao seu redor aumenta: você pode saber com exatidão a localização de Corruptores, mortos-vivos e Celestiais, e também se um local é consagrado ou corrompido.'],
            // Nível 2
            ['nome' => 'Santuário / S', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => 'Curto', 'duracao' => '5 Turnos',
                'descricao' => 'Conjura uma área de proteção sobre um alvo que o protege, causando desvantagem em ataques contra ele e vantagem em testes de resistência. Caso o alvo cause dano a alguma outra criatura, a habilidade também se encerra.'],
            ['nome' => 'Consagrar Armas / C', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Curto', 'duracao' => '5 Turnos',
                'notas' => ['Existe uma habilidade Restrita da ramificação Cruzado com o mesmo nome ("Consagrar Armas / Cruzado", ver acima) mas efeito diferente -- mantidas ambas, distinguidas pelo nome.'],
                'descricao' => 'Realiza uma prece que traz poder para derrubar seus inimigos: escolha 3 alvos, e durante esse período seus ataques com armas causam +1d4 de dano radiante.'],
            ['nome' => 'Proteger Aliado / C', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Reação', 'alcance' => 'Corporal', 'duracao' => 'Uso',
                'descricao' => 'Quando presenciar algum aliado sofrendo um ataque, pode se impor dificultando o inimigo, somando +2 na CA do seu companheiro nesse ataque.'],
            ['nome' => 'Retribuição / S', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Quando realizar uma magia de cura, você também é abençoado, recuperando 3 PVs por ponto de mana gasto nela.'],
            ['nome' => 'Raio de Luz', 'nivel' => 2, 'tipo' => 'Magia/Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Médio', 'duracao' => 'Uso',
                'descricao' => 'Realiza um ataque mágico que causa 3d6 de dano radiante no alvo; em caso de sucesso, o alvo deve fazer um teste de Vigor e sofrerá desvantagem no seu próximo ataque.'],
            ['nome' => 'Enfraquecer', 'nivel' => 2, 'tipo' => 'Magia/Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Médio', 'duracao' => '5 Turnos',
                'descricao' => 'Realiza uma prece que causa fraqueza nos inimigos: escolha 3 alvos, que terão desvantagem em todos os testes que envolvam Força e Agilidade; podem fazer um teste de Vigor no final de seus turnos para encerrar o efeito.'],
            // Nível 3
            ['nome' => 'Conjurado Resiliente', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Você possui a capacidade de deixar sua magia mais poderosa após o lançamento: pode aumentar o acerto ou a dificuldade proposta por ela em +2.'],
            ['nome' => 'Arma Espiritual / C', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Movimento', 'alcance' => 'Curto', 'duracao' => '5 Turnos',
                'descricao' => 'Conjura uma arma de energia divina; com sua ação de movimento pode movê-la livremente dentro do alcance (não podendo ocupar um local já ocupado) e, após movê-la, realizar um ataque -- em acerto, causa 1d8+Espírito de dano radiante.'],
            ['nome' => 'Derrubar o Profano / C', 'nivel' => 3, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Quando realizar um ataque contra corruptores ou mortos-vivos, pode adicionar +1d8 de dano radiante.'],
            ['nome' => 'Oração Curativa / S', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '3PM', 'acao' => 'Completa', 'alcance' => 'Médio', 'duracao' => 'Uso',
                'descricao' => 'Realiza uma prece que restaura até 4 alvos; todos eles recuperam 3d6+Espírito em PVs.'],
            ['nome' => 'Cura do Sacerdote / S', 'nivel' => 3, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Quando realizar magias de cura, elas curam mais 1d4 além do padrão.'],
            ['nome' => 'Silêncio', 'nivel' => 3, 'tipo' => 'Magia/Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Curto', 'duracao' => '5 Turnos',
                'descricao' => 'Realiza um grito que causa silêncio imediato dentro da área; nenhum som pode ser proferido no seu entorno durante a duração.'],
            ['nome' => 'Ajuda', 'nivel' => 3, 'tipo' => 'Magia/Ativa', 'gasto' => '3PM', 'acao' => 'Padrão', 'alcance' => 'Médio', 'duracao' => 'Uso',
                'descricao' => 'Realiza uma prece que fortalece você e seus aliados: escolha 3 alvos dentro do alcance, que recebem 10 PVs temporários e vantagem no próximo ataque.'],
            // Nível 4
            ['nome' => 'Combatente Divino / C', 'nivel' => 4, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Quando realizar um ataque com armas, soma seu Espírito no dano, e você pode transformar todo o dano em radiante.'],
            ['nome' => 'Palavra Curativa em Massa', 'nivel' => 4, 'tipo' => 'Magia/Ativa', 'gasto' => '3PM', 'acao' => 'Movimento', 'alcance' => 'Médio', 'duracao' => 'Uso',
                'descricao' => 'Realiza uma prece capaz de curar até 3 alvos no alcance; recupera 1d4 PVs de quem a receber.'],
            ['nome' => 'Remover Maldição', 'nivel' => 4, 'tipo' => 'Ativa', 'gasto' => '3PM', 'acao' => 'Completa', 'alcance' => 'Corporal', 'duracao' => 'Uso',
                'descricao' => 'Realiza uma prece capaz de identificar e descobrir como dar fim a uma maldição, podendo melhorar a situação a depender do grau de perigo.'],
            ['nome' => 'Execrar Mortos-Vivos / S', 'nivel' => 4, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Padrão', 'alcance' => 'Médio', 'duracao' => 'Constante',
                'descricao' => 'Quando estiver na presença de mortos-vivos, pode amedrontá-los apenas por estar ali.'],
            // Nível 5
            ['nome' => 'Conjurador de Guerra / C', 'nivel' => 5, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Suas magias ofensivas agora causam também o seu valor de Espírito no dano.'],
            ['nome' => 'Ataque Extra', 'nivel' => 5, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Quando realizar a Ação de ataque com a Ação P, pode realizar um segundo ataque com ela.'],
            ['nome' => 'Espíritos Guardiões / C', 'nivel' => 5, 'tipo' => 'Ativa', 'gasto' => '4PM', 'acao' => 'Padrão', 'alcance' => 'Curto', 'duracao' => '5 Turnos, 1PM/Turno',
                'descricao' => 'Conjura uma legião de espíritos antigos, clérigos e paladinos para auxiliá-lo em combate. Todas as criaturas inimigas no alcance devem realizar um teste de resistência de Vigor; em falha, sofrem 3d6 de dano radiante, ou metade em sucesso.'],
            ['nome' => 'Reflexo da Vida / S', 'nivel' => 5, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Reação', 'alcance' => 'Da magia', 'duracao' => 'Uso',
                'descricao' => 'Quando um aliado cair a 0 PV, você age instantaneamente curando-o com uma magia de cura; a magia gasta os PMs dela também.'],
            ['nome' => 'Dissipar Magia', 'nivel' => 5, 'tipo' => 'Magia/Ativa', 'gasto' => '3PM', 'acao' => 'Padrão', 'alcance' => 'Curto', 'duracao' => 'Uso',
                'descricao' => 'Realiza uma magia de energia contrária capaz de cancelar outras. Faça um teste de magia; a dificuldade será definida pelo nível da magia que tem como alvo.'],
            // Nível 6
            ['nome' => 'Cura Melhorada / S', 'nivel' => 6, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Cura do Sacerdote', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Quando realizar magias de cura, elas curam mais 2d4 além do padrão.'],
            ['nome' => 'Manto da Fé / S', 'nivel' => 6, 'tipo' => 'Ativa', 'gasto' => '4PM', 'acao' => 'Padrão', 'alcance' => 'Médio', 'duracao' => '5 Turnos, 1PM/Turno',
                'descricao' => 'Um manto de proteção é posto sobre 3 alvos, concedendo +3 de CA. Caso já esteja com Escudo da Fé, ele é desfeito.'],
            ['nome' => 'Proteção Contra Morte / C', 'nivel' => 6, 'tipo' => 'Ativa', 'gasto' => '3PM', 'acao' => 'Completa', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Seu corpo é guardado por uma energia divina; a próxima vez que você for cair a 0 PV, sobrevive com 1 PV.'],
            ['nome' => 'Arsenal Espiritual / S', 'nivel' => 6, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Arma Espiritual', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Suas Armas Espirituais aumentam em +1d8 de dano.'],
            // Nível 7
            ['nome' => 'Cura Radiante / S', 'nivel' => 7, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Suas magias de cura agora podem causar dano radiante em inimigos, funcionando como ataques; em caso de sucesso, converta a cura para dano.'],
            ['nome' => 'Banimento', 'nivel' => 7, 'tipo' => 'Magia/Ativa', 'gasto' => '4PM', 'acao' => 'Completa', 'alcance' => 'Médio', 'duracao' => '5 Turnos',
                'descricao' => 'Realiza uma prece capaz de enviar uma criatura para outro plano; ela pode resistir com um teste de Espírito, caso falhe ficará lá até o término da duração.'],
            // Nível 8
            ['nome' => 'Conjurador Especialista', 'nivel' => 8, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Acerto e CD das Magias, assim somando +2 nas Rolagens e na Dificuldade proposta.'],
            ['nome' => 'Conversão', 'nivel' => 8, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Aqueles que verdadeiramente creem em sua divindade, tornando-se seus fiéis de forma factual, passam a receber bônus de acerto de habilidade ou magia.'],
            ['nome' => 'Conjurador de Batalha', 'nivel' => 8, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Médio', 'duracao' => 'Constante',
                'notas' => ['O documento original repete o cabeçalho "Conjurador de Batalha" duas vezes seguidas -- a primeira cópia trazia a mesma descrição de "Conversão" (provável erro de copiar e colar) e não foi recriada aqui; esta entrada usa a descrição própria e distinta que aparece na segunda ocorrência.'],
                'descricao' => 'Aliados sob efeito de buffs de defesa ou auxílio ganham +1d8 ao serem curados, e adversários sob efeito de debuffs recebem +1d8 de dano radiante ao serem atacados por habilidades ou magias de dano radiante.'],
            ['nome' => 'Ajuda Melhorada', 'nivel' => 8, 'tipo' => 'Passiva', 'tipoOriginal' => 'Magia/Refino', 'requisito' => 'Ajuda', 'gasto' => '0PM', 'acao' => 'Padrão', 'alcance' => 'Médio', 'duracao' => 'Uso',
                'notas' => ['Não havia um cabeçalho de nível explícito para esta habilidade no documento original -- posicionada logo após o bloco do Nível 8, tratada aqui como Nível 8 por continuidade.'],
                'descricao' => 'Realiza uma prece que fortalece você e seus aliados: escolha 3 alvos dentro do alcance, que recebem 20 PVs temporários e vantagem no próximo ataque.'],
            ['nome' => 'Conjurador Ancião', 'nivel' => 8, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => 'Médio', 'duracao' => '5 turnos',
                'notas' => ['Não havia um cabeçalho de nível explícito para esta habilidade no documento original -- posicionada logo após o bloco do Nível 8, tratada aqui como Nível 8 por continuidade.'],
                'descricao' => 'Ao consumir 1PM, o conjurador pode fazer uso de uma magia durante a ação de movimento.'],
            // Seção "Eremita" / "Rascunhos" do documento original -- habilidades em
            // fase de esboço, sem níveis de personagem atribuídos (cadastradas aqui
            // com nível em branco).
            ['nome' => 'Bênção do Protetor', 'nivel' => null, 'tipo' => 'Ativa', 'gasto' => '2 de mana por turno', 'acao' => 'Principal', 'alcance' => 'Média', 'duracao' => 'Enquanto mantiver concentração (máximo 5 turnos)',
                'notas' => ['Listada no documento original sob "Eremita / Rascunhos", sem nível de personagem atribuído.'],
                'descricao' => 'O sacerdote invoca uma aura sagrada ao redor de um aliado escolhido, canalizando constantemente o poder de sua divindade. Enquanto a bênção estiver ativa, o aliado recebe vantagem em todos os testes e ataques contra um inimigo específico, escolhido no momento da conjuração. O sacerdote precisa manter a concentração, tornando-se vulnerável -- não pode realizar outras ações principais. Enquanto a bênção estiver ativa, inimigos têm desvantagem em ataques contra o aliado escolhido, mas possuem vantagem em ataques contra o sacerdote, que se torna um farol espiritual de poder.'],
            ['nome' => 'Controle Divino', 'nivel' => null, 'tipo' => 'Passiva', 'gasto' => null, 'acao' => null, 'alcance' => null, 'duracao' => 'Permanente',
                'notas' => ['Listada no documento original sob "Eremita / Rascunhos", sem nível de personagem atribuído.'],
                'descricao' => 'O sacerdote atinge um nível de maestria espiritual onde compreende que a energia divina é dual -- capaz de restaurar ou aniquilar. Ao utilizar uma magia de cura em área ou múltipla, pode escolher individualmente quais alvos receberão cura e quais sofrerão dano radiante de mesmo valor (decisão feita no momento da conjuração). O dano causado dessa forma é considerado dano radiante sagrado e ignora resistências menores.'],
            ['nome' => 'Lágrima da Deusa', 'nivel' => null, 'tipo' => 'Ativa', 'gasto' => '4 de Mana', 'acao' => 'Principal', 'alcance' => 'Pessoal (área de 3 metros ao redor)', 'duracao' => 'Instantânea',
                'notas' => ['Listada no documento original sob "Eremita / Rascunhos", sem nível de personagem atribuído.'],
                'descricao' => 'O sacerdote canaliza o poder puro de sua divindade, derramando lágrimas de luz que caem sobre o solo e irradiam energia curativa. Todos os aliados em um raio de 3 metros ao redor do sacerdote recuperam 1d4 pontos de vida instantaneamente. A luz divina dissipa pequenas impurezas espirituais, removendo condições leves como sangramento ou fadiga menor, a critério do mestre.'],
            ['nome' => 'Casulo de Cura', 'nivel' => null, 'tipo' => 'Ativa', 'gasto' => '4PM', 'acao' => 'Principal', 'alcance' => 'Curta', 'duracao' => '3 turnos',
                'notas' => ['Listada no documento original sob "Eremita / Rascunhos", sem nível de personagem atribuído.'],
                'descricao' => 'O sacerdote envolve um aliado em um casulo de luz divina, protegendo-o e restaurando suas forças. Enquanto o casulo estiver ativo, o alvo recupera 1d4 pontos de vida por turno. O casulo possui CA 25 e 50 pontos de vida, podendo ser destruído por ataques diretos. Tanto o sacerdote quanto o alvo podem encerrar o efeito antecipadamente a qualquer momento. Durante o efeito, o alvo não pode realizar ações ofensivas, mas permanece consciente e protegido contra ataques externos até que o casulo seja rompido.'],
            ['nome' => 'Canalizar Poder Divino', 'nivel' => null, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => 'Corporal', 'duracao' => 'Uso',
                'notas' => ['Listada no documento original sob "Eremita / Rascunhos", sem nível de personagem atribuído.'],
                'descricao' => 'Quando acertar um alvo com um ataque corporal, pode clamar por poder divino, causando +1d6 de dano radiante.'],
            ['nome' => 'Prece Ao Divino', 'nivel' => null, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Ação completa', 'alcance' => 'Nulo', 'duracao' => 'Proporcional',
                'notas' => ['Listada no documento original sob "Eremita / Rascunhos", sem nível de personagem atribuído.'],
                'descricao' => 'Ao tentar conjurar uma habilidade que possua custo de mana maior do que lhe é permitido usar por turno, o clérigo deverá usar o turno para rogar uma prece à sua divindade, consumindo seus pontos de mana do turno atual e os do turno subsequente para realizar a ação.'],
            ['nome' => 'Ritual de Proteção de Acampamento', 'nivel' => null, 'tipo' => 'Ativa', 'requisito' => 'Eremita', 'gasto' => '3PM (ou mais, dependendo do tamanho da área)', 'acao' => null, 'alcance' => null, 'duracao' => '12 horas',
                'notas' => ['Listada no documento original sob "Eremita / Rascunhos", sem nível de personagem atribuído.'],
                'descricao' => 'O ritual cria uma barreira invisível ao redor do acampamento, impedindo a passagem de criaturas hostis; inimigos que tentarem se aproximar serão detectados. Criaturas maléficas que passarem terão desvantagem em testes de Agilidade e Furtividade dentro da área. Sempre que uma criatura se aproximar da barreira, o lançador do feitiço receberá uma mensagem mental ou sensação de perigo, permitindo que se prepare para um ataque.'],
            ['nome' => 'Fé Verdadeira', 'nivel' => null, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Nula', 'alcance' => 'Médio', 'duracao' => 'Contínua',
                'notas' => ['Listada no documento original sob "Eremita / Rascunhos", sem nível de personagem atribuído.'],
                'descricao' => 'Personagens que realmente têm fé em sua divindade ganham bônus em testes de resistência, e os inimigos têm desvantagem em ataques contra esses crentes.'],
            ['nome' => 'Casulo da Recuperação', 'nivel' => null, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Principal', 'alcance' => 'Corporal', 'duracao' => '1-3 turnos',
                'notas' => ['Listada no documento original sob "Eremita / Rascunhos", sem nível de personagem atribuído.'],
                'descricao' => 'Um personagem caído é cercado por um casulo de mana acalentadora, que o cura em 1d8 por até 3 turnos; enquanto estiver dentro do casulo, está protegido de ataques físicos e mágicos. Caso o personagem se mova, cancela a magia; a cada turno que permanecer ativado, custa 1 de mana para se manter ativo.'],
        ];
    }

    // ── Artífice ─────────────────────────────────────────────────────────────

    private function seedArtifice(Criador $criador, Modulo $classes, Modulo $habilidades, \Illuminate\Support\Collection $c, \Illuminate\Support\Collection $h): void
    {
        $ids = $this->seedListaHabilidades($habilidades, $criador, $h, $this->habilidadesArtifice(), 'Artífice');

        $descricao = <<<'TEXT'
Inventor nato, usa magia através de sinapses mágicas com sua tecnologia.

Maestrias de Defesa: Armaduras Leves, Médias e Escudos.

Habilidades do Artífice
O Bônus de Acerto é igual ao seu Espírito + Habilidades.
CD das Habilidades: 8 + Espírito + Habilidades.

Construções do Artífice: a principal mecânica envolvendo o Artífice é sua habilidade de construir e aprimorar coisas -- tipos diferentes de construções, entre elas Itens Mágicos que funcionam com recargas, ou Autômatos. Esses itens são feitos em uma forja que funciona como oficina portátil, gastando tempo e recursos (moedas, metais, itens com ligação mágica). "A essência do Artífice está em sua maestria em construir e aprimorar engenhocas únicas. Essa classe transforma engenho e magia em criações extraordinárias, que vão desde itens mágicos com recarga até armas exóticas, como uma lança de cavalaria equipada com pólvora para impulsos devastadores. Seus inventos também incluem autômatos e outros dispositivos engenhosos, todos produzidos em uma forja-oficina portátil, capaz de ser montada em qualquer lugar. Criar essas obras-primas exige tempo e recursos -- metais raros, moedas e, muitas vezes, componentes com ligação mágica."

Itens Infundidos: você tem a habilidade de melhorar itens através dos seus estudos sobre a mana; eles terão poderes assim como itens mágicos, mas sempre precisando de ativação. Você tem uma quantidade máxima de itens que pode infundir e manter ao mesmo tempo: Metade do Nível + Espírito.

Autômatos: também a construção de Autômatos, robôs construídos pelas suas mãos que usam de sua mana para viver. Eles precisam de impulsos de mana conforme um tempo para ligar ou se manter ativos, e usam das suas habilidades para se recuperar ou de descansos, podendo ser desde pequenos ajudantes a grandes mechas; assim como os itens, a depender do seu tamanho demandarão tempo e recursos para serem feitos e aprimorados. Possuem uma ficha própria, e no começo de todo combate você gasta mana para ativar seu modo de Batalha.
TEXT;

        $ramificacoes = <<<'TEXT'
O Artífice possui três Ramificações, sendo elas Engenheiro de Batalha (EB), Bugigangas Mágicas (BM) e Ferreiro Arcano (FA) -- o documento original só trazia uma restrita explicitamente marcada para Bugigangas Mágicas ("Bugigangas Mestre"); Engenheiro de Batalha e Ferreiro Arcano apareciam apenas como cabeçalhos ao final do documento, sem texto de introdução nem restrita própria desenvolvidos.
TEXT;

        $this->itemClasse($classes, $criador, $c, 'Artífice', [
            'Pontos de Vida' => '2d3+Vigor',
            'Pontos de Mana' => '6 por Nível.',
            'Habilidades' => $ids,
            'Perícias' => 'Arcanismo, Ciência Mágica, História, Intuição, Investigação, Mecânica, Medicina, Percepção, Persuasão, Prestidigitação.',
            'Treinamento' => self::TABELA_TREINAMENTO_GENERICA,
            'Estudo' => self::TABELA_ESTUDO_GENERICA,
            'Ramificações' => $ramificacoes,
            'Atributo' => null,
            'Maestrias de Ataques' => [1 => 2, 2 => 0, 3 => 2, 4 => 0, 5 => 2, 6 => 0, 7 => 2, 8 => 2],
        ], $descricao, 'Espírito', 2);
    }

    private function habilidadesArtifice(): array
    {
        return [
            // habilidade restrita de ramificação
            ['nome' => 'Bugigangas Mestre / BM', 'nivel' => null, 'tipo' => 'Restrita', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Variável',
                'descricao' => 'Você cria uma bugiganga suprema adaptável: Ofensivo (3 turnos, 4d10 total), Controle (5 turnos), ou Utilitário (resolução narrativa poderosa). A bugiganga se desfaz após o uso.'],
            // Nível 1
            ['nome' => 'Resistência em Vigor', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Resistência do Atributo Vigor, assim somando +2 nas Rolagens.'],
            ['nome' => 'Resistência em Espírito', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Resistência do Atributo Espírito, assim somando +2 nas Rolagens.'],
            ['nome' => 'Habilidades Aprimoradas', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Acerto e CD das Habilidades, assim somando +2 nas Rolagens e na Dificuldade proposta.'],
            ['nome' => 'Forja Portátil', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => '10 Min', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Com sua oficina em mãos, você pode montar uma pequena forja para construir, ajustar ou arrumar itens aonde você estiver, tirando a necessidade de uma oficina e diminuindo o tempo de construção pela metade.'],
            ['nome' => 'Criador de Itens', 'nivel' => 1, 'tipo' => 'Acampamento / Passiva', 'gasto' => 'Nulo', 'acao' => 'Completa', 'alcance' => 'Corporal', 'duracao' => 'Variável',
                'descricao' => 'Durante um descanso longo, você pode fabricar um item por dia, que não precisa ser voltado para combate (não pode criar itens mágicos com essa habilidade). Esse processo não remove os benefícios do descanso longo. Você paga metade do valor em peças de ouro para adquirir as matérias-primas, até o limite de 25 PO por dia; se o item exigir mais de 25 PO em materiais, será necessário trabalhar nele por vários dias, gastando 25 PO de matérias por dia até finalizá-lo.'],
            ['nome' => 'Criação Exótica / FA', 'nivel' => 1, 'tipo' => 'Acampamento / Passiva', 'gasto' => 'Nulo', 'acao' => 'Completa', 'alcance' => 'Corporal', 'duracao' => 'Variável',
                'descricao' => 'Você tem a capacidade de criar armas e armaduras exóticas com suas habilidades, mas esses itens fora do padrão não podem ser utilizados por outras pessoas.'],
            ['nome' => 'Infusor de Itens', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Padrão', 'alcance' => 'Corporal', 'duracao' => 'Variável',
                'descricao' => 'Você tem a capacidade de infundir itens; os efeitos das infusões podem ser ativados ao usar o item com sua mana, ou mantidos durante um tempo. Você pode ter uma quantidade de itens infundidos igual a metade do seu nível + Espírito.'],
            ['nome' => 'Modificar Dano', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Completa', 'alcance' => 'Corporal', 'duracao' => 'Constante',
                'descricao' => 'Você pode modificar armas mudando seus tipos de dano, como de cortante para perfurante em uma espada com espinhos.'],
            ['nome' => 'Modificador', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Completa', 'alcance' => 'Corporal', 'duracao' => 'Constante',
                'notas' => ['O documento original apresenta esta habilidade como "Sugestão de substituição para o Modificar Dano" -- mantidas ambas, distinguidas pelo nome, já que representam versões diferentes (uma mais simples, outra mais elaborada) da mesma ideia.'],
                'descricao' => 'Você desenvolveu a habilidade de adaptar armas, armaduras ou roupas para alterar suas características e funções. Essas modificações podem mudar o tipo de dano, ajustar propriedades defensivas ou acrescentar funcionalidades especiais, desde que o material e a estrutura permitam: mudança de tipo de dano (ex.: converter uma espada longa de corte para perfuração); ajuste de armadura (ex.: reduzir penalidade de deslocamento em 1, ou adicionar reforços contra certo tipo de dano); melhoria funcional (ex.: bolsos secretos em roupas, empunhaduras adaptadas, encaixes para ferramentas extras). O tempo e recursos necessários variam de acordo com a complexidade da modificação e podem exigir testes de Mecânica ou Ciência Mágica.'],
            ['nome' => 'Construtor de Mechas', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você tem a capacidade de construir autômatos e mechas para ajudá-lo nas tarefas e batalhas.'],
            ['nome' => 'Pequeno Ajudante / EB', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => '12 Horas',
                'descricao' => 'Um pequeno autômato que ajuda com ações simples, podendo se assemelhar a pequenos animais ou o que desejar; para construí-lo é preciso um descanso curto, matérias comuns, uma pequena gema de mana, e 1 ponto de mana para um impulso pela duração. Custo de batalha: 1 mana. Atributos: Força -1, Vigor 1, Espírito 1, Agilidade 2, Precisão 1. Pontos de Vida: 2 × Nível do Construtor. CA: 14 + Habilidade. Movimento: 6 quadrados. Características: imunidade a dano de veneno; pode usar a Ação de Ajuda. Ataques -- Disparo de Energia: ataque à distância, bônus de acerto igual às suas Habilidades, dano 1d4+1+Espírito.'],
            ['nome' => 'Concertar Autômatos / EB', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Quando usar a habilidade de Concertar em um autômato, pode agora recuperar PVs dele através de sua mana, curando 1d8 + Espírito.'],
            ['nome' => 'Aprimorador de Armas / FA', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Completa', 'alcance' => 'Corporal', 'duracao' => '12 horas',
                'descricao' => 'Você pode melhorar armas temporariamente, criando sinapses mágicas que aumentam seu desempenho. Ao gastar uma ação completa, escolha uma quantidade de armas igual ao seu atributo Espírito; essas armas recebem +1 em acerto e +1 em dano.'],
            ['nome' => 'Cinto de Utilidades', 'nivel' => 1, 'tipo' => 'Casual', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => '1 Hora / 10 Turnos',
                'notas' => ['O documento original grafa o nome desta habilidade como "Sinto de Utilidades" -- corrigido aqui para "Cinto de Utilidades" por ser claramente o termo pretendido (confirmado pelo requisito de "Cinto de Utilidades Avançado", no Nível 5).'],
                'descricao' => 'Seu cinto é quase como um bolsão mágico: sempre que pensar em um item comum, como um pedaço de corda, martelo ou sino, eles podem surgir no seu cinto para serem utilizados.'],
            ['nome' => 'Concertar', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => 'Corporal', 'duracao' => 'Uso',
                'descricao' => 'Com suas habilidades, você ganha a capacidade de concertar as coisas como se fosse num passe de mágica; isso vale para pequenos itens de até um metro quadrado.'],
            ['nome' => 'Energizar Arma / FA', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => 'Corporal', 'duracao' => '5 Turnos',
                'descricao' => 'Você sobrecarrega uma arma com energia através da sua mana; ela começa a causar mais 1d4 de dano de energia.'],
            ['nome' => 'Lança Cacarecos / BM', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Padrão', 'alcance' => 'Médio', 'duracao' => 'Constante',
                'descricao' => 'Você constrói uma arma que lança pequenos objetos como parafusos e pedras. Ela usa sua Precisão ou Espírito + seu bônus de Habilidade para o acerto, sendo o dano 1d6+Atributo.'],
            ['nome' => 'Lampião de Mana / BM', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Movimento', 'alcance' => 'Curto', 'duracao' => '2 horas',
                'descricao' => 'Um lampião abastecido de mana que não necessita de óleo para funcionar.'],
            // Nível 2
            ['nome' => 'Lançador de Bugigangas / BM', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Médio', 'duracao' => 'Imediato',
                'descricao' => 'Agora você possui a capacidade de lançar suas invenções com o Lança Cacarecos, tornando-as ataques. Assim, pode atacar duas vezes usando as bugigangas.'],
            ['nome' => 'Olho Mecânico', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Seu estudo de mecanismos lhe permitiu aprimorar sua visão para detalhes técnicos. Você pode enxergar fraquezas estruturais em construções e armadilhas, recebendo +2 em testes de Percepção e Investigação.'],
            ['nome' => 'Proficiência Exótica / FA', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Como um ferreiro arcano, você tem a capacidade de forjar itens mágicos, sejam acessórios, armas ou armaduras. Você possui a capacidade de se adaptar ao uso de vários tipos diferentes de equipamentos, só precisando de um tempo para se acostumar com seu uso, independente de serem itens de uso incomum.'],
            ['nome' => 'Seringa de Cura / BM', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => 'Corporal', 'duracao' => 'Uso',
                'descricao' => 'Constrói uma seringa que recupera a vida sua e de aliados em 1d4+2.'],
            ['nome' => 'Catapulta / BM', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Médio', 'duracao' => 'Uso',
                'descricao' => 'Você pode arremessar coisas até o alcance; em caso de ser algo danoso a um alvo, ela causa 2d12 de dano, como pedras e coisas pesadas.'],
            ['nome' => 'Gema de Proteção / BM', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Movimento', 'alcance' => 'Pessoal', 'duracao' => '1 hora',
                'descricao' => 'Você pode energizar uma gema que aumenta sua Defesa em +1 de CA.'],
            ['nome' => 'Corda de Laço', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => null, 'acao' => 'Padrão', 'alcance' => 'Curto', 'duracao' => null,
                'descricao' => 'Você possui uma corda que tem a capacidade de se atar sozinha, podendo ser utilizada para se prender a algo, amarrar objetos ou pessoas.'],
            // "Alarme*" (Nível 2, todos os campos em branco no documento original)
            // e "Elétrica choque" (idem) foram puladas -- rascunho inacabado,
            // mesma decisão já aplicada às demais classes.
            ['nome' => 'Fluido de Freio', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => '3x3', 'duracao' => null,
                'descricao' => 'Você possui um fluido que tem a capacidade de prender no lugar quem pisar sobre ele. Seu acerto é seu Espírito/Precisão + bônus de Habilidade.'],
            ['nome' => 'Rastreador', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Movimento', 'alcance' => '1km', 'duracao' => null,
                'descricao' => 'Você possui um rastreador capaz de rastrear sua própria mana em objetos onde ela esteja presente.'],
            ['nome' => 'Lente de Precisão', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Movimento', 'alcance' => 'Pessoal', 'duracao' => '5 turnos',
                'descricao' => 'Você ativa um sistema de mira avançado, podendo ser em seus óculos ou até mesmo uma lente em seu dispositivo, dando a capacidade de ampliar sua visão para auxiliar de diversos modos. O usuário ganha +2 de acerto para ataques à distância.'],
            ['nome' => 'Esferas Espinhosas', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => '15m', 'duracao' => null,
                'descricao' => 'Você dispara um projétil que se fragmenta em pequenas esferas cheias de espinhos; mesmo errando o alvo, ao acertar algo ela se fragmenta lançando estilhaços em uma área 2x2. Caso falhe em um teste de Agilidade, o alvo sofre 3d4 de dano perfurante.'],
            ['nome' => 'Mordedor / BM', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Curto', 'duracao' => '2 turnos',
                'descricao' => 'Você solta um pequeno dispositivo mecânico que se prende ao alvo com mandíbulas de metal, causando 2d6 de dano.'],
            ['nome' => 'Projétil Bumerangue', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => '10m', 'duracao' => 'Imediata',
                'descricao' => 'Você dispara um pequeno projétil guiado que ricocheteia entre os inimigos, acertando três alvos próximos que estejam até 3m de distância entre si, causando 1d6 em cada um.'],
            // Nível 3
            ['nome' => 'Adepto de Item Mágico', 'nivel' => 3, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você é experiente no uso e estudo de itens mágicos. Pode se sintonizar com até 4 itens mágicos ao mesmo tempo. Além disso, recebe +3 em testes de Arcanismo ou Ciência Mágica para identificar efeitos mágicos presentes em equipamentos e objetos encantados.'],
            ['nome' => 'Aprimorador Versátil / FA', 'nivel' => 3, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Aprimorador de Armas', 'gasto' => 'Nulo', 'acao' => 'Completa', 'alcance' => 'Corporal', 'duracao' => '12 horas',
                'descricao' => 'Sua prática lhe permite adaptar as melhorias de acordo com a situação. Quando aprimorar armas, você pode escolher substituir o bônus fixo de +1 por um efeito especial de curta duração, como: +1d4 de dano elemental (fogo, gelo, eletricidade ou ácido), ou +1 na iniciativa do portador.'],
            ['nome' => 'Dispositivo de Fuga', 'nivel' => 3, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Reação/Padrão', 'alcance' => 'Pessoal', 'duracao' => 'Imediato',
                'descricao' => 'Um pequeno dispositivo no seu cinto se ativa automaticamente quando você sofre um ataque corpo a corpo, desengajando-o para 3 quadrados de distância automaticamente. Após o uso, para a habilidade ser ativada novamente é necessário gastar uma ação padrão para reconstruir o dispositivo.'],
            ['nome' => 'Mãos Mecânicas / EB', 'nivel' => 3, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => '5 metros', 'duracao' => 'Constante',
                'descricao' => 'Constrói um par de mãos mecânicas que auxiliam em ações complexas. Elas têm a capacidade de auxiliar em testes de Mecânica e Prestidigitação, dando um bônus de +2, além de poderem segurar uma arma ou outro item médio sem penalidade.'],
            ['nome' => 'Olho para a Qualidade', 'nivel' => 3, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você possui a capacidade de identificar itens com uma qualidade acima da média, podendo rolar um teste de Arcanismo, Ciência Mágica ou Mecânica para identificar o real custo dos itens, com um bônus de +3 para esses casos.'],
            ['nome' => 'Projéteis Acelerados', 'nivel' => 3, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Médio', 'duracao' => 'Constante',
                'descricao' => 'Você impulsiona seus projéteis para maior impacto. Seus ataques à distância causam +1d4 de dano adicional.'],
            ['nome' => 'Máquina de Choque / BM', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Corporal', 'duracao' => 'Uso',
                'descricao' => 'Você carrega um amplificador de energia que pode ser usado para eletrocutar seus inimigos, causando 3d6 de dano elétrico. O alvo, após receber o dano, deve realizar um teste de Vigor ou ficará atordoado até o próximo turno.'],
            ['nome' => 'Flash de Gênio', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => 'Nulo', 'acao' => 'Reação', 'alcance' => '9m', 'duracao' => 'Uso',
                'descricao' => 'Você adquire a habilidade de encontrar soluções sob pressão. Quando você ou outra criatura visível a até 9 metros fizer um teste de habilidade ou de resistência, você pode usar sua reação para adicionar seu modificador de Espírito à jogada. Pode usar esta habilidade um número de vezes igual ao seu modificador de Espírito (mínimo de uma vez), recuperando a cada descanso longo.'],
            ['nome' => 'Parede Improvisada', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => '3 metros (2 quadrados)', 'duracao' => 'Variável',
                'descricao' => 'Você possui a capacidade de erguer uma parede improvisada com matérias que tiver à disposição, podendo ganhar +2/+5 de CA dependendo da sua cobertura com a parede.'],
            ['nome' => 'Bugiganga de Proximidade', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => '20m', 'duracao' => '6 horas',
                'descricao' => 'Você posiciona uma pequena mina explosiva que detona quando uma criatura passa pelo local. A explosão causa 2d12 de dano a quem estiver a um quadrado adjacente à mina.'],
            // Nível 4
            ['nome' => 'Mais Habilidoso 1', 'nivel' => 4, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Habilidades Aprimoradas', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Acerto e CD das Habilidades, assim somando +3 nas Rolagens e na Dificuldade proposta.'],
            ['nome' => 'Resistência Treinada', 'nivel' => 4, 'tipo' => 'Passiva', 'requisito' => 'Alguma Habilidade de Resistência', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você melhora o Bônus nos testes de Resistência, assim somando +3 nas Rolagens.'],
            ['nome' => 'Infusor Experiente / BM', 'nivel' => 4, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Infusor de Itens', 'gasto' => 'Nulo', 'acao' => 'Padrão', 'alcance' => 'Corporal', 'duracao' => 'Variável',
                'descricao' => 'Sua eficiência em manipular energia mágica melhora. O custo de mana para criar ou ativar uma infusão é reduzido em 1 PM.'],
            ['nome' => 'Pegando o Jeito', 'nivel' => 4, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Sua experiência com experimentos, erros e acertos o tornou mais resiliente ao fracasso. Sempre que falhar em um teste, você pode imediatamente tentar o mesmo teste novamente, recebendo +3 de bônus na segunda tentativa. Este efeito só pode ser usado até 3 vezes por descanso longo, e apenas uma vez por teste.'],
            ['nome' => 'Torreta Improvisada / EB', 'nivel' => 4, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Completa', 'alcance' => '5m (posicionamento)', 'duracao' => '25 PV',
                'descricao' => 'Monta uma pequena torreta automatizada que ataca inimigos próximos. A cada turno, dispara um projétil que causa 3d6+Espírito de dano. A torreta busca o alvo mais suscetível a ser acertado; o alvo realiza um teste de Agilidade contra a CD.'],
            ['nome' => 'Exoesqueleto', 'nivel' => 4, 'tipo' => 'Ativa', 'requisito' => 'Gema de Proteção', 'gasto' => '2PM', 'acao' => 'Movimento', 'alcance' => 'Pessoal', 'duracao' => '3 horas',
                'descricao' => 'Você ativa um exoesqueleto rudimentar que aumenta sua força e resistência. Durante a duração, você recebe +2 em testes de Força, Agilidade e +2 de CA.'],
            ['nome' => 'Fluido Modifica', 'nivel' => 4, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Fluido de Freio', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => '3x3', 'duracao' => null,
                'descricao' => 'Você possui a capacidade de modificar seu Fluido de Freio, podendo adicionar outros dispositivos a ele ou até mesmo alterar suas propriedades.'],
            // Nível 5
            ['nome' => 'Ataque Extra', 'nivel' => 5, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Quando realizar a Ação de ataque com a Ação P, pode realizar um segundo ataque com ela.'],
            ['nome' => 'Aço Dobrado', 'nivel' => 5, 'tipo' => 'Passiva', 'requisito' => 'Modificador ou Criador de Itens', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Corporal', 'duracao' => 'Constante',
                'descricao' => 'Você descobre processos para tornar suas armas ainda mais fortes. Armas criadas ou modificadas por você contam como mágicas para fim de superar resistência a danos e imunidades.'],
            ['nome' => 'Identificação Mágica', 'nivel' => 5, 'tipo' => 'Passiva', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => 'Toque', 'duracao' => '1 minuto',
                'notas' => ['Comentário do próprio autor no documento original: "No D&D é uma magia, tentei adaptar."'],
                'descricao' => 'Você concentra sua mana para analisar um objeto em suas mãos, mantendo-o em contato contínuo por 1 minuto. Se o objeto for mágico ou estiver imbuído com energia arcana, você descobre suas propriedades e como usá-lo.'],
            ['nome' => 'Cinto de Utilidades Avançado', 'nivel' => 5, 'tipo' => 'Passiva', 'requisito' => 'Cinto de Utilidades', 'gasto' => 'Nulo / 1PM', 'acao' => 'Padrão', 'alcance' => 'Toque', 'duracao' => '24h',
                'descricao' => 'Seu cinto de ferramentas está agora equipado com compartimentos especiais capazes de armazenar e manifestar objetos mágicos temporários. Uma vez por dia, você pode gastar 1 PM e retirar do cinto um item mágico comum ou incomum (à escolha do jogador e com aprovação do mestre). Somente um item mágico por dia.'],
            ['nome' => 'Seringa Aprimorada', 'nivel' => 5, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Seringa de Cura', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Corpo a corpo', 'duracao' => 'Uso',
                'descricao' => 'Você melhora seu conhecimento em medicina, tornando sua seringa mais eficiente: cura 2d4+2 PV.'],
            ['nome' => 'Granada Magnética / BM', 'nivel' => 5, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => '15m', 'duracao' => '3 turnos',
                'descricao' => 'Você joga uma granada que cria um campo magnético temporário. Criaturas usando armaduras metálicas têm que realizar um teste de Força para não cair, além de terem armas metálicas e dispositivos puxados.'],
            ['nome' => 'Gaiola Energética', 'nivel' => 5, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => '3m', 'duracao' => '3 turnos',
                'descricao' => 'Você joga uma pequena bugiganga que se expande e cria uma gaiola de energia ao redor de um alvo. O alvo deve realizar um teste de Agilidade para evitar ser preso; caso seja, fica 3 turnos preso. Para sair, deve realizar um teste de Força.'],
            ['nome' => 'Barreira de Energia', 'nivel' => 5, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => '3m', 'duracao' => '5 turnos',
                'descricao' => 'Posiciona um gerador de barreira que cria uma cobertura de energia em um raio de 3 metros do jogador, podendo ser ampliado o alcance com cada PM adicional gasto. Todos os aliados que sofrem ataques têm o dano reduzido em 1d10.'],
            ['nome' => 'Estacas de Choque', 'nivel' => 5, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => '6m', 'duracao' => '3 turnos',
                'descricao' => 'Você consegue fincar pequenas estacas elétricas no chão. Ao final do turno, inimigos a até 2 metros da estaca tomam 1d6 de dano elétrico e, se falharem em um teste de Vigor, ficam atordoados até o próximo turno. Caso finque mais estacas em diferentes pontos, elas se interligam, formando uma corrente de eletricidade, aumentando o dado em 1d6 para cada estaca fincada.'],
            ['nome' => 'Lança-Chamas Compacto', 'nivel' => 5, 'tipo' => 'Ativa', 'gasto' => 'Nulo', 'acao' => 'Padrão', 'alcance' => '3m em cone', 'duracao' => 'Instantâneo',
                'descricao' => 'Você ativa um lança-chamas improvisado, causando 2d6 de dano de fogo a todos os inimigos na área.'],
            ['nome' => 'Braço Mecânico de Impacto', 'nivel' => 5, 'tipo' => 'Ativa', 'requisito' => 'Mãos Mecânicas ou Exoesqueleto', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Corpo a corpo', 'duracao' => 'Instantâneo',
                'descricao' => 'Você ativa um mecanismo hidráulico no braço ou no exoesqueleto, desferindo um soco brutal. O ataque causa 3d6 de dano contundente e, se acertar, o alvo deve passar em um teste de Vigor ou ficará atordoado por 1 turno.'],
            ['nome' => 'Ganchos Retráteis / BM', 'nivel' => 5, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Movimento', 'alcance' => '12m', 'duracao' => 'Instantâneo',
                'descricao' => 'Você dispara um gancho retrátil que pode ser usado para se mover rapidamente. Pode alcançar locais elevados ou se puxar até um inimigo, podendo realizar um ataque corpo a corpo imediatamente após o movimento.'],
            // Nível 6
            ['nome' => 'Construção Impecável', 'nivel' => 6, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => null, 'duracao' => 'Constante',
                'descricao' => 'Você se aprimorou a ponto de todas as suas criações de equipamentos e itens se tornarem obras-primas. Seus itens não enferrujam, não furam, não desfiam nas bordas ou mostram sinais de envelhecimento; além disso, possuem resistência a todos os danos. Um item criado/modificado por você só pode ser destruído por um efeito capaz de destruir itens mágicos.'],
            ['nome' => 'Mestre de Itens Mágicos / FA', 'nivel' => 6, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Adepto de Item Mágico', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Toque', 'duracao' => 'Constante',
                'descricao' => 'Seu domínio sobre artefatos mágicos é incomparável. Agora pode se sintonizar com até 6 itens mágicos simultaneamente. Ao analisar um item que não seja lendário, você automaticamente identifica seus efeitos sem necessidade de teste; para itens lendários, ainda pode realizar testes com o bônus de Adepto.'],
            ['nome' => 'Aprimorador de Armas Avançado / FA', 'nivel' => 6, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Aprimorador Versátil', 'gasto' => 'Variável (materiais)', 'acao' => 'Completa', 'alcance' => 'Corporal', 'duracao' => 'Permanente (até ser removido)',
                'descricao' => 'Agora você pode aprimorar armas permanentemente, usando materiais raros, gemas ou outros recursos. O bônus ou efeito depende da qualidade do aprimoramento e dos materiais usados. Tipos de aprimoramento por nível: Comum (nível 1) +1, Intermediário (nível 3) +2, Avançado (nível 6) +3. Aprimoramento com recursos, exemplos: Gema de Fogo (+1d6 de fogo), Gema de Gelo (+1d6 de gelo), Gema de Vento (aumenta o alcance da arma); Azarkium, Éster e Adamantina apareciam como materiais adicionais na tabela do documento original, mas sem efeito preenchido (rascunho inacabado).'],
            ['nome' => 'Infusor Mestre / BM', 'nivel' => 6, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Infusor Experiente', 'gasto' => 'Nulo', 'acao' => 'Padrão', 'alcance' => 'Corporal', 'duracao' => 'Variável',
                'descricao' => 'Você atingiu o auge da infusão mágica. Além de manter o custo de mana reduzido, você pode manter simultaneamente um número de itens infundidos igual ao seu nível total.'],
            ['nome' => 'Engrenagem de Supressão', 'nivel' => 6, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => '10m', 'duracao' => 'Até ser removida',
                'descricao' => 'Dispara uma engenhoca que se prende a um inimigo, interrompendo seu fluxo de mana. O alvo sofre -3 para acerto com habilidades que utilizem mana. Pode ser removida com um teste de Força.'],
            ['nome' => 'Pulso Eletromagnético', 'nivel' => 6, 'tipo' => 'Ativa', 'gasto' => '3PM', 'acao' => 'Padrão', 'alcance' => '20m', 'duracao' => 'Instantâneo',
                'descricao' => 'Emite um pulso de energia que desativa temporariamente dispositivos mecânicos e mágicos. Para reativar os dispositivos, é necessário realizar um teste de Ciência Mágica.'],
            // Nível 7
            ['nome' => 'Mais Habilidoso 2', 'nivel' => 7, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'requisito' => 'Mais Habilidoso 1', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Acerto e CD das Habilidades, assim somando +4 nas Rolagens e na Dificuldade proposta.'],
            ['nome' => 'Campo de Supressão', 'nivel' => 7, 'tipo' => 'Ativa', 'gasto' => '3PM', 'acao' => 'Completa', 'alcance' => '4m de raio', 'duracao' => '5 turnos',
                'descricao' => 'Posiciona um campo que anula efeitos mágicos em uma área de 4x4 de raio. Magias lançadas dentro ou que cruzem o campo têm 50% de chance de falhar. Pessoas que tentarem lançar magia dentro do campo têm desvantagem.'],
            // Nível 8
            ['nome' => 'Alma do Artífice', 'nivel' => 8, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Sempre que um item infundido for ativado, você recupera 1PM (1 vez por turno).'],
            ['nome' => 'Criação Suprema', 'nivel' => 8, 'tipo' => 'Passiva', 'gasto' => '5PM e 25 PO por dia', 'acao' => null, 'alcance' => 'Pessoal', 'duracao' => 'Permanente',
                'descricao' => 'Você alcançou o auge da maestria artesanal, capaz de forjar um artefato único de poder lendário, vinculado para sempre à sua alma. O processo exige um período de tempo consecutivo de trabalho, gastando 5 PM e 25 PO por dia. Ao final, você cria um item mágico de raridade lendária, aprovado pelo mestre. O item é eternamente conectado à sua alma: você está sempre sintonizado a ele, sem ocupar um espaço de sintonização; nenhuma outra criatura pode se sintonizar a ele enquanto você viver; você ignora quaisquer requisitos normalmente necessários para sua sintonização. Desde que esteja no mesmo plano de existência que o item, você pode invocá-lo instantaneamente para sua mão ou corpo (se for algo vestível ou de empunhar). Caso o item seja destruído, você pode gastar 60 dias de trabalho para recriá-lo, sem custo adicional de PM, mas mantendo o gasto de 25 PO/dia.'],
            ['nome' => 'Arsenal Sobrecarregado / FA', 'nivel' => 8, 'tipo' => 'Ativa', 'gasto' => '3PM', 'acao' => 'Movimento', 'alcance' => 'Pessoal', 'duracao' => '5 turnos',
                'descricao' => 'Você ativa um modo de sobrecarga em suas armas, aumentando sua letalidade. Durante os próximos cinco turnos, todos os seus ataques causam +2d6 de dano adicional e têm +2 de acerto. Ao final dos turnos, suas armas sobrecarregadas ficam superaquecidas, demorando 2 turnos para esfriarem.'],
        ];
    }

    private function magiasMago(): array
    {
        return [
            // Nível 0 (truques)
            ['nome' => 'Relampejo (Booming Blade)', 'nivel' => 0, 'componentes' => '1PM, Somático', 'acao' => 'Movimento', 'alcance' => 'Toque', 'duracao' => 'Imediato / toque',
                'notas' => ['Marcado no documento original como "Reprovada ass Jonas" e "Aprovado GuiMM" -- aprovações/reprovações de mesa mantidas como referência, não afetam a transcrição.'],
                'descricao' => 'Encanta uma arma com as características de um trovão; caso a criatura não se mova em 1 turno, uma descarga elétrica vai atingi-la. O dano varia de acordo com o tamanho da arma encantada: munição 1d4, armas leves 1d6, médias 1d8 e grandes 1d12. Para cada mana adicional aumenta em 1 dado de dano. Obs.: caso o encantamento seja lançado em um arco, é possível disparar até 2 flechas com o efeito, porém o atirador deve se mover para não tomar o dano.'],
            ['nome' => 'Chamudar (Control Flames)', 'nivel' => 0, 'componentes' => '0PM, Somático, Verbal, Material (chamas não mágicas)', 'acao' => 'Ação', 'alcance' => '25m', 'duracao' => '1h / Concentração',
                'notas' => ['Marcado no documento original como "ass: Jonas" e "Aprovado GuiMM".'],
                'descricao' => 'Com esse truque é possível manipular um fogo não mágico ao seu desejo, podendo criar cheiros e cores; seu tamanho pode no máximo dobrar. Obs.: é permitido aumentar o fogo de forma natural colocando mais combustível, mas o limite do controle seria o equivalente a uma esfera de 1,5m de diâmetro, podendo ser dividido no máximo em 3 esferas menores.'],
            ['nome' => 'Pula Fogueira (Create Bonfire)', 'nivel' => 0, 'componentes' => '0PM, Verbal, Material (madeira)', 'acao' => 'Ação', 'alcance' => '15m', 'duracao' => '1h (fora de combate) / 1 min (em combate)',
                'notas' => ['Marcada no documento original como "(em análise / não usar)" e "Aprovado GuiMM" -- mantida aqui, com a ressalva preservada.'],
                'descricao' => 'É possível criar uma fogueira com 1,5m de diâmetro; para se esquivar, a criatura deve ser bem-sucedida em uma salvaguarda de Agilidade -- caso não passe, toma 1d8 de dano de fogo; se bem-sucedida, não toma dano, mas a fogueira continua no local até o final do combate. Caso sejam adicionados 2 ou mais pontos de mana e a criatura falhe no teste, é decidido em 1d4 a quantidade de turnos que ela vai tomar mais 1d8 de dano. Para cada ponto de mana a área aumenta em 1m de diâmetro e o dano aumenta em 1d8.'],
            ['nome' => 'Vagalumes (Dancing Lights)', 'nivel' => 0, 'componentes' => '0PM, Verbal, Material (faíscas)', 'acao' => 'Ação', 'alcance' => '45m', 'duracao' => 'Concentração / Batalha 1 min',
                'notas' => ['Marcada no documento original como "(em análise / não usar)" e "Aprovado GuiMM" -- mantida aqui, com a ressalva preservada.'],
                'descricao' => 'Canalizando energia mágica em faíscas, é capaz de dar forma e "vida" a elas, criando 3 esferas formadas por uma luz meio opaca com diâmetro de 0,3m, mas cuja luz ilumina até um máximo de 9m; uma esfera só pode ficar até 12m de distância das outras. É possível mudar seu formato e cor, porém não é possível deixá-las translúcidas, e a maior imagem possível de ser feita é de tamanho médio.'],
            ['nome' => 'Elemental Básico (Elementalism) / A', 'nivel' => 0, 'componentes' => '0PM, Verbal', 'acao' => 'Ação', 'alcance' => '9m', 'duracao' => '1h',
                'notas' => ['Marcada no documento original como "ass: Jonas".'],
                'descricao' => 'Você domina o básico de todos os elementos (água, terra, fogo, ar, luz, trevas) e é capaz de manipular uma pequena parte deles sem esforço -- movimentos simples e sem esforço, desde usar o vento para fechar uma porta até escrever uma mensagem na poeira, limitado a truques inofensivos com tamanho de 1,5m de diâmetro. Caso haja intervenção de alguma criatura viva, a ação não pode ser realizada (ex.: não é possível usar o vento para fechar uma janela que alguém está segurando, nem criar um capacete de água para afogar alguém).'],
            ['nome' => 'Flecha de Fogo (Fire Bolt)', 'nivel' => 0, 'componentes' => '1PM, Somático, Verbal', 'acao' => 'Ação', 'alcance' => '36m', 'duracao' => 'Instantâneo',
                'notas' => ['Marcada no documento original como "ass: Jonas".'],
                'descricao' => 'A criatura acertada recebe 1d10 de dano de fogo, e pode incendiar objetos. Para cada ponto de mana adicional é possível acrescentar mais uma flecha de fogo, e a cada 4 flechas é decidido em 1d4 quantos turnos o alvo vai sofrer dano de queimadura.'],
            ['nome' => 'Amigo Estou Aqui (Friends)', 'nivel' => 0, 'componentes' => '0PM, Somático ou Verbal (ao toque, somático)', 'acao' => 'Ação', 'alcance' => '6m', 'duracao' => '1h / 1 min em combate',
                'notas' => ['Marcada no documento original como "ass: jonas".'],
                'descricao' => 'Emanando a quantidade certa de mana, é possível fazer com que outras criaturas sintam-se favoráveis a você, vendo-o como um amigo. O efeito acaba depois do tempo ou caso o alvo sofra algum tipo de dano; ao final do efeito o alvo saberá que foi enfeitiçado, e feitiços de efeitos similares (provindos do mesmo conjurador) não vão funcionar dentro de 24h. Concede vantagem em testes sociais com este ser.'],
            ['nome' => 'Sopro Gélido (Frostbite)', 'nivel' => 0, 'componentes' => '1PM, Somático, Verbal', 'acao' => 'Ação', 'alcance' => '9m', 'duracao' => 'Instantâneo',
                'notas' => ['Marcada no documento original como "ass: jonas".'],
                'descricao' => 'Proclamando as palavras certas e canalizando mana no sopro, faz com que o sopro ganhe efeitos gélidos, em um cone de 9m chegando no ponto mais distante a 3m de largura. As criaturas devem fazer uma salvaguarda de Vigor; para as que falharem, tomam 2d6 de dano gélido e terão desvantagem no próximo ataque. Para cada ponto de mana adicional é adicionado 1d6.'],
            // Nível 1
            ['nome' => 'Área Escorregadia (conjuração)', 'nivel' => 1, 'componentes' => '1PM, Verbal, Material (+ pele de porco ou manteiga)', 'acao' => 'Ação', 'alcance' => '18m', 'duracao' => '1 min',
                'notas' => ['Marcada no documento original como "ass: ptolotti".'],
                'descricao' => 'Graxa escorregadia cobre o solo em um quadrado de 3 metros centrado em um ponto dentro do alcance, tornando essa área em terreno difícil pela duração. Quando a graxa aparece, cada criatura de pé na área deve ser bem-sucedida num teste de resistência de Agilidade ou cairá no chão. Uma criatura que entre na área ou termine seu turno nela deve ser bem-sucedida num teste de resistência de Agilidade ou cairá no chão.'],
            ['nome' => 'Couro Mágico (Armadura Arcana)', 'nivel' => 1, 'componentes' => '2PM, Somático, Verbal, Material (+ pedaço de couro curado)', 'acao' => 'Ação', 'alcance' => 'Toque', 'duracao' => '8h',
                'notas' => ['Marcada no documento original como "ass: ptolotti".'],
                'descricao' => 'Você imbui um pedaço de couro com magia e ele se envolve na criatura voluntária, que fica envolta desse couro mágico, tornando sua CA 13 + o modificador de Agilidade. A magia acaba se você a dissipar usando uma ação ou o alvo colocar uma armadura.'],
            ['nome' => 'Detectar Magia (adivinhação, ritual)', 'nivel' => 1, 'componentes' => '1PM, Verbal', 'acao' => 'Ação', 'alcance' => 'Pessoal', 'duracao' => 'Concentração até 10 min',
                'notas' => ['Marcada no documento original como "ass: ptolotti".'],
                'descricao' => 'Pela duração, você sente a presença de magia a até 9 metros de você. Se sentir magia dessa forma, pode usar sua ação para ver uma aura suave em volta de qualquer criatura ou objeto visível na área que carrega magia, e descobre a origem da magia. A magia pode penetrar a maioria das barreiras, mas é bloqueada por 30cm de rocha, 2,5cm de metal comum, uma fina camada de chumbo, ou 90cm de madeira ou terra.'],
            ['nome' => 'Disco Flutuante de Tenser (conjuração, ritual)', 'nivel' => 1, 'componentes' => '1PM, Somático, Verbal, Material (+ 1 gota de mercúrio, consumível)', 'acao' => 'Ação', 'alcance' => '9m', 'duracao' => '1h',
                'notas' => ['Marcada no documento original como "ass: ptolotti".'],
                'descricao' => 'Essa magia cria um plano horizontal circular de energia de 90cm de diâmetro por 2,5cm de espessura, que flutua 90cm acima do chão em um espaço desocupado à sua escolha, dentro do alcance. O disco permanece pela duração e pode suportar até 250 quilos -- se mais peso for colocado nele, a magia termina e tudo em cima do disco cai no chão. O disco é imóvel enquanto você estiver a até 6 metros dele; se você se afastar mais, o disco seguirá você, mantendo-se a 6 metros. Ele pode atravessar terreno irregular, subir ou descer escadas, encostas e similares, mas não pode atravessar mudanças de elevação de 3 metros ou mais. Se você se afastar mais de 30 metros do disco, a magia acaba.'],
            ['nome' => 'Disfarçar-se (ilusão)', 'nivel' => 1, 'componentes' => '2PM, Verbal, Material (+ componente)', 'acao' => 'Ação', 'alcance' => 'Pessoal', 'duracao' => '1h',
                'notas' => ['Marcada no documento original como "ass: jonas".'],
                'descricao' => 'Você faz com que você mesmo -- incluindo roupas, armadura, armas e outros pertences -- pareça diferente até a magia acabar ou até usar sua ação para dispensá-la. Pode parecer 30cm mais baixo ou mais alto, e magro, gordo ou entre ambos, mas não pode mudar o tipo do seu corpo (deve manter a mesma disposição básica de membros). As mudanças não sustentam uma inspeção física. Para perceber o disfarce, uma criatura pode usar sua ação para inspecionar sua aparência com um teste de Investigação contra a CD da sua magia. Usando um componente (material genético, normalmente misturado a suco de maçã), é possível também imitar a voz da criatura portadora do material, sem mudar o limite de 30cm maior ou menor.'],
            ['nome' => 'Escudo Arcano', 'nivel' => 1, 'componentes' => '1PM, Somático', 'acao' => 'Reação', 'alcance' => 'Pessoal', 'duracao' => 'Instantâneo',
                'notas' => ['Marcada no documento original como "(essa tá feita) (ass: ptolotti)".'],
                'descricao' => 'Ergue um escudo arcano em volta de si, aumentando sua CA em 3. Obs.: não pode ser usado em aliados.'],
            ['nome' => 'Escrita Ilusória (ilusão, ritual)', 'nivel' => 1, 'componentes' => '1PM, Somático, Material (+ tinta a base de chumbo, 3 aunker, consumida pela magia)', 'acao' => '1 min', 'alcance' => 'Toque', 'duracao' => '10 dias',
                'descricao' => 'Você escreve em um pergaminho, papel ou material adequado e tinge-o com uma poderosa ilusão que permanece pela duração. Para você e para qualquer criatura que designar ao conjurar, a escrita parece normal, escrita com sua caligrafia, transmitindo a mensagem desejada. Para todos os outros, a escrita aparece como se tivesse sido escrita com uma caligrafia desconhecida ou mágica ininteligível. Alternativamente, você pode fazer a escrita parecer uma mensagem totalmente diferente, escrita com caligrafia e idioma diferentes (desde que você conheça o idioma). Se a magia for dissipada, tanto a escrita original quanto a ilusória desaparecem. Uma criatura com visão verdadeira pode ler a mensagem escondida.'],
            ['nome' => 'Identificação (adivinhação, ritual)', 'nivel' => 1, 'componentes' => '1PM, Somático, Verbal, Material (+ uma pedra preciosa: rubi, esmeralda, safira ou diamante, e pena de cisne)', 'acao' => '1 min', 'alcance' => 'Toque', 'duracao' => 'Instantâneo',
                'notas' => ['Marcada no documento original como "ass: ptolotti".'],
                'descricao' => 'Você escolhe um objeto que deve tocar durante toda a conjuração. Se for um item mágico ou objeto imbuído por magia, você descobre suas propriedades e como usá-lo, se exige sintonia e quantas cargas tem, se aplicável. Você descobre quaisquer magias afetando o item e quais são; se o item foi criado por magia, você descobre que magia o criou. Se tocar uma criatura durante toda a conjuração, você descobre quais magias, se houver, estão afetando-a atualmente.'],
            // "Início do Arcano" e "Meditação Arcana", embora fisicamente listadas
            // aqui no meio do Nível 1 de magias no documento original, são
            // habilidades de classe genéricas (Tipo: Passiva / Magia ritual-Passiva),
            // não feitiços do grimório -- já cadastradas no módulo "habilidades" (ver
            // habilidadesMago()), não duplicadas aqui.
            ['nome' => 'Mísseis Mágicos (evocação)', 'nivel' => 1, 'componentes' => '1PM, Verbal', 'acao' => 'Ação', 'alcance' => '36m', 'duracao' => 'Instantânea',
                'notas' => ['Marcada no documento original como "ass: ptolotti".'],
                'descricao' => 'Você cria três dardos brilhantes de energia mística. Cada dardo atinge uma criatura à sua escolha, que você pode ver, dentro do alcance. Um dardo causa 1d4+1 de dano de energia ao alvo. Todos os dardos atingem simultaneamente e você pode direcioná-los para atingir uma criatura ou várias. Para cada ponto de mana adicional é adicionado mais um dardo.'],
            ['nome' => 'Onda Trovejante (evocação)', 'nivel' => 1, 'componentes' => '1PM', 'acao' => 'Ação', 'alcance' => 'Pessoal', 'duracao' => 'Instantâneo',
                'descricao' => 'Uma onda de força trovejante varre tudo a partir de você. Cada criatura num cubo de 4,5 metros originado em você deve realizar um teste de resistência de Vigor. Se falhar, sofrerá 2d8 de dano trovejante e será empurrada 3 metros para longe de você; se obtiver sucesso, sofrerá metade desse dano e não será empurrada. Objetos soltos completamente dentro da área também são empurrados 3 metros, e a magia emite um ressonante barulho de trovão audível a até 90 metros. Para cada ponto de mana adicional é adicionado 1d8.'],
            ['nome' => 'Orbe Cromática (evocação)', 'nivel' => 1, 'componentes' => '1PM, Somático, Verbal, Material (+ um diamante, valendo no mínimo 20 aureon)', 'acao' => 'Ação', 'alcance' => '24m', 'duracao' => 'Instantânea',
                'descricao' => 'Você arremessa uma esfera de energia de 12cm de diâmetro numa criatura que possa ver dentro do alcance. Escolha ácido, frio, fogo, elétrico, veneno ou trovejante para o tipo de orbe e realize um ataque à distância com magia -- se atingir, a criatura sofre 3d8 de dano do tipo escolhido. Para cada 2PM adicionais, adiciona mais uma orbe do mesmo elemento.'],
            ['nome' => 'Parede Arcana / Escudo Arcano (abjuração)', 'nivel' => 1, 'componentes' => '1PM, Somático', 'acao' => 'Reação', 'alcance' => '3m', 'duracao' => '1 rodada',
                'descricao' => 'Em um movimento de reflexo, é possível criar uma barreira mágica translúcida de 2m de diâmetro (formato hexagonal) que protege de ataques provenientes de uma única direção, dando +5 de CA até o final do turno. Caso o inimigo acerte, a parede é quebrada e o dano reduzido pela metade. Obs.: não funciona contra ataques corpo a corpo, mas pode bloquear projéteis guiados.'],
            ['nome' => 'Passos Longos (transmutação)', 'nivel' => 1, 'componentes' => '1PM, Somático', 'acao' => 'Ação', 'alcance' => 'Toque', 'duracao' => '1h',
                'descricao' => 'Você toca uma criatura. O deslocamento do alvo aumenta em 6 metros até a magia acabar. Para cada mana adicional é possível aumentar em 1 o número de criaturas afetadas.'],
            ['nome' => 'Passos do Andarilho / Passos Longos (transmutação) / A', 'nivel' => 1, 'componentes' => '1PM, Somático', 'acao' => 'Movimento', 'alcance' => 'Pessoal', 'duracao' => '10 min ou 3 turnos (em combate)',
                'descricao' => 'Como mago andarilho que vive viajando e buscando novas magias, você percebe que está gastando muito tempo se locomovendo, e desenvolve uma magia que realiza dobras no espaço ao seu redor, diminuindo a distância entre você e seu destino -- agora todo passo que você dá é dobrado. Obs.: efeito não aplicado em montarias ou transportes.'],
            ['nome' => 'Proteção contra o Bem e Mal (abjuração)', 'nivel' => 1, 'componentes' => '1PM, Somático + Verbal, Material (+ água benta ou pó de prata, consumível, + um artefato de concentração)', 'acao' => 'Ação', 'alcance' => 'Toque', 'duracao' => 'Concentração até 10 min',
                'descricao' => 'Até a magia acabar, uma criatura voluntária que você tocar estará protegida contra certos tipos de criaturas: aberrações, celestiais, corruptores, elementais, fadas e mortos-vivos. Criaturas desses tipos têm desvantagem nas jogadas de ataque contra o alvo; o alvo não pode ser enfeitiçado, amedrontado ou possuído por elas, e se já estiver, ganha vantagem em qualquer novo teste de resistência contra o efeito relevante. Quando o usuário utilizar um artefato e segurá-lo em uma das mãos, ganha +1d8 para ajudar na concentração dessa magia.'],
            ['nome' => 'Queda Suave (transmutação)', 'nivel' => 1, 'componentes' => '1PM, Verbal, Material (+ uma pena ou pluma similar)', 'acao' => 'Reação', 'alcance' => '18m', 'duracao' => '1 minuto',
                'descricao' => 'Escolha até cinco criaturas dentro do alcance. A taxa de queda de uma criatura é reduzida para 18 metros por rodada, até o fim da magia. Se a criatura aterrissar antes da magia acabar, não sofre dano de queda, pode aterrissar em pé, e a magia termina para essa criatura.'],
            ['nome' => 'Raio de Bruxa (evocação)', 'nivel' => 1, 'componentes' => '1PM, Verbal, Material (+ um galho de árvore atingida por um relâmpago)', 'acao' => 'Ação', 'alcance' => '9m', 'duracao' => 'Concentração, até 1 min',
                'descricao' => 'Um raio crepitante de energia azul é arremessado em uma criatura dentro do alcance, formando um arco elétrico contínuo entre você e o alvo. Faça um ataque à distância com magia; se atingir, o alvo sofre 1d12 de dano elétrico e tem dificuldade para se locomover. Em cada um dos seus turnos, pela duração, você pode usar sua ação para causar 1d12 de dano elétrico automaticamente. A magia acaba se você usar sua ação para outra coisa, se o alvo sair do alcance, ou se você tiver cobertura total para ele. Para cada PM adicional, aumenta o dano em 1d12.'],
            ['nome' => 'Salto (transmutação)', 'nivel' => 1, 'componentes' => '1PM, Verbal, Material (+ 1 perna de sapo ou gafanhoto)', 'acao' => 'Ação bônus', 'alcance' => 'Toque', 'duracao' => '1 minuto',
                'descricao' => 'Você toca uma criatura. A distância de salto da criatura é triplicada até a magia acabar.'],
            ['nome' => 'Sem Ruído (conjuração)', 'nivel' => 1, 'componentes' => '1PM, Verbal, Material (+ lã e óleo, consumíveis)', 'acao' => 'Ação', 'alcance' => '18m', 'duracao' => '1h',
                'descricao' => 'Essa magia é o primeiro passo para treinar e aprender a magia "Silêncio", pois remove o ruído de objetos -- por exemplo, se jogada contra um pote de flor e ele for quebrado, não fará barulho nenhum.'],
            ['nome' => 'Servo Invisível (conjuração, ritual)', 'nivel' => 1, 'componentes' => '1PM, Verbal, Material (+ linha, serragem e barro/terra, consumíveis)', 'acao' => 'Ação', 'alcance' => '18m', 'duracao' => '1h',
                'descricao' => 'Essa magia cria uma força invisível, sem mente e sem forma, que realiza tarefas simples ao seu comando até a magia acabar. O servo aparece em um espaço desocupado dentro do alcance, com CA 10, 1 ponto de vida, Força 2, e não pode atacar; se cair a 0 pontos de vida, a magia acaba. Uma vez em cada um dos seus turnos, com uma ação bônus, você pode comandar o servo mentalmente para se mover até 4,5 metros e interagir com um objeto -- buscar coisas, limpar, consertar, dobrar roupas, acender chamas, servir comida ou derramar vinho, por exemplo. Se você comandar o servo a realizar uma tarefa que o afastaria a mais de 18 metros de você, a magia termina.'],
            ['nome' => 'Sono (encantamento)', 'nivel' => 1, 'componentes' => '2PM, Verbal, Material (+ incenso, pétalas de rosas ou lavanda queimados, consumíveis, em um turíbulo de ouro)', 'acao' => 'Ação', 'alcance' => '36m ou 6m de raio / 24 quadrados', 'duracao' => '1 min / 3h',
                'descricao' => 'Essa magia põe as criaturas num entorpecimento/sono leve mágico. Jogue 5d8: o total é a quantidade de pontos de vida das criaturas afetadas. As criaturas numa área de 6 metros de raio, centrada no ponto escolhido dentro do alcance, são afetadas em ordem ascendente de pontos de vida atuais (ignorando inconscientes). Cada criatura afetada cai inconsciente até a magia acabar, sofrer dano ou alguém usar sua ação para sacudi-la/esbofeteá-la. Subtraia os pontos de vida de cada criatura do total antes de seguir para a próxima. Mortos-vivos e criaturas imunes a serem enfeitiçadas não são afetados. Para cada PM utilizado a mais, aumenta 2d8.'],
            // Nível 2
            ['nome' => 'Alohomora / Arrombar (transmutação)', 'nivel' => 2, 'componentes' => '1PM, Verbal', 'acao' => 'Ação', 'alcance' => '18m', 'duracao' => 'Instantâneo',
                'descricao' => 'Escolha um objeto que você possa ver dentro do alcance -- uma porta, caixa, baú, par de algemas, cadeado ou outro objeto que previna acesso. Um alvo fechado por uma fechadura mundana, preso ou barrado, torna-se destrancado, destravado e desbloqueado (se tiver múltiplas fechaduras, apenas uma é destrancada). Se o alvo estiver travado pela magia Tranca Arcana, essa magia é suprimida por 10 minutos. Quando você conjurar essa magia, uma batida forte, audível a até 90 metros, emana do objeto alvo.'],
            ['nome' => 'Aumentar/Reduzir (transmutação)', 'nivel' => 2, 'componentes' => '1PM, Verbal, Material (+ pó de madeira ou ferro)', 'acao' => 'Ação', 'alcance' => '9m', 'duracao' => '1 min / 1h (fora de combate)',
                'descricao' => 'Você faz com que uma criatura ou objeto que possa ver dentro do alcance fique maior ou menor pela duração (não pode ser algo vestido ou carregado). Se o alvo for involuntário, ele faz um teste de resistência de Vigor; se for bem-sucedido, a magia não surte efeito. Se o alvo for uma criatura, tudo que ela veste ou carrega muda de tamanho com ela. Aumentar: o tamanho dobra em todas as dimensões, o peso é multiplicado por oito, eleva a categoria de tamanho (ex.: Médio para Grande); até o fim da magia, o alvo tem vantagem em testes de Força e resistência de Força, suas armas crescem e causam +1d4 de dano extra. Reduzir: o tamanho é reduzido à metade, o peso a um oitavo, reduz a categoria de tamanho; o alvo tem desvantagem em testes de Força e resistência de Força, suas armas diminuem e causam 1d4 de dano a menos (mínimo 1).'],
            ['nome' => 'Aura Mágica de Nystul (ilusão)', 'nivel' => 2, 'componentes' => '2PM, Verbal', 'acao' => 'Ação', 'alcance' => 'Toque', 'duracao' => '24h',
                'descricao' => 'Você coloca uma ilusão em uma criatura ou objeto que tocar, fazendo com que magias de adivinhação revelem informações falsas sobre ele. O alvo deve ser uma criatura voluntária ou objeto não carregado/vestido por outra criatura. Escolha um ou ambos os efeitos: Aura Falsa (modifica a forma como o alvo aparece para magias que detectam auras mágicas -- pode fazer um objeto não-mágico parecer mágico, ou mudar sua aura para parecer de outra escola) ou Máscara (modifica a forma como o alvo aparece para magias que detectam tipos de criaturas -- você escolhe o tipo de criatura que o alvo aparenta ser). Se conjurada na mesma criatura/objeto a cada dia por 30 dias com o mesmo efeito, a ilusão dura até ser dissipada.'],
            ['nome' => 'Boca Encantada (ilusão, ritual)', 'nivel' => 2, 'componentes' => '1PM, Verbal, Material (+ um pedaço de favo de mel e pó de jade valendo 1 aunker, consumidos)', 'acao' => 'Conjuração 1 min', 'alcance' => '9m', 'duracao' => 'Até ser dissipada',
                'descricao' => 'Você implanta uma mensagem (até 25 palavras) em um objeto dentro do alcance, que é pronunciada quando uma condição de ativação é satisfeita. Escolha um objeto visível não vestido/carregado, fale a mensagem e determine a circunstância de ativação (baseada em condições visuais ou audíveis a até 9 metros do objeto). Quando a circunstância ocorrer, a "boca encantada" aparece no objeto (ou em uma boca existente nele) e recita a mensagem com sua voz e volume. Você pode fazer a magia acabar após a primeira mensagem ou repeti-la sempre que a circunstância ocorrer.'],
            ['nome' => 'Chama Contínua (evocação) / C', 'nivel' => 2, 'componentes' => '1PM, Verbal, Material (+ pó de rubi no valor de 2 aunkers, consumido)', 'acao' => 'Ação', 'alcance' => 'Toque', 'duracao' => 'Até ser dissipada',
                'descricao' => 'Uma chama, que produz iluminação equivalente a uma tocha, surge de um objeto que você tocar. O efeito é parecido com o de uma chama normal, mas não produz calor e não consome oxigênio. Pode ser coberta ou escondida, mas não sufocada ou extinta.'],
            ['nome' => 'Coroa da Loucura (encantamento)', 'nivel' => 2, 'componentes' => '1PM, Verbal, Material (+ patas de insetos, consumível)', 'acao' => 'Ação', 'alcance' => '36m', 'duracao' => 'Concentração, 1 min',
                'descricao' => 'Um humanoide à sua escolha, visível dentro do alcance, deve ser bem-sucedido num teste de resistência de Espírito ou ficará enfeitiçado por você pela duração. O alvo enfeitiçado deve usar sua ação antes de se mover, em cada turno, para realizar um ataque corpo a corpo contra uma criatura (diferente de si mesmo) que você escolher mentalmente; se você não escolher um alvo ou não estiver no alcance, ele age normalmente. Nos seus turnos seguintes, você deve usar sua ação para manter o controle, ou a magia termina. O alvo pode repetir o teste de resistência ao final de cada turno dele; se obtiver sucesso, a magia termina.'],
            ['nome' => 'Despedaçar (evocação)', 'nivel' => 2, 'componentes' => '2PM, Verbal, Material (+ lasca de mica, consumível)', 'acao' => 'Ação', 'alcance' => '18m', 'duracao' => 'Instantâneo',
                'descricao' => 'Um alto som estridente e dolorosamente intenso emerge de um ponto à sua escolha dentro do alcance. Cada criatura numa esfera de 3 metros de raio centrada no ponto deve fazer um teste de resistência de Vigor: sofre 3d8 de dano trovejante se falhar, ou metade se obtiver sucesso. Uma criatura feita de material inorgânico (pedra, cristal, metal) tem desvantagem nesse teste. Um objeto não-mágico não vestido/carregado na área também sofre o dano. Para cada PM adicional aumenta em 1d10 o dano.'],
            ['nome' => 'Detectar Pensamentos (adivinhação)', 'nivel' => 2, 'componentes' => '1PM, Verbal, Material', 'acao' => 'Ação', 'alcance' => 'Pessoal', 'duracao' => 'Concentração 1 min / 15 min (fora de combate)',
                'descricao' => 'Pela duração, você pode ler os pensamentos de certas criaturas. Focando sua mente (com sua ação) em uma criatura visível a até 9 metros com Inteligência 3 ou superior e que fale algum idioma, você descobre inicialmente seus pensamentos superficiais. Com uma ação, pode mudar o foco ou sondar mais profundamente -- a criatura faz um teste de resistência de Espírito; se falhar, você aprende seu raciocínio, estado emocional e algo que ocupe grande parte de sua mente; se for bem-sucedida, a magia termina. O alvo sempre sabe que está sendo sondado e pode, com sua ação, tentar um teste de Espírito resistido pelo seu para terminar a magia. Você também pode usar essa magia para detectar a presença de criaturas pensantes que não possa ver, dentro de 9 metros, sujeito às mesmas limitações e ao mesmo bloqueio por barreiras físicas (30cm de rocha, 2,5cm de metal comum, chumbo fino, ou 90cm de madeira/terra) que Detectar Magia.'],
            ['nome' => 'Escuridão (evocação)', 'nivel' => 2, 'componentes' => '2PM, Verbal, Material (+ pelo de morcego + tinta preta ou pó de carvão e água)', 'acao' => 'Ação', 'alcance' => '18m', 'duracao' => 'Concentração, até 10 min',
                'descricao' => 'Escuridão mágica se espalha a partir de um ponto à sua escolha dentro do alcance, preenchendo uma esfera de 4,5 metros de raio pela duração (dobrando esquinas). Uma criatura com visão no escuro não enxerga através dela, e luz não-mágica não a ilumina. Se o ponto escolhido for um objeto que você segure ou que não esteja vestido/carregado, a escuridão emana dele e se move com ele; cobri-lo completamente com um objeto opaco bloqueia a escuridão. Se sobrepor uma área de luz criada por magia de 2º nível ou inferior, essa magia é dissipada.'],
            ['nome' => 'Esfera Flamejante (conjuração)', 'nivel' => 2, 'componentes' => '2PM, Verbal, Material (+ um pouco de estopa, uma pitada de enxofre e uma camada de pó de ferro, consumível)', 'acao' => 'Ação', 'alcance' => '18m', 'duracao' => 'Concentração, até 1 min',
                'descricao' => 'Uma esfera de fogo com 1,5m de diâmetro aparece em um espaço desocupado dentro do alcance e permanece pela duração. Qualquer criatura que terminar seu turno a até 1,5m dela faz um teste de resistência de Agilidade: sofre 2d6 de dano de fogo se falhar, ou metade se obtiver sucesso; se permanecer em contato por um turno completo, fica chamuscada e toma 1d4 por 3 turnos (neutralizado se a criatura se molhar ou receber uma rajada forte de vento). Com uma ação bônus, você pode mover a esfera até 9 metros (se arremessada contra uma criatura, ela faz o teste de resistência normalmente); a esfera pode saltar barreiras de até 1,5m e fossos de até 3m. Incendeia objetos inflamáveis não vestidos/carregados e emite luz plena a 6m de raio e penumbra por mais 6m. Para cada PM adicional aumenta o dano em 1d6.'],
            ['nome' => 'Flecha Ácida de Melf (evocação)', 'nivel' => 2, 'componentes' => '2PM, Somático, Material (+ peçonha de animal venenoso e pó de urtiga)', 'acao' => 'Ação', 'alcance' => '36m', 'duracao' => 'Instantâneo',
                'descricao' => 'Uma flecha esverdeada cintilante voa em direção a um alvo dentro do alcance e explode em um jato de ácido. Faça um ataque à distância com magia; se atingir, o alvo sofre 4d4 de dano de ácido imediatamente e 2d4 de dano de ácido no final do próximo turno dele. Se errar, o alvo sofre metade do dano inicial e nenhum dano posterior. Para cada PM adicional, o dano (tanto inicial quanto posterior) aumenta em 1d4.'],
            ['nome' => 'Força Fantasmagórica (ilusão)', 'nivel' => 2, 'origem' => 'Nefasta', 'componentes' => '1PM, Verbal, Material (+ um chumaço de lã preta não tingida, ou penas de um cisne negro)', 'acao' => 'Ação', 'alcance' => '18m', 'duracao' => 'Concentração, até 5 min',
                'descricao' => 'Você constrói uma ilusão que se enraíza na mente de uma criatura visível dentro do alcance. O alvo faz um teste de resistência de Espírito; se falhar, você cria um objeto, criatura ou fenômeno fantasmagórico à sua escolha (até 3m³), percebido apenas pelo alvo, pela duração (não afeta mortos-vivos ou construtos). O alvo pode usar sua ação para examinar o fantasma com um teste de Investigação contra a CD da magia -- se for bem-sucedido, percebe que é ilusão e a magia acaba. Enquanto durar, o alvo trata o fantasma como real e pode até sofrer dano dele: a cada rodada, se estiver na área do fantasma ou a 1,5m dele, sofre 1d6 de dano psíquico, considerando a ilusão como algo que logicamente causaria dano.'],
            ['nome' => 'Imobilizar Pessoa (encantamento)', 'nivel' => 2, 'componentes' => '1PM, Verbal, Material (+ algum mecanismo de tranca: cadeado, algemas, corrente...)', 'acao' => 'Ação', 'alcance' => '18m', 'duracao' => 'Concentração, 1 min / 1h (fora de combate)',
                'descricao' => 'Escolha um humanoide visível dentro do alcance. O alvo faz um teste de resistência de Espírito ou fica paralisado pela duração (sem efeito em mortos-vivos). Ao final de cada turno dele, pode repetir o teste; se obtiver sucesso, a magia termina. Para cada PM adicional você pode afetar um humanoide adicional, desde que estejam a 9 metros um do outro.'],
            ['nome' => 'Invisibilidade (ilusão)', 'nivel' => 2, 'componentes' => '1PM, Verbal, Material (+ espelho)', 'acao' => 'Ação', 'alcance' => 'Toque', 'duracao' => 'Até 1h',
                'descricao' => 'Uma criatura que você tocar se torna invisível até a magia acabar. Qualquer coisa que ela vista ou carregue fica invisível enquanto em sua posse. A magia termina se o alvo atacar, sofrer dano ou conjurar uma magia.'],
            ['nome' => 'Levitação (transmutação)', 'nivel' => 2, 'componentes' => '1PM, Verbal, Material (+ pedaço de meteorito)', 'acao' => 'Ação', 'alcance' => '18m', 'duracao' => 'Concentração até 10 min',
                'descricao' => 'Uma criatura ou objeto à sua escolha, visível dentro do alcance, ergue-se verticalmente até 6 metros e permanece suspenso pela duração (peso máximo 250kg; uma criatura involuntária pode resistir com um teste de resistência de Vigor). O alvo pode se mover apenas ao puxar/empurrar um objeto fixo ou superfície ao alcance, como se escalasse. Você pode mudar a altitude do alvo em até 6 metros por turno (se você for o alvo, como parte do seu movimento; senão, usando sua ação, mantendo-o no alcance da magia). Quando a magia acaba, o alvo flutua suavemente até o chão.'],
            ['nome' => 'Malha Mágica (Armadura Arcana)', 'nivel' => 2, 'componentes' => '2PM, Verbal, Material (+ pedaço de malha de aço)', 'acao' => 'Ação', 'alcance' => 'Toque', 'duracao' => '8h',
                'descricao' => 'Você imbui um pedaço de malha de aço com magia e ele se envolve na criatura voluntária, tornando sua CA 15 + o modificador de Agilidade. A magia acaba se você a dissipar usando uma ação ou o alvo colocar uma armadura.'],
            ['nome' => 'Melhoria Mágica (Arma Mágica)', 'nivel' => 2, 'componentes' => '1PM, Somático', 'acao' => 'Ação', 'alcance' => 'Toque', 'duracao' => '5 min / 1 turno (em combate)',
                'descricao' => 'Você toca um equipamento e melhora seu desempenho: +2 para itens pequenos (ferramentas), ou +1 para acerto ou defesa em itens médios e grandes (armas/armaduras). Para cada PM gasto adicional, aumenta +2 para ferramentas e +1 em armas.'],
            ['nome' => 'Moldar Terra (transmutação)', 'nivel' => 2, 'componentes' => '1PM, Verbal, Material (+ terra do ambiente)', 'acao' => 'Ação', 'alcance' => '6m', 'duracao' => 'Permanente',
                'descricao' => 'Você molda um amontoado de terra médio (cubo de 1,5m) em formas geométricas complexas, mas sempre apenas formas geométricas (ex.: não é permitido criar uma parede de espinhos, mas é possível criar uma estalactite). Para cada nível ímpar o tamanho dobra, e para cada nível par a complexidade das formas aumenta (juntando mais formas, sem contar repetidas). O custo varia conforme as modificações: +1 para algo grande e +1 a cada forma extra além da permitida pelo nível.'],
            ['nome' => 'Nuvem de Adagas (conjuração)', 'nivel' => 2, 'componentes' => '2PM, Verbal, Material (+ lascas de vidro)', 'acao' => 'Ação', 'alcance' => '18m', 'duracao' => '1 min',
                'descricao' => 'Você preenche o ar com adagas giratórias num cubo de 1,5 metro, centrado num ponto à sua escolha dentro do alcance. Uma criatura sofre 4d4 de dano cortante ao entrar na área pela primeira vez em seu turno ou ao começar o turno nela. Para cada PM adicional, o dano aumenta em 2d4.'],
            ['nome' => 'Passo Nebuloso (conjuração)', 'nivel' => 2, 'componentes' => '1PM, Verbal, Material (+ pó de prata)', 'acao' => 'Ação bônus', 'alcance' => '9m', 'duracao' => 'Imediato',
                'descricao' => 'Brevemente envolto por uma neblina prateada, você se teletransporta a até 9 metros para um espaço desocupado que possa ver.'],
            ['nome' => 'Patas de Aranha (transmutação, ritual)', 'nivel' => 2, 'componentes' => '1PM, Verbal, Material (+ aranha e sangue de troll)', 'acao' => 'Ação', 'alcance' => 'Toque', 'duracao' => 'Até 1h',
                'descricao' => 'Até a magia acabar, uma criatura voluntária que você tocar recebe a habilidade de se mover para cima, para baixo e através de superfícies verticais e de cabeça para baixo por tetos, mantendo as mãos livres. O alvo também ganha deslocamento de escalada igual ao seu deslocamento de caminhada.'],
            ['nome' => 'Raio Ardente (evocação)', 'nivel' => 2, 'componentes' => '2PM, Verbal', 'acao' => 'Ação', 'alcance' => '36m', 'duracao' => 'Instantâneo',
                'descricao' => 'Você cria três raios de fogo e os arremessa em alvos dentro do alcance (um só ou vários). Realize um ataque à distância com magia para cada raio; se atingir, o alvo sofre 2d6 de dano de fogo. Para cada PM adicional, adiciona um raio adicional. Obs.: a cada 2 raios, a criatura deve ser bem-sucedida em um teste de Vigor, em caso de falha ela leva +1d6 de dano de fogo.'],
            ['nome' => 'Reflexos (ilusão)', 'nivel' => 2, 'componentes' => '2PM, Verbal', 'acao' => 'Ação', 'alcance' => 'Pessoal', 'duracao' => '1 min',
                'descricao' => 'Três duplicatas ilusórias de você aparecem no seu espaço. Até a magia acabar, elas se movem com você e copiam suas ações, trocando de posição, tornando impossível identificar qual imagem é real. Você pode usar sua ação para dissipá-las. Sempre que uma criatura mirar você com um ataque, role um d20 para ver se o ataque muda de alvo para uma duplicata: com três duplicatas, precisa de 6 ou mais; com duas, 8 ou mais; com uma, 11 ou mais. A CA de uma duplicata é 10 + seu modificador de Agilidade; se atingida, é destruída (só pode ser destruída por um ataque que a atinja, ignorando outros danos/efeitos). A magia acaba quando as três forem destruídas. Uma criatura que não possa enxergar (e não conte com outros sentidos, como percepção às cegas ou visão verdadeira) não é afetada.'],
            ['nome' => 'Sugestão (encantamento)', 'nivel' => 2, 'componentes' => '1PM, Verbal, Material (+ língua de cobra, pedaço de favo de mel ou bebida alcoólica)', 'acao' => 'Ação', 'alcance' => '9m', 'duracao' => 'Concentração até 8h',
                'descricao' => 'Você sugere um curso de atividade (uma ou duas sentenças) e influencia magicamente uma criatura visível dentro do alcance que possa ouvir e compreender você (criaturas imunes a serem enfeitiçadas são imunes a este efeito). A sugestão deve soar razoável -- pedir um ato obviamente nocivo anula o efeito. O alvo faz um teste de resistência de Espírito; se falhar, segue o curso de ação da melhor forma possível pela duração (ou até completá-lo, se for mais rápido). Você pode especificar condições de ativação para uma atividade futura; se a condição não for satisfeita antes da magia expirar, a atividade não é concluída. Se você ou um aliado causar dano ao alvo, a magia termina.'],
            ['nome' => 'Temporizador (encantamento)', 'nivel' => 2, 'componentes' => '1PM, Verbal, Material (+ magia)', 'acao' => 'Ação', 'alcance' => 'Da magia', 'duracao' => '1h',
                'notas' => ['Comentário do próprio autor no documento original: "A ideia é poder ativar magias de locais diferentes, exemplo poder acertar o inimigo pelas costas ou poder ativar algum efeito de toque mesmo longe."'],
                'descricao' => 'Você compreende tanto como uma magia funciona que consegue encapsulá-la em círculos mágicos invisíveis a olho nu, que apenas você pode ativar por um comando de voz específico definido previamente.'],
            ['nome' => 'Teia (conjuração)', 'nivel' => 2, 'componentes' => '1PM, Verbal, Material (+ aranha ou um pedaço de teia de aranha)', 'acao' => 'Ação', 'alcance' => '18m', 'duracao' => 'Até 1h',
                'descricao' => 'Você conjura uma massa de teias espessas e pegajosas num ponto à sua escolha dentro do alcance, preenchendo um cubo de 6 metros pela duração. As teias são terreno difícil e causam escuridão leve; se não estiverem apoiadas em duas massas sólidas ou em camadas sobre uma superfície, desabam sobre si mesmas e a magia termina no início do seu próximo turno (camadas sobre superfície plana terão 1,5m de profundidade). Cada criatura que começar o turno nas teias ou entrar nelas deve fazer um teste de resistência de Agilidade; se falhar, fica impedida enquanto permanecer nas teias ou até se libertar (ação para um teste de Força contra a CD da magia). As teias são inflamáveis: qualquer cubo de 1,5m exposto ao fogo é consumido em 1 rodada, causando 2d4 de dano de fogo a quem começar o turno nas chamas.'],
            ['nome' => 'Tranca Arcana (abjuração)', 'nivel' => 2, 'componentes' => '2PM, Verbal, Material (+ pó de ouro, no mínimo 10 aunkers, consumido)', 'acao' => 'Ação', 'alcance' => 'Toque', 'duracao' => 'Até ser dissipada',
                'notas' => ['O documento original registra a dúvida do próprio autor: "Uma dúvida mestre jonasd.massuquini@gmail.com: se eu encontrar uma sala pequena trancada, a porta com essa magia, a parede do lado da porta também vai ganhar esse acréscimo de CD?" -- mantida para referência, não respondida no documento.'],
                'descricao' => 'Você toca uma porta, janela, portão, baú ou outra entrada fechada e ela fica trancada pela duração. Você e as criaturas que designar ao conjurar podem abri-la normalmente; você também pode definir uma senha que, falada a 1,5m do objeto, suprime a magia por 1 minuto. De outra forma, é intransponível até ser quebrada ou a magia ser dissipada/suprimida (conjurar Arrombar no objeto suprime a tranca por 10 minutos). Enquanto sob efeito, o objeto é mais difícil de arrombar: a CD para quebrá-lo ou forçá-lo aumenta em 10.'],
            ['nome' => 'Truque de Corda (transmutação, espacial)', 'nivel' => 2, 'componentes' => '1PM, Somático, Material (+ amido de milho, um lado de pergaminho e um pedaço de corda de até 18m)', 'acao' => 'Ação', 'alcance' => 'Toque', 'duracao' => '1h',
                'descricao' => 'Você toca um pedaço de corda de até 18 metros. Uma ponta se ergue até toda a corda ficar perpendicular ao solo, e uma entrada invisível se abre no topo para um espaço extradimensional que permanece até a magia acabar. O espaço pode abrigar até oito criaturas Médias ou menores; a corda pode ser puxada para dentro, desaparecendo para observadores externos. Ataques e magias não atravessam a entrada, mas quem está dentro pode ver o lado de fora como por uma janela de 0,9m por 1,5m centrada na corda. Tudo dentro do espaço cai quando a magia acaba.'],
            ['nome' => 'Ver o Invisível (adivinhação)', 'nivel' => 2, 'componentes' => '1PM, Somático ou Verbal', 'acao' => 'Ação', 'alcance' => 'Pessoal', 'duracao' => '1h',
                'descricao' => 'Pela duração, você vê criaturas e objetos invisíveis como se fossem visíveis, e pode ver no Plano Etéreo. Criaturas e objetos etéreos parecem espectrais e translúcidos.'],
            ['nome' => 'Visão no Escuro (transmutação)', 'nivel' => 2, 'componentes' => '1PM, Somático, Material (+ glóbulo ocular de um animal com visão noturna ou um prisma)', 'acao' => 'Ação', 'alcance' => 'Toque', 'duracao' => '8h',
                'descricao' => 'Você toca uma criatura voluntária para conceder a ela a habilidade de ver nas trevas. Pela duração, a criatura terá visão no escuro com alcance de 18 metros.'],
            // Nível 3
            // "Memória Mágica" e "Páginas Mágicas", listadas aqui no documento
            // original, são habilidades de classe (Tipo: Passiva), não feitiços --
            // já cadastradas no módulo "habilidades" (ver habilidadesMago()).
            ['nome' => 'Arapuca Mágica (encantamento)', 'nivel' => 3, 'componentes' => '1PM, Verbal, Material (+ magia, giz ou carvão e mercúrio, consumíveis)', 'acao' => 'Ação', 'alcance' => 'Da magia', 'duracao' => 'Ativação',
                'notas' => ['Obs. do documento original: "O mago só pode usar magias que sejam de ilusão ou pelo menos 1 nível inferior ao nível atual do mago."'],
                'descricao' => 'Magos desenvolveram círculos mágicos que identificam ações externas e presenças, permitindo que um feitiço seja ativado sob uma circunstância de ativação, tão genérica ou detalhada quanto desejado, baseada em condições visuais ou audíveis a até 9 metros do objeto (ex.: ativar quando uma pessoa passar pela porta, ou uma pessoa específica). A ideia é poder ativar magias como armadilhas.'],
            ['nome' => 'Canhão de Mana (Eldritch Blast) / T', 'nivel' => 3, 'componentes' => '0PM, Mana', 'acao' => 'Ação', 'alcance' => '15m', 'duracao' => 'Imediato / início do próximo turno',
                'notas' => ['Marcada no documento original como "ass: Jonas".'],
                'descricao' => 'Concentrando uma grande quantidade de mana em um único ponto, é possível criar o que os magos chamam de "pop" mágico -- o efeito de concentrar mana em um espaço e, ao provocar uma fissura abrupta, gerar uma diferença mágica que normalmente faz o barulho de uma bolha de sabão, mas que para os mais experientes se tornou uma arma letal e poderosa, causando 1d10 de dano mágico ao contato. Para cada ponto de mana adicional é possível acrescentar mais um canhão de mana.'],
            ['nome' => 'Compreender Idiomas (ritual)', 'nivel' => 3, 'componentes' => '1PM, + sal, pimenta e pó de osso de um animal com baixa inteligência', 'acao' => 'Ação / Ritual 10 min', 'alcance' => 'Pessoal / 3m de diâmetro', 'duracao' => '1h',
                'notas' => ['Marcada no documento original como "ass: ptolotti".'],
                'descricao' => 'Durante esse período, quem participou do ritual (ou o usuário) é capaz de ler, escrever, falar e ouvir, compreendendo qualquer idioma tanto na fala quanto na escrita; a leitura de 1 página levaria 1 minuto.'],
            ['nome' => 'Ineficiência Mágica (encantamento)', 'nivel' => 3, 'componentes' => '1PM + pó de cobre, enxofre e carvão (equivalente a 5 silkers)', 'acao' => 'Ação', 'alcance' => '9m', 'duracao' => '1 min / 4h (fora de combate)',
                'notas' => ['Obs. do documento original: "No início do efeito e a cada hora é possível realizar um teste de Espírito para tentar acabar com o efeito."'],
                'descricao' => 'Misturando esses pós e condensando-os com magia, é possível criar uma esfera do tamanho de uma maçã pequena, arremessada magicamente contra o alvo (teste de acerto mágico). Em caso de acerto, a mistura envolve o alvo e sua magia fica instável, incapaz de ser controlada corretamente: passa a ter uma eficiência de 2PM por turno; fora de combate, bagunça o sentido mágico do alvo, impedindo-o de concentrar ou absorver mana.'],
            ['nome' => 'Lingote Mágico (Armadura Arcana, abjuração)', 'nivel' => 3, 'componentes' => '2PM + lingote metálico', 'acao' => 'Ação', 'alcance' => 'Toque', 'duracao' => '8h',
                'descricao' => 'Você imbui um lingote com magia e ele se envolve na criatura voluntária, tornando sua CA 17. A magia acaba se você a dissipar usando uma ação ou o alvo colocar uma armadura. O material do lingote muda o efeito: cobre (-1,5m de movimento e -1 CA), ferro (-1,5m de movimento), aço (-3m de movimento, mas +1 CA), ouro (sem penalidade), titânio (+2 CA).'],
            ['nome' => 'Núcleo Inacabado (transmutação) / C', 'nivel' => 3, 'componentes' => '3PM + pedra rara (reutilizável se não for destruída)', 'acao' => 'Ação', 'alcance' => 'Toque', 'duracao' => '8h',
                'descricao' => 'Cria um núcleo mágico com efeitos especiais de acordo com a pedra utilizada, ainda incompleto; quando inserido no corpo de um golem (limitado a um cubo de 3m), ele ganha vida e os efeitos especiais até o término da duração. Diamante: +5 de CA e resistência a magia e todos os elementos. Obsidiana: +5 de Força. Rubi: +1d6 de dano de fogo, com um sopro especial de dragão menor (cone de 9m, largura final 4,5m, 3d8 de dano, reduz a duração em 1h por uso, máximo 4x, quebrando a pedra ao acabar a duração). Esmeralda: habilidades curativas, com energia interna especial para curar em raio de 3m até 8d12 (cada dado reduz a duração em 30 min, máximo 6x, quebrando a pedra ao acabar a duração). Safira: +7 de resistência a fogo e dano gélido nos ataques, somando +1d6 para ataques a distância e +1d10 para ataques corpo a corpo.'],
            ['nome' => 'Refatoração Mágica (encantamento)', 'nivel' => 3, 'componentes' => '0PM + folha de pergaminho (10 silkers)', 'acao' => 'Ritual 10-30 min', 'alcance' => '9m', 'duracao' => 'Ativação',
                'notas' => ['Obs. do documento original: "Quanto mais tempo se passa do lançamento da magia e quanto mais fragmentos de magias diferentes, fica mais difícil de identificar e transcrever a magia."'],
                'descricao' => 'Caso uma magia tenha sido lançada no local, é possível, pelos fragmentos mágicos no ar, restabelecer o círculo mágico utilizado e a lista de componentes necessários para lançá-la. A ideia é poder transcrever a magia e utilizá-la posteriormente, injetando a mesma quantidade de mana usada na magia original mais os componentes necessários.'],
            ['nome' => 'Bola de Fogo (evocação)', 'nivel' => 3, 'componentes' => '3PM + rubi e pó de enxofre', 'acao' => 'Ação', 'alcance' => '45 metros', 'duracao' => 'Instantânea',
                'descricao' => 'Um veio brilhante lampeja na ponta do seu dedo em direção a um ponto à sua escolha dentro do alcance, e explode em chamas com um estampido baixo. Cada criatura em uma esfera de 6 metros de raio centrada no ponto deve fazer um teste de resistência de Agilidade: sofre 8d6 de dano de fogo se falhar, ou metade se obtiver sucesso. O fogo se espalha, dobrando esquinas, e incendeia objetos inflamáveis não vestidos/carregados na área. Para cada PM adicional aumenta o dano em 1d6. Caso tenha escolhido o caminho do Coração Arcano, é possível designar criaturas para que não tomem dano.'],
            ['nome' => 'Presença Arcana Fixa (Clarividência, conjuração)', 'nivel' => 3, 'componentes' => '2PM + um chifre de bode ou um olho (vidro ou orgânico) + foco arcano (opcional)', 'acao' => 'Foco', 'alcance' => '2km', 'duracao' => '30 min / 3h (com foco arcano deixado no local)',
                'descricao' => 'Você cria um sensor invisível dentro do alcance, em um local familiar ou um local óbvio não familiar (atrás de uma porta, ao redor de um canto, em um bosque). O sensor permanece no local pela duração e não pode ser atacado ou manipulado. Ao conjurar, escolha visão (olho) ou audição (chifre); deixando o foco arcano no local, é possível manter a conexão por mais tempo e usar ambos os sentidos (sujeito a obstruções físicas do foco). Com sua ação, você pode trocar entre visão e audição. Uma criatura que possa ver o sensor (ex.: ver o invisível, visão verdadeira) enxerga um globo luminoso e intangível do tamanho do seu olho. Obs.: enquanto a magia estiver ativa, o usuário não consegue usar o sentido do próprio corpo que estiver sendo usado pelo sensor. Caso tenha escolhido o caminho do Teurgo Arcano, é possível sintonizar com a magia e ver/ouvir sem o foco arcano, e com o foco é possível se mover até 10m do local ignorando paredes.'],
            ['nome' => 'Contramágica (abjuração)', 'nivel' => 3, 'componentes' => '1PM', 'acao' => 'Reação', 'alcance' => '18m', 'duracao' => 'Instantânea',
                'descricao' => 'Você tenta interromper uma criatura no processo de conjuração de uma magia. Se ela estiver conjurando uma magia do seu nível atual (mago) ou menor, a magia falha e não gera efeito. Se for de 4º nível ou superior, faça um teste de habilidade com sua habilidade de conjuração contra CD 10 + o nível da magia; se bem-sucedido, a magia da criatura falha.'],
            ['nome' => 'Dissipar Magia (abjuração)', 'nivel' => 3, 'componentes' => '1PM + ramo verde', 'acao' => 'Ação', 'alcance' => '36m', 'duracao' => 'Instantâneo',
                'descricao' => 'Escolha uma criatura, objeto ou efeito mágico dentro do alcance. Qualquer magia do seu nível atual (mago) ou menor no alvo termina. Para cada magia de 4º nível ou superior no alvo, realize um teste de habilidade com sua habilidade de conjuração contra CD 10 + o nível da magia; se bem-sucedido, a magia termina.'],
            ['nome' => 'Enviar Mensagem (evocação)', 'nivel' => 3, 'componentes' => '1PM', 'acao' => 'Livre', 'alcance' => 'Ilimitado', 'duracao' => '1 rodada / 5 min',
                'descricao' => 'Você envia uma mensagem curta (até 25 palavras) para uma criatura familiar a você. Ela ouve a mensagem na mente, reconhecendo que foi enviada por você (se te conhecer), e pode responder imediatamente da mesma forma. A magia permite que criaturas com Inteligência mínima 1 compreendam o sentido da mensagem. Pode ser enviada a qualquer distância, inclusive para outro plano de existência, mas nesse caso há 5% de chance de a mensagem não chegar.'],
            ['nome' => 'Forma Gasosa (transmutação, conjuração)', 'nivel' => 3, 'componentes' => '1PM', 'acao' => 'Ação', 'alcance' => 'Toque', 'duracao' => 'Até 1h',
                'descricao' => 'Você transforma uma criatura voluntária que tocar, junto com tudo que veste e carrega, em uma nuvem nebulosa pela duração (termina se a criatura cair a 0 PV; não afeta criaturas incorpóreas). Nessa forma, o único meio de movimento do alvo é 3 metros de deslocamento de voo; ele pode ocupar o espaço de outra criatura, tem resistência a dano não-mágico e vantagem em testes de resistência de Força, Agilidade e Vigor. Pode passar por pequenos buracos, aberturas estreitas e rachaduras (tratando líquidos como superfícies sólidas). Não pode cair, flutua mesmo atordoado ou incapacitado, não pode falar, manipular objetos, atacar ou conjurar magias.'],
            ['nome' => 'Lentidão (transmutação)', 'nivel' => 3, 'componentes' => '2PM + 1 melaço ou gosma de slime', 'acao' => 'Ação', 'alcance' => '36m', 'duracao' => 'Até 1 min',
                'descricao' => 'Você altera o tempo ao redor de até seis criaturas à sua escolha, num cubo de 12 metros dentro do alcance. Cada uma faz um teste de resistência de Espírito ou é afetada pela duração: deslocamento reduzido à metade, -2 de CA e nos testes de resistência de Agilidade, e não pode usar reações; no turno dela, pode usar ação ou ação bônus, mas não ambas, e não pode realizar mais de um ataque corpo a corpo ou à distância no turno. Se tentar conjurar uma magia com tempo de conjuração maior que 1 rodada, role 1d20: em 11 ou mais, a magia só surte efeito no próximo turno (que deve ser usado para completá-la, ou ela se perde). Uma criatura afetada repete o teste de resistência ao final de cada turno; se passar, o efeito acaba nela.'],
            ['nome' => 'Medo (ilusão)', 'nivel' => 3, 'origem' => 'Nefasta', 'componentes' => '2PM + asa de morcego, pernas de aranha e presa de uma cobra', 'acao' => 'Ação', 'alcance' => 'Cone de 6, largura máxima 6', 'duracao' => '1 min',
                'descricao' => 'Você projeta uma imagem fantasmagórica dos piores medos de uma criatura. Cada criatura no cone deve ser bem-sucedida num teste de resistência de Espírito ou largará o que estiver segurando e ficará amedrontada pela duração, devendo usar a ação de Disparada para fugir pela rota mais curta disponível em cada turno (a não ser que não haja para onde ir). Se terminar o turno sem linha de visão para você, pode repetir o teste; se obtiver sucesso, a magia termina para ela.'],
            ['nome' => 'Nevasca (conjuração)', 'nivel' => 3, 'componentes' => '3PM + gelo', 'acao' => 'Ação', 'alcance' => '45m', 'duracao' => '1 min',
                'descricao' => 'Até a magia acabar, uma chuva congelante e neve caem num quadrado de 6 metros de altura por 16 quadrados de lado, centrado num ponto à sua escolha dentro do alcance. A área fica em escuridão densa, chamas expostas se extinguem, e o solo fica coberto de gelo escorregadio (terreno difícil). Ao entrar na área pela primeira vez em um turno ou começar o turno nela, a criatura faz um teste de resistência de Agilidade; se falhar, cai no chão. Caso tenha escolhido o caminho do Coração Arcano, é possível designar até 5 criaturas para que não tenham desvantagem.'],
            // Nível 4 (a grande maioria dos feitiços listados sob este cabeçalho no
            // documento original está em branco -- rascunho de lista de nomes ainda
            // sem conteúdo -- e não foi cadastrada aqui; ver nota no topo do método)
            ['nome' => 'Invisibilidade Maior (ilusão)', 'nivel' => 4, 'componentes' => '1PM + espelho', 'acao' => 'Ação', 'alcance' => 'Toque', 'duracao' => 'Concentração até 1h',
                'descricao' => 'Uma criatura que você tocar se torna invisível até a magia acabar. Qualquer coisa que ela vista ou carregue fica invisível enquanto em sua posse.'],
            // Nível 5
            ['nome' => 'Silêncio (conjuração)', 'nivel' => 5, 'componentes' => '2PM, Verbal, Material (+ língua de sapo)', 'acao' => 'Ação', 'alcance' => '18m', 'duracao' => '30 min / 3 turnos (em combate)',
                'descricao' => 'A criatura deve realizar uma salvaguarda de Espírito; em caso de falha, fica incapacitada de emitir som próprio.'],
            // Nível 6
            ['nome' => 'Ausência Arcana (ilusão)', 'nivel' => 6, 'componentes' => '1PM', 'acao' => 'Ação', 'alcance' => 'Toque', 'duracao' => 'Concentração até 3h',
                'descricao' => 'Uma criatura que você tocar se torna invisível e inaudível até a magia acabar. Qualquer coisa que ela vista ou carregue fica invisível e inaudível enquanto em sua posse.'],
            // Outras magias (listadas no documento original sem um nível de magia
            // atribuído, sob o cabeçalho "Outras magias:" / "Possíveis reutilização
            // para outros caminhos:" -- mantidas aqui sem nível, ver nota).
            ['nome' => 'Espelho Mágico (desconhecido)', 'nivel' => null, 'componentes' => '0PM + espelho', 'acao' => 'Padrão', 'alcance' => 'Toque', 'duracao' => 'Concentração',
                'notas' => ['Listada no documento original sob "Outras magias:", sem nível de magia atribuído.'],
                'descricao' => 'Infundindo magia em um espelho, é possível ver através da dimensão dos espelhos, sendo possível ver o reflexo de um outro espelho desejado.'],
            ['nome' => 'Animar Mortos (necromancia, ritual)', 'nivel' => null, 'origem' => 'Nefasta', 'componentes' => '2PM + uma bolsa de sangue, um pedaço de carne', 'acao' => 'Ritual 5 min', 'alcance' => 'Curto', 'duracao' => '24h',
                'notas' => ['Listada no documento original sob "Possíveis reutilização para outros caminhos:", sem nível de magia atribuído.'],
                'descricao' => 'Essa magia cria um servo morto-vivo. Escolha uma pilha de ossos ou um corpo de humanoide Médio ou Pequeno dentro do alcance -- ele se torna um esqueleto (ossos) ou um zumbi (corpo), com estatísticas definidas pelo mestre. Em cada um dos seus turnos, com uma ação bônus, você pode comandar mentalmente qualquer criatura criada com essa magia a até 18 metros (controlando várias simultaneamente com o mesmo comando); sem comando, elas apenas se defendem de hostis. A criatura obedece por 24 horas; para renovar o controle, conjure a magia novamente antes desse prazo (esse uso também recupera o controle de até quatro criaturas já animadas, em vez de animar uma nova). A partir do nível 4, todo nível par acrescenta em 1 o número de criaturas controláveis simultaneamente.'],
            ['nome' => 'Barbas do Profeta (Silvery Barbs)', 'nivel' => null, 'componentes' => '1PM, Fala', 'acao' => 'Reação', 'alcance' => '25m', 'duracao' => 'Instantâneo',
                'notas' => [
                    'Listada no documento original sob "Possíveis reutilização para outros caminhos:", sem nível de magia atribuído.',
                    'Comentário do próprio autor no documento original: "parece de bardo" (ass: ptolotti).',
                ],
                'descricao' => 'O sussurro do profeta é entoado e entra na mente do seu adversário, fazendo com que ele se perca no meio do ataque, rolando com desvantagem e abrindo uma brecha no campo de batalha onde o primeiro ataque realizado contra essa criatura terá vantagem.'],
            ['nome' => 'Convocar Familiar (conjuração, ritual) / C', 'nivel' => null, 'componentes' => '1PM + carvão, ervas medicinais no valor de 20 silkers, consumidas pelo fogo em um braseiro de bronze', 'acao' => '1h', 'alcance' => '3m', 'duracao' => 'Instantâneo',
                'notas' => [
                    'Listada no documento original sob "Possíveis reutilização para outros caminhos:", sem nível de magia atribuído.',
                    'Marcada no documento original como "(em análise / não usar) talvez para feiticeiro" -- mantida aqui, com a ressalva preservada.',
                ],
                'descricao' => 'Você adquire os serviços de um familiar, um espírito que toma a forma de um animal pequeno ou médio à sua escolha (aranha, caranguejo, coruja, corvo, doninha, gato...), aparecendo em um espaço desocupado dentro do alcance. Tem as mesmas estatísticas da forma escolhida, mas é um celestial, corruptor ou fada (à sua escolha) em vez de uma besta. Age independentemente mas sempre obedece a seus comandos, rolando sua própria iniciativa em combate; não pode atacar, mas pode realizar outras ações. Quando reduzido a 0 PV, desaparece sem deixar corpo, reaparecendo quando a magia for conjurada novamente. Enquanto a até 30 metros de você, permite comunicação telepática; com uma ação, você pode ver e ouvir através dele (ficando cego e surdo aos próprios sentidos até o início do seu próximo turno). Com uma ação, pode dispensá-lo temporariamente (some para uma bolsa dimensional) ou permanentemente. Você não pode ter mais de um familiar por vez -- conjurar a magia novamente com um familiar existente faz com que ele adote a nova forma escolhida. Quando você conjurar uma magia de alcance de toque, seu familiar pode transmiti-la como se ele a tivesse conjurado, desde que esteja a até 30 metros e use sua reação para isso (se a magia exigir uma jogada de ataque, você usa seu próprio modificador).'],
            ['nome' => 'Raio Adoecente (necromancia)', 'nivel' => null, 'componentes' => '1PM', 'acao' => 'Ação', 'alcance' => '18m', 'duracao' => 'Instantâneo',
                'notas' => ['Listada no documento original sob "Possíveis reutilização para outros caminhos:", sem nível de magia atribuído.'],
                'descricao' => 'Um raio adoecente de energia esverdeada chicoteia na direção de uma criatura dentro do alcance. Faça um ataque à distância com magia; se atingir, o alvo sofre 2d8 de dano de veneno e faz um teste de resistência de Vigor -- se falhar, também fica envenenado até o final do seu próximo turno. Para cada PM adicional, aumenta o dano em 1d8.'],
            ['nome' => 'Raio do Enfraquecimento (necromancia)', 'nivel' => null, 'origem' => 'Nefasta', 'componentes' => '1PM', 'acao' => 'Ação', 'alcance' => '18m', 'duracao' => '1 min',
                'notas' => ['Listada no documento original sob "Possíveis reutilização para outros caminhos:", sem nível de magia atribuído.'],
                'descricao' => 'Um raio negro de energia enervante parte do seu dedo em direção a uma criatura dentro do alcance. Faça um ataque à distância com magia; se atingir, o alvo causa metade do dano com ataques de armas que usem Força até a magia acabar. Ao final de cada um de seus turnos, ele pode repetir um teste de resistência de Vigor; se obtiver sucesso, a magia acaba.'],
            ['nome' => 'Refino Mágico (artífice, ritual)', 'nivel' => null, 'componentes' => '1PM + sal, açúcar, cinzas vulcânicas e carvão (totalizando 40 silkers por porção)', 'acao' => 'Ação', 'alcance' => '1,5m', 'duracao' => '8h',
                'notas' => ['Listada no documento original sob "Possíveis reutilização para outros caminhos:", sem nível de magia atribuído.'],
                'descricao' => 'É preparado um círculo mágico cheio de desenhos e símbolos utilizando os materiais; após a ignição, é possível sentir a magia do ambiente fluindo para o meio do círculo, recuperando até 1PM/h de quem estiver dentro dele (não é possível obter sobrecarga de mana). É possível aumentar o tamanho do círculo, mas a cada 3m de diâmetro o custo de mana aumenta em 1, e para os materiais é necessário [diâmetro/2] (arredondado para cima) porções.'],
            ['nome' => 'Vitalidade Falsa (necromancia)', 'nivel' => null, 'origem' => 'Nefasta', 'componentes' => '1PM + carne (em conserva ou seca), consumível', 'acao' => 'Ação', 'alcance' => 'Toque', 'duracao' => '1h',
                'notas' => ['Listada no documento original sob "Possíveis reutilização para outros caminhos:", sem nível de magia atribuído.'],
                'descricao' => 'Reforçando-se com uma vitalidade necromântica ilusória, você ganha 1d4+4 pontos de vida temporários pela duração. Para cada PM adicional, somam-se 5 pontos de vida temporários.'],
        ];
    }
}
