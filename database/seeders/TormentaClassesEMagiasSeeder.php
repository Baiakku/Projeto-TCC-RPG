<?php

namespace Database\Seeders;

use App\Models\Criador;
use App\Models\Modulo;
use App\Models\ModuloConteudo;
use App\Models\Sistema;
use Illuminate\Database\Seeder;

/**
 * Completa o sistema "Tormenta20" (estrutura básica em TormentaSistemaSeeder)
 * com poderes de classe por nível (1-20) pras 14 classes do livro básico, e
 * uma lista bem mais ampla de magias (1º ao 5º círculo). Mesma separação
 * estrutura/conteúdo já usada pro D&D (ver DndClassesEMagiasSeeder) e pro
 * Krigers -- este seeder recebe os módulos já criados como parâmetro, não
 * cria Campo nenhum, só ModuloConteudo.
 *
 * "Aprimoramento de Atributo" nos níveis 3, 7, 11, 15 e 19 é regra
 * transversal de Tormenta20 (todas as classes ganham, não só algumas) --
 * repetido em cada classe abaixo pra a lista de habilidades de cada uma
 * ficar completa e navegável sozinha, do mesmo jeito que D&D repete "Aumento
 * no Valor de Habilidade" em cada classe apesar da regra ser idêntica pra
 * todas.
 */
class TormentaClassesEMagiasSeeder extends Seeder
{
    public function seed(Sistema $sistema, Criador $criador, Modulo $classes, Modulo $habilidades, Modulo $magias): void
    {
        $this->seedMagiasAdicionais($magias, $criador);

        $h = $habilidades->campos->keyBy('nome');
        $c = $classes->campos->keyBy('nome');

        $idMagia = fn (string $nome) => ModuloConteudo::where('modulo_id', $magias->id)->where('nome', $nome)->value('id');
        $spells = fn (array $nomes) => array_values(array_filter(array_map($idMagia, $nomes)));

        $this->atribuir($classes, $c, 'Arcanista', $this->seedListaHabilidades($habilidades, $criador, $h, $this->habilidadesArcanista()),
            $spells(['Mísseis Mágicos (T20)', 'Escudo Arcano (T20)', 'Bola de Fogo (T20)', 'Sono (T20)', 'Teleporte (T20)']));

        $this->atribuir($classes, $c, 'Bárbaro', $this->seedListaHabilidades($habilidades, $criador, $h, $this->habilidadesBarbaro()));

        $this->atribuir($classes, $c, 'Bardo', $this->seedListaHabilidades($habilidades, $criador, $h, $this->habilidadesBardo()),
            $spells(['Enfeitiçar (T20)', 'Sono (T20)', 'Curar Ferimentos (T20)']));

        $this->atribuir($classes, $c, 'Bucaneiro', $this->seedListaHabilidades($habilidades, $criador, $h, $this->habilidadesBucaneiro()));
        $this->atribuir($classes, $c, 'Caçador', $this->seedListaHabilidades($habilidades, $criador, $h, $this->habilidadesCacador()));
        $this->atribuir($classes, $c, 'Cavaleiro', $this->seedListaHabilidades($habilidades, $criador, $h, $this->habilidadesCavaleiro()));

        $this->atribuir($classes, $c, 'Clérigo', $this->seedListaHabilidades($habilidades, $criador, $h, $this->habilidadesClerigo()),
            $spells(['Curar Ferimentos (T20)', 'Proteção Divina (T20)', 'Bênção (T20)']));

        $this->atribuir($classes, $c, 'Druida', $this->seedListaHabilidades($habilidades, $criador, $h, $this->habilidadesDruida()),
            $spells(['Curar Ferimentos (T20)', 'Forma Selvagem (T20)', 'Rajada de Vento (T20)']));

        $this->atribuir($classes, $c, 'Guerreiro', $this->seedListaHabilidades($habilidades, $criador, $h, $this->habilidadesGuerreiro()));
        $this->atribuir($classes, $c, 'Inventor', $this->seedListaHabilidades($habilidades, $criador, $h, $this->habilidadesInventor()));
        $this->atribuir($classes, $c, 'Ladino', $this->seedListaHabilidades($habilidades, $criador, $h, $this->habilidadesLadino()));
        $this->atribuir($classes, $c, 'Lutador', $this->seedListaHabilidades($habilidades, $criador, $h, $this->habilidadesLutador()));
        $this->atribuir($classes, $c, 'Nobre', $this->seedListaHabilidades($habilidades, $criador, $h, $this->habilidadesNobre()));

        $this->atribuir($classes, $c, 'Paladino', $this->seedListaHabilidades($habilidades, $criador, $h, $this->habilidadesPaladino()),
            $spells(['Curar Ferimentos (T20)', 'Proteção Divina (T20)']));
    }

    // ── helpers ──────────────────────────────────────────────────────────────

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

    /** Ver o mesmo helper em DndClassesEMagiasSeeder -- acrescenta sem apagar. */
    private function merge(ModuloConteudo $conteudo, array $novosDados): void
    {
        $conteudo->update(['data_json' => $novosDados + $conteudo->data_json]);
    }

    private function atribuir(Modulo $classes, \Illuminate\Support\Collection $c, string $nomeClasse, array $idsHabilidades, array $idsMagiasIniciais = []): void
    {
        $conteudo = ModuloConteudo::where('modulo_id', $classes->id)->where('nome', $nomeClasse)->firstOrFail();
        $dados = [$c['Habilidades']->id => $idsHabilidades];
        if ($idsMagiasIniciais !== []) {
            $dados[$c['Magias Iniciais']->id] = $idsMagiasIniciais;
        }
        $this->merge($conteudo, $dados);
    }

    /**
     * @param  array<int, array{nome:string,nivel:int,subclasse?:?string,descricao:string}>  $lista
     * @return array<int, int>
     */
    private function seedListaHabilidades(Modulo $habilidades, Criador $criador, \Illuminate\Support\Collection $camposHabilidades, array $lista): array
    {
        $nivel = $camposHabilidades['Nível'];
        $subclasse = $camposHabilidades['Subclasse'];

        $ids = [];
        foreach ($lista as $ha) {
            $conteudo = $this->item($habilidades, $criador, $ha['nome'], [
                $nivel->id => $ha['nivel'],
                $subclasse->id => $ha['subclasse'] ?? null,
            ], $ha['descricao']);
            $ids[] = $conteudo->id;
        }

        return $ids;
    }

    /** Regra transversal de T20 -- repetida em cada classe (ver docblock da classe). */
    private function aprimoramentos(string $classe): array
    {
        $prefixo = "Aprimoramento de Atributo ({$classe}";

        return [
            ['nome' => "{$prefixo} 3)", 'nivel' => 3, 'descricao' => 'Aumenta um atributo à escolha em +1, respeitando o limite de +1 por nível de personagem no mesmo atributo.'],
            ['nome' => "{$prefixo} 7)", 'nivel' => 7, 'descricao' => 'Aumenta um atributo à escolha em +1, respeitando o limite de +1 por nível de personagem no mesmo atributo.'],
            ['nome' => "{$prefixo} 11)", 'nivel' => 11, 'descricao' => 'Aumenta um atributo à escolha em +1, respeitando o limite de +1 por nível de personagem no mesmo atributo.'],
            ['nome' => "{$prefixo} 15)", 'nivel' => 15, 'descricao' => 'Aumenta um atributo à escolha em +1, respeitando o limite de +1 por nível de personagem no mesmo atributo.'],
            ['nome' => "{$prefixo} 19)", 'nivel' => 19, 'descricao' => 'Aumenta um atributo à escolha em +1, respeitando o limite de +1 por nível de personagem no mesmo atributo.'],
        ];
    }

    // ── Arcanista ────────────────────────────────────────────────────────────

