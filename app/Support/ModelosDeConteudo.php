<?php

namespace App\Support;

use App\Models\Campo;
use App\Models\Modulo;
use App\Models\Sistema;

/**
 * Biblioteca de LAYOUTS pré-cadastrados (raças, magias, classes,
 * antecedentes, itens, condições, criaturas, perícias, habilidades/
 * passivas) que o Criador pode escolher ao criar um Sistema novo, pra já
 * começar com o Módulo + Campos certos (ex: "Magia" já vem com Nível,
 * Escola, Tempo de Conjuração...) em vez de inventar do zero quais campos
 * cada categoria precisa. Ver App\Livewire\Criador\ImportarConteudoModelo
 * e docs/decisoes-estruturais.md.
 *
 * IMPORTANTE: só a ESTRUTURA é importada (Modulo + Campo) -- NENHUM
 * ModuloConteudo é criado. `exemplos` existe só pra dar uma dica visual
 * no picker ("ex: Furtividade, Atletismo...") do tipo de coisa que entra
 * ali; não vira linha no banco. Decisão explícita do usuário: ele quer a
 * FORMA (que campos uma Magia/Habilidade/Perícia tem), não conteúdo
 * pronto tipo "Bola de Fogo" ou "Ataque Extra" -- isso é criativo demais
 * pra vir enlatado, cada sistema homebrew tem os seus.
 *
 * categorias() é dado PURO (nenhuma query) -- só nome de campo (não
 * campo_id, nada existe ainda). importar() materializa (Modulo/Campo de
 * verdade) só as categorias selecionadas.
 *
 * Conteúdo DELIBERADAMENTE duplicado com database/seeders/
 * DndSistemaSeeder.php nas 7 categorias que já existem lá (raças,
 * magias, classes, antecedentes, itens, condições, criaturas) -- aquele
 * seeder é fixture de dev determinística travada por teste de contagem
 * exata (tests/Feature/DndSistemaSeederTest.php) e monta itens por
 * closure POSICIONAL, não por nome de campo; unificar exigiria reescrever
 * o interno dele pra um ganho pequeno (dado inerte, barato de manter
 * sincronizado à mão). Editou um? Confira o outro.
 */
class ModelosDeConteudo
{
    /**
     * @return array<string, array{
     *     titulo: string,
     *     papel_catalogo?: string,
     *     campos: array<string, array{tipo: string, opcoes?: array<int, string>, referencia_categoria?: string, multiplo?: bool}>,
     *     exemplos: array<string, array{descricao?: string|null, valores?: array<string, mixed>}>,
     * }>
     */
    public static function categorias(): array
    {
        return [
            'racas' => self::racas(),
            'magias' => self::magias(),
            'classes' => self::classes(),
            'antecedentes' => self::antecedentes(),
            'itens' => self::itens(),
            'condicoes' => self::condicoes(),
            'criaturas' => self::criaturas(),
            'pericias' => self::pericias(),
            'habilidades' => self::habilidades(),
        ];
    }

