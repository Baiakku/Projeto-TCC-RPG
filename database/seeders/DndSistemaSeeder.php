<?php

namespace Database\Seeders;

use App\Models\Campo;
use App\Models\Criador;
use App\Models\Modulo;
use App\Models\ModuloConteudo;
use App\Models\Sistema;
use App\Support\FormulaCampo;
use Illuminate\Database\Seeder;

/**
 * Monta a estrutura de um Sistema "D&D 5e" de verdade em cima do modelo
 * GENÉRICO (Sistema → Modulo → Campo → ModuloConteudo) -- nada aqui vira
 * código específico de D&D no app, é só ESTE seeder descrevendo como o D&D
 * 5e usa as ferramentas genéricas: Modulo::papel (atributos da ficha vs.
 * catálogo) e Campo::TIPO_REFERENCIA (uma Classe apontando pras Magias
 * iniciais dela de verdade, não texto solto). Ver docs/decisoes-estruturais.md
 * pra entender por que essas duas ferramentas existem.
 *
 * Todo firstOrCreate/updateOrCreate -- seguro rodar de novo em cima de um
 * banco que já tem o sistema parcialmente montado (não duplica nada, só
 * completa/corrige o que faltar).
 */
class DndSistemaSeeder extends Seeder
{
    /**
     * @return array<string, Modulo>
     */
    public function seed(Sistema $sistema, Criador $criador): array
    {
        $atributos    = $this->seedAtributos($sistema);
        $combate      = $this->seedCombate($sistema);
        $pericias     = $this->seedPericias($sistema);
        $magias       = $this->seedMagias($sistema, $criador);
        $habilidades  = $this->seedHabilidades($sistema);
        $antecedentes = $this->seedAntecedentes($sistema, $criador);
        $classes      = $this->seedClasses($sistema, $criador, $magias, $habilidades);
        $racas        = $this->seedRacas($sistema, $criador);
        $itens        = $this->seedItens($sistema, $criador);
        $condicoes    = $this->seedCondicoes($sistema, $criador);
        $criaturas    = $this->seedCriaturas($sistema, $criador);

        return compact('atributos', 'combate', 'pericias', 'magias', 'habilidades', 'antecedentes', 'classes', 'racas', 'itens', 'condicoes', 'criaturas');
    }

    // ── helpers genéricos ────────────────────────────────────────────────────

    /**
     * $layout preenche layout_x/y/largura/altura -- além de criar, corrige
     * um módulo que já existia de um seed anterior (ou de quando essas
     * colunas nem existiam) pro layout atual, mesmo espírito do ajuste de
     * papel/papel_catalogo em moduloCatalogo() logo abaixo.
     */
    private function moduloFicha(Sistema $sistema, string $nome, array $layout = []): Modulo
    {
        $modulo = Modulo::firstOrCreate(
            ['sistema_id' => $sistema->id, 'nome' => $nome],
            array_merge(['papel' => Modulo::PAPEL_FICHA, 'ativo' => true, 'ordem' => $this->proximaOrdemModulo($sistema)], $layout)
        );

        $atualizacoes = $this->diferencasDeLayout($modulo, $layout);
        if ($atualizacoes !== []) {
            $modulo->update($atualizacoes);
        }

        return $modulo;
    }

    private function diferencasDeLayout(Modulo $modulo, array $layout): array
    {
        $atualizacoes = [];
        foreach ($layout as $coluna => $valor) {
            if ($modulo->{$coluna} !== $valor) {
                $atualizacoes[$coluna] = $valor;
            }
        }

        return $atualizacoes;
    }

    /**
     * Posição de um módulo no grid de 12 colunas do Layout da Ficha.
     */
    private function layout(int $x, int $y, int $largura, int $altura): array
    {
        return ['layout_x' => $x, 'layout_y' => $y, 'layout_largura' => $largura, 'layout_altura' => $altura];
    }

    /**
     * Posição de um campo dentro do grid de 12 colunas do seu módulo.
     */
    private function pos(int $x, int $y, int $largura = 3, int $altura = 1): array
    {
        return ['posicao_x' => $x, 'posicao_y' => $y, 'largura' => $largura, 'altura' => $altura];
    }