    private function habilidadesArcanista(): array
    {
        return array_merge([
            ['nome' => 'Magia (Arcanista)', 'nivel' => 1, 'descricao' => 'Conjura magias arcanas usando Inteligência; aprende novas magias a cada nível registrando-as no grimório.'],
            ['nome' => 'Escola de Magia', 'nivel' => 1, 'descricao' => 'Escolhe uma escola de magia em que se especializa, ganhando PM extras pra magias dela.'],
            ['nome' => 'Recuperação Arcana', 'nivel' => 2, 'descricao' => 'Uma vez por dia, durante uma hora de descanso, recupera PM iguais à metade do nível de arcanista.'],
            ['nome' => 'Foco em Perícia (Misticismo)', 'nivel' => 4, 'descricao' => 'Ganha +2 em testes de Misticismo pra identificar magias e itens mágicos.'],
            ['nome' => 'Truque de Magia', 'nivel' => 5, 'descricao' => 'Aprende um pequeno truque arcano que pode conjurar à vontade, sem gastar PM.'],
            ['nome' => 'Concentração Aprimorada', 'nivel' => 6, 'descricao' => 'Vantagem em testes de Fortitude/Vontade pra manter a concentração numa magia ao sofrer dano.'],
            ['nome' => 'Item Mágico Menor', 'nivel' => 8, 'descricao' => 'Pode criar itens mágicos menores, gastando tempo e uma quantia em tesouro proporcional ao poder do item.'],
            ['nome' => 'Magia Silenciosa', 'nivel' => 9, 'descricao' => 'Uma vez por dia, conjura uma magia sem componentes verbais, sem custo adicional.'],
            ['nome' => 'Item Mágico Maior', 'nivel' => 12, 'descricao' => 'Pode criar itens mágicos de grau intermediário, incluindo alguns com propriedades ativas.'],
            ['nome' => 'Mestre das Escolas', 'nivel' => 14, 'descricao' => 'O bônus de PM da sua escola de magia dobra.'],
            ['nome' => 'Magia Suprema', 'nivel' => 16, 'descricao' => 'Uma vez por dia, pode conjurar uma magia gastando metade do PM normal, arredondado pra cima.'],
            ['nome' => 'Item Lendário', 'nivel' => 18, 'descricao' => 'Pode criar itens mágicos lendários, os mais poderosos existentes.'],
            ['nome' => 'Arquimago', 'nivel' => 20, 'descricao' => 'Uma vez por dia, pode conjurar qualquer magia que conheça sem gastar PM nenhum.'],
        ], $this->aprimoramentos('Arcanista'));
    }

    // ── Bárbaro ──────────────────────────────────────────────────────────────

    private function habilidadesBarbaro(): array
    {
        return array_merge([
            ['nome' => 'Fúria (Bárbaro)', 'nivel' => 1, 'descricao' => 'Como ação livre, entra em fúria: +4 em Força e Constituição, +2 em testes de Fortitude e Vontade, -2 na Defesa, por até 1 minuto.'],
            ['nome' => 'Resistência Selvagem', 'nivel' => 2, 'descricao' => 'Ganha bônus de PV extra proporcional ao nível, refletindo sua vitalidade selvagem.'],
            ['nome' => 'Investida Brutal', 'nivel' => 4, 'descricao' => 'Ao atacar em fúria, pode escolher sofrer -2 no ataque pra causar dano extra igual ao seu bônus de Força.'],
            ['nome' => 'Faro de Sangue', 'nivel' => 5, 'descricao' => 'Detecta criaturas feridas próximas, sabendo aproximadamente quanto dano cada uma já sofreu.'],
            ['nome' => 'Fúria Maior', 'nivel' => 6, 'descricao' => 'Os bônus de Fúria aumentam para +6 em Força e Constituição, +3 em Fortitude e Vontade.'],
            ['nome' => 'Ignorar Dor', 'nivel' => 8, 'descricao' => 'Em fúria, ignora penalidades de ferimentos críticos e condições de dor.'],
            ['nome' => 'Fúria Sobrenatural', 'nivel' => 9, 'descricao' => 'Enquanto em fúria, tem resistência a dano cortante, perfurante e de concussão.'],
            ['nome' => 'Golpe Selvagem', 'nivel' => 10, 'descricao' => 'Ataques corpo a corpo em fúria ganham +1d6 de dano adicional.'],
            ['nome' => 'Fúria Suprema', 'nivel' => 12, 'descricao' => 'Os bônus de Fúria aumentam para +8 em Força e Constituição, +4 em Fortitude e Vontade.'],
            ['nome' => 'Corpo de Aço', 'nivel' => 14, 'descricao' => 'Ganha resistência a dano de todos os tipos físicos enquanto estiver em fúria.'],
            ['nome' => 'Fúria Sem Fim', 'nivel' => 16, 'descricao' => 'A duração da sua fúria deixa de ser limitada, durando enquanto quiser mantê-la.'],
            ['nome' => 'Devastador', 'nivel' => 18, 'descricao' => 'Ataques corpo a corpo bem-sucedidos em fúria derrubam o alvo, se ele falhar num teste de Fortitude.'],
            ['nome' => 'Avatar da Fúria', 'nivel' => 20, 'descricao' => 'Uma vez por dia, entra numa fúria absoluta: dobra os bônus normais de Fúria por 1 minuto.'],
        ], $this->aprimoramentos('Bárbaro'));
    }

    // ── Bardo ────────────────────────────────────────────────────────────────

    private function habilidadesBardo(): array
    {
        return array_merge([
            ['nome' => 'Inspiração de Bardo (T20)', 'nivel' => 1, 'descricao' => 'Como ação livre, inspira aliados próximos, concedendo bônus em testes por algumas rodadas.'],
            ['nome' => 'Magia (Bardo)', 'nivel' => 1, 'descricao' => 'Conjura um número limitado de magias arcanas usando Carisma.'],
            ['nome' => 'Versatilidade (Bardo)', 'nivel' => 2, 'descricao' => 'Ganha meia proficiência em qualquer teste de perícia em que não seja treinado.'],
            ['nome' => 'Truque de Palco', 'nivel' => 4, 'descricao' => 'Aprende um truque menor de ilusão ou prestidigitação que pode usar à vontade.'],
            ['nome' => 'Fascinar', 'nivel' => 5, 'descricao' => 'Como ação padrão, pode fascinar uma plateia de ouvintes, prendendo a atenção deles.'],
            ['nome' => 'Inspiração Maior', 'nivel' => 6, 'descricao' => 'O bônus concedido pela Inspiração de Bardo aumenta.'],
            ['nome' => 'Contra-Música', 'nivel' => 8, 'descricao' => 'Pode usar sua performance pra ajudar aliados a resistir a efeitos de som e encantamento.'],
            ['nome' => 'Segredos da Tradição', 'nivel' => 9, 'descricao' => 'Aprende uma magia adicional de qualquer tradição, que passa a contar como magia de bardo.'],
            ['nome' => 'Inspiração Suprema (Bardo)', 'nivel' => 12, 'descricao' => 'Pode usar Inspiração de Bardo em si mesmo, e o efeito passa a durar mais tempo.'],
            ['nome' => 'Mestre de Cerimônias', 'nivel' => 14, 'descricao' => 'Sua performance afeta uma quantidade maior de aliados simultaneamente.'],
            ['nome' => 'Palavras de Poder', 'nivel' => 16, 'descricao' => 'Uma vez por dia, sua voz pode paralisar ou amedrontar uma criatura que falhe num teste de Vontade.'],
            ['nome' => 'Lenda Viva', 'nivel' => 18, 'descricao' => 'Ganha vantagem em todos os testes de perícias em que é treinado, uma vez por cena.'],
            ['nome' => 'Sinfonia Épica', 'nivel' => 20, 'descricao' => 'Sua performance final pode curar todos os aliados e amedrontar todos os inimigos ao mesmo tempo.'],
        ], $this->aprimoramentos('Bardo'));
    }