    /**
     * Cria (ou reaproveita) só o Modulo + Campo de cada categoria
     * marcada -- NENHUM ModuloConteudo. $categoriasSelecionadas = ['racas',
     * 'classes', ...].
     *
     * @param  array<int, string>  $categoriasSelecionadas
     * @return array{modulos: int}
     */
    public static function importar(Sistema $sistema, array $categoriasSelecionadas): array
    {
        $categorias = self::categorias();
        $modulos = [];
        $contagem = ['modulos' => 0];

        // ATENÇÃO: recursivo sem detecção de ciclo -- seguro hoje porque
        // o grafo de dependência (só "classes" -> "magias") é uma
        // árvore, não tem ciclo. Se uma categoria nova referenciar outra
        // que referencia ela de volta, isto entra em recursão infinita.
        // Não construído detecção de ciclo pra um caso que não existe --
        // se surgir, adicionar aqui.
        $processar = function (string $chave) use ($sistema, $categorias, &$modulos, &$contagem, &$processar) {
            if (isset($modulos[$chave])) {
                return;
            }

            $def = $categorias[$chave];

            foreach ($def['campos'] as $campoDef) {
                if (($campoDef['tipo'] ?? null) === Campo::TIPO_REFERENCIA && isset($campoDef['referencia_categoria'])) {
                    $processar($campoDef['referencia_categoria']);
                }
            }

            $modulo = Modulo::firstOrCreate(
                ['sistema_id' => $sistema->id, 'nome' => $chave],
                ['papel' => Modulo::PAPEL_CATALOGO, 'ativo' => true, 'papel_catalogo' => $def['papel_catalogo'] ?? null]
            );
            $contagem['modulos']++;
            $modulos[$chave] = $modulo;

            $i = 0;

            foreach ($def['campos'] as $nomeCampo => $campoDef) {
                $extra = ['tipo' => $campoDef['tipo'], 'ordem' => ++$i];

                if ($campoDef['tipo'] === Campo::TIPO_LISTA) {
                    $extra['opcoes_json'] = $campoDef['opcoes'];
                }

                if ($campoDef['tipo'] === Campo::TIPO_REFERENCIA) {
                    $extra['referencia_modulo_id'] = $modulos[$campoDef['referencia_categoria']]->id;
                    $extra['multiplo'] = $campoDef['multiplo'] ?? false;
                }

                Campo::updateOrCreate(['modulo_id' => $modulo->id, 'nome' => $nomeCampo], $extra);
            }
        };

        foreach ($categoriasSelecionadas as $chave) {
            if (isset($categorias[$chave])) {
                $processar($chave);
            }
        }

        return $contagem;
    }

    // ── categorias ───────────────────────────────────────────────────────────

    private static function racas(): array
    {
        $tamanho = ['tipo' => Campo::TIPO_LISTA, 'opcoes' => ['Pequeno', 'Médio', 'Grande']];

        return [
            'titulo' => 'Raças',
            'papel_catalogo' => Modulo::PAPEL_CATALOGO_RACA,
            'campos' => [
                'Deslocamento (m)' => ['tipo' => Campo::TIPO_NUMERO],
                'Bônus de Atributo' => ['tipo' => Campo::TIPO_TEXTO],
                'Tamanho' => $tamanho,
            ],
            'exemplos' => [
                'Humano' => [
                    'descricao' => 'Versátil e adaptável -- ganha um pequeno bônus em todos os atributos.',
                    'valores' => ['Deslocamento (m)' => 9.0, 'Bônus de Atributo' => '+1 em todos os atributos', 'Tamanho' => 'Médio'],
                ],
                'Elfo' => [
                    'descricao' => 'Ágil e perceptivo, com sentidos apurados e resistência a encantamentos.',
                    'valores' => ['Deslocamento (m)' => 9.0, 'Bônus de Atributo' => '+2 Destreza', 'Tamanho' => 'Médio'],
                ],
                'Anão' => [
                    'descricao' => 'Resistente e teimoso, adaptado à vida subterrânea.',
                    'valores' => ['Deslocamento (m)' => 7.5, 'Bônus de Atributo' => '+2 Constituição', 'Tamanho' => 'Médio'],
                ],
                'Halfling' => [
                    'descricao' => 'Pequeno e sortudo, surpreendentemente difícil de acertar.',
                    'valores' => ['Deslocamento (m)' => 7.5, 'Bônus de Atributo' => '+2 Destreza', 'Tamanho' => 'Pequeno'],
                ],
                'Meio-Orc' => [
                    'descricao' => 'Forte e resistente, capaz de continuar lutando mesmo gravemente ferido.',
                    'valores' => ['Deslocamento (m)' => 9.0, 'Bônus de Atributo' => '+2 Força, +1 Constituição', 'Tamanho' => 'Médio'],
                ],
            ],
        ];
    }