    private function moduloCatalogo(Sistema $sistema, string $nome, ?string $papelCatalogo = null, array $layout = []): Modulo
    {
        $modulo = Modulo::firstOrCreate(
            ['sistema_id' => $sistema->id, 'nome' => $nome],
            array_merge(['papel' => Modulo::PAPEL_CATALOGO, 'ativo' => true, 'papel_catalogo' => $papelCatalogo, 'ordem' => $this->proximaOrdemModulo($sistema)], $layout)
        );

        $atualizacoes = $this->diferencasDeLayout($modulo, $layout);

        // módulo já existia de antes do papel existir (ex: seed anterior) --
        // garante que fica marcado como catálogo mesmo assim.
        if ($modulo->papel !== Modulo::PAPEL_CATALOGO) {
            $atualizacoes['papel'] = Modulo::PAPEL_CATALOGO;
        }

        // idem pra papel_catalogo -- classes/racas passam a se identificar
        // pelo campo explícito, não só pelo nome "classes"/"racas" (ver
        // Modulo::ehClasse()/ehRaca() e docs/decisoes-estruturais.md).
        if ($papelCatalogo !== null && $modulo->papel_catalogo !== $papelCatalogo) {
            $atualizacoes['papel_catalogo'] = $papelCatalogo;
        }

        if ($atualizacoes !== []) {
            $modulo->update($atualizacoes);
        }

        return $modulo;
    }

    private function proximaOrdemModulo(Sistema $sistema): int
    {
        return ($sistema->modulos()->max('ordem') ?? 0) + 1;
    }

    private function campo(Modulo $modulo, string $nome, string $tipo, int $ordem, array $extra = []): Campo
    {
        return Campo::updateOrCreate(
            ['modulo_id' => $modulo->id, 'nome' => $nome],
            array_merge(['tipo' => $tipo, 'ordem' => $ordem], $extra)
        );
    }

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

    // ── módulos "papel=ficha" (atributos direto no personagem) ──────────────

    /**
     * Além dos 6 atributos brutos, monta modificador (fórmula travada,
     * `piso((atributo - 10) / 2)`) e salvaguarda (fórmula travada,
     * `modificador + treinado * bônus de proficiência` -- referencia
     * "Bônus de Proficiência" de OUTRO módulo, "Combate", que
     * `ResolvedorFormulaCampos` já resolve normalmente porque todo
     * módulo papel=ficha do sistema entra no mesmo pool de nomes) pra
     * cada um -- sem isso a ficha só tinha os números brutos, nada
     * calculado. Ver docs/decisoes-estruturais.md.
     */
    private function seedAtributos(Sistema $sistema): Modulo
    {
        // Uma LINHA por atributo -- valor | modificador | treinado na
        // salvaguarda | salvaguarda -- pra ler tudo de Força numa
        // passada só. 6 linhas + 1 de respiro pro cabeçalho = altura 7.
        $modulo = $this->moduloFicha($sistema, 'Atributos', $this->layout(0, 0, 12, 7));
        $atributos = ['Força', 'Destreza', 'Constituição', 'Inteligência', 'Sabedoria', 'Carisma'];
        $slug = fn (string $nome) => FormulaCampo::normalizarNome($nome);

        foreach ($atributos as $i => $nome) {
            $this->campo($modulo, $nome, Campo::TIPO_NUMERO, $i + 1, $this->pos(0, $i));
        }

        foreach ($atributos as $i => $nome) {
            $this->campo($modulo, "Modificador de {$nome}", Campo::TIPO_NUMERO, 7 + $i, array_merge($this->pos(3, $i), [
                'modo' => Campo::MODO_FORMULA, 'formula_travada' => true,
                'formula' => "piso(({$slug($nome)} - 10) / 2)",
            ]));
        }

        foreach ($atributos as $i => $nome) {
            $this->campo($modulo, "Treinado em Salvaguarda de {$nome}", Campo::TIPO_BOOLEANO, 13 + $i, $this->pos(6, $i));
        }

        foreach ($atributos as $i => $nome) {
            $this->campo($modulo, "Salvaguarda de {$nome}", Campo::TIPO_NUMERO, 19 + $i, array_merge($this->pos(9, $i), [
                'modo' => Campo::MODO_FORMULA, 'formula_travada' => true,
                'formula' => "modificador_de_{$slug($nome)} + (treinado_em_salvaguarda_de_{$slug($nome)} * bonus_de_proficiencia)",
            ]));
        }

        return $modulo;
    }