    // ── Bucaneiro ────────────────────────────────────────────────────────────

    private function habilidadesBucaneiro(): array
    {
        return array_merge([
            ['nome' => 'Estilo Marcial (Bucaneiro)', 'nivel' => 1, 'descricao' => 'Escolhe uma especialização de combate, como duas armas, arma e escudo ou uma arma só.'],
            ['nome' => 'Sorte de Marujo', 'nivel' => 1, 'descricao' => 'Uma vez por dia, pode rolar novamente um teste de perícia, ataque ou resistência, ficando com o novo resultado.'],
            ['nome' => 'Ataque Furtivo (Bucaneiro)', 'nivel' => 2, 'descricao' => 'Causa dano extra ao atacar um alvo desprevenido ou flanqueado, igual ao dado de ataque furtivo.'],
            ['nome' => 'Esquiva Ágil', 'nivel' => 4, 'descricao' => 'Ganha bônus na Defesa contra ataques de oportunidade e reduz o dano de quedas.'],
            ['nome' => 'Faro de Ouro', 'nivel' => 5, 'descricao' => 'Tem uma habilidade sobrenatural pra encontrar tesouros e itens de valor escondidos.'],
            ['nome' => 'Sorte de Marujo Maior', 'nivel' => 6, 'descricao' => 'Pode usar Sorte de Marujo duas vezes por dia.'],
            ['nome' => 'Ataque Furtivo Maior (Bucaneiro)', 'nivel' => 8, 'descricao' => 'O dado de Ataque Furtivo aumenta.'],
            ['nome' => 'Fuga Espetacular', 'nivel' => 9, 'descricao' => 'Como ação de movimento, pode se retirar de combate sem provocar ataques de oportunidade.'],
            ['nome' => 'Abordagem', 'nivel' => 10, 'descricao' => 'Ganha bônus de ataque e dano ao saltar de um ponto elevado ou balançar em uma corda pra atacar.'],
            ['nome' => 'Sétimo Sentido', 'nivel' => 12, 'descricao' => 'Nunca é surpreendido em combate.'],
            ['nome' => 'Ataque Furtivo Supremo (Bucaneiro)', 'nivel' => 14, 'descricao' => 'O dado de Ataque Furtivo aumenta novamente.'],
            ['nome' => 'Capitão Lendário', 'nivel' => 16, 'descricao' => 'Aliados próximos ganham bônus de moral em testes enquanto você estiver consciente.'],
            ['nome' => 'Sorte Inabalável', 'nivel' => 18, 'descricao' => 'Sorte de Marujo pode ser usada um número ilimitado de vezes por dia.'],
            ['nome' => 'Lenda dos Sete Mares', 'nivel' => 20, 'descricao' => 'Uma vez por dia, converte uma falha crítica em um sucesso automático.'],
        ], $this->aprimoramentos('Bucaneiro'));
    }

    // ── Caçador ──────────────────────────────────────────────────────────────

    private function habilidadesCacador(): array
    {
        return array_merge([
            ['nome' => 'Inimigo Predileto (T20)', 'nivel' => 1, 'descricao' => 'Escolhe um tipo de criatura como inimigo predileto, ganhando bônus em testes e dano contra ele.'],
            ['nome' => 'Companheiro Animal', 'nivel' => 2, 'descricao' => 'Ganha um animal companheiro que luta ao seu lado e evolui junto com você.'],
            ['nome' => 'Terreno Predileto', 'nivel' => 4, 'descricao' => 'Escolhe um tipo de terreno onde ganha bônus de deslocamento, furtividade e rastreamento.'],
            ['nome' => 'Estilo de Combate (Caçador)', 'nivel' => 5, 'descricao' => 'Escolhe uma especialização: arco e flecha, duas armas ou lança/arma de haste.'],
            ['nome' => 'Inimigo Predileto Maior', 'nivel' => 6, 'descricao' => 'Escolhe um segundo tipo de inimigo predileto.'],
            ['nome' => 'Marca de Caça', 'nivel' => 8, 'descricao' => 'Marca um alvo; seus próximos ataques contra ele ganham vantagem em dano.'],
            ['nome' => 'Companheiro Animal Avançado', 'nivel' => 9, 'descricao' => 'Seu companheiro animal ganha um poder extra e PV adicionais.'],
            ['nome' => 'Terreno Predileto Maior', 'nivel' => 10, 'descricao' => 'Escolhe um segundo terreno predileto.'],
            ['nome' => 'Emboscada Perfeita', 'nivel' => 12, 'descricao' => 'Ataques contra alvos surpresos causam dano dobrado.'],
            ['nome' => 'Inimigo Predileto Supremo', 'nivel' => 14, 'descricao' => 'Escolhe um terceiro tipo de inimigo predileto, com bônus ainda maior.'],
            ['nome' => 'Um com a Natureza', 'nivel' => 16, 'descricao' => 'Nunca fica perdido, e sempre encontra comida e água em ambientes naturais.'],
            ['nome' => 'Companheiro Lendário', 'nivel' => 18, 'descricao' => 'Seu companheiro animal se torna excepcionalmente poderoso, quase uma criatura mítica.'],
            ['nome' => 'Caçador Supremo', 'nivel' => 20, 'descricao' => 'Contra qualquer inimigo predileto, seus ataques têm 20% de chance de serem críticos automáticos.'],
        ], $this->aprimoramentos('Caçador'));
    }

    // ── Cavaleiro ────────────────────────────────────────────────────────────

    private function habilidadesCavaleiro(): array
    {
        return array_merge([
            ['nome' => 'Investida', 'nivel' => 1, 'descricao' => 'Ao atacar montado após se mover em linha reta, causa dano extra proporcional à distância percorrida.'],
            ['nome' => 'Montaria Leal', 'nivel' => 1, 'descricao' => 'Ganha uma montaria fiel que evolui junto com você e obedece seus comandos sem necessidade de teste.'],
            ['nome' => 'Ordem do Cavaleiro', 'nivel' => 3, 'descricao' => 'Jura fidelidade a uma ordem de cavalaria, ganhando um código de conduta e um poder concedido.'],
            ['nome' => 'Combate Montado Avançado', 'nivel' => 4, 'descricao' => 'Não sofre penalidade em ataques corpo a corpo enquanto montado, mesmo em movimento.'],
            ['nome' => 'Grito de Guerra', 'nivel' => 5, 'descricao' => 'Como ação padrão, inspira aliados próximos com um grito de guerra, concedendo bônus em ataque.'],
            ['nome' => 'Montaria Blindada', 'nivel' => 6, 'descricao' => 'Sua montaria pode usar armaduras sem sofrer penalidades de deslocamento.'],
            ['nome' => 'Investida Devastadora', 'nivel' => 8, 'descricao' => 'O dano extra da Investida aumenta significativamente.'],
            ['nome' => 'Companheiros de Armas', 'nivel' => 9, 'descricao' => 'Aliados adjacentes a você em combate montado ganham bônus na Defesa.'],
            ['nome' => 'Segunda Ordem', 'nivel' => 10, 'descricao' => 'Ganha um segundo poder concedido pela sua ordem de cavalaria.'],
            ['nome' => 'Montaria Heroica', 'nivel' => 12, 'descricao' => 'Sua montaria ganha resistência a medo e a efeitos de controle mental.'],
            ['nome' => 'Carga Impetuosa', 'nivel' => 14, 'descricao' => 'Ao investir, pode atravessar o espaço de inimigos menores, atacando cada um que passar.'],
            ['nome' => 'Terceira Ordem', 'nivel' => 16, 'descricao' => 'Ganha um terceiro poder concedido pela sua ordem de cavalaria.'],
            ['nome' => 'Montaria Lendária', 'nivel' => 18, 'descricao' => 'Sua montaria se torna uma criatura extraordinária, quase mítica em poder.'],
            ['nome' => 'Campeão da Ordem', 'nivel' => 20, 'descricao' => 'Uma vez por dia, você e sua montaria ficam imunes a dano por 1 rodada durante uma investida.'],
        ], $this->aprimoramentos('Cavaleiro'));
    }