    private static function magias(): array
    {
        return [
            'titulo' => 'Magias',
            'campos' => [
                'Nível' => ['tipo' => Campo::TIPO_NUMERO],
                'Escola' => ['tipo' => Campo::TIPO_LISTA, 'opcoes' => ['Abjuração', 'Adivinhação', 'Conjuração', 'Encantamento', 'Evocação', 'Ilusão', 'Necromancia', 'Transmutação']],
                'Tempo de Conjuração' => ['tipo' => Campo::TIPO_TEXTO],
                'Alcance' => ['tipo' => Campo::TIPO_TEXTO],
                'Duração' => ['tipo' => Campo::TIPO_TEXTO],
                'Componentes' => ['tipo' => Campo::TIPO_TEXTO],
            ],
            'exemplos' => [
                'Bola de Fogo' => [
                    'descricao' => 'Explosão de fogo que causa dano numa área grande.',
                    'valores' => ['Nível' => 3, 'Escola' => 'Evocação', 'Tempo de Conjuração' => '1 ação', 'Alcance' => '45 metros', 'Duração' => 'Instantânea', 'Componentes' => 'V, S, M'],
                ],
                'Mísseis Mágicos' => [
                    'descricao' => 'Dardos de energia mágica que sempre acertam o alvo.',
                    'valores' => ['Nível' => 1, 'Escola' => 'Evocação', 'Tempo de Conjuração' => '1 ação', 'Alcance' => '36 metros', 'Duração' => 'Instantânea', 'Componentes' => 'V, S'],
                ],
                'Cura em Massa' => [
                    'descricao' => 'Restaura pontos de vida de várias criaturas de uma vez.',
                    'valores' => ['Nível' => 5, 'Escola' => 'Evocação', 'Tempo de Conjuração' => '1 ação', 'Alcance' => '18 metros', 'Duração' => 'Instantânea', 'Componentes' => 'V, S'],
                ],
                'Escudo Arcano' => [
                    'descricao' => 'Barreira invisível que bloqueia um ataque ou projétil.',
                    'valores' => ['Nível' => 1, 'Escola' => 'Abjuração', 'Tempo de Conjuração' => '1 reação', 'Alcance' => 'Pessoal', 'Duração' => '1 rodada', 'Componentes' => 'V, S'],
                ],
                'Teia' => [
                    'descricao' => 'Preenche uma área com teias grudentas que prendem criaturas.',
                    'valores' => ['Nível' => 2, 'Escola' => 'Conjuração', 'Tempo de Conjuração' => '1 ação', 'Alcance' => '18 metros', 'Duração' => 'Concentração, até 1 hora', 'Componentes' => 'V, S, M'],
                ],
                'Invisibilidade' => [
                    'descricao' => 'Torna uma criatura invisível até a magia terminar.',
                    'valores' => ['Nível' => 2, 'Escola' => 'Ilusão', 'Tempo de Conjuração' => '1 ação', 'Alcance' => 'Toque', 'Duração' => 'Concentração, até 1 hora', 'Componentes' => 'V, S, M'],
                ],
                'Relâmpago' => [
                    'descricao' => 'Um raio de eletricidade que atinge tudo em linha reta.',
                    'valores' => ['Nível' => 3, 'Escola' => 'Evocação', 'Tempo de Conjuração' => '1 ação', 'Alcance' => 'Linha de 30 metros', 'Duração' => 'Instantânea', 'Componentes' => 'V, S, M'],
                ],
            ],
        ];
    }