    /**
     * "Pontos de Vida" usa rastreia_atual (o valor digitado é o MÁXIMO,
     * o atual é rastreado à parte -- ver Ficha::maximoEfetivo()/
     * ajustarValorAtual()) em vez dos 2 campos soltos de antes, o que
     * também destrava o botão de ajuste rápido no token "personagem" da
     * mesa virtual. "Classe de Armadura", "Iniciativa" e "Bônus de
     * Proficiência" passam a ser calculados -- CA fica DESTRAVADA de
     * propósito (é só a sugestão sem armadura, 10+destreza; o jogador
     * sobrescreve digitando a CA real com armadura/escudo), as outras
     * duas ficam travadas (não há motivo pra digitar outra coisa).
     */
    private function seedCombate(Sistema $sistema): Modulo
    {
        // 2 linhas + 1 de respiro pro cabeçalho = altura 3.
        $modulo = $this->moduloFicha($sistema, 'Combate', $this->layout(0, 7, 12, 3));

        // Pontos de Vida ganha um bloco mais alto (3x2) por ser o número
        // mais consultado durante o combate; os outros 5 campos ficam em
        // 2 linhas ao lado dele.
        $this->campo($modulo, 'Pontos de Vida', Campo::TIPO_NUMERO, 1, [
            'rastreia_atual' => true,
            ...$this->pos(0, 0, 3, 2),
        ]);
        $this->campo($modulo, 'Classe de Armadura', Campo::TIPO_NUMERO, 2, [
            'modo' => Campo::MODO_FORMULA, 'formula_travada' => false,
            'formula' => '10 + modificador_de_destreza',
            ...$this->pos(3, 0),
        ]);
        $this->campo($modulo, 'Iniciativa', Campo::TIPO_NUMERO, 3, [
            'modo' => Campo::MODO_FORMULA, 'formula_travada' => true,
            'formula' => 'modificador_de_destreza',
            ...$this->pos(6, 0),
        ]);
        $this->campo($modulo, 'Deslocamento (m)', Campo::TIPO_NUMERO, 4, [
            ...$this->pos(9, 0),
        ]);
        $this->campo($modulo, 'Bônus de Proficiência', Campo::TIPO_NUMERO, 5, [
            'modo' => Campo::MODO_FORMULA, 'formula_travada' => true,
            'formula' => 'teto(nivel / 4) + 1',
            ...$this->pos(3, 1),
        ]);
        $this->campo($modulo, 'Inspiração', Campo::TIPO_BOOLEANO, 6, [
            ...$this->pos(6, 1),
        ]);

        return $modulo;
    }

