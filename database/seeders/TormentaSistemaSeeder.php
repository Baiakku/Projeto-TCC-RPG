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
 * Monta a estrutura de um Sistema "Tormenta20" de verdade em cima do modelo
 * genérico (Sistema → Modulo → Campo → ModuloConteudo) -- mesmo padrão já
 * usado por DndSistemaSeeder/KrigersSistemaSeeder. Substitui o antigo
 * placeholder do DatabaseSeeder (`$criarModulo`, só nomes soltos sem Campo
 * nenhum), igual já tinha sido feito antes pro D&D e pro Krigers.
 *
 * Tormenta20 reaproveita os mesmos 6 atributos de D&D (Força/Destreza/
 * Constituição/Inteligência/Sabedoria/Carisma, com o mesmo cálculo de
 * modificador), mas tem várias diferenças mecânicas próprias que este
 * seeder respeita: Pontos de Mana (PM) em vez de espaços de magia, Defesa
 * em vez de Classe de Armadura, Testes de Resistência (Fortitude/Reflexos/
 * Vontade) tratados como PERÍCIAS treináveis (não uma categoria à parte
 * como em D&D), e magias organizadas por Círculo (1º-5º) em vez de Nível
 * (0-9). Todo firstOrCreate/updateOrCreate -- seguro rodar de novo.
 */
class TormentaSistemaSeeder extends Seeder
{
    /**
     * @return array<string, Modulo>
     */
    public function seed(Sistema $sistema, Criador $criador): array
    {
        $atributos   = $this->seedAtributos($sistema);
        $combate     = $this->seedCombate($sistema);
        $pericias    = $this->seedPericias($sistema);
        $magias      = $this->seedMagias($sistema);
        $habilidades = $this->seedHabilidades($sistema);
        $divindades  = $this->seedDivindades($sistema, $criador);
        $origens     = $this->seedOrigens($sistema, $criador);
        $classes     = $this->seedClasses($sistema, $criador, $magias, $habilidades);
        $racas       = $this->seedRacas($sistema, $criador);
        $itens       = $this->seedItens($sistema, $criador);
        $condicoes   = $this->seedCondicoes($sistema, $criador);
        $criaturas   = $this->seedCriaturas($sistema, $criador);

        return compact('atributos', 'combate', 'pericias', 'magias', 'habilidades', 'divindades', 'origens', 'classes', 'racas', 'itens', 'condicoes', 'criaturas');
    }

    // ── helpers genéricos (mesmo padrão de DndSistemaSeeder) ────────────────

    /**
     * $layout preenche layout_x/y/largura/altura -- além de criar, corrige
     * um módulo que já existia de um seed anterior pro layout atual, mesmo
     * espírito do ajuste de papel/papel_catalogo em moduloCatalogo() logo
     * abaixo.
     */
    private function moduloFicha(Sistema $sistema, string $nome, array $layout = []): Modulo
    {
        $modulo = Modulo::firstOrCreate(
            ['sistema_id' => $sistema->id, 'nome' => $nome],
            array_merge(['papel' => Modulo::PAPEL_FICHA, 'ativo' => true, 'ordem' => $this->proximaOrdemModulo($sistema)], $layout)
        );

        $atualizacoes = [];
        foreach ($layout as $coluna => $valor) {
            if ($modulo->{$coluna} !== $valor) {
                $atualizacoes[$coluna] = $valor;
            }
        }
        if ($atualizacoes !== []) {
            $modulo->update($atualizacoes);
        }

        return $modulo;
    }