    private static function classes(): array
    {
        return [
            'titulo' => 'Classes',
            'papel_catalogo' => Modulo::PAPEL_CATALOGO_CLASSE,
            'campos' => [
                'Dado de Vida' => ['tipo' => Campo::TIPO_DADO],
                'Atributo de Conjuração' => ['tipo' => Campo::TIPO_LISTA, 'opcoes' => ['Nenhum', 'Inteligência', 'Sabedoria', 'Carisma']],
                'Magias Iniciais' => ['tipo' => Campo::TIPO_REFERENCIA, 'referencia_categoria' => 'magias', 'multiplo' => true],
            ],
            'exemplos' => [
                'Guerreiro' => [
                    'descricao' => 'Mestre em combate com armas e armaduras, resistente e versátil.',
                    'valores' => ['Dado de Vida' => '1d10', 'Atributo de Conjuração' => 'Nenhum', 'Magias Iniciais' => []],
                ],
                'Mago' => [
                    'descricao' => 'Conjurador erudito que domina magias arcanas poderosas.',
                    'valores' => ['Dado de Vida' => '1d6', 'Atributo de Conjuração' => 'Inteligência', 'Magias Iniciais' => ['Mísseis Mágicos', 'Escudo Arcano', 'Bola de Fogo', 'Teia', 'Invisibilidade', 'Relâmpago']],
                ],
                'Ladino' => [
                    'descricao' => 'Especialista em furtividade, golpes precisos e perícias.',
                    'valores' => ['Dado de Vida' => '1d8', 'Atributo de Conjuração' => 'Nenhum', 'Magias Iniciais' => []],
                ],
                'Clérigo' => [
                    'descricao' => 'Conjurador divino que cura aliados e invoca o poder de uma divindade.',
                    'valores' => ['Dado de Vida' => '1d8', 'Atributo de Conjuração' => 'Sabedoria', 'Magias Iniciais' => ['Cura em Massa']],
                ],
                'Bárbaro' => [
                    'descricao' => 'Guerreiro selvagem que entra em fúria de combate.',
                    'valores' => ['Dado de Vida' => '1d12', 'Atributo de Conjuração' => 'Nenhum', 'Magias Iniciais' => []],
                ],
                'Bardo' => [
                    'descricao' => 'Conjurador versátil que inspira aliados através da música e da magia.',
                    'valores' => ['Dado de Vida' => '1d8', 'Atributo de Conjuração' => 'Carisma', 'Magias Iniciais' => ['Invisibilidade']],
                ],
                'Druida' => [
                    'descricao' => 'Conjurador da natureza capaz de assumir forma animal.',
                    'valores' => ['Dado de Vida' => '1d8', 'Atributo de Conjuração' => 'Sabedoria', 'Magias Iniciais' => []],
                ],
            ],
        ];
    }

    private static function antecedentes(): array
    {
        return [
            'titulo' => 'Antecedentes',
            'campos' => [
                'Perícias' => ['tipo' => Campo::TIPO_TEXTO],
            ],
            'exemplos' => [
                'Acólito' => ['descricao' => 'Serviu num templo, dedicado a uma divindade ou panteão.', 'valores' => ['Perícias' => 'Intuição, Religião']],
                'Criminoso' => ['descricao' => 'Tem experiência em atividades ilegais e contatos no submundo.', 'valores' => ['Perícias' => 'Enganação, Furtividade']],
                'Herói do Povo' => ['descricao' => 'Veio de origem humilde, mas já defendeu sua comunidade.', 'valores' => ['Perícias' => 'Adestrar Animais, Sobrevivência']],
                'Sábio' => ['descricao' => 'Passou anos estudando os segredos do universo.', 'valores' => ['Perícias' => 'Arcanismo, História']],
                'Soldado' => ['descricao' => 'Lutou numa guerra ou serviu numa força militar organizada.', 'valores' => ['Perícias' => 'Atletismo, Intimidação']],
            ],
        ];
    }