    /**
     * Módulo papel=ficha novo -- 18 perícias clássicas de d20, cada uma
     * como par "Treinado em X" (booleano livre) + "X" (fórmula travada,
     * modificador do atributo-chave + treinado * bônus de proficiência).
     * Mesmo idioma "booleano como multiplicador" já usado/testado em
     * Ficha::variaveisDeConteudosEscolhidos() (ver docs, 2026-09-13).
     */
    private function seedPericias(Sistema $sistema): Modulo
    {
        // 2 perícias por linha, cada uma como par "valor | treinado" lado
        // a lado (antes os 18 "treinado" vinham todos primeiro e os 18
        // valores depois, longe um do outro). 9 linhas + 1 = altura 10.
        $modulo = $this->moduloFicha($sistema, 'Perícias', $this->layout(0, 10, 12, 10));
        $pericias = [
            'Acrobacia' => 'Destreza', 'Arcanismo' => 'Inteligência', 'Atletismo' => 'Força',
            'Atuação' => 'Carisma', 'Enganação' => 'Carisma', 'Furtividade' => 'Destreza',
            'História' => 'Inteligência', 'Intimidação' => 'Carisma', 'Intuição' => 'Sabedoria',
            'Investigação' => 'Inteligência', 'Lidar com Animais' => 'Sabedoria', 'Medicina' => 'Sabedoria',
            'Natureza' => 'Inteligência', 'Percepção' => 'Sabedoria', 'Persuasão' => 'Carisma',
            'Prestidigitação' => 'Destreza', 'Religião' => 'Inteligência', 'Sobrevivência' => 'Sabedoria',
        ];
        $slug = fn (string $nome) => FormulaCampo::normalizarNome($nome);

        $i = 0;
        foreach ($pericias as $nome => $atributo) {
            $ordem = ++$i;
            $indice = $ordem - 1;
            $this->campo($modulo, "Treinado em {$nome}", Campo::TIPO_BOOLEANO, $ordem, $this->pos(($indice % 2) * 6 + 3, intdiv($indice, 2)));
        }

        foreach ($pericias as $nome => $atributo) {
            $ordem = ++$i;
            $indice = $ordem - 19;
            $this->campo($modulo, $nome, Campo::TIPO_NUMERO, $ordem, array_merge($this->pos(($indice % 2) * 6, intdiv($indice, 2)), [
                'modo' => Campo::MODO_FORMULA, 'formula_travada' => true,
                'formula' => "modificador_de_{$slug($atributo)} + (treinado_em_{$slug($nome)} * bonus_de_proficiencia)",
            ]));
        }

        return $modulo;
    }

    // ── módulos "papel=catalogo" ─────────────────────────────────────────────

    private function seedMagias(Sistema $sistema, Criador $criador): Modulo
    {
        $modulo = $this->moduloCatalogo($sistema, 'magias', null, $this->layout(0, 26, 6, 3));

        $nivel = $this->campo($modulo, 'Nível', Campo::TIPO_NUMERO, 1);
        $escola = $this->campo($modulo, 'Escola', Campo::TIPO_LISTA, 2, [
            'opcoes_json' => ['Abjuração', 'Adivinhação', 'Conjuração', 'Encantamento', 'Evocação', 'Ilusão', 'Necromancia', 'Transmutação'],
        ]);
        $tempo = $this->campo($modulo, 'Tempo de Conjuração', Campo::TIPO_TEXTO, 3);
        $alcance = $this->campo($modulo, 'Alcance', Campo::TIPO_TEXTO, 4);
        $duracao = $this->campo($modulo, 'Duração', Campo::TIPO_TEXTO, 5);
        $componentes = $this->campo($modulo, 'Componentes', Campo::TIPO_TEXTO, 6);

        $dados = fn (int $n, string $esc, string $t, string $alc, string $dur, string $comp) => [
            $nivel->id => $n, $escola->id => $esc, $tempo->id => $t,
            $alcance->id => $alc, $duracao->id => $dur, $componentes->id => $comp,
        ];

        $this->item($modulo, $criador, 'Bola de Fogo', $dados(3, 'Evocação', '1 ação', '45 metros', 'Instantânea', 'V, S, M'));
        $this->item($modulo, $criador, 'Mísseis Mágicos', $dados(1, 'Evocação', '1 ação', '36 metros', 'Instantânea', 'V, S'));
        $this->item($modulo, $criador, 'Cura em Massa', $dados(5, 'Evocação', '1 ação', '18 metros', 'Instantânea', 'V, S'));
        $this->item($modulo, $criador, 'Escudo Arcano', $dados(1, 'Abjuração', '1 reação', 'Pessoal', '1 rodada', 'V, S'));
        $this->item($modulo, $criador, 'Teia', $dados(2, 'Conjuração', '1 ação', '18 metros', 'Concentração, até 1 hora', 'V, S, M'));
        $this->item($modulo, $criador, 'Invisibilidade', $dados(2, 'Ilusão', '1 ação', 'Toque', 'Concentração, até 1 hora', 'V, S, M'));
        $this->item($modulo, $criador, 'Relâmpago', $dados(3, 'Evocação', '1 ação', 'Linha de 30 metros', 'Instantânea', 'V, S, M'));

        return $modulo;
    }

