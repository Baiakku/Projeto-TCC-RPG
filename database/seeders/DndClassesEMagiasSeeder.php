<?php

namespace Database\Seeders;

use App\Models\Criador;
use App\Models\Modulo;
use App\Models\ModuloConteudo;
use App\Models\Sistema;
use Illuminate\Database\Seeder;

/**
 * Completa o sistema "D&D 5e" (estrutura básica em DndSistemaSeeder) com:
 * - traços de classe por nível (1-20, incluindo os principais traços de
 *   subclasse) pras 7 classes que já existiam (Guerreiro, Mago, Ladino,
 *   Clérigo, Bárbaro, Bardo, Druida) MAIS as 5 classes clássicas que
 *   faltavam (Feiticeiro, Monge, Paladino, Patrulheiro, Bruxo) -- as 12
 *   classes "core" do PHB;
 * - uma lista bem mais ampla de magias (do truque ao 9º círculo).
 *
 * Mesma separação "estrutura vs. conteúdo" já usada pro Krigers (ver
 * KrigersSistemaSeeder/KrigersClassesAdicionaisSeeder e
 * docs/decisoes-estruturais.md): este seeder recebe os módulos já criados
 * (classes/habilidades/magias) como parâmetro, não cria Campo nenhum, só
 * ModuloConteudo. Todo texto é um resumo mecânico curto (1-2 frases), não
 * uma transcrição literal do livro -- o objetivo é ter as 12 classes
 * jogáveis com uma progressão de verdade nível a nível, não reproduzir o
 * PHB inteiro.
 *
 * Como as 7 classes originais já existem (criadas por
 * DndSistemaSeeder::seedClasses(), com Dado de Vida/Atributo de
 * Conjuração/Magias Iniciais já preenchidos), popular o campo
 * "Habilidades" delas não pode usar o item() de sempre (ModuloConteudo::
 * updateOrCreate SUBSTITUI data_json inteiro -- ver merge() abaixo, que só
 * ACRESCENTA uma chave sem apagar as outras já salvas).
 */