    private static function itens(): array
    {
        return [
            'titulo' => 'Itens',
            'campos' => [
                'Tipo' => ['tipo' => Campo::TIPO_LISTA, 'opcoes' => ['Arma', 'Armadura', 'Poção', 'Anel', 'Pergaminho', 'Outro']],
                'Raridade' => ['tipo' => Campo::TIPO_LISTA, 'opcoes' => ['Comum', 'Incomum', 'Raro', 'Muito Raro', 'Lendário']],
                'Valor (PO)' => ['tipo' => Campo::TIPO_NUMERO],
            ],
            'exemplos' => [
                'Espada Longa +1' => ['descricao' => 'Espada encantada que concede bônus em ataque e dano.', 'valores' => ['Tipo' => 'Arma', 'Raridade' => 'Incomum', 'Valor (PO)' => 500]],
                'Poção de Cura' => ['descricao' => 'Restaura uma quantidade de pontos de vida ao ser bebida.', 'valores' => ['Tipo' => 'Poção', 'Raridade' => 'Comum', 'Valor (PO)' => 50]],
                'Manto Élfico' => ['descricao' => 'Manto que ajuda a se camuflar nas sombras e na natureza.', 'valores' => ['Tipo' => 'Outro', 'Raridade' => 'Raro', 'Valor (PO)' => 2500]],
                'Anel de Proteção' => ['descricao' => 'Anel encantado que melhora a defesa e as resistências de quem o usa.', 'valores' => ['Tipo' => 'Anel', 'Raridade' => 'Raro', 'Valor (PO)' => 3500]],
                'Pergaminho de Identificar' => ['descricao' => 'Pergaminho de uso único que revela as propriedades mágicas de um item.', 'valores' => ['Tipo' => 'Pergaminho', 'Raridade' => 'Comum', 'Valor (PO)' => 25]],
            ],
        ];
    }

    private static function condicoes(): array
    {
        return [
            'titulo' => 'Condições',
            'campos' => [],
            'exemplos' => [
                'Envenenado' => ['descricao' => 'Desvantagem em jogadas de ataque e em testes de habilidade.'],
                'Atordoado' => ['descricao' => 'Incapacitado, não pode se mover e fala de forma confusa. Desvantagem em testes de Força e Destreza. Ataques contra a criatura têm vantagem.'],
                'Paralisado' => ['descricao' => 'Incapacitado, não pode se mover nem falar. Falha automaticamente em testes de Força e Destreza. Ataques contra a criatura têm vantagem e acertos a até 1,5m são críticos automáticos.'],
                'Caído' => ['descricao' => 'Só pode se mover rastejando. Tem desvantagem em jogadas de ataque. Ataques corpo a corpo contra a criatura têm vantagem; ataques à distância têm desvantagem.'],
            ],
        ];
    }