    // ── Clérigo ──────────────────────────────────────────────────────────────

    private function habilidadesClerigo(): array
    {
        return array_merge([
            ['nome' => 'Magia (Clérigo)', 'nivel' => 1, 'descricao' => 'Conjura magias divinas usando Sabedoria, concedidas por sua devoção a uma divindade.'],
            ['nome' => 'Devoção', 'nivel' => 1, 'descricao' => 'Escolhe uma divindade e recebe um poder concedido ligado ao domínio dela.'],
            ['nome' => 'Canalizar Energia', 'nivel' => 2, 'descricao' => 'Como ação padrão, canaliza energia positiva ou negativa pra curar aliados ou ferir mortos-vivos próximos.'],
            ['nome' => 'Poder Concedido Maior', 'nivel' => 4, 'descricao' => 'Recebe um segundo poder concedido pela sua divindade.'],
            ['nome' => 'Imposição de Mãos', 'nivel' => 5, 'descricao' => 'Como ação padrão, toca uma criatura pra curar PV gastando PM.'],
            ['nome' => 'Canalizar Energia Maior', 'nivel' => 6, 'descricao' => 'A quantidade de cura/dano de Canalizar Energia aumenta.'],
            ['nome' => 'Milagre Menor', 'nivel' => 8, 'descricao' => 'Uma vez por dia, pode replicar o efeito de uma magia divina de baixo círculo sem gastar PM.'],
            ['nome' => 'Poder Concedido Supremo', 'nivel' => 10, 'descricao' => 'Recebe um terceiro poder concedido pela sua divindade.'],
            ['nome' => 'Destruir Mortos-Vivos (T20)', 'nivel' => 12, 'descricao' => 'Canalizar Energia negativa pode destruir mortos-vivos fracos automaticamente.'],
            ['nome' => 'Intervenção Divina (T20)', 'nivel' => 14, 'descricao' => 'Uma vez por semana, pode implorar por um milagre direto de sua divindade.'],
            ['nome' => 'Corpo Abençoado', 'nivel' => 16, 'descricao' => 'Ganha resistência ao tipo de dano associado ao domínio da sua divindade.'],
            ['nome' => 'Milagre Maior', 'nivel' => 18, 'descricao' => 'Pode replicar o efeito de uma magia divina de círculo alto sem gastar PM, uma vez por semana.'],
            ['nome' => 'Avatar da Fé', 'nivel' => 20, 'descricao' => 'Uma vez na vida, pode assumir temporariamente um fragmento do poder de sua divindade.'],
        ], $this->aprimoramentos('Clérigo'));
    }

    // ── Druida ───────────────────────────────────────────────────────────────

    private function habilidadesDruida(): array
    {
        return array_merge([
            ['nome' => 'Magia (Druida)', 'nivel' => 1, 'descricao' => 'Conjura magias divinas da natureza usando Sabedoria.'],
            ['nome' => 'Empatia Selvagem', 'nivel' => 1, 'descricao' => 'Pode se comunicar de forma limitada com animais e influenciar sua atitude.'],
            ['nome' => 'Companheiro Animal (Druida)', 'nivel' => 2, 'descricao' => 'Ganha um animal companheiro que evolui junto com você.'],
            ['nome' => 'Forma Selvagem (T20)', 'nivel' => 4, 'descricao' => 'Pode se transformar em um animal que já tenha estudado, algumas vezes por dia.'],
            ['nome' => 'Resistência à Natureza', 'nivel' => 5, 'descricao' => 'Ganha resistência a venenos e doenças naturais.'],
            ['nome' => 'Forma Selvagem Maior', 'nivel' => 6, 'descricao' => 'Pode assumir formas animais maiores e mais poderosas.'],
            ['nome' => 'Andar Ileso pela Natureza', 'nivel' => 8, 'descricao' => 'Terreno difícil natural não afeta seu deslocamento.'],
            ['nome' => 'Golpe Elemental', 'nivel' => 9, 'descricao' => 'Enquanto em forma selvagem, seus ataques desarmados causam dano elemental extra.'],
            ['nome' => 'Forma Selvagem Suprema', 'nivel' => 10, 'descricao' => 'Pode assumir a forma de criaturas elementais, além de animais.'],
            ['nome' => 'Fala com a Natureza', 'nivel' => 12, 'descricao' => 'Consegue se comunicar livremente com plantas e animais.'],
            ['nome' => 'Corpo Atemporal (T20)', 'nivel' => 14, 'descricao' => 'Envelhece muito mais devagar e é imune a efeitos de envelhecimento mágico.'],
            ['nome' => 'Forma Selvagem Lendária', 'nivel' => 16, 'descricao' => 'Pode se transformar em criaturas lendárias associadas à natureza.'],
            ['nome' => 'Avatar da Natureza', 'nivel' => 18, 'descricao' => 'Usos de Forma Selvagem se tornam praticamente ilimitados.'],
            ['nome' => 'Arquidruida (T20)', 'nivel' => 20, 'descricao' => 'Torna-se um com a natureza; ganha imunidade a venenos, doenças e efeitos de envelhecimento.'],
        ], $this->aprimoramentos('Druida'));
    }

    // ── Guerreiro ────────────────────────────────────────────────────────────

    private function habilidadesGuerreiro(): array
    {
        return array_merge([
            ['nome' => 'Perícia com Armas e Armaduras', 'nivel' => 1, 'descricao' => 'Ganha proficiência com todas as armas e armaduras, sem penalidade de uso.'],
            ['nome' => 'Estilo de Combate (Guerreiro)', 'nivel' => 1, 'descricao' => 'Escolhe uma especialização de combate à sua escolha (armas, defesa ou duas armas).'],
            ['nome' => 'Fôlego de Combate', 'nivel' => 2, 'descricao' => 'Uma vez por combate, recupera PV proporcionais ao seu nível como ação de movimento.'],
            ['nome' => 'Ataque Extra (T20)', 'nivel' => 4, 'descricao' => 'Pode fazer um ataque corpo a corpo adicional ao usar a ação de ataque total.'],
            ['nome' => 'Perícia em Combate', 'nivel' => 5, 'descricao' => 'Escolhe uma segunda especialização de combate.'],
            ['nome' => 'Resistência a Dano', 'nivel' => 6, 'descricao' => 'Ganha redução de dano contra ataques físicos, aumentando com o nível.'],
            ['nome' => 'Ataque Certeiro', 'nivel' => 8, 'descricao' => 'Uma vez por combate, pode garantir que um ataque acerte automaticamente.'],
            ['nome' => 'Ataque Extra Maior', 'nivel' => 9, 'descricao' => 'Pode fazer mais um ataque adicional ao usar a ação de ataque total.'],
            ['nome' => 'Perícia em Combate Maior', 'nivel' => 10, 'descricao' => 'Escolhe uma terceira especialização de combate.'],
            ['nome' => 'Fôlego de Combate Maior', 'nivel' => 12, 'descricao' => 'Pode usar Fôlego de Combate duas vezes por combate.'],
            ['nome' => 'Ataque Devastador', 'nivel' => 14, 'descricao' => 'Ataques corpo a corpo bem-sucedidos ganham chance extra de dano crítico.'],
            ['nome' => 'Ataque Extra Supremo', 'nivel' => 16, 'descricao' => 'Pode fazer ainda mais um ataque adicional ao usar a ação de ataque total.'],
            ['nome' => 'Indestrutível', 'nivel' => 18, 'descricao' => 'Uma vez por dia, ignora completamente o dano de um único ataque.'],
            ['nome' => 'Lenda das Armas', 'nivel' => 20, 'descricao' => 'Seus ataques corpo a corpo bem-sucedidos causam dano crítico com uma margem ampliada.'],
        ], $this->aprimoramentos('Guerreiro'));
    }