class DndClassesEMagiasSeeder extends Seeder
{
    public function seed(Sistema $sistema, Criador $criador, Modulo $classes, Modulo $habilidades, Modulo $magias): void
    {
        $this->seedMagiasAdicionais($magias, $criador);

        $h = $habilidades->campos->keyBy('nome');
        $c = $classes->campos->keyBy('nome');
        $m = $magias->campos->keyBy('nome');

        // ── classes que já existiam (só adiciona Habilidades) ───────────────
        $this->atribuirHabilidades($classes, $c, 'Guerreiro', $this->seedListaHabilidades($habilidades, $criador, $h, $this->habilidadesGuerreiro()));
        $this->atribuirHabilidades($classes, $c, 'Mago', $this->seedListaHabilidades($habilidades, $criador, $h, $this->habilidadesMago()));
        $this->atribuirHabilidades($classes, $c, 'Ladino', $this->seedListaHabilidades($habilidades, $criador, $h, $this->habilidadesLadino()));
        $this->atribuirHabilidades($classes, $c, 'Clérigo', $this->seedListaHabilidades($habilidades, $criador, $h, $this->habilidadesClerigo()));
        $this->atribuirHabilidades($classes, $c, 'Bárbaro', $this->seedListaHabilidades($habilidades, $criador, $h, $this->habilidadesBarbaro()));
        $this->atribuirHabilidades($classes, $c, 'Bardo', $this->seedListaHabilidades($habilidades, $criador, $h, $this->habilidadesBardo()));
        $this->atribuirHabilidades($classes, $c, 'Druida', $this->seedListaHabilidades($habilidades, $criador, $h, $this->habilidadesDruida()));

        // ── 5 classes novas (faltavam pra completar as 12 do PHB) ───────────
        $idMagia = fn (string $nome) => ModuloConteudo::where('modulo_id', $magias->id)->where('nome', $nome)->value('id');
        $spells = fn (array $nomes) => array_values(array_filter(array_map($idMagia, $nomes)));

        $this->novaClasse($classes, $criador, $c, 'Feiticeiro', '1d6', 'Carisma',
            $spells(['Mísseis Mágicos', 'Escudo Arcano', 'Raio de Fogo', 'Mãos Flamejantes', 'Toque Chocante', 'Bola de Fogo', 'Voo']),
            $this->seedListaHabilidades($habilidades, $criador, $h, $this->habilidadesFeiticeiro()));

        $this->novaClasse($classes, $criador, $c, 'Monge', '1d8', 'Nenhum', [],
            $this->seedListaHabilidades($habilidades, $criador, $h, $this->habilidadesMonge()));

        $this->novaClasse($classes, $criador, $c, 'Paladino', '1d10', 'Carisma',
            $spells(['Benção', 'Curar Ferimentos', 'Proteção contra o Bem e o Mal', 'Arma Espiritual', 'Aura de Vitalidade']),
            $this->seedListaHabilidades($habilidades, $criador, $h, $this->habilidadesPaladino()));

        $this->novaClasse($classes, $criador, $c, 'Patrulheiro', '1d10', 'Sabedoria',
            $spells(['Marca do Caçador', 'Curar Ferimentos', 'Passos Élficos', 'Localizar Animais ou Plantas', 'Andar sobre a Água']),
            $this->seedListaHabilidades($habilidades, $criador, $h, $this->habilidadesPatrulheiro()));

        $this->novaClasse($classes, $criador, $c, 'Bruxo', '1d8', 'Carisma',
            $spells(['Mãos Flamejantes', 'Enfeitiçar Pessoa', 'Névoa Escura', 'Invisibilidade', 'Contramágica']),
            $this->seedListaHabilidades($habilidades, $criador, $h, $this->habilidadesBruxo()));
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

    /**
     * Acrescenta/substitui só a(s) chave(s) de $novosDados no data_json já
     * salvo de $conteudo, sem tocar nas outras chaves -- diferente de
     * item()/updateOrCreate, que sobrescreve o data_json inteiro. Precisa
     * disso aqui porque as 7 classes originais já têm Dado de Vida/Atributo
     * de Conjuração/Magias Iniciais salvos por DndSistemaSeeder, e este
     * seeder só quer ACRESCENTAR "Habilidades" sem apagar o resto.
     */
    private function merge(ModuloConteudo $conteudo, array $novosDados): void
    {
        $conteudo->update(['data_json' => $novosDados + $conteudo->data_json]);
    }

    private function atribuirHabilidades(Modulo $classes, \Illuminate\Support\Collection $c, string $nomeClasse, array $idsHabilidades): void
    {
        $conteudo = ModuloConteudo::where('modulo_id', $classes->id)->where('nome', $nomeClasse)->firstOrFail();
        $this->merge($conteudo, [$c['Habilidades']->id => $idsHabilidades]);
    }

    private function novaClasse(Modulo $classes, Criador $criador, \Illuminate\Support\Collection $c, string $nome, string $dadoVida, string $atributoConjuracao, array $idsMagiasIniciais, array $idsHabilidades): void
    {
        $this->item($classes, $criador, $nome, [
            $c['Dado de Vida']->id => $dadoVida,
            $c['Atributo de Conjuração']->id => $atributoConjuracao,
            $c['Magias Iniciais']->id => $idsMagiasIniciais,
            $c['Habilidades']->id => $idsHabilidades,
        ]);
    }

    /**
     * @param  array<int, array{nome:string,nivel:int,subclasse?:?string,descricao:string}>  $lista
     * @return array<int, int> ids dos ModuloConteudo criados/atualizados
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

    // ── Bárbaro (Path of the Berserker) ─────────────────────────────────────

    private function habilidadesBarbaro(): array
    {
        return [
            ['nome' => 'Fúria', 'nivel' => 1, 'descricao' => 'Como ação bônus, entra em fúria por até 1 minuto: vantagem em testes e salvaguardas de Força, bônus de dano corpo a corpo com Força, e resistência a dano de contundente/perfurante/cortante.'],
            ['nome' => 'Defesa sem Armadura (Bárbaro)', 'nivel' => 1, 'descricao' => 'Sem armadura, CA = 10 + modificador de Destreza + modificador de Constituição.'],
            ['nome' => 'Ataque Descuidado', 'nivel' => 2, 'descricao' => 'Pode atacar corpo a corpo com vantagem, mas ataques contra você têm vantagem até seu próximo turno.'],
            ['nome' => 'Percepção de Perigo', 'nivel' => 2, 'descricao' => 'Vantagem em salvaguardas de Destreza contra efeitos que você pode ver (como armadilhas e magias).'],
            ['nome' => 'Trilha Primitiva', 'nivel' => 3, 'descricao' => 'Escolhe uma subclasse (trilha) que molda sua fúria.'],
            ['nome' => 'Frenesi', 'nivel' => 3, 'subclasse' => 'Caminho do Berserker', 'descricao' => 'Em fúria, pode entrar em frenesi: ataque corpo a corpo extra como ação bônus a cada turno, mas fica exausto quando a fúria termina.'],
            ['nome' => 'Aumento no Valor de Habilidade (Bárbaro 4)', 'nivel' => 4, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada (ou pega um talento, a critério do mestre).'],
            ['nome' => 'Ataque Extra (Bárbaro)', 'nivel' => 5, 'descricao' => 'Pode atacar duas vezes, em vez de uma, sempre que usar a ação de Ataque no seu turno.'],
            ['nome' => 'Movimento Rápido', 'nivel' => 5, 'descricao' => 'Deslocamento aumenta em 3 metros enquanto não estiver usando armadura pesada.'],
            ['nome' => 'Fúria Mentalizada', 'nivel' => 6, 'subclasse' => 'Caminho do Berserker', 'descricao' => 'Em fúria, tem vantagem em salvaguardas de Sabedoria contra ser amedrontado ou enfeitiçado.'],
            ['nome' => 'Instinto Selvagem', 'nivel' => 7, 'descricao' => 'Vantagem em testes de iniciativa; se estiver surpreso e em condições de agir, pode agir normalmente se entrar em fúria antes de fazer qualquer outra coisa no turno.'],
            ['nome' => 'Aumento no Valor de Habilidade (Bárbaro 8)', 'nivel' => 8, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Crítico Selvagem', 'nivel' => 9, 'descricao' => 'Pode rolar um dado de dano extra ao determinar dano de acerto crítico com ataque corpo a corpo.'],
            ['nome' => 'Presença Amedrontadora', 'nivel' => 10, 'subclasse' => 'Caminho do Berserker', 'descricao' => 'Ao entrar em fúria, pode amedrontar criaturas próximas que falharem numa salvaguarda de Sabedoria.'],
            ['nome' => 'Fúria Implacável', 'nivel' => 11, 'descricao' => 'Se cair a 0 PV em fúria e não morrer imediatamente, pode fazer uma salvaguarda de Constituição para ficar com 1 PV em vez disso.'],
            ['nome' => 'Aumento no Valor de Habilidade (Bárbaro 12)', 'nivel' => 12, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Crítico Selvagem Aprimorado', 'nivel' => 13, 'descricao' => 'Rola dois dados de dano extra (em vez de um) em acertos críticos corpo a corpo.'],
            ['nome' => 'Fúria Vingativa', 'nivel' => 14, 'subclasse' => 'Caminho do Berserker', 'descricao' => 'Quando reduzido a 0 PV sem morrer, ou quando um aliado próximo cai, pode usar sua reação para entrar em fúria.'],
            ['nome' => 'Fúria Persistente', 'nivel' => 15, 'descricao' => 'Sua fúria só termina antes do tempo se você ficar inconsciente ou escolher terminá-la.'],
            ['nome' => 'Aumento no Valor de Habilidade (Bárbaro 16)', 'nivel' => 16, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Crítico Selvagem Superior', 'nivel' => 17, 'descricao' => 'Rola três dados de dano extra em acertos críticos corpo a corpo.'],
            ['nome' => 'Força Indomável', 'nivel' => 18, 'descricao' => 'Se um teste de Força der um resultado menor que o valor do seu atributo Força, pode usar o valor do atributo no lugar.'],
            ['nome' => 'Aumento no Valor de Habilidade (Bárbaro 19)', 'nivel' => 19, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Campeão Primitivo', 'nivel' => 20, 'descricao' => 'Força e Constituição aumentam em +4 cada (máximo de 24), independente do limite normal de 20.'],
        ];
    }

    // ── Bardo (College of Lore) ──────────────────────────────────────────────

    private function habilidadesBardo(): array
    {
        return [
            ['nome' => 'Conjuração (Bardo)', 'nivel' => 1, 'descricao' => 'Conjura magias de bardo usando Carisma; conhece um número limitado de magias, escolhidas livremente da lista de bardo.'],
            ['nome' => 'Inspiração de Bardo (d6)', 'nivel' => 1, 'descricao' => 'Como ação bônus, dá um dado de inspiração (d6) a uma criatura que possa ouvi-lo; ela pode somá-lo a um teste, ataque ou salvaguarda.'],
            ['nome' => 'Versatilidade', 'nivel' => 2, 'descricao' => 'Ganha meia proficiência (arredondado para baixo) em qualquer teste de habilidade que use um atributo em que ainda não seja proficiente.'],
            ['nome' => 'Recuperação da Canção', 'nivel' => 2, 'descricao' => 'Durante um descanso curto, você e até 5 aliados que ouçam sua performance recuperam PV extras (1d6 + nível de bardo).'],
            ['nome' => 'Colégio de Bardo', 'nivel' => 3, 'descricao' => 'Escolhe uma subclasse (colégio) que molda sua arte.'],
            ['nome' => 'Palavras Cortantes', 'nivel' => 3, 'subclasse' => 'Colégio do Conhecimento', 'descricao' => 'Como reação, gasta um dado de inspiração pra reduzir o resultado de um ataque, teste ou dano de uma criatura hostil.'],
            ['nome' => 'Especialização (Bardo 3)', 'nivel' => 3, 'descricao' => 'Escolhe duas perícias em que é proficiente; seu bônus de proficiência é dobrado para testes com elas.'],
            ['nome' => 'Aumento no Valor de Habilidade (Bardo 4)', 'nivel' => 4, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Inspiração de Bardo (d8)', 'nivel' => 5, 'descricao' => 'O dado de inspiração de bardo aumenta para d8.'],
            ['nome' => 'Fonte Inabalável de Inspiração', 'nivel' => 5, 'descricao' => 'Recupera todos os usos de Inspiração de Bardo gastos ao terminar um descanso curto ou longo.'],
            ['nome' => 'Segredos Mágicos Adicionais', 'nivel' => 6, 'subclasse' => 'Colégio do Conhecimento', 'descricao' => 'Aprende duas magias de qualquer classe, que contam como magias de bardo pra você.'],
            ['nome' => 'Aumento no Valor de Habilidade (Bardo 8)', 'nivel' => 8, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Inspiração de Bardo (d10)', 'nivel' => 9, 'descricao' => 'O dado de inspiração de bardo aumenta para d10.'],
            ['nome' => 'Segredos Mágicos (Bardo 10)', 'nivel' => 10, 'descricao' => 'Aprende duas magias adicionais de qualquer classe.'],
            ['nome' => 'Aumento no Valor de Habilidade (Bardo 12)', 'nivel' => 12, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Inspiração de Bardo (d12)', 'nivel' => 13, 'descricao' => 'O dado de inspiração de bardo aumenta para d12.'],
            ['nome' => 'Segredos Mágicos (Bardo 14)', 'nivel' => 14, 'descricao' => 'Aprende mais duas magias de qualquer classe.'],
            ['nome' => 'Aumento no Valor de Habilidade (Bardo 16)', 'nivel' => 16, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Segredos Mágicos (Bardo 18)', 'nivel' => 18, 'descricao' => 'Aprende mais duas magias de qualquer classe.'],
            ['nome' => 'Aumento no Valor de Habilidade (Bardo 19)', 'nivel' => 19, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Inspiração Suprema', 'nivel' => 20, 'descricao' => 'Quando rola iniciativa e não tem dados de Inspiração de Bardo restantes, recupera um.'],
        ];
    }

    // ── Clérigo (Domínio da Vida) ────────────────────────────────────────────

    private function habilidadesClerigo(): array
    {
        return [
            ['nome' => 'Conjuração (Clérigo)', 'nivel' => 1, 'descricao' => 'Conjura magias de clérigo usando Sabedoria; prepara magias diariamente da lista completa de clérigo.'],
            ['nome' => 'Domínio Divino', 'nivel' => 1, 'descricao' => 'Escolhe um domínio divino ligado à sua divindade, que concede magias e traços extras.'],
            ['nome' => 'Discípulo da Vida', 'nivel' => 1, 'subclasse' => 'Domínio da Vida', 'descricao' => 'Suas magias de cura restauram PV extras (2 + nível da magia).'],
            ['nome' => 'Canalizar Divindade: Repelir Mortos-Vivos', 'nivel' => 2, 'descricao' => 'Usa um canal de energia divina pra forçar mortos-vivos próximos a fazer uma salvaguarda de Sabedoria ou fugir.'],
            ['nome' => 'Preservar Vida', 'nivel' => 2, 'subclasse' => 'Domínio da Vida', 'descricao' => 'Canaliza Divindade pra distribuir um total de 5 × nível de clérigo em PV entre criaturas próximas.'],
            ['nome' => 'Aumento no Valor de Habilidade (Clérigo 4)', 'nivel' => 4, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Destruir Mortos-Vivos (ND 1/2)', 'nivel' => 5, 'descricao' => 'Ao repelir mortos-vivos, os que falharem na salvaguarda e tiverem ND 1/2 ou menor são destruídos.'],
            ['nome' => 'Bênção do Domínio da Vida', 'nivel' => 6, 'subclasse' => 'Domínio da Vida', 'descricao' => 'Canaliza Divindade duas vezes entre descansos; traço adicional do domínio.'],
            ['nome' => 'Aumento no Valor de Habilidade (Clérigo 8)', 'nivel' => 8, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Golpe Divino', 'nivel' => 8, 'subclasse' => 'Domínio da Vida', 'descricao' => 'Uma vez por turno, ataques com armas causam +1d8 de dano radiante.'],
            ['nome' => 'Destruir Mortos-Vivos (ND 1)', 'nivel' => 8, 'descricao' => 'O limiar de destruição automática de mortos-vivos sobe pra ND 1.'],
            ['nome' => 'Intervenção Divina', 'nivel' => 10, 'descricao' => 'Pode implorar por ajuda direta de sua divindade, com chance de sucesso igual ao seu nível de clérigo.'],
            ['nome' => 'Destruir Mortos-Vivos (ND 2)', 'nivel' => 11, 'descricao' => 'O limiar de destruição automática de mortos-vivos sobe pra ND 2.'],
            ['nome' => 'Aumento no Valor de Habilidade (Clérigo 12)', 'nivel' => 12, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Destruir Mortos-Vivos (ND 3)', 'nivel' => 14, 'descricao' => 'O limiar de destruição automática de mortos-vivos sobe pra ND 3.'],
            ['nome' => 'Aumento no Valor de Habilidade (Clérigo 16)', 'nivel' => 16, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Sustento Bem-Aventurado', 'nivel' => 17, 'subclasse' => 'Domínio da Vida', 'descricao' => 'Suas magias de cura em massa restauram o máximo possível de PV.'],
            ['nome' => 'Canalizar Divindade Aprimorada', 'nivel' => 18, 'descricao' => 'Pode usar Canalizar Divindade três vezes entre descansos.'],
            ['nome' => 'Aumento no Valor de Habilidade (Clérigo 19)', 'nivel' => 19, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Intervenção Divina Aprimorada', 'nivel' => 20, 'descricao' => 'Sua Intervenção Divina passa a funcionar automaticamente, sem precisar de teste.'],
        ];
    }

    // ── Druida (Círculo da Lua) ───────────────────────────────────────────────

    private function habilidadesDruida(): array
    {
        return [
            ['nome' => 'Druídico', 'nivel' => 1, 'descricao' => 'Conhece o Druídico, a linguagem secreta dos druidas, e pode escondê-la dentro de outra fala.'],
            ['nome' => 'Conjuração (Druida)', 'nivel' => 1, 'descricao' => 'Conjura magias de druida usando Sabedoria; prepara magias diariamente da lista completa de druida.'],
            ['nome' => 'Forma Selvagem', 'nivel' => 2, 'descricao' => 'Como ação, transforma-se magicamente numa besta que já tenha visto, duas vezes por descanso curto/longo.'],
            ['nome' => 'Círculo Druídico', 'nivel' => 2, 'descricao' => 'Escolhe uma subclasse (círculo) que molda sua conexão com a natureza.'],
            ['nome' => 'Forma de Combate', 'nivel' => 2, 'subclasse' => 'Círculo da Lua', 'descricao' => 'Pode usar Forma Selvagem como ação bônus, e gastar espaços de magia pra recuperar PV enquanto transformado.'],
            ['nome' => 'Formas Circulares', 'nivel' => 2, 'subclasse' => 'Círculo da Lua', 'descricao' => 'Pode assumir a forma de uma besta com ND até igual a metade do seu nível de druida.'],
            ['nome' => 'Aumento no Valor de Habilidade (Druida 4)', 'nivel' => 4, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Forma Selvagem Melhorada (ND 1)', 'nivel' => 4, 'descricao' => 'Pode assumir formas com ND até 1 (fora do Círculo da Lua, que já tem seu próprio limite).'],
            ['nome' => 'Golpe Primitivo', 'nivel' => 6, 'subclasse' => 'Círculo da Lua', 'descricao' => 'Ataques desarmados feitos em Forma Selvagem contam como mágicos para superar resistências.'],
            ['nome' => 'Forma Selvagem Melhorada (voo)', 'nivel' => 8, 'descricao' => 'Pode assumir formas com deslocamento de voo.'],
            ['nome' => 'Aumento no Valor de Habilidade (Druida 8)', 'nivel' => 8, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Forma Selvagem Elemental', 'nivel' => 10, 'subclasse' => 'Círculo da Lua', 'descricao' => 'Pode gastar duas usos de Forma Selvagem pra assumir a forma de um elemental.'],
            ['nome' => 'Aumento no Valor de Habilidade (Druida 12)', 'nivel' => 12, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Aperfeiçoamento do Círculo', 'nivel' => 14, 'subclasse' => 'Círculo da Lua', 'descricao' => 'Suas formas selvagens ganham resistência a dano não-mágico enquanto transformado.'],
            ['nome' => 'Aumento no Valor de Habilidade (Druida 16)', 'nivel' => 16, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Corpo Atemporal', 'nivel' => 18, 'descricao' => 'Envelhece dez vezes mais devagar; magia não consegue mais determinar sua idade.'],
            ['nome' => 'Fala com Bestas e Plantas', 'nivel' => 18, 'descricao' => 'Consegue se comunicar em linguagem limitada com bestas e plantas.'],
            ['nome' => 'Aumento no Valor de Habilidade (Druida 19)', 'nivel' => 19, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Arquidruida', 'nivel' => 20, 'descricao' => 'Usos de Forma Selvagem ficam ilimitados; não envelhece mais e é imune a doenças.'],
        ];
    }

    // ── Feiticeiro (Linhagem Dracônica) ──────────────────────────────────────

    private function habilidadesFeiticeiro(): array
    {
        return [
            ['nome' => 'Conjuração (Feiticeiro)', 'nivel' => 1, 'descricao' => 'Conjura magias de feiticeiro usando Carisma; conhece um número limitado de magias, escolhidas livremente.'],
            ['nome' => 'Origem Mágica', 'nivel' => 1, 'descricao' => 'Escolhe a origem da sua magia inata, que concede traços extras.'],
            ['nome' => 'Ancestral Dracônico', 'nivel' => 1, 'subclasse' => 'Linhagem Dracônica', 'descricao' => 'Escolhe um tipo de dragão ancestral; magias de dano associadas ao elemento dele ganham +1 de dano por dado.'],
            ['nome' => 'Resiliência Dracônica', 'nivel' => 1, 'subclasse' => 'Linhagem Dracônica', 'descricao' => 'PV máximos aumentam em +1 por nível de feiticeiro; sem armadura, CA = 13 + modificador de Destreza.'],
            ['nome' => 'Fonte de Feitiçaria', 'nivel' => 2, 'descricao' => 'Ganha pontos de feitiçaria, que pode converter em espaços de magia ou usar em Metamagia.'],
            ['nome' => 'Metamagia', 'nivel' => 3, 'descricao' => 'Aprende duas opções de Metamagia, que permitem alterar suas magias gastando pontos de feitiçaria.'],
            ['nome' => 'Aumento no Valor de Habilidade (Feiticeiro 4)', 'nivel' => 4, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Afinidade Elemental', 'nivel' => 6, 'subclasse' => 'Linhagem Dracônica', 'descricao' => 'Ao conjurar uma magia do elemento do seu ancestral dracônico, soma o modificador de Carisma ao dano.'],
            ['nome' => 'Aumento no Valor de Habilidade (Feiticeiro 8)', 'nivel' => 8, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Metamagia (Feiticeiro 10)', 'nivel' => 10, 'descricao' => 'Aprende mais uma opção de Metamagia.'],
            ['nome' => 'Aumento no Valor de Habilidade (Feiticeiro 12)', 'nivel' => 12, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Asas Dracônicas', 'nivel' => 14, 'subclasse' => 'Linhagem Dracônica', 'descricao' => 'Como ação bônus, manifesta asas dracônicas e ganha deslocamento de voo igual ao seu deslocamento atual.'],
            ['nome' => 'Aumento no Valor de Habilidade (Feiticeiro 16)', 'nivel' => 16, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Metamagia (Feiticeiro 17)', 'nivel' => 17, 'descricao' => 'Aprende mais uma opção de Metamagia.'],
            ['nome' => 'Presença Dracônica', 'nivel' => 18, 'subclasse' => 'Linhagem Dracônica', 'descricao' => 'Gasta pontos de feitiçaria pra emanar uma aura que amedronta ou encanta criaturas próximas.'],
            ['nome' => 'Aumento no Valor de Habilidade (Feiticeiro 19)', 'nivel' => 19, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Restauração de Feitiçaria', 'nivel' => 20, 'descricao' => 'Sempre que termina um descanso curto, recupera 4 pontos de feitiçaria gastos.'],
        ];
    }

    // ── Guerreiro (Campeão) ──────────────────────────────────────────────────

    private function habilidadesGuerreiro(): array
    {
        return [
            ['nome' => 'Segunda Investida', 'nivel' => 1, 'descricao' => 'Como ação bônus, recupera 1d10 + nível de guerreiro em PV, uma vez por descanso curto/longo.'],
            ['nome' => 'Surto de Ação', 'nivel' => 2, 'descricao' => 'Uma vez por descanso curto/longo, pode agir uma vez mais no seu turno, com uma ação adicional.'],
            ['nome' => 'Arquétipo Marcial', 'nivel' => 3, 'descricao' => 'Escolhe uma subclasse (arquétipo) que molda seu estilo de combate.'],
            ['nome' => 'Crítico Aprimorado', 'nivel' => 3, 'subclasse' => 'Campeão', 'descricao' => 'Seus ataques com armas acertam um crítico com resultado 19 ou 20 no d20.'],
            ['nome' => 'Aumento no Valor de Habilidade (Guerreiro 4)', 'nivel' => 4, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Ataque Extra (Guerreiro)', 'nivel' => 5, 'descricao' => 'Pode atacar duas vezes, em vez de uma, sempre que usar a ação de Ataque no seu turno.'],
            ['nome' => 'Aumento no Valor de Habilidade (Guerreiro 6)', 'nivel' => 6, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Atleta Notável', 'nivel' => 7, 'subclasse' => 'Campeão', 'descricao' => 'Soma metade do bônus de proficiência (arredondado pra cima) a testes de Força/Destreza/Constituição em que não é proficiente; salto com corrida aumenta.'],
            ['nome' => 'Aumento no Valor de Habilidade (Guerreiro 8)', 'nivel' => 8, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Indomável', 'nivel' => 9, 'descricao' => 'Pode refazer uma salvaguarda falhada, uma vez por descanso longo.'],
            ['nome' => 'Estilo de Luta Adicional', 'nivel' => 10, 'subclasse' => 'Campeão', 'descricao' => 'Escolhe um segundo estilo de luta.'],
            ['nome' => 'Ataque Extra (2)', 'nivel' => 11, 'descricao' => 'Pode atacar três vezes, em vez de uma, sempre que usar a ação de Ataque no seu turno.'],
            ['nome' => 'Aumento no Valor de Habilidade (Guerreiro 12)', 'nivel' => 12, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Indomável (2 usos)', 'nivel' => 13, 'descricao' => 'Pode usar Indomável duas vezes entre descansos longos.'],
            ['nome' => 'Aumento no Valor de Habilidade (Guerreiro 14)', 'nivel' => 14, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Crítico Superior', 'nivel' => 15, 'subclasse' => 'Campeão', 'descricao' => 'Seus ataques com armas acertam um crítico com resultado 18, 19 ou 20 no d20.'],
            ['nome' => 'Aumento no Valor de Habilidade (Guerreiro 16)', 'nivel' => 16, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Surto de Ação (2 usos)', 'nivel' => 17, 'descricao' => 'Pode usar Surto de Ação duas vezes entre descansos, mas não duas vezes no mesmo turno.'],
            ['nome' => 'Indomável (3 usos)', 'nivel' => 17, 'descricao' => 'Pode usar Indomável três vezes entre descansos longos.'],
            ['nome' => 'Sobrevivente', 'nivel' => 18, 'subclasse' => 'Campeão', 'descricao' => 'No início de cada turno, se estiver com PV reduzidos e não a 0, recupera PV automaticamente.'],
            ['nome' => 'Aumento no Valor de Habilidade (Guerreiro 19)', 'nivel' => 19, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Ataque Extra (3)', 'nivel' => 20, 'descricao' => 'Pode atacar quatro vezes, em vez de uma, sempre que usar a ação de Ataque no seu turno.'],
        ];
    }

    // ── Ladino (Assassino) ───────────────────────────────────────────────────

    private function habilidadesLadino(): array
    {
        return [
            ['nome' => 'Especialização (Ladino)', 'nivel' => 1, 'descricao' => 'Escolhe duas perícias (ou uma perícia e ferramentas de ladrão) em que é proficiente; bônus de proficiência dobrado nelas.'],
            ['nome' => 'Ataque Furtivo', 'nivel' => 1, 'descricao' => 'Uma vez por turno, causa 1d6 de dano extra com um ataque se tiver vantagem, ou se um aliado estiver adjacente ao alvo.'],
            ['nome' => 'Gíria de Ladrão', 'nivel' => 1, 'descricao' => 'Conhece a gíria secreta de ladrões, um sistema de sinais e código pra esconder mensagens em conversas comuns.'],
            ['nome' => 'Ação Ardilosa', 'nivel' => 2, 'descricao' => 'Como ação bônus, pode se Esquivar, Recuar (Disengage) ou correr (Dash).'],
            ['nome' => 'Arquétipo de Ladino', 'nivel' => 3, 'descricao' => 'Escolhe uma subclasse (arquétipo) que molda sua especialidade.'],
            ['nome' => 'Assassinar', 'nivel' => 3, 'subclasse' => 'Assassino', 'descricao' => 'Tem vantagem em ataques contra criaturas que ainda não agiram no combate; acertos contra alvos surpresos são críticos automáticos.'],
            ['nome' => 'Ataque Furtivo (2d6)', 'nivel' => 3, 'descricao' => 'O dado de Ataque Furtivo aumenta para 2d6.'],
            ['nome' => 'Aumento no Valor de Habilidade (Ladino 4)', 'nivel' => 4, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Esquiva Sobrenatural', 'nivel' => 5, 'descricao' => 'Quando um atacante que você pode ver acerta você, pode usar sua reação pra reduzir o dano pela metade.'],
            ['nome' => 'Ataque Furtivo (3d6)', 'nivel' => 5, 'descricao' => 'O dado de Ataque Furtivo aumenta para 3d6.'],
            ['nome' => 'Especialização (Ladino 6)', 'nivel' => 6, 'descricao' => 'Escolhe mais duas perícias em que é proficiente pra dobrar o bônus de proficiência.'],
            ['nome' => 'Evasão', 'nivel' => 7, 'descricao' => 'Em efeitos que pedem salvaguarda de Destreza pra metade do dano, não sofre dano nenhum em sucesso e metade em falha.'],
            ['nome' => 'Ataque Furtivo (4d6)', 'nivel' => 7, 'descricao' => 'O dado de Ataque Furtivo aumenta para 4d6.'],
            ['nome' => 'Aumento no Valor de Habilidade (Ladino 8)', 'nivel' => 8, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Especialista em Infiltração', 'nivel' => 9, 'subclasse' => 'Assassino', 'descricao' => 'Gasta ouro e tempo pra criar um disfarce completo, incluindo documentos falsos, pra assumir outra identidade.'],
            ['nome' => 'Ataque Furtivo (5d6)', 'nivel' => 9, 'descricao' => 'O dado de Ataque Furtivo aumenta para 5d6.'],
            ['nome' => 'Talento Confiável', 'nivel' => 11, 'descricao' => 'Em testes de perícia em que é proficiente, trata rolagens de d20 de 9 ou menos como 10.'],
            ['nome' => 'Ataque Furtivo (6d6)', 'nivel' => 11, 'descricao' => 'O dado de Ataque Furtivo aumenta para 6d6.'],
            ['nome' => 'Aumento no Valor de Habilidade (Ladino 12)', 'nivel' => 12, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Impostor', 'nivel' => 13, 'subclasse' => 'Assassino', 'descricao' => 'Pode imitar perfeitamente a fala, escrita e comportamento de outra pessoa, com estudo prévio suficiente.'],
            ['nome' => 'Ataque Furtivo (7d6)', 'nivel' => 13, 'descricao' => 'O dado de Ataque Furtivo aumenta para 7d6.'],
            ['nome' => 'Percepção Cega', 'nivel' => 14, 'descricao' => 'Se puder ouvir, sabe a localização de criaturas escondidas ou invisíveis a até 3 metros.'],
            ['nome' => 'Mente Escorregadia', 'nivel' => 15, 'descricao' => 'Ganha proficiência em salvaguardas de Sabedoria.'],
            ['nome' => 'Ataque Furtivo (8d6)', 'nivel' => 15, 'descricao' => 'O dado de Ataque Furtivo aumenta para 8d6.'],
            ['nome' => 'Golpe da Morte', 'nivel' => 17, 'subclasse' => 'Assassino', 'descricao' => 'Ao atacar um alvo surpreso, a salvaguarda de Constituição contra o dano do ataque fica com CD 20; se falhar, o dano é dobrado.'],
            ['nome' => 'Ataque Furtivo (9d6)', 'nivel' => 17, 'descricao' => 'O dado de Ataque Furtivo aumenta para 9d6.'],
            ['nome' => 'Elusivo', 'nivel' => 18, 'descricao' => 'Nenhuma jogada de ataque tem vantagem contra você enquanto não estiver incapacitado.'],
            ['nome' => 'Aumento no Valor de Habilidade (Ladino 19)', 'nivel' => 19, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Golpe de Sorte', 'nivel' => 20, 'descricao' => 'Se um ataque errar mas a diferença for de 1, pode transformá-lo em acerto; se um teste falhar, pode tratá-lo como 20 natural.'],
        ];
    }

    // ── Mago (Escola de Evocação) ────────────────────────────────────────────

    private function habilidadesMago(): array
    {
        return [
            ['nome' => 'Conjuração (Mago)', 'nivel' => 1, 'descricao' => 'Conjura magias de mago usando Inteligência, registradas em seu grimório; prepara magias diariamente.'],
            ['nome' => 'Recuperação Arcana', 'nivel' => 1, 'descricao' => 'Uma vez por dia, durante um descanso curto, recupera espaços de magia com nível total até metade do seu nível de mago (arredondado pra cima).'],
            ['nome' => 'Tradição Arcana', 'nivel' => 2, 'descricao' => 'Escolhe uma subclasse (escola de magia) em que se especializa.'],
            ['nome' => 'Especialista em Evocação', 'nivel' => 2, 'subclasse' => 'Escola de Evocação', 'descricao' => 'O custo em ouro/tempo pra copiar magias de evocação no grimório é reduzido pela metade.'],
            ['nome' => 'Esculpir Magias', 'nivel' => 2, 'subclasse' => 'Escola de Evocação', 'descricao' => 'Ao conjurar uma magia de evocação em área, pode proteger alguns aliados do dano automaticamente.'],
            ['nome' => 'Aumento no Valor de Habilidade (Mago 4)', 'nivel' => 4, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Truque Poderoso', 'nivel' => 6, 'subclasse' => 'Escola de Evocação', 'descricao' => 'Seus truques de dano somam o modificador de Inteligência ao dano contra alvos que falhem numa salvaguarda.'],
            ['nome' => 'Aumento no Valor de Habilidade (Mago 8)', 'nivel' => 8, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Evocação Potencializada', 'nivel' => 10, 'subclasse' => 'Escola de Evocação', 'descricao' => 'Ao rolar dano de uma magia de evocação, dados de dano com resultado 1 são tratados como 2.'],
            ['nome' => 'Aumento no Valor de Habilidade (Mago 12)', 'nivel' => 12, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Sobrecarga', 'nivel' => 14, 'subclasse' => 'Escola de Evocação', 'descricao' => 'Pode gastar seus próprios PV pra maximizar o dano de uma magia de evocação, correndo o risco de exaustão.'],
            ['nome' => 'Aumento no Valor de Habilidade (Mago 16)', 'nivel' => 16, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Domínio de Magia', 'nivel' => 18, 'descricao' => 'Escolhe uma magia de 1º ou 2º círculo do seu grimório; pode conjurá-la à vontade, sem gastar espaço de magia.'],
            ['nome' => 'Aumento no Valor de Habilidade (Mago 19)', 'nivel' => 19, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Magias Assinatura', 'nivel' => 20, 'descricao' => 'Escolhe duas magias de 3º círculo; pode conjurá-las uma vez cada sem gastar espaço de magia, recuperando com descanso curto.'],
        ];
    }

    // ── Monge (Caminho da Mão Aberta) ────────────────────────────────────────

    private function habilidadesMonge(): array
    {
        return [
            ['nome' => 'Defesa sem Armadura (Monge)', 'nivel' => 1, 'descricao' => 'Sem armadura ou escudo, CA = 10 + modificador de Destreza + modificador de Sabedoria.'],
            ['nome' => 'Artes Marciais', 'nivel' => 1, 'descricao' => 'Pode usar Destreza em vez de Força pra ataques desarmados/armas de monge; dado de dano desarmado aumenta com o nível; ataque desarmado bônus como ação bônus.'],
            ['nome' => 'Ki', 'nivel' => 2, 'descricao' => 'Ganha pontos de ki (iguais ao nível de monge) pra usar em Rajada de Golpes, Esquiva Paciente e Passo Vertiginoso.'],
            ['nome' => 'Movimento sem Armadura', 'nivel' => 2, 'descricao' => 'Deslocamento aumenta enquanto não usa armadura nem escudo (o bônus cresce com o nível).'],
            ['nome' => 'Tradição Monástica', 'nivel' => 3, 'descricao' => 'Escolhe uma subclasse (tradição) que molda seu estilo marcial.'],
            ['nome' => 'Técnica da Mão Aberta', 'nivel' => 3, 'subclasse' => 'Caminho da Mão Aberta', 'descricao' => 'Ao acertar um alvo com Rajada de Golpes, pode derrubá-lo, empurrá-lo ou impedir suas reações até seu próximo turno.'],
            ['nome' => 'Defletir Mísseis', 'nivel' => 3, 'descricao' => 'Como reação, reduz o dano de um ataque à distância com projétil; se o dano chegar a zero, pode pegar o projétil e arremessá-lo de volta.'],
            ['nome' => 'Aumento no Valor de Habilidade (Monge 4)', 'nivel' => 4, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Queda Lenta', 'nivel' => 4, 'descricao' => 'Pode usar sua reação pra reduzir o dano de queda em 5 vezes seu nível de monge.'],
            ['nome' => 'Ataque Extra (Monge)', 'nivel' => 5, 'descricao' => 'Pode atacar duas vezes, em vez de uma, sempre que usar a ação de Ataque no seu turno.'],
            ['nome' => 'Golpe Atordoante', 'nivel' => 5, 'descricao' => 'Ao acertar um ataque corpo a corpo, pode gastar 1 ponto de ki pra forçar uma salvaguarda de Constituição ou atordoar o alvo.'],
            ['nome' => 'Ataques Ki-Imbuídos', 'nivel' => 6, 'descricao' => 'Ataques desarmados contam como mágicos pra superar resistência/imunidade a dano não-mágico.'],
            ['nome' => 'Corpo Tranquilo', 'nivel' => 6, 'subclasse' => 'Caminho da Mão Aberta', 'descricao' => 'Como ação, gasta 2 pontos de ki pra curar 3d8 + nível de monge em PV.'],
            ['nome' => 'Evasão (Monge)', 'nivel' => 7, 'descricao' => 'Em efeitos que pedem salvaguarda de Destreza pra metade do dano, não sofre dano nenhum em sucesso e metade em falha.'],
            ['nome' => 'Quietude de Espírito', 'nivel' => 7, 'descricao' => 'Como ação, gasta ki pra terminar um efeito em si mesmo de estar enfeitiçado ou amedrontado.'],
            ['nome' => 'Aumento no Valor de Habilidade (Monge 8)', 'nivel' => 8, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Movimento sem Armadura Melhorado', 'nivel' => 9, 'descricao' => 'Pode se mover ao longo de superfícies verticais e sobre líquidos sem afundar, durante seu movimento.'],
            ['nome' => 'Purificação de Corpo', 'nivel' => 10, 'descricao' => 'Como ação, gasta 3 pontos de ki pra se livrar de venenos e doenças.'],
            ['nome' => 'Tranquilidade', 'nivel' => 11, 'subclasse' => 'Caminho da Mão Aberta', 'descricao' => 'Ao terminar um descanso longo, entra num estado de tranquilidade que dá uma aura protetora até o próximo descanso.'],
            ['nome' => 'Aumento no Valor de Habilidade (Monge 12)', 'nivel' => 12, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Língua do Sol e da Lua', 'nivel' => 13, 'descricao' => 'Consegue entender qualquer criatura falada e ser entendido por ela, independente do idioma.'],
            ['nome' => 'Alma Diamante', 'nivel' => 14, 'descricao' => 'Ganha proficiência em todas as salvaguardas; pode gastar 1 ponto de ki pra refazer uma salvaguarda falhada.'],
            ['nome' => 'Movimento sem Armadura Melhorado (voo)', 'nivel' => 15, 'descricao' => 'Ganha a capacidade de se mover pelo ar durante seu deslocamento (sem cair no fim do turno).'],
            ['nome' => 'Palma Trêmula', 'nivel' => 15, 'subclasse' => 'Caminho da Mão Aberta', 'descricao' => 'Ao acertar uma criatura, pode implantar vibrações mortais nela; mais tarde pode gastar ki pra forçar uma salvaguarda ou matá-la.'],
            ['nome' => 'Aumento no Valor de Habilidade (Monge 16)', 'nivel' => 16, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Corpo Vazio', 'nivel' => 18, 'descricao' => 'Gasta 4 pontos de ki pra ficar invisível por 1 minuto; ou gasta 8 pontos de ki pra viajar ao Plano Etéreo.'],
            ['nome' => 'Aumento no Valor de Habilidade (Monge 19)', 'nivel' => 19, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Corpo e Mente Perfeitos', 'nivel' => 20, 'descricao' => 'Aumenta Destreza e Sabedoria em +4 cada (máximo de 24), independente do limite normal de 20.'],
        ];
    }

    // ── Paladino (Juramento da Devoção) ──────────────────────────────────────

    private function habilidadesPaladino(): array
    {
        return [
            ['nome' => 'Sentido Divino', 'nivel' => 1, 'descricao' => 'Como ação, detecta a presença de celestiais, corruptores e mortos-vivos poderosos próximos, além de locais/objetos consagrados ou profanados.'],
            ['nome' => 'Impor as Mãos', 'nivel' => 1, 'descricao' => 'Tem uma reserva de cura (5 × nível de paladino) que pode gastar tocando uma criatura pra restaurar PV.'],
            ['nome' => 'Estilo de Luta (Paladino)', 'nivel' => 2, 'descricao' => 'Escolhe uma especialização em combate, como Defesa ou Duelismo.'],
            ['nome' => 'Conjuração (Paladino)', 'nivel' => 2, 'descricao' => 'Conjura magias de paladino usando Carisma; prepara magias diariamente.'],
            ['nome' => 'Punição Divina', 'nivel' => 2, 'descricao' => 'Ao acertar um ataque corpo a corpo com arma, pode gastar um espaço de magia pra causar dano radiante extra.'],
            ['nome' => 'Canalizar Divindade (Paladino)', 'nivel' => 3, 'descricao' => 'Ganha a capacidade de canalizar energia divina diretamente de sua divindade, usada nos traços do seu juramento.'],
            ['nome' => 'Juramento Sagrado', 'nivel' => 3, 'descricao' => 'Faz um juramento sagrado que molda seus poderes; escolhe uma subclasse.'],
            ['nome' => 'Aura de Devoção', 'nivel' => 3, 'subclasse' => 'Juramento da Devoção', 'descricao' => 'Você e aliados a até 3 metros não podem ser enfeitiçados enquanto estiver consciente.'],
            ['nome' => 'Sagrada Arma', 'nivel' => 3, 'subclasse' => 'Juramento da Devoção', 'descricao' => 'Canaliza Divindade pra imbuir uma arma com luz sagrada, somando Carisma ao acerto e emitindo luz.'],
            ['nome' => 'Aumento no Valor de Habilidade (Paladino 4)', 'nivel' => 4, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Ataque Extra (Paladino)', 'nivel' => 5, 'descricao' => 'Pode atacar duas vezes, em vez de uma, sempre que usar a ação de Ataque no seu turno.'],
            ['nome' => 'Aura de Proteção', 'nivel' => 6, 'descricao' => 'Você e aliados a até 3 metros somam seu modificador de Carisma (mínimo +1) a todas as salvaguardas.'],
            ['nome' => 'Pureza de Espírito', 'nivel' => 7, 'subclasse' => 'Juramento da Devoção', 'descricao' => 'Você fica constantemente sob efeito da magia proteção contra o bem e o mal.'],
            ['nome' => 'Aumento no Valor de Habilidade (Paladino 8)', 'nivel' => 8, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Aura de Coragem', 'nivel' => 10, 'descricao' => 'Você e aliados a até 3 metros não podem ficar amedrontados enquanto estiver consciente.'],
            ['nome' => 'Punição Divina Melhorada', 'nivel' => 11, 'descricao' => 'Todos os seus ataques com armas causam +1d8 de dano radiante extra.'],
            ['nome' => 'Aumento no Valor de Habilidade (Paladino 12)', 'nivel' => 12, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Toque de Cura Limpa', 'nivel' => 14, 'descricao' => 'Como ação, remove uma condição/efeito mágico de si mesmo ou de outra criatura tocada, uma vez por descanso longo.'],
            ['nome' => 'Nimbo Sagrado', 'nivel' => 15, 'subclasse' => 'Juramento da Devoção', 'descricao' => 'Emana uma luz sagrada que causa dano radiante a inimigos próximos e dá vantagem em testes/salvaguardas contra criaturas malignas.'],
            ['nome' => 'Aumento no Valor de Habilidade (Paladino 16)', 'nivel' => 16, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Auras Aprimoradas', 'nivel' => 18, 'descricao' => 'O alcance das suas auras de paladino aumenta de 3 para 9 metros.'],
            ['nome' => 'Aumento no Valor de Habilidade (Paladino 19)', 'nivel' => 19, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Campeão Sagrado', 'nivel' => 20, 'subclasse' => 'Juramento da Devoção', 'descricao' => 'Assume a forma de um campeão angelical: resistência a dano contundente/perfurante/cortante e vantagem em ataques.'],
        ];
    }

    // ── Patrulheiro (Caçador) ────────────────────────────────────────────────

    private function habilidadesPatrulheiro(): array
    {
        return [
            ['nome' => 'Inimigo Favorito', 'nivel' => 1, 'descricao' => 'Escolhe um tipo de inimigo favorito; ganha vantagem em testes de Sabedoria (Sobrevivência) pra rastreá-lo e Inteligência pra recordar informações sobre ele.'],
            ['nome' => 'Explorador Nato', 'nivel' => 1, 'descricao' => 'Escolhe um tipo de terreno favorito, onde ganha benefícios de viagem, rastreamento e furtividade em grupo.'],
            ['nome' => 'Estilo de Luta (Patrulheiro)', 'nivel' => 2, 'descricao' => 'Escolhe uma especialização em combate, como Arqueria ou Duas Armas.'],
            ['nome' => 'Conjuração (Patrulheiro)', 'nivel' => 2, 'descricao' => 'Conjura magias de patrulheiro usando Sabedoria; conhece um número limitado de magias.'],
            ['nome' => 'Arquétipo de Patrulheiro', 'nivel' => 3, 'descricao' => 'Escolhe uma subclasse (conclave/arquétipo) que molda sua especialidade de caça.'],
            ['nome' => 'Presa do Caçador', 'nivel' => 3, 'subclasse' => 'Caçador', 'descricao' => 'Escolhe uma tática de caça: Matador de Colossos, Presa Fugidia ou Marcado pra Morte.'],
            ['nome' => 'Aumento no Valor de Habilidade (Patrulheiro 4)', 'nivel' => 4, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Ataque Extra (Patrulheiro)', 'nivel' => 5, 'descricao' => 'Pode atacar duas vezes, em vez de uma, sempre que usar a ação de Ataque no seu turno.'],
            ['nome' => 'Inimigo Favorito Melhorado', 'nivel' => 6, 'descricao' => 'Escolhe um segundo tipo de inimigo favorito, com os mesmos benefícios do primeiro.'],
            ['nome' => 'Explorador Nato Melhorado', 'nivel' => 6, 'descricao' => 'Escolhe um segundo terreno favorito.'],
            ['nome' => 'Táticas Defensivas', 'nivel' => 7, 'subclasse' => 'Caçador', 'descricao' => 'Escolhe uma opção defensiva: Fuga de Enxame, Esquiva de Mata-Gigantes ou Cerco de Poucos.'],
            ['nome' => 'Aumento no Valor de Habilidade (Patrulheiro 8)', 'nivel' => 8, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Andar Ileso pela Terra', 'nivel' => 8, 'descricao' => 'Terreno difícil não mágico não custa deslocamento extra, e passa imune a plantas mágicas restritivas.'],
            ['nome' => 'Camuflagem Natural', 'nivel' => 10, 'descricao' => 'Fora de combate, pode se esconder mesmo estando levemente obscurecido por vegetação, chuva ou neve.'],
            ['nome' => 'Ataque Múltiplo Defensivo', 'nivel' => 11, 'subclasse' => 'Caçador', 'descricao' => 'Escolhe uma opção de ataque múltiplo: Ataque em Volta, Ataque Sobre-humano ou Chuva de Flechas.'],
            ['nome' => 'Aumento no Valor de Habilidade (Patrulheiro 12)', 'nivel' => 12, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Percepção Aguçada e Escapar', 'nivel' => 14, 'descricao' => 'Vantagem em testes de iniciativa; como ação bônus, tenta se esconder mesmo se movendo até metade do deslocamento.'],
            ['nome' => 'Defesa Superior de Caçador', 'nivel' => 15, 'subclasse' => 'Caçador', 'descricao' => 'Escolhe uma defesa superior contra ataques: Evasão, Esquiva nas Sombras ou Retaliação Vil.'],
            ['nome' => 'Aumento no Valor de Habilidade (Patrulheiro 16)', 'nivel' => 16, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Sentidos Selvagens', 'nivel' => 18, 'descricao' => 'Ganha percepção às cegas em curto alcance.'],
            ['nome' => 'Aumento no Valor de Habilidade (Patrulheiro 19)', 'nivel' => 19, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Caçador de Inimigos', 'nivel' => 20, 'descricao' => 'Uma vez em cada um dos seus turnos, pode somar 1d8 a um teste de ataque ou dano contra um inimigo.'],
        ];
    }

    // ── Bruxo (O Corruptor) ──────────────────────────────────────────────────

    private function habilidadesBruxo(): array
    {
        return [
            ['nome' => 'Patrono Ancestral', 'nivel' => 1, 'descricao' => 'Firma um pacto com uma entidade sobrenatural poderosa, que concede magias e traços extras.'],
            ['nome' => 'Bênção do Corruptor', 'nivel' => 1, 'subclasse' => 'O Corruptor', 'descricao' => 'Quando reduz uma criatura hostil a 0 PV, recupera PV temporários iguais ao seu nível de bruxo + modificador de Carisma.'],
            ['nome' => 'Conjuração de Pacto', 'nivel' => 1, 'descricao' => 'Conjura magias de bruxo usando Carisma; poucos espaços de magia, mas recuperados com descanso curto.'],
            ['nome' => 'Invocações Místicas', 'nivel' => 2, 'descricao' => 'Aprende invocações místicas: fragmentos de conhecimento proibido que concedem traços mágicos permanentes.'],
            ['nome' => 'Dádiva de Pacto', 'nivel' => 3, 'descricao' => 'Seu patrono concede um dom especial: Corrente (familiar), Lâmina (arma de pacto) ou Tomo (grimório de truques).'],
            ['nome' => 'Aumento no Valor de Habilidade (Bruxo 4)', 'nivel' => 4, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Sorte do Corruptor', 'nivel' => 6, 'subclasse' => 'O Corruptor', 'descricao' => 'Pode adicionar um d10 a um teste de habilidade, ataque ou salvaguarda que falhou, uma vez por descanso curto/longo.'],
            ['nome' => 'Invocações Místicas (Bruxo 7)', 'nivel' => 7, 'descricao' => 'Aprende mais invocações místicas.'],
            ['nome' => 'Aumento no Valor de Habilidade (Bruxo 8)', 'nivel' => 8, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Resiliência do Corruptor', 'nivel' => 10, 'subclasse' => 'O Corruptor', 'descricao' => 'Quando reduzido a 0 PV mas não morto, pode fazer uma salvaguarda de Carisma pra cair com 1 PV em vez disso.'],
            ['nome' => 'Arcano Místico (6º círculo)', 'nivel' => 11, 'descricao' => 'Aprende uma magia de 6º círculo que pode conjurar uma vez sem gastar espaço de magia, recuperando com descanso longo.'],
            ['nome' => 'Aumento no Valor de Habilidade (Bruxo 12)', 'nivel' => 12, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Arcano Místico (7º círculo)', 'nivel' => 13, 'descricao' => 'Aprende uma magia de 7º círculo, utilizável do mesmo jeito que o Arcano Místico anterior.'],
            ['nome' => 'Jogar através do Inferno', 'nivel' => 14, 'subclasse' => 'O Corruptor', 'descricao' => 'Ao acertar um ataque, pode transportar o alvo por um plano infernal, causando dano psíquico extra e possível efeito de medo.'],
            ['nome' => 'Arcano Místico (8º círculo)', 'nivel' => 15, 'descricao' => 'Aprende uma magia de 8º círculo, utilizável do mesmo jeito que os Arcanos Místicos anteriores.'],
            ['nome' => 'Aumento no Valor de Habilidade (Bruxo 16)', 'nivel' => 16, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Arcano Místico (9º círculo)', 'nivel' => 17, 'descricao' => 'Aprende uma magia de 9º círculo, utilizável do mesmo jeito que os Arcanos Místicos anteriores.'],
            ['nome' => 'Aumento no Valor de Habilidade (Bruxo 19)', 'nivel' => 19, 'descricao' => 'Aumenta um atributo em +2, ou dois atributos em +1 cada.'],
            ['nome' => 'Mestre Ancestral', 'nivel' => 20, 'descricao' => 'Uma vez por descanso longo, pode recuperar todos os espaços de magia de pacto gastos, como ação.'],
        ];
    }

    // ── Magias adicionais (do truque ao 9º círculo) ─────────────────────────

    private function seedMagiasAdicionais(Modulo $magias, Criador $criador): void
    {
        $c = $magias->campos->keyBy('nome');
        $nivel = $c['Nível'];
        $escola = $c['Escola'];
        $tempo = $c['Tempo de Conjuração'];
        $alcance = $c['Alcance'];
        $duracao = $c['Duração'];
        $componentes = $c['Componentes'];

        foreach ($this->listaMagiasAdicionais() as $mg) {
            $this->item($magias, $criador, $mg['nome'], [
                $nivel->id => $mg['nivel'],
                $escola->id => $mg['escola'],
                $tempo->id => $mg['tempo'],
                $alcance->id => $mg['alcance'],
                $duracao->id => $mg['duracao'],
                $componentes->id => $mg['componentes'],
            ], $mg['descricao'] ?? null);
        }
    }

    private function listaMagiasAdicionais(): array
    {
        return [
            // Nível 0 (truques)
            ['nome' => 'Chama Sagrada', 'nivel' => 0, 'escola' => 'Evocação', 'tempo' => '1 ação', 'alcance' => '18 metros', 'duracao' => 'Instantânea', 'componentes' => 'V, S', 'descricao' => 'Chamas radiantes envolvem uma criatura visível; teste de Destreza ou sofre 1d8 de dano radiante.'],
            ['nome' => 'Orientação', 'nivel' => 0, 'escola' => 'Adivinhação', 'tempo' => '1 ação', 'alcance' => 'Toque', 'duracao' => 'Concentração, até 1 minuto', 'componentes' => 'V, S', 'descricao' => 'Toca uma criatura disposta, que soma 1d4 a um teste de habilidade à sua escolha.'],
            ['nome' => 'Taumaturgia', 'nivel' => 0, 'escola' => 'Transmutação', 'tempo' => '1 ação', 'alcance' => '9 metros', 'duracao' => 'Até 1 minuto', 'componentes' => 'V', 'descricao' => 'Manifesta um sinal menor de poder sobrenatural: sua voz ecoa, chamas mudam de cor, portas se abrem sozinhas, entre outros efeitos.'],
            ['nome' => 'Reparar', 'nivel' => 0, 'escola' => 'Transmutação', 'tempo' => '1 minuto', 'alcance' => 'Toque', 'duracao' => 'Instantânea', 'componentes' => 'V, S, M', 'descricao' => 'Repara uma única quebra ou rasgo num objeto que você toca, sem deixar marca do dano.'],
            ['nome' => 'Resistência', 'nivel' => 0, 'escola' => 'Abjuração', 'tempo' => '1 ação', 'alcance' => 'Toque', 'duracao' => 'Concentração, até 1 minuto', 'componentes' => 'V, S, M', 'descricao' => 'Toca uma criatura disposta, que soma 1d4 a uma salvaguarda à sua escolha.'],
            ['nome' => 'Luz', 'nivel' => 0, 'escola' => 'Evocação', 'tempo' => '1 ação', 'alcance' => 'Toque', 'duracao' => '1 hora', 'componentes' => 'V, M', 'descricao' => 'Um objeto que você toca emite luz plena num raio de 6 metros.'],
            ['nome' => 'Prestidigitação', 'nivel' => 0, 'escola' => 'Transmutação', 'tempo' => '1 ação', 'alcance' => '3 metros', 'duracao' => 'Até 1 hora', 'componentes' => 'V, S', 'descricao' => 'Cria um efeito mágico sensorial menor, como uma faísca, um cheiro, um som fraco ou limpar/sujar um objeto pequeno.'],
            ['nome' => 'Mãos Mágicas', 'nivel' => 0, 'escola' => 'Conjuração', 'tempo' => '1 ação', 'alcance' => '9 metros', 'duracao' => '1 minuto', 'componentes' => 'V, S', 'descricao' => 'Cria uma mão espectral flutuante que pode manipular objetos leves à distância.'],
            ['nome' => 'Toque Chocante', 'nivel' => 0, 'escola' => 'Evocação', 'tempo' => '1 ação', 'alcance' => 'Toque', 'duracao' => 'Instantânea', 'componentes' => 'V, S', 'descricao' => 'Ataque corpo a corpo com magia; 1d8 de dano elétrico e o alvo não pode reagir até o início do seu próximo turno.'],
            ['nome' => 'Toque Arrepiante', 'nivel' => 0, 'escola' => 'Necromancia', 'tempo' => '1 ação', 'alcance' => '36 metros', 'duracao' => '1 rodada', 'componentes' => 'V, S', 'descricao' => 'Ataque à distância com magia contra uma criatura; em acerto, causa 1d8 de dano necrótico e ela não cura PV até o início do seu próximo turno.'],
            ['nome' => 'Zombaria Cruel', 'nivel' => 0, 'escola' => 'Encantamento', 'tempo' => '1 ação', 'alcance' => '18 metros', 'duracao' => 'Instantânea', 'componentes' => 'V', 'descricao' => 'Insulto mágico contra uma criatura; teste de Sabedoria ou sofre 1d4 de dano psíquico e desvantagem no próximo ataque.'],
            ['nome' => 'Ilusão Menor', 'nivel' => 0, 'escola' => 'Ilusão', 'tempo' => '1 ação', 'alcance' => '9 metros', 'duracao' => '1 minuto', 'componentes' => 'S, M', 'descricao' => 'Cria um som ou imagem silenciosa de um objeto dentro do alcance, que dura pela duração.'],
            ['nome' => 'Amigo', 'nivel' => 0, 'escola' => 'Encantamento', 'tempo' => '1 ação', 'alcance' => 'Pessoal', 'duracao' => 'Concentração, até 1 minuto', 'componentes' => 'S, M', 'descricao' => 'Ganha vantagem em testes de Carisma pra interagir com uma criatura; ela percebe que foi enfeitiçada ao final.'],
            ['nome' => 'Vagalumes Dançantes', 'nivel' => 0, 'escola' => 'Ilusão', 'tempo' => '1 ação', 'alcance' => '36 metros', 'duracao' => 'Concentração, até 1 minuto', 'componentes' => 'V, S, M', 'descricao' => 'Cria até quatro luzes flutuantes que você pode mover e fazer piscar à vontade.'],
            ['nome' => 'Fogo Fátuo', 'nivel' => 0, 'escola' => 'Encantamento', 'tempo' => '1 ação', 'alcance' => '36 metros', 'duracao' => 'Concentração, até 1 minuto', 'componentes' => 'V', 'descricao' => 'Tenta enfeitiçar uma criatura visível de tamanho grande ou menor, dando desvantagem em ataques contra criaturas diferentes de você.'],
            // Nível 1
            ['nome' => 'Mãos Flamejantes', 'nivel' => 1, 'escola' => 'Evocação', 'tempo' => '1 ação', 'alcance' => 'Pessoal (cone de 4,5m)', 'duracao' => 'Instantânea', 'componentes' => 'V, S', 'descricao' => 'Um cone de chamas se espalha das suas mãos; salvaguarda de Destreza ou 3d6 de dano de fogo, metade em sucesso.'],
            ['nome' => 'Enfeitiçar Pessoa', 'nivel' => 1, 'escola' => 'Encantamento', 'tempo' => '1 ação', 'alcance' => '18 metros', 'duracao' => 'Concentração, até 1 hora', 'componentes' => 'V, S', 'descricao' => 'Tenta enfeitiçar um humanoide; falha na salvaguarda de Sabedoria faz com que ele o veja como amigo confiável.'],
            ['nome' => 'Detectar Magia (D&D)', 'nivel' => 1, 'escola' => 'Adivinhação', 'tempo' => '1 ação', 'alcance' => 'Pessoal', 'duracao' => 'Concentração, até 10 minutos', 'componentes' => 'V, S', 'descricao' => 'Sente a presença de magia num raio de 9 metros pela duração.'],
            ['nome' => 'Sono', 'nivel' => 1, 'escola' => 'Encantamento', 'tempo' => '1 ação', 'alcance' => '27 metros', 'duracao' => '1 minuto', 'componentes' => 'V, S, M', 'descricao' => 'Rola 5d8; criaturas na área caem inconscientes, começando pelas com menos PV atuais, até esgotar o total rolado.'],
            ['nome' => 'Salvaguarda Contra o Bem e o Mal', 'nivel' => 1, 'escola' => 'Abjuração', 'tempo' => '1 ação', 'alcance' => 'Toque', 'duracao' => 'Concentração, até 10 minutos', 'componentes' => 'V, S, M', 'descricao' => 'Protege uma criatura tocada contra tipos específicos de criaturas, dando desvantagem em ataques delas contra o alvo.'],
            ['nome' => 'Curar Ferimentos', 'nivel' => 1, 'escola' => 'Evocação', 'tempo' => '1 ação', 'alcance' => 'Toque', 'duracao' => 'Instantânea', 'componentes' => 'V, S', 'descricao' => 'Uma criatura que você toca recupera 1d8 + modificador do atributo de conjuração em PV.'],
            ['nome' => 'Benção', 'nivel' => 1, 'escola' => 'Encantamento', 'tempo' => '1 ação', 'alcance' => '9 metros', 'duracao' => 'Concentração, até 1 minuto', 'componentes' => 'V, S, M', 'descricao' => 'Até três criaturas à sua escolha somam 1d4 a jogadas de ataque e salvaguardas pela duração.'],
            ['nome' => 'Queda Suave', 'nivel' => 1, 'escola' => 'Transmutação', 'tempo' => '1 reação', 'alcance' => 'Pessoal', 'duracao' => '1 rodada', 'componentes' => 'V', 'descricao' => 'Reduz o dano de queda que você sofreria a zero.'],
            ['nome' => 'Marca do Caçador', 'nivel' => 1, 'escola' => 'Adivinhação', 'tempo' => '1 ação bônus', 'alcance' => '27 metros', 'duracao' => 'Concentração, até 1 hora', 'componentes' => 'V', 'descricao' => 'Marca uma criatura; seus ataques contra ela causam +1d6 de dano extra e você tem vantagem em testes pra rastreá-la.'],
            ['nome' => 'Escudo Arcano (D&D)', 'nivel' => 1, 'escola' => 'Abjuração', 'tempo' => '1 reação', 'alcance' => 'Pessoal', 'duracao' => '1 rodada', 'componentes' => 'V, S', 'descricao' => '+5 de CA até o início do seu próximo turno, e imunidade a mísseis mágicos.'],
            ['nome' => 'Disfarçar-se', 'nivel' => 1, 'escola' => 'Ilusão', 'tempo' => '1 ação', 'alcance' => 'Pessoal', 'duracao' => '1 hora', 'componentes' => 'V, S', 'descricao' => 'Muda sua aparência, incluindo roupas e equipamento, dentro de certos limites físicos.'],
            // Nível 2
            ['nome' => 'Raio de Fogo', 'nivel' => 2, 'escola' => 'Evocação', 'tempo' => '1 ação', 'alcance' => '36 metros', 'duracao' => 'Instantânea', 'componentes' => 'V, S', 'descricao' => 'Ataque à distância com magia; em acerto, 2d6 de dano de fogo, incendiando objetos inflamáveis não usados/carregados.'],
            ['nome' => 'Escuridão', 'nivel' => 2, 'escola' => 'Evocação', 'tempo' => '1 ação', 'alcance' => '18 metros', 'duracao' => 'Concentração, até 10 minutos', 'componentes' => 'V, M', 'descricao' => 'Escuridão mágica se espalha a partir de um ponto, preenchendo uma esfera de 4,5 metros de raio.'],
            ['nome' => 'Passos Élficos', 'nivel' => 2, 'escola' => 'Transmutação', 'tempo' => '1 ação bônus', 'alcance' => '9 metros', 'duracao' => 'Concentração, até 1 hora', 'componentes' => 'V, S', 'descricao' => 'Deslocamento de uma criatura consentida dobra, e ela ganha +1d10 de dano com o próximo ataque na duração.'],
            ['nome' => 'Localizar Animais ou Plantas', 'nivel' => 2, 'escola' => 'Adivinhação', 'tempo' => '1 ação', 'alcance' => 'Pessoal', 'duracao' => 'Instantânea', 'componentes' => 'V, S, M', 'descricao' => 'Sabe a direção e distância até o exemplar mais próximo de um tipo específico de besta ou planta, se houver um a até 8km.'],
            ['nome' => 'Levitar', 'nivel' => 2, 'escola' => 'Transmutação', 'tempo' => '1 ação', 'alcance' => '18 metros', 'duracao' => 'Concentração, até 10 minutos', 'componentes' => 'V, S, M', 'descricao' => 'Uma criatura ou objeto à sua escolha se ergue verticalmente até 6 metros e permanece suspenso pela duração.'],
            ['nome' => 'Névoa Escura', 'nivel' => 2, 'escola' => 'Conjuração', 'tempo' => '1 ação', 'alcance' => '9 metros', 'duracao' => 'Concentração, até 10 minutos', 'componentes' => 'V, S, M', 'descricao' => 'Uma esfera de névoa cinzenta preenche uma área de 6 metros de raio, obscurecendo a visão através dela.'],
            ['nome' => 'Arma Espiritual', 'nivel' => 2, 'escola' => 'Evocação', 'tempo' => '1 ação bônus', 'alcance' => '18 metros', 'duracao' => '1 minuto', 'componentes' => 'V, S', 'descricao' => 'Cria uma arma espectral flutuante que ataca um alvo, causando 1d8 + modificador do atributo de conjuração em dano de força.'],
            ['nome' => 'Sugestão', 'nivel' => 2, 'escola' => 'Encantamento', 'tempo' => '1 ação', 'alcance' => '9 metros', 'duracao' => 'Concentração, até 8 horas', 'componentes' => 'V, M', 'descricao' => 'Sugere um curso de ação razoável a uma criatura; falha na salvaguarda de Sabedoria faz com que ela siga a sugestão.'],
            ['nome' => 'Chama Continua', 'nivel' => 2, 'escola' => 'Evocação', 'tempo' => '1 ação', 'alcance' => 'Toque', 'duracao' => 'Até ser dissipada', 'componentes' => 'V, S, M', 'descricao' => 'Uma chama sem calor e sem consumo de oxigênio surge de um objeto tocado, emitindo luz de tocha.'],
            ['nome' => 'Andar sobre a Água', 'nivel' => 2, 'escola' => 'Transmutação', 'tempo' => '1 ação', 'alcance' => 'Toque', 'duracao' => 'Concentração, até 1 hora', 'componentes' => 'V, S, M', 'descricao' => 'Concede a uma criatura tocada a capacidade de se mover sobre qualquer superfície líquida como se fosse terreno sólido.'],
            ['nome' => 'Imobilizar Pessoa', 'nivel' => 2, 'escola' => 'Encantamento', 'tempo' => '1 ação', 'alcance' => '18 metros', 'duracao' => 'Concentração, até 1 minuto', 'componentes' => 'V, S, M', 'descricao' => 'Um humanoide visível deve passar numa salvaguarda de Sabedoria ou fica paralisado pela duração.'],
            // Nível 3
            ['nome' => 'Dissipar Magia', 'nivel' => 3, 'escola' => 'Abjuração', 'tempo' => '1 ação', 'alcance' => '36 metros', 'duracao' => 'Instantânea', 'componentes' => 'V, S', 'descricao' => 'Termina uma magia ativa numa criatura, objeto ou efeito mágico à sua escolha dentro do alcance.'],
            ['nome' => 'Voo', 'nivel' => 3, 'escola' => 'Transmutação', 'tempo' => '1 ação', 'alcance' => 'Toque', 'duracao' => 'Concentração, até 10 minutos', 'componentes' => 'V, S, M', 'descricao' => 'Uma criatura tocada ganha deslocamento de voo de 18 metros pela duração.'],
            ['nome' => 'Contramágica', 'nivel' => 3, 'escola' => 'Abjuração', 'tempo' => '1 reação', 'alcance' => '18 metros', 'duracao' => 'Instantânea', 'componentes' => 'S', 'descricao' => 'Tenta interromper uma criatura no processo de conjurar uma magia, cancelando-a se tiver nível igual ou menor.'],
            ['nome' => 'Clarividência', 'nivel' => 3, 'escola' => 'Adivinhação', 'tempo' => '10 minutos', 'alcance' => '1600 metros', 'duracao' => 'Concentração, até 10 minutos', 'componentes' => 'V, S, M', 'descricao' => 'Cria um sensor invisível num local familiar dentro do alcance, permitindo ver ou ouvir através dele.'],
            ['nome' => 'Andar entre Planos', 'nivel' => 3, 'escola' => 'Transmutação', 'tempo' => '1 ação', 'alcance' => 'Toque', 'duracao' => 'Concentração, até 1 hora', 'componentes' => 'V, S', 'descricao' => 'Transporta até você e oito criaturas dispostas tocadas pra dentro do Plano Etéreo.'],
            ['nome' => 'Aura de Vitalidade', 'nivel' => 3, 'escola' => 'Necromancia', 'tempo' => '1 ação bônus', 'alcance' => 'Pessoal', 'duracao' => 'Concentração, até 1 minuto', 'componentes' => 'V', 'descricao' => 'Emana energia de cura num raio de 9 metros; como ação bônus, pode curar 2d6 PV em uma criatura na área.'],
            // Nível 4
            ['nome' => 'Muralha de Fogo', 'nivel' => 4, 'escola' => 'Evocação', 'tempo' => '1 ação', 'alcance' => '36 metros', 'duracao' => 'Concentração, até 1 minuto', 'componentes' => 'V, S, M', 'descricao' => 'Cria uma parede de fogo num ponto dentro do alcance; criaturas que a cruzam ou terminam o turno perto sofrem 5d8 de dano de fogo.'],
            ['nome' => 'Polimorfar', 'nivel' => 4, 'escola' => 'Transmutação', 'tempo' => '1 ação', 'alcance' => '18 metros', 'duracao' => 'Concentração, até 1 hora', 'componentes' => 'V, S, M', 'descricao' => 'Transforma uma criatura que possa ver na forma de uma besta que já viu, mudando temporariamente seu jogo de estatísticas.'],
            ['nome' => 'Invocar Elemental Menor', 'nivel' => 4, 'escola' => 'Conjuração', 'tempo' => '1 minuto', 'alcance' => '27 metros', 'duracao' => 'Concentração, até 1 hora', 'componentes' => 'V, S, M', 'descricao' => 'Invoca um espírito elemental que assume a forma de uma besta, e luta ao seu lado enquanto durar a concentração.'],
            ['nome' => 'Adivinhação', 'nivel' => 4, 'escola' => 'Adivinhação', 'tempo' => '10 minutos', 'alcance' => 'Pessoal', 'duracao' => 'Instantânea', 'componentes' => 'V, S, M', 'descricao' => 'Recebe orientação de uma entidade sobre uma ação específica que planeja realizar nas próximas 7 dias.'],
            ['nome' => 'Banimento', 'nivel' => 4, 'escola' => 'Abjuração', 'tempo' => '1 ação', 'alcance' => '18 metros', 'duracao' => 'Concentração, até 1 minuto', 'componentes' => 'V, S, M', 'descricao' => 'Falha na salvaguarda de Carisma envia a criatura pra um bolso de dimensão demiplanar, isolando-a do combate.'],
            // Nível 5
            ['nome' => 'Parede de Pedra', 'nivel' => 5, 'escola' => 'Evocação', 'tempo' => '1 ação', 'alcance' => '36 metros', 'duracao' => 'Concentração, até 10 minutos', 'componentes' => 'V, S, M', 'descricao' => 'Cria uma parede de pedra não-mágica de até 10 painéis de 3x6 metros, com espessura de 15cm.'],
            ['nome' => 'Contágio', 'nivel' => 5, 'escola' => 'Necromancia', 'tempo' => '1 ação', 'alcance' => 'Toque', 'duracao' => '7 dias', 'componentes' => 'V, S', 'descricao' => 'Tenta infectar uma criatura com uma doença mágica virulenta ao acertar um ataque corpo a corpo.'],
            ['nome' => 'Dissonância Melódica', 'nivel' => 5, 'escola' => 'Encantamento', 'tempo' => '1 ação', 'alcance' => '18 metros', 'duracao' => 'Concentração, até 1 minuto', 'componentes' => 'V, M', 'descricao' => 'Cria um som dissonante que faz até quatro criaturas na área atacarem umas às outras.'],
            // Nível 6
            ['nome' => 'Palavra de Cura Verdadeira', 'nivel' => 6, 'escola' => 'Evocação', 'tempo' => '1 ação', 'alcance' => '18 metros', 'duracao' => 'Instantânea', 'componentes' => 'V', 'descricao' => 'Restaura uma quantidade grande de PV numa criatura visível e remove certas condições, sem provocar ataques de oportunidade.'],
            ['nome' => 'Globo de Invulnerabilidade', 'nivel' => 6, 'escola' => 'Abjuração', 'tempo' => '1 ação', 'alcance' => 'Pessoal (10 metros de raio)', 'duracao' => 'Concentração, até 1 minuto', 'componentes' => 'V, S, M', 'descricao' => 'Uma esfera imóvel de força mágica bloqueia magias de nível 5 ou menor de entrarem na área.'],
            ['nome' => 'Ira dos Deuses', 'nivel' => 6, 'escola' => 'Evocação', 'tempo' => '1 ação', 'alcance' => 'Pessoal (10 metros de raio)', 'duracao' => 'Concentração, até 1 minuto', 'componentes' => 'V, S', 'descricao' => 'Feixes de luz divina caem sobre criaturas numa área; falha na salvaguarda de Sabedoria causa 4d6 de dano radiante.'],
            // Nível 7
            ['nome' => 'Regenerar', 'nivel' => 7, 'escola' => 'Transmutação', 'tempo' => '1 minuto', 'alcance' => 'Toque', 'duracao' => '1 hora', 'componentes' => 'V, S, M', 'descricao' => 'Uma criatura tocada recupera 4d8 + 15 PV imediatamente, além de regenerar membros perdidos ao longo do tempo.'],
            ['nome' => 'Teleporte', 'nivel' => 7, 'escola' => 'Conjuração', 'tempo' => '1 ação', 'alcance' => '3 metros', 'duracao' => 'Instantânea', 'componentes' => 'V', 'descricao' => 'Transporta instantaneamente você e até oito criaturas dispostas pra um destino familiar, com precisão variável.'],
            // Nível 8
            ['nome' => 'Dominar Monstro', 'nivel' => 8, 'escola' => 'Encantamento', 'tempo' => '1 ação', 'alcance' => '18 metros', 'duracao' => 'Concentração, até 1 hora', 'componentes' => 'V, S', 'descricao' => 'Tenta dominar a mente de uma criatura visível, controlando suas ações se ela falhar na salvaguarda de Sabedoria.'],
            ['nome' => 'Antimagia', 'nivel' => 8, 'escola' => 'Abjuração', 'tempo' => '1 ação', 'alcance' => 'Pessoal (3 metros de raio)', 'duracao' => 'Concentração, até 1 hora', 'componentes' => 'V, S, M', 'descricao' => 'Uma esfera de silêncio mágico suprime magia dentro dela, incluindo magias, itens mágicos e criaturas invocadas.'],
            // Nível 9
            ['nome' => 'Metamorfose Verdadeira', 'nivel' => 9, 'escola' => 'Transmutação', 'tempo' => '1 ação', 'alcance' => '9 metros', 'duracao' => 'Concentração, até 1 hora', 'componentes' => 'V, S, M', 'descricao' => 'Transforma uma criatura, objeto ou você mesmo em uma nova forma, com mudanças que podem se tornar permanentes.'],
            ['nome' => 'Prisão', 'nivel' => 9, 'escola' => 'Abjuração', 'tempo' => '1 minuto', 'alcance' => '18 metros', 'duracao' => 'Até ser dissipada', 'componentes' => 'V, S, M', 'descricao' => 'Tenta prender uma criatura numa forma de encarceramento mágico permanente, se ela falhar numa salvaguarda de Sabedoria.'],
            ['nome' => 'Desejo', 'nivel' => 9, 'escola' => 'Conjuração', 'tempo' => '1 ação', 'alcance' => 'Pessoal', 'duracao' => 'Instantânea', 'componentes' => 'V', 'descricao' => 'A magia mais poderosa que um mortal pode conjurar; altera a realidade pra corresponder praticamente a qualquer desejo.'],
            ['nome' => 'Palavra de Poder: Matar', 'nivel' => 9, 'escola' => 'Encantamento', 'tempo' => '1 ação', 'alcance' => '18 metros', 'duracao' => 'Instantânea', 'componentes' => 'V', 'descricao' => 'Pronuncia uma palavra de poder capaz de matar instantaneamente uma criatura com 100 PV ou menos.'],
            ['nome' => 'Tempestade Vingativa', 'nivel' => 9, 'escola' => 'Conjuração', 'tempo' => '1 ação', 'alcance' => '1500 metros', 'duracao' => 'Concentração, até 1 minuto', 'componentes' => 'V, S', 'descricao' => 'Uma tempestade cataclísmica de vento, chuva, granizo e relâmpagos se forma numa área extensa e devasta o que estiver dentro.'],
        ];
    }
}
