<?php

namespace Database\Seeders;

use App\Models\Campo;
use App\Models\Criador;
use App\Models\Modulo;
use App\Models\ModuloConteudo;
use App\Models\ModuloConteudoPrerequisito;
use App\Models\Sistema;
use Illuminate\Database\Seeder;

/**
 * Monta a estrutura real do sistema "Krigers" (homebrew do próprio usuário,
 * cadastrado à mão pelo Painel do Criador) em cima do modelo genérico
 * Sistema → Modulo → Campo → ModuloConteudo -- mesmo espírito de
 * DndSistemaSeeder, só que replicando uma estrutura que já existe de
 * verdade em produção/dev (sistema id=26 no banco local, na época em que
 * este seeder foi escrito) em vez de inventar uma nova. Substitui o
 * antigo placeholder "Kriger" do DatabaseSeeder (Modulo+ModuloConteudo
 * sem Campo nenhum, só nomes soltos).
 *
 * Todo firstOrCreate/updateOrCreate -- seguro rodar de novo em cima de um
 * banco que já tem o sistema parcialmente montado.
 */
class KrigersSistemaSeeder extends Seeder
{
    /**
     * @return array<string, Modulo>
     */
    public function seed(Sistema $sistema, Criador $criador): array
    {
        $magias       = $this->seedMagias($sistema);
        $antecedentes = $this->seedAntecedentes($sistema);
        $itens        = $this->seedItens($sistema);
        $criaturas    = $this->seedCriaturas($sistema);
        $pericias     = $this->seedPericias($sistema);
        $atributos    = $this->seedAtributos($sistema);
        $habilidades  = $this->seedHabilidades($sistema, $criador);
        $classes      = $this->seedClasses($sistema, $criador, $habilidades, $pericias, $atributos);

        return compact('magias', 'antecedentes', 'itens', 'criaturas', 'pericias', 'atributos', 'habilidades', 'classes');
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
     * "Condição" (atributo mínimo pra pegar a classe, ex: "2-Precisão") vira
     * um Pré-requisito tipo=atributo (mecanismo já existente e testado --
     * ver ModuloConteudoPrerequisito -- em vez de um novo Campo tentando
     * "referenciar" um Atributo, que é um campo solto de um módulo
     * papel=ficha, não um item de catálogo referenciável de verdade).
     * $atributo precisa bater com o NOME do campo em "Atributos" depois de
     * normalizado (ver FormulaCampo::normalizarNome() -- ignora acento e
     * caixa, então "Espírito" bate com o campo "Espirito" sem acento).
     * Checado ao vivo por ModuloConteudo::prerequisitoAtendidoPor() sempre
     * que um jogador tenta adicionar a classe na ficha.
     */
    private function condicao(ModuloConteudo $conteudo, string $atributo, int $valorMinimo): void
    {
        $conteudo->prerequisitos()->updateOrCreate(
            ['tipo' => ModuloConteudoPrerequisito::TIPO_ATRIBUTO],
            ['atributo' => $atributo, 'valor_minimo' => $valorMinimo, 'ordem' => 0]
        );
    }

    // ── módulos "papel=ficha" ────────────────────────────────────────────────

    private function seedAtributos(Sistema $sistema): Modulo
    {
        // Full-width igual D&D/Tormenta agora (era meio-a-meio lado a lado
        // com Perícias antes -- ver docs/decisoes-estruturais.md). 5
        // campos numa linha só, largura 2 cada (12/5 não é inteiro, mas
        // 5x2=10 cabe tranquilo numa linha de 12) + 1 de respiro = altura 2.
        $modulo = $this->moduloFicha($sistema, 'Atributos', ['layout_x' => 0, 'layout_y' => 0, 'layout_largura' => 12, 'layout_altura' => 2]);

        foreach (['Força', 'Agilidade', 'Vigor', 'Espirito', 'Precisão'] as $i => $nome) {
            $this->campo($modulo, $nome, Campo::TIPO_NUMERO, $i + 1, [
                'posicao_x' => $i * 2, 'posicao_y' => 0, 'largura' => 2, 'altura' => 1,
            ]);
        }

        return $modulo;
    }

    private function seedPericias(Sistema $sistema): Modulo
    {
        // Renomeia um módulo "pericias" (minúsculo) de um seed anterior a
        // esta mudança -- moduloFicha() casa por nome exato, então sem
        // isso criaria um "Perícias" NOVO duplicado em vez de corrigir o
        // que já existe. Só roda alguma coisa se achar o nome antigo.
        Modulo::where('sistema_id', $sistema->id)->where('nome', 'pericias')->update(['nome' => 'Perícias']);

        // 23 campos / 4 por linha = 6 linhas + 1 de respiro = altura 7.
        $modulo = $this->moduloFicha($sistema, 'Perícias', ['layout_x' => 0, 'layout_y' => 2, 'layout_largura' => 12, 'layout_altura' => 7]);

        $pericias = [
            'Acrobacia', 'Arcanismo', 'Atletismo', 'Ciência Mágica', 'Enganação', 'Furtividade',
            'História', 'Intimidação', 'Investigação', 'Lidar c/ Animais', 'Mecânica', 'Medicina',
            'Montaria', 'Natureza', 'Ocultismo', 'Percepção', 'Performance', 'Persuasão',
            'Prestidigitação', 'Religião', 'Sobrevivência', 'Oficio I', 'Oficio II',
        ];

        foreach ($pericias as $i => $nome) {
            $this->campo($modulo, $nome, Campo::TIPO_TEXTO, $i + 1, $this->posGrid($i + 1));
        }

        return $modulo;
    }

    // ── módulos "papel=catalogo" ─────────────────────────────────────────────

    private function seedMagias(Sistema $sistema): Modulo
    {
        $modulo = $this->moduloCatalogo($sistema, 'magias');

        $this->campo($modulo, 'Nível', Campo::TIPO_NUMERO, 1);
        $this->campo($modulo, 'Origem', Campo::TIPO_LISTA, 2, [
            'opcoes_json' => ['Arcana', 'Feérica', 'Divina', 'Nefasta'],
        ]);
        $this->campo($modulo, 'Componentes', Campo::TIPO_TEXTO, 3);
        $this->campo($modulo, 'Ação', Campo::TIPO_TEXTO, 4);
        $this->campo($modulo, 'Alcance', Campo::TIPO_TEXTO, 5);
        $this->campo($modulo, 'Duração', Campo::TIPO_TEXTO, 6);

        return $modulo;
    }

    private function seedAntecedentes(Sistema $sistema): Modulo
    {
        $modulo = $this->moduloCatalogo($sistema, 'antecedentes');

        $this->campo($modulo, 'Perícias', Campo::TIPO_TEXTO, 1, ['necessario' => true]);
        $this->campo($modulo, 'Tesouro Inicial', Campo::TIPO_NUMERO, 2, ['necessario' => true]);

        return $modulo;
    }

    /**
     * "Preço"/"Mecânica"/"Detalhes" vieram junto com a tabela de
     * equipamento mundano (armas, armaduras, munições, poções) transcrita
     * de um documento do usuário (ver KrigersItensSeeder) -- os 3 campos
     * originais (Tipo/Raridade/Valor (PO)) foram pensados pra item MÁGICO
     * avulso (mesmo modelo de DndSistemaSeeder::seedItens()), não davam
     * conta de "1d8 cortante", "13 + Agilidade Máx (+2)" ou "Acuidade,
     * Leve" -- valores não-numéricos, não previstos em Valor (PO)
     * (Campo::TIPO_NUMERO). "Preço" fica em texto de propósito: a tabela
     * usa 2 moedas diferentes lado a lado ("5 PP", "1 PO"), não dá pra
     * forçar num único Campo::TIPO_NUMERO sem inventar uma taxa de
     * conversão que o documento original não define.
     */
    private function seedItens(Sistema $sistema): Modulo
    {
        $modulo = $this->moduloCatalogo($sistema, 'itens');

        $this->campo($modulo, 'Tipo', Campo::TIPO_LISTA, 1, [
            'opcoes_json' => ['Arma', 'Armadura', 'Munição', 'Poção', 'Anel', 'Pergaminho', 'Outro'],
        ]);
        $this->campo($modulo, 'Raridade', Campo::TIPO_LISTA, 2, [
            'opcoes_json' => ['Comum', 'Incomum', 'Raro', 'Muito Raro', 'Lendário'],
        ]);
        $this->campo($modulo, 'Valor (PO)', Campo::TIPO_NUMERO, 3);
        $this->campo($modulo, 'Preço', Campo::TIPO_TEXTO, 4);
        $this->campo($modulo, 'Mecânica', Campo::TIPO_TEXTO, 5);
        $this->campo($modulo, 'Detalhes', Campo::TIPO_TEXTO, 6);

        return $modulo;
    }

    private function seedCriaturas(Sistema $sistema): Modulo
    {
        $modulo = $this->moduloCatalogo($sistema, 'criaturas');

        $this->campo($modulo, 'Tipo', Campo::TIPO_LISTA, 1, [
            'opcoes_json' => ['Aberração', 'Besta', 'Celestial', 'Constructo', 'Dragão', 'Elemental', 'Fada', 'Corpo Ectoplasmático', 'Gigante', 'Humanoide', 'Monstruosidade', 'Limo', 'Planta', 'Morto-vivo'],
        ]);
        $this->campo($modulo, 'Classe de Armadura', Campo::TIPO_NUMERO, 2);
        $this->campo($modulo, 'Pontos de Vida', Campo::TIPO_DADO, 3);
        $this->campo($modulo, 'Deslocamento', Campo::TIPO_TEXTO, 4);
        $this->campo($modulo, 'Nível de Desafio', Campo::TIPO_TEXTO, 5);

        return $modulo;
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
     * DIFERENTES, e uma vinha apagando a outra silenciosamente havia quem
     * sabe quanto tempo. Ver nomeUnicoHabilidade() -- cada nome aqui vira
     * "Nome (Classe)" pra nunca mais colidir, em vez de resolver só o caso
     * do Caçador e deixar a bomba armada pras próximas 17 classes.
     */
    private const NOMES_HABILIDADE_COLIDENTES = [
        'Ataque Extra', 'Resistência Treinada', 'Mais Habilidoso 2', 'Mais Habilidoso 1', 'Habilidades Aprimoradas',
        'Resistência em Espírito', 'Resistência em Agilidade', 'Resistência em Precisão', 'Escapada Ágil',
        'Conjurador Iniciante', 'Combate com Duas Armas', 'Resistência em Vigor', 'Resistência em Força',
        'Escudo Arcano', 'Crítico Aprimorado', 'Combate com duas Armas', 'Silêncio', 'Mobilidade Ágil', 'Luz',
        'Escudo da Fé', 'Desintegração Necrótica', 'Contra-Golpe Instintivo', 'Armadura Natural',
    ];

    /**
     * "Habilidades Aprimoradas" -> "Habilidades Aprimoradas (Caçador)" só
     * pros nomes que colidem entre classes (ver NOMES_HABILIDADE_COLIDENTES
     * acima) -- a esmagadora maioria das habilidades já tem nome único, não
     * precisa desse sufixo (ficaria repetitivo à toa).
     */
    private function nomeUnicoHabilidade(string $nome, string $classe): string
    {
        return in_array($nome, self::NOMES_HABILIDADE_COLIDENTES, true) ? "{$nome} ({$classe})" : $nome;
    }

    /**
     * "habilidades" -- catálogo de features de classe (ativas/passivas/
     * restritas), referenciado pelo campo "Habilidades" de "classes". Cada
     * item é uma habilidade nomeada de uma classe (ex: Caçador) com seus
     * atributos estruturados (Nivel/Tipo/Gasto/Ação/Alcance/Duração) e a
     * descrição em prosa no próprio `descricao` do ModuloConteudo.
     */
    private function seedHabilidades(Sistema $sistema, Criador $criador): Modulo
    {
        $modulo = $this->moduloCatalogo($sistema, 'habilidades');

        $nivel   = $this->campo($modulo, 'Nivel', Campo::TIPO_NUMERO, 1);
        $tipo    = $this->campo($modulo, 'Tipo', Campo::TIPO_LISTA, 2, [
            'opcoes_json' => ['Passiva', 'Ativa', 'Restrita'],
        ]);
        $gasto   = $this->campo($modulo, 'Gasto', Campo::TIPO_TEXTO, 3);
        $acao    = $this->campo($modulo, 'Ação', Campo::TIPO_TEXTO, 4);
        $alcance = $this->campo($modulo, 'Alcance', Campo::TIPO_TEXTO, 5);
        $duracao = $this->campo($modulo, 'Duração', Campo::TIPO_TEXTO, 6);

        foreach ($this->habilidadesDoCacador() as $h) {
            $descricao = '';

            if (! empty($h['requisito'])) {
                $descricao .= "Requisito: {$h['requisito']}\n\n";
            }

            if (! empty($h['tipoOriginal'])) {
                $descricao .= "(Classificação original do texto do homebrew: \"{$h['tipoOriginal']}\", ajustada aqui para a opção mais próxima do campo Tipo.)\n\n";
            }

            $descricao .= $h['descricao'];

            $this->item($modulo, $criador, $this->nomeUnicoHabilidade($h['nome'], 'Caçador'), [
                $nivel->id   => $h['nivel'],
                $tipo->id    => $h['tipo'],
                $gasto->id   => $h['gasto'],
                $acao->id    => $h['acao'],
                $alcance->id => $h['alcance'],
                $duracao->id => $h['duracao'],
            ], $descricao);
        }

        return $modulo;
    }

    private function seedClasses(Sistema $sistema, Criador $criador, Modulo $habilidades, Modulo $pericias, Modulo $atributos): Modulo
    {
        $modulo = $this->moduloCatalogo($sistema, 'classes', Modulo::PAPEL_CATALOGO_CLASSE);

        $pontosDeVida        = $this->campo($modulo, 'Pontos de Vida', Campo::TIPO_DADO, 1, ['necessario' => true]);
        $pontosDeMana        = $this->campo($modulo, 'Pontos de Mana', Campo::TIPO_TEXTO, 2, ['necessario' => true]);
        $pontosDeHabilidade  = $this->campo($modulo, 'Pontos de Habilidade', Campo::TIPO_NUMERO, 3, ['modo' => Campo::MODO_TABELA, 'necessario' => true]);
        $campoHabilidades    = $this->campo($modulo, 'Habilidades', Campo::TIPO_REFERENCIA, 4, [
            'referencia_modulo_id' => $habilidades->id, 'multiplo' => true, 'necessario' => true,
        ]);
        $maestria            = $this->campo($modulo, 'Maestria', Campo::TIPO_NUMERO, 5, ['modo' => Campo::MODO_TABELA, 'necessario' => true]);
        $treinamento         = $this->campo($modulo, 'Treinamento', Campo::TIPO_NUMERO, 6, ['modo' => Campo::MODO_TABELA, 'necessario' => true]);
        // Texto livre, não mais tipo=referencia: "pericias" é papel=ficha (as
        // perícias são campos soltos, não itens de catálogo pra referenciar
        // de verdade -- ver docs/decisoes-estruturais.md, discussão de
        // 2026-09-18). Reaproveita o mesmo campo "Perícias" já existente,
        // só muda o tipo -- não cria um campo novo.
        $campoPericias       = $this->campo($modulo, 'Perícias', Campo::TIPO_TEXTO, 7, ['necessario' => true]);
        $estudo              = $this->campo($modulo, 'Estudo', Campo::TIPO_NUMERO, 8, ['modo' => Campo::MODO_TABELA, 'necessario' => true]);
        $origemDeMagias      = $this->campo($modulo, 'Origem de Magias', Campo::TIPO_TEXTO, 9);
        $ramificacoes        = $this->campo($modulo, 'Ramificações', Campo::TIPO_TEXTO, 10);
        $atributo            = $this->campo($modulo, 'Atributo', Campo::TIPO_REFERENCIA, 11, [
            'referencia_modulo_id' => $atributos->id,
        ]);
        // "Maestrias de Ataques: Pontos para Comprar por Nível" de cada
        // classe -- campo numérico por nível igual Maestria/Treinamento/
        // Estudo, mas semanticamente diferente do campo "Maestria" (que já
        // tem sua própria progressão definida à parte pro Caçador, ver o
        // item() dele mais abaixo). Ao contrário de Treinamento/Estudo, os
        // valores aqui NÃO são acumulados -- o documento original já dá o
        // valor direto de cada nível (ex: "Nível 1: +3, Nível 2: 0..."), e
        // como todo nível de 1 a 8 tem uma chave própria, a busca DEGRAU de
        // TabelaPorNivel::valorNoNivel() equivale a uma busca exata mesmo.
        $maestriasDeAtaques  = $this->campo($modulo, 'Maestrias de Ataques', Campo::TIPO_NUMERO, 12, ['modo' => Campo::MODO_TABELA, 'necessario' => true]);

        // ids das habilidades do CAÇADOR, por nome (não
        // `where('modulo_id', $habilidades->id)->pluck('id')` sozinho --
        // bug real: isso pegava TODAS as habilidades do módulo, de
        // QUALQUER classe -- inofensivo só enquanto Caçador era a única
        // classe seedada antes deste método rodar; rodar este seeder de
        // novo depois de KrigersClassesAdicionaisSeeder já ter cadastrado
        // as outras 17 classes faria o campo "Habilidades" do Caçador
        // "vazar" as 600+ habilidades alheias). O campo "Habilidades" da
        // classe não distingue nível aqui -- cada habilidade já carrega o
        // próprio nível em Campo "Nivel"; a progressão de quando cada uma
        // fica disponível é responsabilidade de quem lê a ficha, não desse
        // campo de referência.
        $nomesHabilidadesCacador = collect($this->habilidadesDoCacador())
            ->map(fn (array $h) => $this->nomeUnicoHabilidade($h['nome'], 'Caçador'));
        $idsHabilidades = ModuloConteudo::where('modulo_id', $habilidades->id)
            ->whereIn('nome', $nomesHabilidadesCacador)
            ->pluck('id')->all();

        $descricaoCacador = <<<'TEXT'
O Caçador é o mestre das trilhas, o senhor dos bosques, o guerreiro que nunca se perde, e que nunca perde um alvo.

Ele não enfrenta o mundo de frente: ele observa, rastreia e espera o momento perfeito.

Guiado por instinto, técnica e paciência, o Caçador conhece o terreno melhor do que qualquer soldado e enxerga ameaças que outros jamais perceberiam.

Alguns criam laços profundos com animais selvagens, outros tornam-se a personificação da caçada.

Maestrias de Defesa: Armaduras leves, Médias.

Habilidades do Caçador
O Bônus de Acerto é igual à sua Precisão + Habilidades.
CD das Habilidades: 8 + Precisão + Habilidades.

Modificações de GuiMM válidas para mesa de Levan.
TEXT;

        $descricaoRamificacoes = <<<'TEXT'
O Caçador possui Duas Ramificações, sendo elas:

Domador de Feras:
O domador de feras é aquele que encontrou, na natureza, não apenas poder, mas parceria. Ele cria laços com criaturas selvagens, transformando animais ferozes em aliados leais.

Predador:
O predador é a personificação do instinto de caça elevado à perfeição. Ele não apenas segue rastros, mas sim os decifra. Não apenas encontra os alvos, ele os persegue até o fim.
TEXT;

        // Progressões de Pontos de Habilidade/Maestria/Treinamento/Estudo (e
        // "Origem de Magias" = "0") NÃO vieram no texto colado pelo usuário
        // -- são os valores que o próprio criador já tinha cadastrado à mão
        // pela interface antes deste seeder existir (balanceamento de
        // verdade, não deveria ser inventado por quem está só transcrevendo
        // o texto). Mantidos aqui tal como estavam pra esse seeder não
        // apagar esse trabalho ao rodar de novo em cima do sistema real.
        $cacador = $this->item($modulo, $criador, 'Caçador', [
            $pontosDeVida->id       => '2d4+Vigor',
            $pontosDeMana->id       => '5 por Nível.',
            $pontosDeHabilidade->id => [1 => 7, 2 => 13, 3 => 18, 4 => 23, 5 => 28, 6 => 33, 7 => 38, 8 => 43],
            $campoHabilidades->id   => $idsHabilidades,
            $maestria->id           => [1 => 2, 4 => 3, 7 => 4],
            $treinamento->id        => [1 => 4, 2 => 6, 4 => 10, 6 => 14, 8 => 18],
            $campoPericias->id      => 'Acrobacia, Atletismo, Furtividade, Intuição, Investigação, Lidar com Animais, Montaria, Natureza, Percepção, Sobrevivência.',
            $estudo->id             => [1 => 5, 3 => 8, 5 => 13, 7 => 18],
            $origemDeMagias->id     => '0',
            $ramificacoes->id       => $descricaoRamificacoes,
            $atributo->id           => null, // aponta pro módulo "Atributos", papel=ficha, sem ModuloConteudo pra referenciar de verdade (ver docs/decisoes-estruturais.md) -- "Condição" abaixo usa o Pré-requisito tipo=atributo em vez disso.
            $maestriasDeAtaques->id => [1 => 3, 2 => 0, 3 => 2, 4 => 0, 5 => 2, 6 => 0, 7 => 2, 8 => 3],
        ], $descricaoCacador);

        $this->condicao($cacador, 'Precisão', 2);
        $this->exigirClasseNasHabilidades($idsHabilidades, $cacador);

        return $modulo;
    }

    /**
     * Pedido do usuário: "habilidades" é um catálogo independente, exposto
     * direto ao jogador (visivel_para_jogador=true, igual qualquer outro) --
     * sem isso, nada impedia escolher uma habilidade de uma classe que a
     * ficha nem tem. Cada habilidade ganha um Pré-requisito tipo=item
     * apontando pra classe -- mesmo mecanismo já existente/testado de
     * ModuloConteudoPrerequisito (ver "Condição" acima, que usa tipo=
     * atributo pro mesmo fim em cima da classe em si). Checado ao vivo por
     * ModuloConteudo::prerequisitosNaoAtendidosPor() sempre que o jogador
     * tenta adicionar uma habilidade na ficha.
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
     * Texto colado pelo usuário para a classe Caçador, transcrito 1:1 em
     * dados estruturados. "/P" e "/DF" nos nomes são do próprio homebrew
     * (marcam a ramificação -- Predador / Domador de Feras -- a que a
     * habilidade pertence; mantidos no nome como o usuário escreveu).
     *
     * @return array<int, array{nome:string,nivel:?int,tipo:string,gasto:string,acao:string,alcance:string,duracao:string,descricao:string,requisito?:string,tipoOriginal?:string}>
     */
    private function habilidadesDoCacador(): array
    {
        return [
            // ── Nível 1 ──────────────────────────────────────────────────
            ['nome' => 'Resistência em Agilidade', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Resistência do Atributo Agilidade, assim somando +2 nas Rolagens.'],
            ['nome' => 'Resistência em Precisão', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Resistência do Atributo Precisão, assim somando +2 nas Rolagens.'],
            ['nome' => 'Habilidades Aprimoradas', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você ganha um Bônus nos testes de Acerto e CD das Habilidades, assim somando +2 nas Rolagens e na Dificuldade proposta.'],
            ['nome' => 'Combate com Duas Armas', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Quando estiver utilizando duas Armas pode adicionar o bônus de acerto em ambos os ataques.'],
            ['nome' => 'Fôlego do Caçador', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você recebe +3 em testes de atletismo enquanto estiver perseguindo ou sendo perseguido por um inimigo.'],
            ['nome' => 'Rastreio Avançado', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'O caçador é um especialista em seguir trilhas e rastros quase invisíveis. Recebe um bônus de +3 ao realizar um teste de Investigação, Intuição ou Sobrevivência para rastrear/investigar criaturas ou identificar pegadas. Assim, podendo também identificar o número aproximado de criaturas, seu tamanho e a direção em que estão se movendo.'],
            ['nome' => 'Olhos de Predador', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Acostumado a observar sua presa, você recebe +2 em testes de Investigação, Intuição ou Percepção para encontrar inimigos ocultos ou identificar emboscadas.'],
            ['nome' => 'Emboscada Selvagem', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Ao atacar uma criatura surpresa ou desprevenida, você recebe +2 no acerto.'],
            ['nome' => 'Emboscada Rápida', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Sempre que iniciar um combate com sucesso em um teste de Furtividade, seu primeiro ataque corpo a corpo ou à distância causa +1d6 de dano adicional.'],
            ['nome' => 'Companheiro Animal / DF', 'nivel' => 1, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => '', 'duracao' => 'Constante',
                'descricao' => 'Você recebe um animal companheiro (lobo, falcão, pantera, etc.) que age logo após seu turno.'],
            ['nome' => 'Escapada Ágil', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Você usa a ação de desengajar como uma ação livre.'],
            ['nome' => 'Camuflagem', 'nivel' => 1, 'tipo' => 'Ativa', 'tipoOriginal' => 'Ativa / Casual', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => 'Pessoal', 'duracao' => '10 turnos ou 10 minutos de duração',
                'descricao' => 'Você age de forma sorrateira ganhando um bônus de +3 de furtividade em ambientes selvagens.'],
            ['nome' => 'Disparo Instintivo', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Reação', 'alcance' => 'Médio (arma de longo alcance)', 'duracao' => 'Imediato',
                'descricao' => 'Quando uma criatura entrar em seu campo de visão durante o turno dela, você pode realizar um ataque com uma arma de longo alcance imediatamente, caso não esteja engajado com algum inimigo.'],
            ['nome' => 'Disparo Envenenado', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => 'Arma de longo alcance', 'duracao' => '3 turnos',
                'descricao' => 'Se o alvo falhar por 5 ou mais, além da desvantagem, sofre 1d4 de dano por turno (veneno).'],
            ['nome' => 'Emboscada Natural', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Movimento', 'alcance' => 'Pessoal', 'duracao' => '1 turno',
                'descricao' => 'Ao se posicionar próximo a árvores, rochas ou vegetação densa, você se funde ao ambiente. Ganha vantagem em seu próximo ataque à distância ou corpo a corpo se não tiver sido percebido.'],
            ['nome' => 'Marca do Caçador', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Movimento', 'alcance' => 'Visão', 'duracao' => '10 Turnos (5 turnos)',
                'descricao' => 'Como um caçador experiente você marca um alvo, e desse modo o alvo leva +1d6 de dano do tipo de arma. Caso mate o alvo antes da duração terminar, pode usar a ação de novamente e marcar outro alvo.'],
            ['nome' => 'Inspirado na Caçada', 'nivel' => 1, 'tipo' => 'Ativa', 'tipoOriginal' => 'Ativa (Passiva)', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Quando matar um alvo marcado você se sente inspirado em continuar a caçada, assim ganhando 6 Pvs temporários.'],
            ['nome' => 'Armadilha de Laço', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => '3 metros', 'duracao' => 'Até ser acionada ou desarmada',
                'descricao' => 'Você instala uma armadilha de laço no chão. O primeiro inimigo que passar por ela deve fazer um teste de Agilidade ou ficará imobilizado por 2 turnos.'],
            ['nome' => 'Rede Improvisada', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => '1q', 'duracao' => '3 turnos',
                'descricao' => 'Você arremessa uma rede feita com fibras naturais ou cordas improvisadas. O alvo deve passar em um teste de Agilidade ou ficará Prendido, podendo tentar escapar no turno seguinte realizando um teste de Força.'],
            ['nome' => 'Rastro Encobrido', 'nivel' => 1, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => 'Toque', 'duracao' => '1 hora',
                'descricao' => 'Você altera ou apaga rastros de até 5 criaturas, dificultando o rastreamento. Assim, dando um bônus de +5 em furtividade.'],

            // ── Nível 2 ──────────────────────────────────────────────────
            ['nome' => 'Instinto Predatório / P', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você age como um verdadeiro predador, sempre atento ao ambiente e pronto para o momento certo de atacar. Seus sentidos aguçados e sua paciência na espreita tornam você especialmente eficaz ao rastrear e surpreender alvos. Você recebe +3 em Furtividade e Investigação.'],
            ['nome' => 'Ataque Coordenado / DF', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Quando você e o companheiro animal atacam o mesmo alvo no turno, o primeiro ataque causa +1d6.'],
            ['nome' => 'Sentidos Aguçados', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você se acostumou a sobreviver com seus instintos. Pode rolar novamente um teste de Investigação ou Percepção que tenha caído um número abaixo de 10.'],
            ['nome' => 'Caçador Incansável', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você não perde o rastro. Enquanto estiver perseguindo um alvo específico, recebe +2 de deslocamento e ignora penalidades de terreno difícil natural.'],
            ['nome' => 'Predador Persistente', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você pode seguir um alvo mesmo que tenha perdido o rastro recentemente. Ganha +2 em testes de Investigação ou Sobrevivência para retomar trilhas interrompidas e reduz pela metade penalidades por terreno difícil ao seguir rastros.'],
            ['nome' => 'Camuflagem Natural', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Em ambientes naturais (florestas, montanhas, pântanos, etc.), você recebe +4 em testes de Furtividade ou Sobrevivência e pode se esconder mesmo quando estiver sendo observado, desde que não esteja se movendo.'],
            ['nome' => 'Tiro Surpresa', 'nivel' => 2, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Arma', 'duracao' => 'Uso',
                'descricao' => 'Se estiver escondido ou o inimigo ainda não tiver agido no combate, seu ataque a distância causa +1d6 de dano extra.'],
            ['nome' => 'Curativo de Campo', 'nivel' => 2, 'tipo' => 'Ativa', 'tipoOriginal' => 'Ativa / Casual', 'gasto' => '1PM', 'acao' => 'Padrão', 'alcance' => 'Toque', 'duracao' => 'Uso',
                'descricao' => 'Você aplica um curativo rápido usando ervas, ataduras ou instinto prático. Recupera 2d8 + Sobrevivência (2d4 + vitalidade do alvo) de PV. Se usado fora de combate, cura o máximo possível.'],
            ['nome' => 'Tiro Triplo', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Arma', 'duracao' => 'Uso',
                'descricao' => "Você dispara três flechas rápidas contra o mesmo alvo ou alvos diferentes. Causando o dano da arma * 3 (Dano normal).\nCurta distância: +2 no Acerto\nMédia distância: sem modificador\nLonga distância: –2 no Acerto"],
            ['nome' => 'Contra-Golpe Instintivo', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Reação', 'alcance' => 'Corpo a Corpo', 'duracao' => 'Constante',
                'descricao' => 'Quando sofre um ataque corpo a corpo e o inimigo errar, você pode fazer um ataque contra ele como reação.'],
            ['nome' => 'Flecha Saltadora (Ataque rápido)', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => 'Arma', 'duracao' => 'Uso',
                'descricao' => 'Sua flecha rebate (Não rebate é apenas um segundo ataque) com precisão entre inimigos próximos. Atinja um alvo e, se acertar, escolha outro inimigo a até 2m do primeiro. O segundo ataque rola com –2 (-3) no Acerto e causa metade do seu dano.'],
            ['nome' => 'Na Mira', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Uso',
                'descricao' => 'Com uma concentração absurda você realiza um disparo com +3 de acerto.'],
            ['nome' => 'Fruto Explosivo', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => '5q', 'duracao' => '1 Turno',
                'descricao' => 'Você planta ou arremessa uma pequena bomba disfarçada de fruto ou semente. Após 1 turno, ela explode causando 2d12 de dano de fogo em um raio de 2 metros. Pode ser escondida com Furtividade.'],
            ['nome' => 'Sangue no Ar', 'nivel' => 2, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Arma', 'duracao' => '3 turnos',
                'descricao' => 'Você realiza um ataque focado em provocar sangramento. O alvo perde 1d4 de PV por turno. Caso ele se mova mais de 3 metros por turno, perde +1d6 adicional. O alvo pode realizar um teste de vigor, como ação padrão, para estancar o sangramento.'],

            // ── Nível 3 ──────────────────────────────────────────────────
            ['nome' => 'Perseguição Incansável / P', 'nivel' => 3, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'requisito' => 'Marca do Caçador',
                'descricao' => 'Alvos marcados não podem usar deslocamentos especiais (teleporte, investida longa) sem antes passar em um teste de Agilidade contra sua CD.'],
            ['nome' => 'Executor Silencioso / P', 'nivel' => 3, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Ataques contra alvos abaixo de 50% de PV causam +1d8 de dano.'],
            ['nome' => 'Lâmina Afiada', 'nivel' => 3, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Sua experiência com combate corpo a corpo o torna letal. Sempre que acertar um ataque corpo a corpo, alvos com menos da metade da vida sofre +1d6 de dano adicional.'],
            ['nome' => 'Trilha Silenciosa', 'nivel' => 3, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Seus passos são leves e silenciosos como os de um felino. Você ignora penalidades de terreno difícil para movimentação e tem +2 em Furtividade para se mover silenciosamente.'],
            ['nome' => 'Disparo Silencioso', 'nivel' => 3, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Padrão', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Sempre que estiver escondido e realizar um ataque à distância com arcos ou bestas serão consideradas armas furtivas. Assim, para uma criatura encontrar de onde veio o disparo deverá realizar um teste de percepção.'],
            ['nome' => 'Companheiro da Floresta', 'nivel' => 3, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Você desenvolveu uma ligação com a fauna local. Pode comunicar-se com pequenos animais (pássaros, roedores etc.) para obter informações simples (direções, perigos próximos, presença de inimigos).'],
            ['nome' => 'Sem Escapatória', 'nivel' => 3, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Padrão', 'alcance' => 'Arma', 'duracao' => 'Instante',
                'descricao' => 'Quando um alvo ou criatura tentar fugir do combate todos os seus ataques contra esse mesmo alvo tem vantagem. Se acertar, o alvo tem seu movimento reduzido pela metade.'],
            ['nome' => 'Chuva de Flechas', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Arma', 'duracao' => 'Uso',
                'descricao' => "Você dispara múltiplas flechas em arco elevado, atingindo uma área de 3x3. Criaturas na área devem realizar um teste de Agilidade.\nFalha: sofrem 3d8 + Precisão de dano\nSucesso: sofrem metade do dano"],
            ['nome' => 'Veneno Persistente', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Movimento', 'alcance' => 'Pessoal', 'duracao' => '3 turnos',
                'descricao' => "Você prepara sua arma com um veneno especial. Cada ataque bem-sucedido aplica 1 carga de veneno no alvo.\nCada carga causa 1d4 de dano por turno\nMáximo de 3 cargas\nO alvo pode tentar um teste de Vigor para remover 1 carga como Ação Padrão"],
            ['nome' => 'Corte do Caçador', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Corpo a Corpo', 'duracao' => 'Instantâneo',
                'requisito' => 'Possuir alguma arma cortante ou perfurante',
                'descricao' => 'Um corte preciso que adiciona 1d10 de dano. Caso o alvo seja uma criatura marcada por "Marca do Caçador", causa +1d6 adicional.'],
            ['nome' => 'Tiro de Interdição', 'nivel' => 3, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Reação', 'alcance' => 'Arma', 'duracao' => 'Instante',
                'descricao' => 'Quando uma criatura tentar fugir, ou desengajar, do seu alcance ou de um aliado, você pode realizar um ataque a distância. Se acertar, o movimento do alvo é interrompido.'],

            // ── Nível 4 ──────────────────────────────────────────────────
            ['nome' => 'Mais Habilidoso 1', 'nivel' => 4, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'requisito' => 'Habilidades Aprimoradas',
                'descricao' => 'Você ganha um Bônus nos testes de Acerto e CD das Habilidades, assim somando +3 nas Rolagens e na Dificuldade proposta.'],
            ['nome' => 'Resistência Treinada', 'nivel' => 4, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'requisito' => 'Alguma Habilidade de Resistência',
                'descricao' => 'Você melhora o Bônus nos testes de Resistência, assim somando +3 nas Rolagens.'],
            ['nome' => 'Instinto Protetor / DF', 'nivel' => 4, 'tipo' => 'Ativa', 'gasto' => '1PM', 'acao' => 'Reação', 'alcance' => 'Adjacente', 'duracao' => 'Uso',
                'descricao' => 'Você pode usar sua reação para fazer o companheiro interceptar um ataque direcionado a você ou a um aliado adjacente.'],
            ['nome' => 'Hemorragia Profunda', 'nivel' => 4, 'tipo' => 'Ativa', 'gasto' => '2PM', 'acao' => 'Padrão', 'alcance' => 'Arma', 'duracao' => '3 turnos',
                'descricao' => 'Você acerta um ponto vital, agravando os ferimentos existentes. Se o alvo já estiver sob efeito de Sangramento, o dano aumenta para 1d6 por turno e ele sofre –2 em testes físicos.'],

            // ── Nível 5 ──────────────────────────────────────────────────
            ['nome' => 'Ataque Extra', 'nivel' => 5, 'tipo' => 'Passiva', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'descricao' => 'Quando realizar a Ação de ataque com a Ação P, pode realizar um segundo ataque com ela.'],

            // ── Nível 7 ──────────────────────────────────────────────────
            ['nome' => 'Mais Habilidoso 2', 'nivel' => 7, 'tipo' => 'Passiva', 'tipoOriginal' => 'Refino', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Pessoal', 'duracao' => 'Constante',
                'requisito' => 'Mais Habilidoso 1',
                'descricao' => 'Você ganha um Bônus nos testes de Acerto e CD das Habilidades, assim somando +4 nas Rolagens e na Dificuldade proposta.'],

            // ── Habilidade de ramificação (Predador), sem nível fixo no texto original -- o próprio usuário marcou "(REVER)" ──
            ['nome' => 'Caçada Final (REVER)', 'nivel' => null, 'tipo' => 'Restrita', 'gasto' => 'Nulo', 'acao' => 'Livre', 'alcance' => 'Visão', 'duracao' => '5 turnos',
                'descricao' => 'Habilidade da ramificação Predador -- o próprio usuário marcou esta habilidade como "REVER" no texto original, ou seja, ainda sujeita a revisão de balanceamento.' . "\n\n" .
                    'Você escolhe um inimigo como sua presa final, jurando não deixá-lo escapar com vida. Assim, todos os seus ataques contra o alvo possuem vantagem. Sempre que acertar o alvo, ele sofre +1d8 de dano adicional e causam sangramento ou veneno. Mas, enquanto o juramento estiver ativo, você sofre desvantagem em ataques contra outros alvos e se o alvo fugir do seu campo de visão por 1 turno inteiro, o efeito termina.'],
        ];
    }
}