    // ── Inventor ─────────────────────────────────────────────────────────────

    private function habilidadesInventor(): array
    {
        return array_merge([
            ['nome' => 'Criações (Inventor)', 'nivel' => 1, 'descricao' => 'Pode construir invenções mecânicas usando ferramentas e materiais, com efeitos variados.'],
            ['nome' => 'Golem Pessoal', 'nivel' => 2, 'descricao' => 'Constrói um autômato mecânico que luta ao seu lado e evolui com você.'],
            ['nome' => 'Conserto Rápido', 'nivel' => 4, 'descricao' => 'Como ação padrão, repara uma de suas invenções ou seu golem em combate.'],
            ['nome' => 'Truques Alquímicos', 'nivel' => 5, 'descricao' => 'Aprende a criar bombas e poções improvisadas com efeitos variados.'],
            ['nome' => 'Golem Aprimorado', 'nivel' => 6, 'descricao' => 'Seu golem pessoal ganha um novo módulo/capacidade especial.'],
            ['nome' => 'Invenção Maior', 'nivel' => 8, 'descricao' => 'Pode construir invenções mais complexas e poderosas.'],
            ['nome' => 'Item Mágico Tecnológico', 'nivel' => 9, 'descricao' => 'Pode infundir suas criações com energia mágica, criando itens semimágicos.'],
            ['nome' => 'Golem Supremo', 'nivel' => 10, 'descricao' => 'Seu golem pessoal se torna significativamente mais forte e resistente.'],
            ['nome' => 'Reflexos Mecânicos', 'nivel' => 12, 'descricao' => 'Ganha bônus na iniciativa e nos testes de Reflexos, graças aos seus próprios dispositivos.'],
            ['nome' => 'Invenção Suprema', 'nivel' => 14, 'descricao' => 'Pode construir invenções de nível quase mágico.'],
            ['nome' => 'Golem Lendário', 'nivel' => 16, 'descricao' => 'Seu golem se torna uma criação quase indestrutível.'],
            ['nome' => 'Mente Brilhante', 'nivel' => 18, 'descricao' => 'Ganha vantagem em qualquer teste de Inteligência relacionado a criar ou consertar dispositivos.'],
            ['nome' => 'Obra-Prima', 'nivel' => 20, 'descricao' => 'Cria uma invenção única e lendária, sem equivalente em nenhum outro lugar de Arton.'],
        ], $this->aprimoramentos('Inventor'));
    }

    // ── Ladino ───────────────────────────────────────────────────────────────

    private function habilidadesLadino(): array
    {
        return array_merge([
            ['nome' => 'Especialista', 'nivel' => 1, 'descricao' => 'Escolhe duas perícias em que ganha bônus extra além da proficiência normal.'],
            ['nome' => 'Ataque Furtivo (T20)', 'nivel' => 1, 'descricao' => 'Causa dano extra ao atacar um alvo desprevenido, surpreso ou flanqueado.'],
            ['nome' => 'Ação Ardilosa (T20)', 'nivel' => 2, 'descricao' => 'Como ação bônus, pode se esquivar, recuar ou usar furtividade sem gastar a ação normal.'],
            ['nome' => 'Ataque Furtivo Maior (Ladino)', 'nivel' => 4, 'descricao' => 'O dado de Ataque Furtivo aumenta.'],
            ['nome' => 'Esquiva Sobrenatural (T20)', 'nivel' => 5, 'descricao' => 'Reduz o dano de um ataque que acertaria você, uma vez por rodada.'],
            ['nome' => 'Especialista Maior', 'nivel' => 6, 'descricao' => 'Escolhe mais duas perícias pra receber o bônus de Especialista.'],
            ['nome' => 'Evasão (T20)', 'nivel' => 8, 'descricao' => 'Em efeitos de área que pedem teste de Reflexos, não sofre dano em sucesso.'],
            ['nome' => 'Ataque Furtivo Supremo (Ladino)', 'nivel' => 9, 'descricao' => 'O dado de Ataque Furtivo aumenta novamente.'],
            ['nome' => 'Sentidos Aguçados', 'nivel' => 10, 'descricao' => 'Ganha bônus significativo em testes de Percepção e nunca é pego totalmente de surpresa.'],
            ['nome' => 'Talento Confiável (T20)', 'nivel' => 12, 'descricao' => 'Em perícias treinadas, resultados baixos no dado são tratados como um valor mínimo maior.'],
            ['nome' => 'Ataque Furtivo Lendário', 'nivel' => 14, 'descricao' => 'O dado de Ataque Furtivo aumenta pela última vez.'],
            ['nome' => 'Mente Elusiva', 'nivel' => 16, 'descricao' => 'Ganha bônus grande em testes de Vontade contra efeitos mentais.'],
            ['nome' => 'Ninguém Me Pega', 'nivel' => 18, 'descricao' => 'Nenhum ataque tem vantagem contra você enquanto não estiver incapacitado.'],
            ['nome' => 'Golpe de Mestre', 'nivel' => 20, 'descricao' => 'Uma vez por dia, um Ataque Furtivo bem-sucedido causa o dobro do dano normal.'],
        ], $this->aprimoramentos('Ladino'));
    }

    // ── Lutador ──────────────────────────────────────────────────────────────

    private function habilidadesLutador(): array
    {
        return array_merge([
            ['nome' => 'Artes Marciais (T20)', 'nivel' => 1, 'descricao' => 'Seus ataques desarmados causam dano acima do padrão e contam como armas.'],
            ['nome' => 'Sequência de Combos', 'nivel' => 1, 'descricao' => 'Aprende combos marciais que encadeiam múltiplos ataques com efeitos especiais.'],
            ['nome' => 'Foco Interior', 'nivel' => 2, 'descricao' => 'Ganha uma reserva de foco que pode gastar pra melhorar ataques ou defesas desarmadas.'],
            ['nome' => 'Deslocamento sem Armadura', 'nivel' => 4, 'descricao' => 'Ganha deslocamento extra enquanto não usar armadura nem escudo.'],
            ['nome' => 'Ataque Extra (Lutador)', 'nivel' => 5, 'descricao' => 'Pode fazer um ataque desarmado adicional ao usar a ação de ataque total.'],
            ['nome' => 'Golpe Atordoante (T20)', 'nivel' => 6, 'descricao' => 'Gasta foco pra tentar atordoar o alvo de um ataque desarmado bem-sucedido.'],
            ['nome' => 'Defesa sem Armadura (T20)', 'nivel' => 8, 'descricao' => 'Ganha bônus de Defesa proporcional ao seu nível enquanto não usa armadura.'],
            ['nome' => 'Corpo Inquebrável', 'nivel' => 9, 'descricao' => 'Ganha resistência a dano de esmagamento e quedas.'],
            ['nome' => 'Sequência Avançada', 'nivel' => 10, 'descricao' => 'Aprende combos marciais mais avançados e devastadores.'],
            ['nome' => 'Purificação do Corpo', 'nivel' => 12, 'descricao' => 'Pode gastar foco pra remover venenos e doenças de si mesmo.'],
            ['nome' => 'Golpe Perfurante', 'nivel' => 14, 'descricao' => 'Seus ataques desarmados ignoram parte da redução de dano de armaduras naturais.'],
            ['nome' => 'Corpo Vazio (T20)', 'nivel' => 16, 'descricao' => 'Gasta foco pra ficar parcialmente incorpóreo por algumas rodadas.'],
            ['nome' => 'Mestre das Artes Marciais', 'nivel' => 18, 'descricao' => 'Seus ataques desarmados contam como mágicos pra superar resistências.'],
            ['nome' => 'Punho Lendário', 'nivel' => 20, 'descricao' => 'Uma vez por dia, um ataque desarmado bem-sucedido causa dano crítico automático.'],
        ], $this->aprimoramentos('Lutador'));
    }