    /**
     * Catálogo de traços de classe por nível (1-20) -- mesmo padrão já usado
     * pro Krigers (ver KrigersSistemaSeeder/KrigersClassesAdicionaisSeeder):
     * um módulo compartilhado por TODAS as classes, referenciado pelo campo
     * "Habilidades" de "classes" (Campo::TIPO_REFERENCIA, multiplo). "Nível"
     * é o nível de PERSONAGEM em que o traço é obtido; "Subclasse" fica em
     * branco pra traços de classe base, ou com o nome da subclasse (ex:
     * "Círculo da Lua") pra traços que só uma subclasse específica ganha --
     * este seeder não tem um módulo "subclasses" à parte, o texto acaba
     * fazendo esse papel.
     */
    private function seedHabilidades(Sistema $sistema): Modulo
    {
        $modulo = $this->moduloCatalogo($sistema, 'habilidades', null, $this->layout(6, 23, 6, 3));

        $this->campo($modulo, 'Nível', Campo::TIPO_NUMERO, 1);
        $this->campo($modulo, 'Subclasse', Campo::TIPO_TEXTO, 2);

        return $modulo;
    }

    private function seedAntecedentes(Sistema $sistema, Criador $criador): Modulo
    {
        $modulo = $this->moduloCatalogo($sistema, 'antecedentes', null, $this->layout(0, 23, 6, 3));
        $pericias = $this->campo($modulo, 'Perícias', Campo::TIPO_TEXTO, 1);

        $this->item($modulo, $criador, 'Acólito', [$pericias->id => 'Intuição, Religião']);
        $this->item($modulo, $criador, 'Criminoso', [$pericias->id => 'Enganação, Furtividade']);
        $this->item($modulo, $criador, 'Herói do Povo', [$pericias->id => 'Lidar com Animais, Sobrevivência']);
        $this->item($modulo, $criador, 'Sábio', [$pericias->id => 'Arcanismo, História']);
        $this->item($modulo, $criador, 'Soldado', [$pericias->id => 'Atletismo, Intimidação']);

        return $modulo;
    }

    private function seedClasses(Sistema $sistema, Criador $criador, Modulo $magias, Modulo $habilidades): Modulo
    {
        $modulo = $this->moduloCatalogo($sistema, 'classes', Modulo::PAPEL_CATALOGO_CLASSE, $this->layout(0, 20, 6, 3));

        $dadoVida = $this->campo($modulo, 'Dado de Vida', Campo::TIPO_DADO, 1);
        $atributoConjuracao = $this->campo($modulo, 'Atributo de Conjuração', Campo::TIPO_LISTA, 2, [
            'opcoes_json' => ['Nenhum', 'Inteligência', 'Sabedoria', 'Carisma'],
        ]);
        $magiasIniciais = $this->campo($modulo, 'Magias Iniciais', Campo::TIPO_REFERENCIA, 3, [
            'referencia_modulo_id' => $magias->id,
            'multiplo' => true,
        ]);
        // Traços de classe por nível -- ver seedHabilidades(). Fica vazio
        // aqui de propósito nas 7 classes já existentes: quem preenche essa
        // lista (e as 5 classes novas) é DndClassesEMagiasSeeder, um seeder
        // de CONTEÚDO separado (mesma convenção já usada pro Krigers -- ver
        // KrigersClassesAdicionaisSeeder), pra não inchar este arquivo de
        // estrutura com centenas de linhas de traços/magias.
        $campoHabilidades = $this->campo($modulo, 'Habilidades', Campo::TIPO_REFERENCIA, 4, [
            'referencia_modulo_id' => $habilidades->id,
            'multiplo' => true,
        ]);

        // ids das magias já existentes, pra montar a lista inicial de cada
        // classe conjuradora sem repetir o nome (e continuar batendo se a
        // magia for renomeada depois).
        $idMagia = fn (string $nome) => ModuloConteudo::where('modulo_id', $magias->id)->where('nome', $nome)->value('id');

        $classe = fn (string $dado, string $atrib, array $spellNames = []) => [
            $dadoVida->id => $dado,
            $atributoConjuracao->id => $atrib,
            $magiasIniciais->id => array_values(array_filter(array_map($idMagia, $spellNames))),
            $campoHabilidades->id => [],
        ];

        $this->item($modulo, $criador, 'Guerreiro', $classe('1d10', 'Nenhum'));
        $this->item($modulo, $criador, 'Mago', $classe('1d6', 'Inteligência', ['Mísseis Mágicos', 'Escudo Arcano', 'Bola de Fogo', 'Teia', 'Invisibilidade', 'Relâmpago']));
        $this->item($modulo, $criador, 'Ladino', $classe('1d8', 'Nenhum'));
        $this->item($modulo, $criador, 'Clérigo', $classe('1d8', 'Sabedoria', ['Cura em Massa']));
        $this->item($modulo, $criador, 'Bárbaro', $classe('1d12', 'Nenhum'));
        $this->item($modulo, $criador, 'Bardo', $classe('1d8', 'Carisma', ['Invisibilidade']));
        $this->item($modulo, $criador, 'Druida', $classe('1d8', 'Sabedoria'));

        return $modulo;
    }