    private function moduloCatalogo(Sistema $sistema, string $nome, ?string $papelCatalogo = null): Modulo
    {
        $modulo = Modulo::firstOrCreate(
            ['sistema_id' => $sistema->id, 'nome' => $nome],
            ['papel' => Modulo::PAPEL_CATALOGO, 'ativo' => true, 'papel_catalogo' => $papelCatalogo, 'ordem' => $this->proximaOrdemModulo($sistema)]
        );

        $atualizacoes = [];
        if ($modulo->papel !== Modulo::PAPEL_CATALOGO) {
            $atualizacoes['papel'] = Modulo::PAPEL_CATALOGO;
        }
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

    /**
     * Posição automática num grid de $porLinha colunas (mesmo helper de
     * DndSistemaSeeder -- ver o comentário lá pro raciocínio completo).
     */
    private function posGrid(int $ordem, int $porLinha = 4, int $largura = 3): array
    {
        $indice = $ordem - 1;

        return [
            'posicao_x' => ($indice % $porLinha) * $largura,
            'posicao_y' => intdiv($indice, $porLinha),
            'largura' => $largura,
            'altura' => 1,
        ];
    }

    // ── módulos "papel=ficha" ────────────────────────────────────────────────

    private function seedAtributos(Sistema $sistema): Modulo
    {
        // 12 campos / 4 por linha = 3 linhas + 1 de respiro = altura 4.
        $modulo = $this->moduloFicha($sistema, 'Atributos', ['layout_x' => 0, 'layout_y' => 0, 'layout_largura' => 12, 'layout_altura' => 4]);
        $atributos = ['Força', 'Destreza', 'Constituição', 'Inteligência', 'Sabedoria', 'Carisma'];
        $slug = fn (string $nome) => FormulaCampo::normalizarNome($nome);

        foreach ($atributos as $i => $nome) {
            $this->campo($modulo, $nome, Campo::TIPO_NUMERO, $i + 1, $this->posGrid($i + 1));
        }

        foreach ($atributos as $i => $nome) {
            $this->campo($modulo, "Modificador de {$nome}", Campo::TIPO_NUMERO, 7 + $i, array_merge($this->posGrid(7 + $i), [
                'modo' => Campo::MODO_FORMULA, 'formula_travada' => true,
                'formula' => "piso(({$slug($nome)} - 10) / 2)",
            ]));
        }

        return $modulo;
    }

    /**
     * PV e PM (rastreia_atual, igual "Pontos de Vida" de D&D). Defesa
     * destravada de propósito -- é só a sugestão sem armadura/escudo (10 +
     * destreza), o jogador sobrescreve com o valor real usando equipamento.
     */
    private function seedCombate(Sistema $sistema): Modulo
    {
        $modulo = $this->moduloFicha($sistema, 'Combate', ['layout_x' => 0, 'layout_y' => 4, 'layout_largura' => 12, 'layout_altura' => 4]);

        // Irregular de propósito -- PV e PM ganham 2 linhas de altura (são
        // os dois recursos mais consultados durante o combate).
        $this->campo($modulo, 'Pontos de Vida', Campo::TIPO_NUMERO, 1, [
            'rastreia_atual' => true,
            'posicao_x' => 0, 'posicao_y' => 0, 'largura' => 3, 'altura' => 2,
        ]);
        $this->campo($modulo, 'Pontos de Mana', Campo::TIPO_NUMERO, 2, [
            'rastreia_atual' => true,
            'posicao_x' => 3, 'posicao_y' => 0, 'largura' => 3, 'altura' => 2,
        ]);
        $this->campo($modulo, 'Defesa', Campo::TIPO_NUMERO, 3, [
            'modo' => Campo::MODO_FORMULA, 'formula_travada' => false,
            'formula' => '10 + modificador_de_destreza',
            'posicao_x' => 6, 'posicao_y' => 0, 'largura' => 3, 'altura' => 1,
        ]);
        $this->campo($modulo, 'Deslocamento (m)', Campo::TIPO_NUMERO, 4, [
            'posicao_x' => 9, 'posicao_y' => 0, 'largura' => 3, 'altura' => 1,
        ]);
        $this->campo($modulo, 'Iniciativa', Campo::TIPO_NUMERO, 5, [
            'modo' => Campo::MODO_FORMULA, 'formula_travada' => true,
            'formula' => 'modificador_de_destreza',
            'posicao_x' => 0, 'posicao_y' => 2, 'largura' => 3, 'altura' => 1,
        ]);
        $this->campo($modulo, 'Pontos de Perícia', Campo::TIPO_NUMERO, 6, [
            'posicao_x' => 3, 'posicao_y' => 2, 'largura' => 3, 'altura' => 1,
        ]);

        return $modulo;
    }

    /**
     * As 30 perícias oficiais de Tormenta20 -- Fortitude/Reflexos/Vontade
     * (as saves) são tratadas como perícias treináveis igual qualquer
     * outra, diferença de design proposital do sistema em relação a D&D.
     * Fórmula: modificador do atributo-chave + (2, se treinado) + metade
     * do nível (arredondado pra baixo) -- "nivel" já é resolvido pelo app
     * a partir da classe escolhida na ficha (mesmo variável usada pelo
     * "Bônus de Proficiência" do D&D).
     */
    private function seedPericias(Sistema $sistema): Modulo
    {
        // 60 campos / 4 por linha = 15 linhas + 1 de respiro = altura 16.
        $modulo = $this->moduloFicha($sistema, 'Perícias', ['layout_x' => 0, 'layout_y' => 8, 'layout_largura' => 12, 'layout_altura' => 16]);
        $pericias = [
            'Acrobacia' => 'Destreza', 'Adestramento' => 'Carisma', 'Atletismo' => 'Força',
            'Atuação' => 'Carisma', 'Cavalgar' => 'Destreza', 'Conhecimento' => 'Inteligência',
            'Cura' => 'Sabedoria', 'Diplomacia' => 'Carisma', 'Enganação' => 'Carisma',
            'Fortitude' => 'Constituição', 'Furtividade' => 'Destreza', 'Guerra' => 'Inteligência',
            'Iniciativa' => 'Destreza', 'Intimidação' => 'Carisma', 'Intuição' => 'Sabedoria',
            'Investigação' => 'Inteligência', 'Jogatina' => 'Carisma', 'Ladinagem' => 'Destreza',
            'Luta' => 'Força', 'Misticismo' => 'Inteligência', 'Nobreza' => 'Inteligência',
            'Ofício' => 'Inteligência', 'Percepção' => 'Sabedoria', 'Pilotagem' => 'Destreza',
            'Pontaria' => 'Destreza', 'Reflexos' => 'Destreza', 'Religião' => 'Sabedoria',
            'Sobrevivência' => 'Sabedoria', 'Tática' => 'Inteligência', 'Vontade' => 'Sabedoria',
        ];
        $slug = fn (string $nome) => FormulaCampo::normalizarNome($nome);

        $i = 0;
        foreach ($pericias as $nome => $atributo) {
            $ordem = ++$i;
            $this->campo($modulo, "Treinado em {$nome}", Campo::TIPO_BOOLEANO, $ordem, $this->posGrid($ordem));
        }

        foreach ($pericias as $nome => $atributo) {
            $ordem = ++$i;
            $this->campo($modulo, $nome, Campo::TIPO_NUMERO, $ordem, array_merge($this->posGrid($ordem), [
                'modo' => Campo::MODO_FORMULA, 'formula_travada' => true,
                'formula' => "modificador_de_{$slug($atributo)} + (treinado_em_{$slug($nome)} * 2) + piso(nivel / 2)",
            ]));
        }

        return $modulo;
    }

    // ── módulos "papel=catalogo" ─────────────────────────────────────────────

    /**
     * Magias de Tormenta20 são organizadas por Círculo (1º ao 5º, não por
     * Nível 0-9 como D&D) e por Tradição (Arcana/Divina/Ambas -- decide
     * quais classes conseguem aprendê-la).
     */
    private function seedMagias(Sistema $sistema): Modulo
    {
        $modulo = $this->moduloCatalogo($sistema, 'magias');

        $this->campo($modulo, 'Círculo', Campo::TIPO_NUMERO, 1);
        $this->campo($modulo, 'Tradição', Campo::TIPO_LISTA, 2, [
            'opcoes_json' => ['Arcana', 'Divina', 'Ambas'],
        ]);
        $this->campo($modulo, 'Execução', Campo::TIPO_TEXTO, 3);
        $this->campo($modulo, 'Alcance', Campo::TIPO_TEXTO, 4);
        $this->campo($modulo, 'Duração', Campo::TIPO_TEXTO, 5);
        $this->campo($modulo, 'Resistência', Campo::TIPO_TEXTO, 6);

        return $modulo;
    }

    /**
     * Catálogo de poderes de classe por nível (1-20) -- mesmo padrão já
     * usado pro D&D (ver DndSistemaSeeder::seedHabilidades()). "Subclasse"
     * aqui cobre o equivalente de Tormenta a subclasses: Devoções (Clérigo/
     * Paladino, ligadas à divindade), Caminhos/Ordens (Cavaleiro) e trilhas
     * similares -- fica em branco pra poderes de classe base.
     */
    private function seedHabilidades(Sistema $sistema): Modulo
    {
        $modulo = $this->moduloCatalogo($sistema, 'habilidades');

        $this->campo($modulo, 'Nível', Campo::TIPO_NUMERO, 1);
        $this->campo($modulo, 'Subclasse', Campo::TIPO_TEXTO, 2);

        return $modulo;
    }

    /**
     * Equivalente de Tormenta20 aos Antecedentes de D&D/Krigers -- toda
     * origem concede 2 perícias treinadas + um Poder de Origem nomeado
     * (diferença real de T20: o poder tem nome e efeito próprio, não é só
     * flavor solto como o traço de antecedente de D&D). "Perícias" e "Poder
     * de Origem" ficam em campo de texto estruturado (mesma decisão já
     * tomada pro Krigers -- não compensa o esforço de parsear/referenciar
     * perícia por perícia); a descrição do poder vai na `descricao` nativa
     * do item, igual já é feito com divindades e condições.
     */
    private function seedOrigens(Sistema $sistema, Criador $criador): Modulo
    {
        $modulo = $this->moduloCatalogo($sistema, 'origens');
        $pericias = $this->campo($modulo, 'Perícias', Campo::TIPO_TEXTO, 1);
        $poder = $this->campo($modulo, 'Poder de Origem', Campo::TIPO_TEXTO, 2);

        $origem = fn (string $p, string $nomePoder) => [$pericias->id => $p, $poder->id => $nomePoder];

        $this->item($modulo, $criador, 'Acadêmico', $origem('Investigação, Ofício', 'Conhecimento Enciclopédico'), 'Uma vez por dia, pode fazer de novo um teste de Ofício ou Investigação que tenha falhado.');
        $this->item($modulo, $criador, 'Acólito', $origem('Misticismo, Religião', 'Conhecimento Religioso'), 'Ganha bônus em testes de Religião envolvendo a divindade ou ordem a que serviu.');
        $this->item($modulo, $criador, 'Aristocrata', $origem('Enganação, Nobreza', 'Sangue Nobre'), 'Ganha bônus em testes de Enganação e Diplomacia contra outros nobres.');
        $this->item($modulo, $criador, 'Artesão', $origem('Ofício, Jogatina', 'Instinto Empreendedor'), 'Ganha uma quantia extra de tesouro inicial vinda do próprio ofício.');
        $this->item($modulo, $criador, 'Artista', $origem('Atuação, Enganação', 'Encantar Plateia'), 'Uma vez por cena, pode inspirar uma plateia a agir a seu favor com uma boa performance.');
        $this->item($modulo, $criador, 'Capanga', $origem('Furtividade, Intimidação', 'Reputação Violenta'), 'Ganha bônus pra intimidar quem já viu você em ação violenta antes.');
        $this->item($modulo, $criador, 'Charlatão', $origem('Enganação, Jogatina', 'Vigarice'), 'Uma vez por dia, pode enganar automaticamente alguém que não te conheça, sem precisar rolar.');
        $this->item($modulo, $criador, 'Criminoso', $origem('Furtividade, Ladinagem', 'Contatos no Submundo'), 'Tem contatos no submundo do crime que podem fornecer informações ou favores.');
        $this->item($modulo, $criador, 'Curandeiro', $origem('Cura, Misticismo', 'Mãos Curativas'), 'A cura que provê com a perícia Cura restaura PV extras.');
        $this->item($modulo, $criador, 'Eremita', $origem('Sobrevivência, Vontade', 'Vida Simples'), 'Ganha bônus em testes de resistência contra efeitos de doença e veneno.');
        $this->item($modulo, $criador, 'Fazendeiro', $origem('Adestramento, Ofício', 'Sobrevivencialista Nato'), 'Sabe cuidar de animais de fazenda e reconhece plantas comuns e seus usos.');
        $this->item($modulo, $criador, 'Herege', $origem('Enganação, Religião', 'Conhecimento Profano'), 'Conhece rituais e segredos de cultos proibidos que a maioria desconhece.');
        $this->item($modulo, $criador, 'Investigador', $origem('Intuição, Investigação', 'Dedução'), 'Uma vez por cena, pode fazer de novo um teste de Investigação que tenha falhado.');
        $this->item($modulo, $criador, 'Marinheiro', $origem('Pilotagem, Reflexos', 'Pé de Marinheiro'), 'Nunca perde o equilíbrio em superfícies instáveis, como o convés de um navio.');
        $this->item($modulo, $criador, 'Mercador', $origem('Diplomacia, Jogatina', 'Faro pra Negócios'), 'Consegue preços melhores ao comprar e vender itens, graças ao faro pra negócios.');
        $this->item($modulo, $criador, 'Militar', $origem('Luta, Tática', 'Milícia'), 'Ganha bônus de iniciativa quando luta ao lado de outros militares ou soldados.');
        $this->item($modulo, $criador, 'Nobre', $origem('Diplomacia, Nobreza', 'Sangue Azul'), 'Tem acesso a círculos sociais fechados e é recebido com cortesia pela nobreza.');
        $this->item($modulo, $criador, 'Órfão', $origem('Furtividade, Percepção', 'Sobrevivente das Ruas'), 'Cresceu nas ruas; nunca fica totalmente sem recursos, mesmo sem dinheiro algum.');
        $this->item($modulo, $criador, 'Religioso', $origem('Misticismo, Religião', 'Devoto'), 'Devoto de uma fé; ganha bônus em testes de resistência contra efeitos de mortos-vivos.');
        $this->item($modulo, $criador, 'Sertanejo', $origem('Cavalgar, Sobrevivência', 'Vida no Sertão'), 'Nunca se perde em ambientes selvagens e sempre encontra abrigo improvisado.');

        return $modulo;
    }

    /**
     * O panteão oficial de Arton -- escolher uma divindade importa de
     * verdade pra Clérigo/Paladino (decide os "Poderes Concedidos"), então
     * vira catálogo próprio em vez de texto solto.
     */
    private function seedDivindades(Sistema $sistema, Criador $criador): Modulo
    {
        $modulo = $this->moduloCatalogo($sistema, 'divindades');
        $dominio = $this->campo($modulo, 'Domínio', Campo::TIPO_TEXTO, 1);

        $deus = fn (string $dom) => [$dominio->id => $dom];

        $this->item($modulo, $criador, 'Allihanna', $deus('Natureza'), 'Deusa da natureza e do equilíbrio, padroeira de druidas e caçadores.');
        $this->item($modulo, $criador, 'Arsenal', $deus('Guerra e Ferro'), 'Deus ferreiro da guerra e da tecnologia, padroeiro de guerreiros e inventores.');
        $this->item($modulo, $criador, 'Azgher', $deus('Sol e Coragem'), 'Deus sol da coragem e da honra, padroeiro de paladinos e cavaleiros.');
        $this->item($modulo, $criador, 'Hyanna', $deus('Fertilidade e Amor'), 'Deusa da fertilidade, do amor e das colheitas.');
        $this->item($modulo, $criador, 'Khalmyr', $deus('Justiça e Lei'), 'Deus da justiça e da lei, padroeiro de paladinos e juízes.');
        $this->item($modulo, $criador, 'Lena', $deus('Sorte e Sonhos'), 'Deusa da sorte, dos sonhos e das travessuras.');
        $this->item($modulo, $criador, 'Lin-Wu', $deus('Honra e Disciplina'), 'Deus guerreiro da honra e da disciplina marcial.');
        $this->item($modulo, $criador, 'Marah', $deus('Morte'), 'Deusa da morte e do descanso eterno, guia das almas.');
        $this->item($modulo, $criador, 'Oceano', $deus('Mares'), 'Deus dos mares e das tempestades, padroeiro de marinheiros e bucaneiros.');
        $this->item($modulo, $criador, 'Tenebra', $deus('Trevas e Segredos'), 'Deusa das trevas, dos segredos e das sombras.');
        $this->item($modulo, $criador, 'Thwor', $deus('Força e Batalha'), 'Deus da força bruta e da fúria de batalha, padroeiro de bárbaros.');
        $this->item($modulo, $criador, 'Valkaria', $deus('Liberdade e Vento'), 'Deusa da liberdade, dos ventos e dos viajantes.');
        $this->item($modulo, $criador, 'Wynna', $deus('Conhecimento e Magia'), 'Deusa do conhecimento e da magia arcana, padroeira de arcanistas e bardos.');

        return $modulo;
    }

    private function seedClasses(Sistema $sistema, Criador $criador, Modulo $magias, Modulo $habilidades): Modulo
    {
        $modulo = $this->moduloCatalogo($sistema, 'classes', Modulo::PAPEL_CATALOGO_CLASSE);

        $pv = $this->campo($modulo, 'Pontos de Vida por Nível', Campo::TIPO_DADO, 1);
        $pm = $this->campo($modulo, 'Pontos de Mana por Nível', Campo::TIPO_DADO, 2);
        $atributoChave = $this->campo($modulo, 'Atributo-Chave', Campo::TIPO_LISTA, 3, [
            'opcoes_json' => ['Nenhum', 'Força', 'Destreza', 'Constituição', 'Inteligência', 'Sabedoria', 'Carisma'],
        ]);
        $magiasIniciais = $this->campo($modulo, 'Magias Iniciais', Campo::TIPO_REFERENCIA, 4, [
            'referencia_modulo_id' => $magias->id, 'multiplo' => true,
        ]);
        $campoHabilidades = $this->campo($modulo, 'Habilidades', Campo::TIPO_REFERENCIA, 5, [
            'referencia_modulo_id' => $habilidades->id, 'multiplo' => true,
        ]);

        // Estrutura só -- quem preenche Habilidades/Magias Iniciais de
        // verdade é TormentaClassesEMagiasSeeder (mesma separação
        // estrutura/conteúdo já usada pro D&D e pro Krigers).
        $classe = fn (string $vidaDado, string $manaDado, string $atrib) => [
            $pv->id => $vidaDado,
            $pm->id => $manaDado,
            $atributoChave->id => $atrib,
            $magiasIniciais->id => [],
            $campoHabilidades->id => [],
        ];

        $this->item($modulo, $criador, 'Arcanista', $classe('1d6', '2d6', 'Inteligência'));
        $this->item($modulo, $criador, 'Bárbaro', $classe('1d12', '1d4', 'Força'));
        $this->item($modulo, $criador, 'Bardo', $classe('1d8', '1d10', 'Carisma'));
        $this->item($modulo, $criador, 'Bucaneiro', $classe('1d10', '1d6', 'Destreza'));
        $this->item($modulo, $criador, 'Caçador', $classe('1d10', '1d6', 'Sabedoria'));
        $this->item($modulo, $criador, 'Cavaleiro', $classe('1d10', '1d4', 'Carisma'));
        $this->item($modulo, $criador, 'Clérigo', $classe('1d8', '2d6', 'Sabedoria'));
        $this->item($modulo, $criador, 'Druida', $classe('1d8', '2d6', 'Sabedoria'));
        $this->item($modulo, $criador, 'Guerreiro', $classe('1d10', 'Nenhum', 'Nenhum'));
        $this->item($modulo, $criador, 'Inventor', $classe('1d8', '1d8', 'Inteligência'));
        $this->item($modulo, $criador, 'Ladino', $classe('1d8', '1d8', 'Destreza'));
        $this->item($modulo, $criador, 'Lutador', $classe('1d10', '1d4', 'Sabedoria'));
        $this->item($modulo, $criador, 'Nobre', $classe('1d8', '1d6', 'Carisma'));
        $this->item($modulo, $criador, 'Paladino', $classe('1d10', '1d6', 'Carisma'));

        return $modulo;
    }

    private function seedRacas(Sistema $sistema, Criador $criador): Modulo
    {
        $modulo = $this->moduloCatalogo($sistema, 'racas', Modulo::PAPEL_CATALOGO_RACA);

        $deslocamento = $this->campo($modulo, 'Deslocamento (m)', Campo::TIPO_NUMERO, 1);
        $bonus = $this->campo($modulo, 'Modificadores de Atributo', Campo::TIPO_TEXTO, 2);
        $tamanho = $this->campo($modulo, 'Tamanho', Campo::TIPO_LISTA, 3, [
            'opcoes_json' => ['Pequeno', 'Médio', 'Grande'],
        ]);

        $raca = fn (float $desl, string $b, string $tam) => [$deslocamento->id => $desl, $bonus->id => $b, $tamanho->id => $tam];

        $this->item($modulo, $criador, 'Humano', $raca(9, '+2 em um atributo à escolha', 'Médio'), 'Versáteis e ambiciosos, dominam a maior parte de Arton.');
        $this->item($modulo, $criador, 'Anão', $raca(6, '+2 Constituição, -2 Destreza', 'Médio'), 'Robustos mineradores das montanhas, resistentes a magia e veneno.');
        $this->item($modulo, $criador, 'Dahllan', $raca(9, '+2 Sabedoria, -2 Constituição', 'Médio'), 'Guardiãs da natureza nascidas de árvores sagradas.');
        $this->item($modulo, $criador, 'Elfo', $raca(9, '+2 Destreza, -2 Constituição', 'Médio'), 'Longevos e ágeis, com afinidade natural pela magia arcana.');
        $this->item($modulo, $criador, 'Goblin', $raca(6, '+2 Destreza, -2 Força', 'Pequeno'), 'Pequenos, ágeis e surpreendentemente resistentes a venenos e doenças.');
        $this->item($modulo, $criador, 'Golem', $raca(6, '+2 em um atributo físico, -2 Carisma', 'Médio'), 'Constructos animados por magia, imunes a veneno, doença e necessidade de respirar.');
        $this->item($modulo, $criador, 'Hynne', $raca(6, '+2 Destreza, -2 Força', 'Pequeno'), 'Pequenos e sortudos, com talento natural pra escapar de perigos.');
        $this->item($modulo, $criador, 'Lefou', $raca(9, '+2 em um atributo, -2 Carisma', 'Médio'), 'Amaldiçoados com uma mutação monstruosa que também lhes concede poder.');
        $this->item($modulo, $criador, 'Minotauro', $raca(9, '+2 Força, -2 Inteligência', 'Médio'), 'Guerreiros de cabeça de touro, fortes e há muito exilados de sua pátria.');
        $this->item($modulo, $criador, 'Qareen', $raca(9, '+2 Carisma, -2 Sabedoria', 'Médio'), 'Descendentes de gênios, ligados aos elementos e à magia dos desejos.');
        $this->item($modulo, $criador, 'Sereia', $raca(9, '+2 Carisma, -2 Força', 'Médio'), 'Nativos dos mares, respiram tanto ar quanto água.');
        $this->item($modulo, $criador, 'Sílfide', $raca(9, '+2 Destreza, -2 Constituição', 'Médio'), 'Descendentes de espíritos do ar, leves e com afinidade por voar.');
        $this->item($modulo, $criador, 'Suraggel', $raca(9, '+2 em um atributo, -2 Carisma', 'Médio'), 'Descendentes de anjos exilados (Sereno) ou demônios (Sombrio).');
        $this->item($modulo, $criador, 'Trog', $raca(9, '+2 Constituição, -2 Inteligência', 'Médio'), 'Reptilianos primitivos, resistentes e adaptados a ambientes hostis.');

        return $modulo;
    }

    private function seedItens(Sistema $sistema, Criador $criador): Modulo
    {
        $modulo = $this->moduloCatalogo($sistema, 'itens');

        $tipo = $this->campo($modulo, 'Tipo', Campo::TIPO_LISTA, 1, [
            'opcoes_json' => ['Arma', 'Armadura', 'Escudo', 'Item Mundano', 'Item Amaldiçoado', 'Outro'],
        ]);
        $raridade = $this->campo($modulo, 'Categoria', Campo::TIPO_LISTA, 2, [
            'opcoes_json' => ['Comum', 'Incomum', 'Raro'],
        ]);
        $preco = $this->campo($modulo, 'Preço (T$)', Campo::TIPO_NUMERO, 3);

        $obj = fn (string $t, string $r, int $p) => [$tipo->id => $t, $raridade->id => $r, $preco->id => $p];

        $this->item($modulo, $criador, 'Espada Longa Rúnica', $obj('Arma', 'Incomum', 8000));
        $this->item($modulo, $criador, 'Elixir de Cura', $obj('Item Mundano', 'Comum', 50));
        $this->item($modulo, $criador, 'Armadura de Placas', $obj('Armadura', 'Comum', 1500));
        $this->item($modulo, $criador, 'Amuleto da Fortuna', $obj('Item Mundano', 'Raro', 15000));
        $this->item($modulo, $criador, 'Pergaminho Arcano', $obj('Item Mundano', 'Comum', 100));

        return $modulo;
    }

    private function seedCondicoes(Sistema $sistema, Criador $criador): Modulo
    {
        $modulo = $this->moduloCatalogo($sistema, 'condicoes');

        $this->item($modulo, $criador, 'Abalado', [], 'Sofre -2 em testes de perícia, jogadas de ataque e testes de resistência.');
        $this->item($modulo, $criador, 'Caído', [], 'Só pode se mover rastejando; recebe -2 em jogadas de ataque e defesa contra ataques corpo a corpo tem penalidade, mas contra ataques à distância tem bônus.');
        $this->item($modulo, $criador, 'Cego', [], 'Falha automaticamente em testes que dependem de visão; -5 em Força/Destreza e desvantagem geral em combate.');
        $this->item($modulo, $criador, 'Enjoado', [], 'Só pode realizar uma ação padrão ou de movimento por rodada, não ambas.');
        $this->item($modulo, $criador, 'Fatigado', [], '-2 em Força e Destreza; não pode correr nem investir.');
        $this->item($modulo, $criador, 'Pasmo', [], 'Perde a próxima ação e sofre -2 na Defesa por 1 rodada.');
        $this->item($modulo, $criador, 'Sangrando', [], 'Perde 1 PV no início de cada turno até receber cura ou tratamento.');

        return $modulo;
    }

    private function seedCriaturas(Sistema $sistema, Criador $criador): Modulo
    {
        $modulo = $this->moduloCatalogo($sistema, 'criaturas');

        $tipo = $this->campo($modulo, 'Tipo', Campo::TIPO_LISTA, 1, [
            'opcoes_json' => ['Aberração', 'Animal', 'Construto', 'Corpo Estranho', 'Criatura Encantada', 'Espírito', 'Humanoide', 'Monstro', 'Morto-Vivo'],
        ]);
        $nd = $this->campo($modulo, 'Nível de Desafio', Campo::TIPO_NUMERO, 2);
        $pv = $this->campo($modulo, 'Pontos de Vida', Campo::TIPO_DADO, 3);
        $defesa = $this->campo($modulo, 'Defesa', Campo::TIPO_NUMERO, 4);
        $deslocamento = $this->campo($modulo, 'Deslocamento', Campo::TIPO_TEXTO, 5);

        $criatura = fn (string $t, int $n, string $p, int $d, string $desl) => [
            $tipo->id => $t, $nd->id => $n, $pv->id => $p, $defesa->id => $d, $deslocamento->id => $desl,
        ];

        $this->item($modulo, $criador, 'Kliar', $criatura('Monstro', 1, '15 (2d8+6)', 14, '9m'));
        $this->item($modulo, $criador, 'Morcego Sanguessuga', $criatura('Animal', 1, '5 (1d6+2)', 15, '3m, voo 12m'));
        $this->item($modulo, $criador, 'Soldado Kallyadranoch', $criatura('Humanoide', 3, '30 (4d10+8)', 16, '9m'));
        $this->item($modulo, $criador, 'Larva do Caos', $criatura('Aberração', 2, '18 (3d8+6)', 13, '6m'));
        $this->item($modulo, $criador, 'Golem de Pedra', $criatura('Construto', 8, '120 (16d10+32)', 20, '6m'));
        $this->item($modulo, $criador, 'Espectro de Arton', $criatura('Espírito', 4, '33 (6d8+6)', 15, 'voo 12m'));
        $this->item($modulo, $criador, 'Dragão Menor', $criatura('Monstro', 10, '150 (20d10+40)', 21, '9m, voo 18m'));

        return $modulo;
    }
}