    // ── Nobre ────────────────────────────────────────────────────────────────

    private function habilidadesNobre(): array
    {
        return array_merge([
            ['nome' => 'Coração Nobre', 'nivel' => 1, 'descricao' => 'Ganha bônus em testes sociais (Diplomacia, Enganação, Intimidação) proporcional ao seu nível.'],
            ['nome' => 'Fortuna Familiar', 'nivel' => 1, 'descricao' => 'Tem acesso a uma quantia extra de riqueza e contatos sociais influentes.'],
            ['nome' => 'Liderança', 'nivel' => 2, 'descricao' => 'Aliados próximos ganham bônus de moral em testes de ataque enquanto você estiver consciente.'],
            ['nome' => 'Talento Versátil', 'nivel' => 4, 'descricao' => 'Escolhe uma perícia adicional em que passa a ser treinado.'],
            ['nome' => 'Rede de Contatos', 'nivel' => 5, 'descricao' => 'Pode gastar tempo e recursos pra conseguir informações através de sua rede de contatos.'],
            ['nome' => 'Liderança Maior', 'nivel' => 6, 'descricao' => 'O bônus de Liderança aumenta e passa a incluir bônus na Defesa dos aliados.'],
            ['nome' => 'Presença Imponente', 'nivel' => 8, 'descricao' => 'Ganha vantagem em testes de Intimidação contra criaturas de nível menor.'],
            ['nome' => 'Talento Versátil Maior', 'nivel' => 9, 'descricao' => 'Escolhe outra perícia adicional em que passa a ser treinado.'],
            ['nome' => 'Convocar Auxílio', 'nivel' => 10, 'descricao' => 'Uma vez por sessão de jogo, pode convocar ajuda de um contato influente.'],
            ['nome' => 'Liderança Suprema', 'nivel' => 12, 'descricao' => 'O bônus de Liderança se estende a um número maior de aliados.'],
            ['nome' => 'Imunidade ao Medo', 'nivel' => 14, 'descricao' => 'Torna-se imune a efeitos de medo, graças à sua determinação implacável.'],
            ['nome' => 'Fortuna Vasta', 'nivel' => 16, 'descricao' => 'Sua riqueza e influência aumentam drasticamente.'],
            ['nome' => 'Comandante Nato', 'nivel' => 18, 'descricao' => 'Como ação padrão, pode conceder uma ação extra a um aliado próximo.'],
            ['nome' => 'Herói do Povo', 'nivel' => 20, 'descricao' => 'Sua lenda se espalha por Arton; ganha vantagem permanente em testes sociais em qualquer lugar.'],
        ], $this->aprimoramentos('Nobre'));
    }

    // ── Paladino ─────────────────────────────────────────────────────────────

    private function habilidadesPaladino(): array
    {
        return array_merge([
            ['nome' => 'Juramento', 'nivel' => 1, 'descricao' => 'Faz um juramento sagrado a uma causa ou divindade, ganhando um código de conduta.'],
            ['nome' => 'Detectar o Mal', 'nivel' => 1, 'descricao' => 'Como ação padrão, sente a presença de criaturas malignas poderosas próximas.'],
            ['nome' => 'Imposição de Mãos (T20)', 'nivel' => 2, 'descricao' => 'Como ação padrão, toca uma criatura pra curar PV gastando PM.'],
            ['nome' => 'Magia (Paladino)', 'nivel' => 3, 'descricao' => 'Passa a conjurar um número limitado de magias divinas usando Carisma.'],
            ['nome' => 'Golpe Sagrado', 'nivel' => 4, 'descricao' => 'Pode gastar PM ao acertar um ataque corpo a corpo pra causar dano radiante extra.'],
            ['nome' => 'Aura de Coragem (T20)', 'nivel' => 5, 'descricao' => 'Você e aliados próximos ficam imunes a medo enquanto estiver consciente.'],
            ['nome' => 'Cura pelo Toque', 'nivel' => 6, 'descricao' => 'Sua Imposição de Mãos também remove uma condição negativa do alvo.'],
            ['nome' => 'Golpe Sagrado Maior', 'nivel' => 8, 'descricao' => 'O dano extra de Golpe Sagrado aumenta.'],
            ['nome' => 'Aura de Proteção (T20)', 'nivel' => 9, 'descricao' => 'Você e aliados próximos ganham bônus em todos os testes de resistência.'],
            ['nome' => 'Montaria Sagrada', 'nivel' => 10, 'descricao' => 'Pode invocar uma montaria celestial temporária pra ajudar em combate.'],
            ['nome' => 'Cura em Massa (T20)', 'nivel' => 12, 'descricao' => 'Sua Imposição de Mãos pode curar múltiplos aliados próximos ao mesmo tempo.'],
            ['nome' => 'Golpe Sagrado Supremo', 'nivel' => 14, 'descricao' => 'O dano extra de Golpe Sagrado aumenta novamente.'],
            ['nome' => 'Imunidade à Doença', 'nivel' => 16, 'descricao' => 'Torna-se imune a doenças, naturais ou mágicas.'],
            ['nome' => 'Campeão Sagrado (T20)', 'nivel' => 18, 'descricao' => 'Assume uma forma abençoada por alguns instantes, ganhando resistência a dano físico.'],
            ['nome' => 'Avatar da Justiça', 'nivel' => 20, 'descricao' => 'Uma vez na vida, torna-se um instrumento direto da vontade de sua divindade em batalha.'],
        ], $this->aprimoramentos('Paladino'));
    }

    // ── Magias adicionais (1º ao 5º círculo) ─────────────────────────────────

    private function seedMagiasAdicionais(Modulo $magias, Criador $criador): void
    {
        $c = $magias->campos->keyBy('nome');
        $circulo = $c['Círculo'];
        $tradicao = $c['Tradição'];
        $execucao = $c['Execução'];
        $alcance = $c['Alcance'];
        $duracao = $c['Duração'];
        $resistencia = $c['Resistência'];

        foreach ($this->listaMagiasAdicionais() as $mg) {
            $this->item($magias, $criador, $mg['nome'], [
                $circulo->id => $mg['circulo'],
                $tradicao->id => $mg['tradicao'],
                $execucao->id => $mg['execucao'],
                $alcance->id => $mg['alcance'],
                $duracao->id => $mg['duracao'],
                $resistencia->id => $mg['resistencia'],
            ], $mg['descricao'] ?? null);
        }
    }