    private function seedRacas(Sistema $sistema, Criador $criador): Modulo
    {
        $modulo = $this->moduloCatalogo($sistema, 'racas', Modulo::PAPEL_CATALOGO_RACA, $this->layout(6, 20, 6, 3));

        $deslocamento = $this->campo($modulo, 'Deslocamento (m)', Campo::TIPO_NUMERO, 1);
        $bonus = $this->campo($modulo, 'Bônus de Atributo', Campo::TIPO_TEXTO, 2);
        $tamanho = $this->campo($modulo, 'Tamanho', Campo::TIPO_LISTA, 3, [
            'opcoes_json' => ['Pequeno', 'Médio', 'Grande'],
        ]);

        $raca = fn (float $desl, string $b, string $tam) => [$deslocamento->id => $desl, $bonus->id => $b, $tamanho->id => $tam];

        $this->item($modulo, $criador, 'Humano', $raca(9, '+1 em todos os atributos', 'Médio'));
        $this->item($modulo, $criador, 'Elfo', $raca(9, '+2 Destreza', 'Médio'));
        $this->item($modulo, $criador, 'Anão', $raca(7.5, '+2 Constituição', 'Médio'));
        $this->item($modulo, $criador, 'Halfling', $raca(7.5, '+2 Destreza', 'Pequeno'));
        $this->item($modulo, $criador, 'Meio-Orc', $raca(9, '+2 Força, +1 Constituição', 'Médio'));

        return $modulo;
    }

    private function seedItens(Sistema $sistema, Criador $criador): Modulo
    {
        $modulo = $this->moduloCatalogo($sistema, 'itens', null, $this->layout(6, 26, 6, 3));

        $tipo = $this->campo($modulo, 'Tipo', Campo::TIPO_LISTA, 1, [
            'opcoes_json' => ['Arma', 'Armadura', 'Poção', 'Anel', 'Pergaminho', 'Outro'],
        ]);
        $raridade = $this->campo($modulo, 'Raridade', Campo::TIPO_LISTA, 2, [
            'opcoes_json' => ['Comum', 'Incomum', 'Raro', 'Muito Raro', 'Lendário'],
        ]);
        $valor = $this->campo($modulo, 'Valor (PO)', Campo::TIPO_NUMERO, 3);

        $obj = fn (string $t, string $r, int $v) => [$tipo->id => $t, $raridade->id => $r, $valor->id => $v];

        $this->item($modulo, $criador, 'Espada Longa +1', $obj('Arma', 'Incomum', 500));
        $this->item($modulo, $criador, 'Poção de Cura', $obj('Poção', 'Comum', 50));
        $this->item($modulo, $criador, 'Manto Élfico', $obj('Outro', 'Raro', 2500));
        $this->item($modulo, $criador, 'Anel de Proteção', $obj('Anel', 'Raro', 3500));
        $this->item($modulo, $criador, 'Pergaminho de Identificar', $obj('Pergaminho', 'Comum', 25));

        return $modulo;
    }