    private static function criaturas(): array
    {
        return [
            'titulo' => 'Criaturas',
            'campos' => [
                'Tipo' => ['tipo' => Campo::TIPO_LISTA, 'opcoes' => ['Aberração', 'Besta', 'Celestial', 'Constructo', 'Dragão', 'Elemental', 'Fada', 'Corpo Ectoplasmático', 'Gigante', 'Humanoide', 'Monstruosidade', 'Limo', 'Planta', 'Morto-vivo']],
                'Classe de Armadura' => ['tipo' => Campo::TIPO_NUMERO],
                'Pontos de Vida' => ['tipo' => Campo::TIPO_DADO],
                'Deslocamento' => ['tipo' => Campo::TIPO_TEXTO],
                'Nível de Desafio' => ['tipo' => Campo::TIPO_TEXTO],
            ],
            'exemplos' => [
                'Vampiro Ancestral' => ['descricao' => 'Predador imortal que se alimenta de sangue e comanda poderes sombrios.', 'valores' => ['Tipo' => 'Morto-vivo', 'Classe de Armadura' => 16, 'Pontos de Vida' => '144 (17d8+68)', 'Deslocamento' => '9m, voo 9m', 'Nível de Desafio' => '13']],
                'Lobo Sombrio' => ['descricao' => 'Lobo corrompido, mais rápido e feroz que um lobo comum.', 'valores' => ['Tipo' => 'Besta', 'Classe de Armadura' => 13, 'Pontos de Vida' => '37 (5d10+10)', 'Deslocamento' => '15m', 'Nível de Desafio' => '2']],
                'Zumbi Errante' => ['descricao' => 'Cadáver reanimado, lento porém resistente.', 'valores' => ['Tipo' => 'Morto-vivo', 'Classe de Armadura' => 8, 'Pontos de Vida' => '22 (3d8+9)', 'Deslocamento' => '6m', 'Nível de Desafio' => '1/4']],
                'Dragão Jovem Vermelho' => ['descricao' => 'Dragão territorial e orgulhoso que cospe fogo.', 'valores' => ['Tipo' => 'Dragão', 'Classe de Armadura' => 18, 'Pontos de Vida' => '178 (17d10+85)', 'Deslocamento' => '12m, voo 24m', 'Nível de Desafio' => '10']],
                'Espectro' => ['descricao' => 'Espírito vingativo que drena a força vital de quem toca.', 'valores' => ['Tipo' => 'Morto-vivo', 'Classe de Armadura' => 12, 'Pontos de Vida' => '22 (5d8)', 'Deslocamento' => 'voo 15m', 'Nível de Desafio' => '1']],
                'Aranha Gigante' => ['descricao' => 'Aranha enorme e venenosa que caça em teias grudentas.', 'valores' => ['Tipo' => 'Besta', 'Classe de Armadura' => 14, 'Pontos de Vida' => '26 (4d10+4)', 'Deslocamento' => '9m, escalar 9m', 'Nível de Desafio' => '1']],
                'Esqueleto Guerreiro' => ['descricao' => 'Ossos animados por magia negra, armados para lutar.', 'valores' => ['Tipo' => 'Morto-vivo', 'Classe de Armadura' => 13, 'Pontos de Vida' => '13 (2d8+4)', 'Deslocamento' => '9m', 'Nível de Desafio' => '1/4']],
            ],
        ];
    }

    private static function pericias(): array
    {
        return [
            'titulo' => 'Perícias',
            'campos' => [
                'Atributo-Chave' => ['tipo' => Campo::TIPO_LISTA, 'opcoes' => ['Força', 'Destreza', 'Constituição', 'Inteligência', 'Sabedoria', 'Carisma']],
            ],
            'exemplos' => [
                'Acrobacia' => ['descricao' => 'Manter o equilíbrio e realizar manobras acrobáticas.', 'valores' => ['Atributo-Chave' => 'Destreza']],
                'Arcanismo' => ['descricao' => 'Conhecimento sobre magia, itens mágicos e planos de existência.', 'valores' => ['Atributo-Chave' => 'Inteligência']],
                'Atletismo' => ['descricao' => 'Escalar, saltar, nadar e outras proezas físicas.', 'valores' => ['Atributo-Chave' => 'Força']],
                'Atuação' => ['descricao' => 'Entreter uma plateia com música, dança ou teatro.', 'valores' => ['Atributo-Chave' => 'Carisma']],
                'Enganação' => ['descricao' => 'Mentir de forma convincente.', 'valores' => ['Atributo-Chave' => 'Carisma']],
                'Furtividade' => ['descricao' => 'Se esconder e se mover sem ser notado.', 'valores' => ['Atributo-Chave' => 'Destreza']],
                'História' => ['descricao' => 'Conhecimento sobre eventos históricos, lendas e civilizações antigas.', 'valores' => ['Atributo-Chave' => 'Inteligência']],
                'Intimidação' => ['descricao' => 'Influenciar outros através de ameaças e demonstração de força.', 'valores' => ['Atributo-Chave' => 'Carisma']],
                'Intuição' => ['descricao' => 'Perceber as reais intenções e emoções de alguém.', 'valores' => ['Atributo-Chave' => 'Sabedoria']],
                'Investigação' => ['descricao' => 'Encontrar pistas e deduzir conclusões a partir de evidências.', 'valores' => ['Atributo-Chave' => 'Inteligência']],
                'Lidar com Animais' => ['descricao' => 'Acalmar, treinar ou entender o comportamento de animais.', 'valores' => ['Atributo-Chave' => 'Sabedoria']],
                'Medicina' => ['descricao' => 'Estabilizar um moribundo e diagnosticar doenças.', 'valores' => ['Atributo-Chave' => 'Sabedoria']],
                'Natureza' => ['descricao' => 'Conhecimento sobre terrenos, plantas, animais e clima.', 'valores' => ['Atributo-Chave' => 'Inteligência']],
                'Percepção' => ['descricao' => 'Notar detalhes, perigos e coisas escondidas ao redor.', 'valores' => ['Atributo-Chave' => 'Sabedoria']],
                'Persuasão' => ['descricao' => 'Convencer alguém através de tato e boa vontade genuína.', 'valores' => ['Atributo-Chave' => 'Carisma']],
                'Prestidigitação' => ['descricao' => 'Habilidade manual, incluindo furtar e realizar truques.', 'valores' => ['Atributo-Chave' => 'Destreza']],
                'Religião' => ['descricao' => 'Conhecimento sobre divindades, rituais e práticas religiosas.', 'valores' => ['Atributo-Chave' => 'Inteligência']],
                'Sobrevivência' => ['descricao' => 'Rastrear, caçar e sobreviver em ambientes selvagens.', 'valores' => ['Atributo-Chave' => 'Sabedoria']],
            ],
        ];
    }