    private function listaMagiasAdicionais(): array
    {
        return [
            // 1º Círculo
            ['nome' => 'Mísseis Mágicos (T20)', 'circulo' => 1, 'tradicao' => 'Arcana', 'execucao' => 'Padrão', 'alcance' => '18m + 3m/nível', 'duracao' => 'Instantânea', 'resistencia' => 'Nenhuma', 'descricao' => 'Dispara um ou mais mísseis de energia que sempre acertam o alvo, causando 2d4+2 de dano.'],
            ['nome' => 'Escudo Arcano (T20)', 'circulo' => 1, 'tradicao' => 'Arcana', 'execucao' => 'Reação', 'alcance' => 'Pessoal', 'duracao' => '1 rodada', 'resistencia' => 'Nenhuma', 'descricao' => 'Cria um escudo de energia que concede +4 na Defesa até o início do seu próximo turno.'],
            ['nome' => 'Curar Ferimentos (T20)', 'circulo' => 1, 'tradicao' => 'Divina', 'execucao' => 'Padrão', 'alcance' => 'Toque', 'duracao' => 'Instantânea', 'resistencia' => 'Nenhuma', 'descricao' => 'Cura 1d8 + modificador do atributo-chave em PV de uma criatura tocada.'],
            ['nome' => 'Proteção Divina (T20)', 'circulo' => 1, 'tradicao' => 'Divina', 'execucao' => 'Padrão', 'alcance' => 'Toque', 'duracao' => '1 minuto/nível', 'resistencia' => 'Nenhuma', 'descricao' => 'Concede +2 na Defesa e nos testes de resistência contra uma tendência específica (bem, mal etc.).'],
            ['nome' => 'Bênção (T20)', 'circulo' => 1, 'tradicao' => 'Divina', 'execucao' => 'Padrão', 'alcance' => '9m', 'duracao' => '1 minuto', 'resistencia' => 'Nenhuma', 'descricao' => 'Concede +1 em jogadas de ataque e testes de resistência de medo pra aliados na área.'],
            ['nome' => 'Enfeitiçar (T20)', 'circulo' => 1, 'tradicao' => 'Arcana', 'execucao' => 'Padrão', 'alcance' => '9m', 'duracao' => '1 hora/nível', 'resistencia' => 'Vontade nega', 'descricao' => 'Faz uma criatura humanoide te ver como um amigo confiável, se ela falhar num teste de Vontade.'],
            ['nome' => 'Sono (T20)', 'circulo' => 1, 'tradicao' => 'Arcana', 'execucao' => 'Padrão', 'alcance' => '18m', 'duracao' => '1 minuto/nível', 'resistencia' => 'Vontade nega', 'descricao' => 'Faz criaturas na área caírem num sono mágico profundo, começando pelas com menos PV.'],
            ['nome' => 'Detectar Magia (T20)', 'circulo' => 1, 'tradicao' => 'Ambas', 'execucao' => 'Padrão', 'alcance' => 'Pessoal', 'duracao' => '10 minutos/nível', 'resistencia' => 'Nenhuma', 'descricao' => 'Permite sentir a presença e a intensidade de magia num raio de 18 metros.'],
            ['nome' => 'Luz (T20)', 'circulo' => 1, 'tradicao' => 'Ambas', 'execucao' => 'Padrão', 'alcance' => 'Toque', 'duracao' => '10 minutos/nível', 'resistencia' => 'Nenhuma', 'descricao' => 'Faz um objeto tocado brilhar como uma tocha por toda a duração.'],
            ['nome' => 'Armadura Arcana (T20)', 'circulo' => 1, 'tradicao' => 'Arcana', 'execucao' => 'Padrão', 'alcance' => 'Toque', 'duracao' => '1 hora/nível', 'resistencia' => 'Nenhuma', 'descricao' => 'Envolve o alvo em uma força invisível que concede +4 na Defesa, como se fosse uma armadura leve.'],
            ['nome' => 'Graça do Herói', 'circulo' => 1, 'tradicao' => 'Divina', 'execucao' => 'Padrão', 'alcance' => 'Toque', 'duracao' => '1 minuto/nível', 'resistencia' => 'Nenhuma', 'descricao' => 'Concede ao alvo tocado um bônus de +1d6 numa única jogada, a qualquer momento durante a duração.'],
            // 2º Círculo
            ['nome' => 'Bola de Fogo (T20)', 'circulo' => 3, 'tradicao' => 'Arcana', 'execucao' => 'Padrão', 'alcance' => '150m', 'duracao' => 'Instantânea', 'resistencia' => 'Reflexos, metade', 'descricao' => 'Uma explosão de fogo atinge uma área de 6 metros de raio, causando 1d6 de dano por nível (máx. 10d6).'],
            ['nome' => 'Invisibilidade (T20)', 'circulo' => 2, 'tradicao' => 'Arcana', 'execucao' => 'Padrão', 'alcance' => 'Toque', 'duracao' => '1 minuto/nível', 'resistencia' => 'Nenhuma', 'descricao' => 'Torna o alvo invisível, até que ele ataque ou conjure uma magia.'],
            ['nome' => 'Teia (T20)', 'circulo' => 2, 'tradicao' => 'Arcana', 'execucao' => 'Padrão', 'alcance' => '18m', 'duracao' => '1 minuto/nível', 'resistencia' => 'Reflexos parcial', 'descricao' => 'Cria uma massa de teias pegajosas que prendem criaturas na área.'],
            ['nome' => 'Toque Chocante (T20)', 'circulo' => 1, 'tradicao' => 'Arcana', 'execucao' => 'Padrão', 'alcance' => 'Toque', 'duracao' => 'Instantânea', 'resistencia' => 'Nenhuma', 'descricao' => 'Um ataque corpo a corpo com magia causa 3d6 de dano elétrico ao alvo tocado.'],
            ['nome' => 'Imagem Especular', 'circulo' => 2, 'tradicao' => 'Arcana', 'execucao' => 'Padrão', 'alcance' => 'Pessoal', 'duracao' => '3 minutos', 'resistencia' => 'Nenhuma', 'descricao' => 'Cria duplicatas ilusórias suas que confundem inimigos sobre qual imagem atacar.'],
            ['nome' => 'Escuridão (T20)', 'circulo' => 2, 'tradicao' => 'Ambas', 'execucao' => 'Padrão', 'alcance' => '9m', 'duracao' => '10 minutos/nível', 'resistencia' => 'Nenhuma', 'descricao' => 'Cria uma esfera de escuridão total num raio de 6 metros.'],
            ['nome' => 'Rajada de Vento (T20)', 'circulo' => 2, 'tradicao' => 'Arcana', 'execucao' => 'Padrão', 'alcance' => '18m', 'duracao' => 'Instantânea', 'resistencia' => 'Fortitude parcial', 'descricao' => 'Um vento forte empurra criaturas e objetos leves na área, podendo derrubá-los.'],
            ['nome' => 'Reforço Físico', 'circulo' => 2, 'tradicao' => 'Divina', 'execucao' => 'Padrão', 'alcance' => 'Toque', 'duracao' => '1 minuto/nível', 'resistencia' => 'Nenhuma', 'descricao' => 'Concede +4 em Força ou Destreza a uma criatura tocada.'],
            ['nome' => 'Névoa Nociva', 'circulo' => 2, 'tradicao' => 'Arcana', 'execucao' => 'Padrão', 'alcance' => '18m', 'duracao' => '1 minuto/nível', 'resistencia' => 'Fortitude nega', 'descricao' => 'Cria uma névoa venenosa que causa náusea em quem a respirar.'],
            ['nome' => 'Forma Selvagem (T20)', 'circulo' => 2, 'tradicao' => 'Divina', 'execucao' => 'Padrão', 'alcance' => 'Pessoal', 'duracao' => '10 minutos/nível', 'resistencia' => 'Nenhuma', 'descricao' => 'Transforma o conjurador num animal de porte pequeno a grande.'],
            // 3º Círculo
            ['nome' => 'Voo (T20)', 'circulo' => 3, 'tradicao' => 'Arcana', 'execucao' => 'Padrão', 'alcance' => 'Toque', 'duracao' => '10 minutos/nível', 'resistencia' => 'Nenhuma', 'descricao' => 'Concede deslocamento de voo de 18 metros a uma criatura tocada.'],
            ['nome' => 'Dissipar Magia (T20)', 'circulo' => 3, 'tradicao' => 'Ambas', 'execucao' => 'Padrão', 'alcance' => '45m', 'duracao' => 'Instantânea', 'resistencia' => 'Nenhuma', 'descricao' => 'Tenta encerrar um efeito mágico ativo numa criatura, objeto ou área.'],
            ['nome' => 'Relâmpago (T20)', 'circulo' => 3, 'tradicao' => 'Arcana', 'execucao' => 'Padrão', 'alcance' => '45m', 'duracao' => 'Instantânea', 'resistencia' => 'Reflexos, metade', 'descricao' => 'Um raio elétrico atinge todos numa linha, causando 1d6 de dano por nível (máx. 10d6).'],
            ['nome' => 'Clarividência (T20)', 'circulo' => 3, 'tradicao' => 'Arcana', 'execucao' => '10 minutos', 'alcance' => 'Especial', 'duracao' => '1 minuto/nível', 'resistencia' => 'Nenhuma', 'descricao' => 'Cria um sensor invisível num local conhecido, permitindo ver e ouvir através dele.'],
            ['nome' => 'Imobilizar Pessoa (T20)', 'circulo' => 2, 'tradicao' => 'Ambas', 'execucao' => 'Padrão', 'alcance' => '18m', 'duracao' => '1 minuto/nível', 'resistencia' => 'Vontade nega', 'descricao' => 'Paralisa um humanoide, que fica incapaz de agir enquanto durar o efeito.'],
            ['nome' => 'Proteção contra Energia', 'circulo' => 3, 'tradicao' => 'Ambas', 'execucao' => 'Padrão', 'alcance' => 'Toque', 'duracao' => '10 minutos/nível', 'resistencia' => 'Nenhuma', 'descricao' => 'Concede resistência a um tipo de dano energético à sua escolha.'],
            ['nome' => 'Andar sobre a Água', 'circulo' => 3, 'tradicao' => 'Divina', 'execucao' => 'Padrão', 'alcance' => 'Toque', 'duracao' => '10 minutos/nível', 'resistencia' => 'Nenhuma', 'descricao' => 'Permite ao alvo tocado caminhar sobre qualquer superfície líquida.'],
            ['nome' => 'Convocar Monstro', 'circulo' => 3, 'tradicao' => 'Ambas', 'execucao' => 'Padrão', 'alcance' => '9m', 'duracao' => '1 minuto/nível', 'resistencia' => 'Nenhuma', 'descricao' => 'Invoca uma criatura extraplanar menor pra lutar ao seu lado.'],
            // 4º Círculo
            ['nome' => 'Teleporte (T20)', 'circulo' => 4, 'tradicao' => 'Arcana', 'execucao' => 'Padrão', 'alcance' => 'Pessoal + toque', 'duracao' => 'Instantânea', 'resistencia' => 'Nenhuma', 'descricao' => 'Transporta você e outras criaturas tocadas instantaneamente pra um local familiar.'],
            ['nome' => 'Polimorfar (T20)', 'circulo' => 4, 'tradicao' => 'Arcana', 'execucao' => 'Padrão', 'alcance' => 'Toque', 'duracao' => '1 minuto/nível', 'resistencia' => 'Vontade nega', 'descricao' => 'Transforma o alvo em outra criatura, mudando temporariamente sua forma e capacidades.'],
            ['nome' => 'Cura em Massa (T20)', 'circulo' => 4, 'tradicao' => 'Divina', 'execucao' => 'Padrão', 'alcance' => '9m', 'duracao' => 'Instantânea', 'resistencia' => 'Nenhuma', 'descricao' => 'Cura 2d8 + modificador do atributo-chave em PV pra todos os aliados na área.'],
            ['nome' => 'Muralha de Fogo (T20)', 'circulo' => 4, 'tradicao' => 'Arcana', 'execucao' => 'Padrão', 'alcance' => '45m', 'duracao' => '1 minuto/nível', 'resistencia' => 'Nenhuma', 'descricao' => 'Cria uma parede de fogo que causa dano a quem a atravessar ou ficar perto dela.'],
            ['nome' => 'Banimento (T20)', 'circulo' => 4, 'tradicao' => 'Ambas', 'execucao' => 'Padrão', 'alcance' => '9m', 'duracao' => 'Instantânea', 'resistencia' => 'Vontade nega', 'descricao' => 'Expulsa uma criatura extraplanar de volta ao seu plano de origem.'],
            ['nome' => 'Olho Arcano', 'circulo' => 4, 'tradicao' => 'Arcana', 'execucao' => 'Padrão', 'alcance' => 'Especial', 'duracao' => '1 minuto/nível', 'resistencia' => 'Nenhuma', 'descricao' => 'Cria um sensor invisível e móvel que você pode guiar pra explorar áreas distantes.'],
            ['nome' => 'Petrificar', 'circulo' => 4, 'tradicao' => 'Arcana', 'execucao' => 'Padrão', 'alcance' => 'Toque', 'duracao' => 'Instantânea', 'resistencia' => 'Fortitude nega', 'descricao' => 'Transforma o alvo tocado em pedra, se ele falhar num teste de Fortitude.'],
            // 5º Círculo
            ['nome' => 'Palavra de Poder Enfraquecer', 'circulo' => 5, 'tradicao' => 'Arcana', 'execucao' => 'Padrão', 'alcance' => '18m', 'duracao' => 'Instantânea', 'resistencia' => 'Nenhuma', 'descricao' => 'Pronuncia uma palavra que enfraquece drasticamente uma criatura com PV abaixo de um limite.'],
            ['nome' => 'Ressuscitar Morto', 'circulo' => 5, 'tradicao' => 'Divina', 'execucao' => '10 minutos', 'alcance' => 'Toque', 'duracao' => 'Instantânea', 'resistencia' => 'Nenhuma', 'descricao' => 'Traz de volta à vida uma criatura morta há pouco tempo, restaurando-a com PV mínimos.'],
            ['nome' => 'Muralha de Pedra (T20)', 'circulo' => 5, 'tradicao' => 'Arcana', 'execucao' => 'Padrão', 'alcance' => '45m', 'duracao' => 'Permanente', 'resistencia' => 'Nenhuma', 'descricao' => 'Cria uma parede sólida de pedra, com dimensões proporcionais ao nível do conjurador.'],
            ['nome' => 'Dominar Pessoa', 'circulo' => 5, 'tradicao' => 'Arcana', 'execucao' => 'Padrão', 'alcance' => '18m', 'duracao' => '1 dia/nível', 'resistencia' => 'Vontade nega', 'descricao' => 'Domina a mente de um humanoide, controlando suas ações enquanto durar o efeito.'],
            ['nome' => 'Círculo de Proteção Maior', 'circulo' => 5, 'tradicao' => 'Divina', 'execucao' => 'Padrão', 'alcance' => 'Pessoal (área 6m)', 'duracao' => '10 minutos/nível', 'resistencia' => 'Nenhuma', 'descricao' => 'Cria uma barreira que impede a entrada de criaturas extraplanares malignas.'],
            ['nome' => 'Enviar Relâmpagos', 'circulo' => 5, 'tradicao' => 'Arcana', 'execucao' => 'Padrão', 'alcance' => '135m', 'duracao' => 'Instantânea', 'resistencia' => 'Reflexos, metade', 'descricao' => 'Convoca uma tempestade que arremessa múltiplos raios contra alvos escolhidos na área.'],
            ['nome' => 'Portal Dimensional', 'circulo' => 5, 'tradicao' => 'Arcana', 'execucao' => 'Padrão', 'alcance' => 'Toque', 'duracao' => 'Instantânea', 'resistencia' => 'Nenhuma', 'descricao' => 'Transporta você e aliados tocados por uma curta distância, atravessando obstáculos sólidos.'],
        ];
    }
}