    private function seedCondicoes(Sistema $sistema, Criador $criador): Modulo
    {
        $modulo = $this->moduloCatalogo($sistema, 'condicoes', null, $this->layout(0, 29, 6, 3));

        $this->item($modulo, $criador, 'Envenenado', [], 'Desvantagem em jogadas de ataque e em testes de habilidade.');
        $this->item($modulo, $criador, 'Atordoado', [], 'Incapacitado, não pode se mover e fala de forma confusa. Desvantagem em testes de Força e Destreza. Ataques contra a criatura têm vantagem.');
        $this->item($modulo, $criador, 'Paralisado', [], 'Incapacitado, não pode se mover nem falar. Falha automaticamente em testes de Força e Destreza. Ataques contra a criatura têm vantagem e acertos a até 1,5m são críticos automáticos.');
        $this->item($modulo, $criador, 'Caído', [], 'Só pode se mover rastejando. Tem desvantagem em jogadas de ataque. Ataques corpo a corpo contra a criatura têm vantagem; ataques à distância têm desvantagem.');

        return $modulo;
    }

    private function seedCriaturas(Sistema $sistema, Criador $criador): Modulo
    {
        $modulo = $this->moduloCatalogo($sistema, 'criaturas', null, $this->layout(6, 29, 6, 3));

        $tipo = $this->campo($modulo, 'Tipo', Campo::TIPO_LISTA, 1, [
            'opcoes_json' => ['Aberração', 'Besta', 'Celestial', 'Constructo', 'Dragão', 'Elemental', 'Fada', 'Corpo Ectoplasmático', 'Gigante', 'Humanoide', 'Monstruosidade', 'Limo', 'Planta', 'Morto-vivo'],
        ]);
        $ca = $this->campo($modulo, 'Classe de Armadura', Campo::TIPO_NUMERO, 2);
        $pv = $this->campo($modulo, 'Pontos de Vida', Campo::TIPO_DADO, 3);
        $deslocamento = $this->campo($modulo, 'Deslocamento', Campo::TIPO_TEXTO, 4);
        $nivelDesafio = $this->campo($modulo, 'Nível de Desafio', Campo::TIPO_TEXTO, 5);

        $criatura = fn (string $t, int $c, string $p, string $d, string $nd) => [
            $tipo->id => $t, $ca->id => $c, $pv->id => $p, $deslocamento->id => $d, $nivelDesafio->id => $nd,
        ];

        $this->item($modulo, $criador, 'Vampiro Ancestral', $criatura('Morto-vivo', 16, '144 (17d8+68)', '9m, voo 9m', '13'));
        $this->item($modulo, $criador, 'Lobo Sombrio', $criatura('Besta', 13, '37 (5d10+10)', '15m', '2'));
        $this->item($modulo, $criador, 'Zumbi Errante', $criatura('Morto-vivo', 8, '22 (3d8+9)', '6m', '1/4'));
        $this->item($modulo, $criador, 'Dragão Jovem Vermelho', $criatura('Dragão', 18, '178 (17d10+85)', '12m, voo 24m', '10'));
        $this->item($modulo, $criador, 'Espectro', $criatura('Morto-vivo', 12, '22 (5d8)', 'voo 15m', '1'));
        $this->item($modulo, $criador, 'Aranha Gigante', $criatura('Besta', 14, '26 (4d10+4)', '9m, escalar 9m', '1'));
        $this->item($modulo, $criador, 'Esqueleto Guerreiro', $criatura('Morto-vivo', 13, '13 (2d8+4)', '9m', '1/4'));

        return $modulo;
    }
}