    private static function habilidades(): array
    {
        return [
            'titulo' => 'Habilidades/Passivas',
            'campos' => [
                'Tipo' => ['tipo' => Campo::TIPO_LISTA, 'opcoes' => ['Talento', 'Característica de Classe', 'Traço Racial']],
            ],
            'exemplos' => [
                'Ataque Extra' => ['descricao' => 'Pode atacar duas vezes, em vez de uma, sempre que realizar a ação de Atacar no seu turno.', 'valores' => ['Tipo' => 'Característica de Classe']],
                'Fúria' => ['descricao' => 'Entra em fúria de combate, ganhando bônus de dano corpo a corpo e resistência a dano físico.', 'valores' => ['Tipo' => 'Característica de Classe']],
                'Ação Furtiva' => ['descricao' => 'Uma vez por turno, causa dano extra a uma criatura que tenha vantagem no ataque contra ela.', 'valores' => ['Tipo' => 'Característica de Classe']],
                'Lançar Magias' => ['descricao' => 'Pode preparar e conjurar magias usando o atributo de conjuração da classe.', 'valores' => ['Tipo' => 'Característica de Classe']],
                'Segundo Fôlego' => ['descricao' => 'Uma vez por descanso curto, recupera pontos de vida como ação bônus.', 'valores' => ['Tipo' => 'Característica de Classe']],
                'Visão no Escuro' => ['descricao' => 'Enxerga no escuro (em tons de cinza) dentro de um certo alcance, como se fosse penumbra.', 'valores' => ['Tipo' => 'Traço Racial']],
                'Sortudo' => ['descricao' => 'Ao tirar 1 num d20 pra um teste, ataque ou resistência, pode rolar de novo e usar o novo resultado.', 'valores' => ['Tipo' => 'Traço Racial']],
                'Resistência Élfica' => ['descricao' => 'Vantagem em resistências contra ser enfeitiçado, e magia não pode colocá-lo pra dormir.', 'valores' => ['Tipo' => 'Traço Racial']],
                'Guerreiro Duelista' => ['descricao' => 'Ganha bônus de dano ao atacar corpo a corpo empunhando uma arma de uma mão sem outra arma na outra mão.', 'valores' => ['Tipo' => 'Talento']],
                'Atirador de Elite' => ['descricao' => 'Ignora cobertura parcial em ataques à distância e sofre menos penalidade em desvantagem.', 'valores' => ['Tipo' => 'Talento']],
            ],
        ];
    }
}
