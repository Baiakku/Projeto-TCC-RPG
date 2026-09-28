<?php

namespace Database\Seeders;

use App\Models\Criador;
use App\Models\Modulo;
use App\Models\ModuloConteudo;
use App\Models\Sistema;
use Illuminate\Database\Seeder;

/**
 * Tabela de equipamento mundano do Krigers (armas, armaduras/escudos,
 * munições e poções) -- transcrita de um documento HTML enviado pelo
 * usuário (itens.html). Conteúdo, não estrutura: os campos novos que essa
 * tabela precisou (Preço/Mecânica/Detalhes) já foram criados em
 * KrigersSistemaSeeder::seedItens() -- mesma separação estrutura/conteúdo
 * já usada por KrigersClassesAdicionaisSeeder/DndClassesEMagiasSeeder.
 *
 * "Preço" preserva a notação original do documento em texto (ex: "5 PP",
 * "1 PO") -- o documento usa 2 moedas lado a lado ("-s" = prata, "-a" =
 * ouro) sem definir taxa de conversão entre elas, então forçar tudo num
 * Campo::TIPO_NUMERO exigiria inventar uma taxa que não existe na fonte.
 */
class KrigersItensSeeder extends Seeder
{
    public function seed(Sistema $sistema, Criador $criador, Modulo $itens): void
    {
        $c = $itens->campos->keyBy('nome');
        $tipo = $c['Tipo'];
        $raridade = $c['Raridade'];
        $preco = $c['Preço'];
        $mecanica = $c['Mecânica'];
        $detalhes = $c['Detalhes'];

        $arma = fn (string $precoStr, string $dano, string $caracteristicas, string $peso) => [
            $tipo->id => 'Arma',
            $raridade->id => 'Comum',
            $preco->id => $precoStr,
            $mecanica->id => $dano,
            $detalhes->id => $peso !== '-' ? "{$caracteristicas}. Peso: {$peso}." : $caracteristicas,
        ];

        $armadura = fn (string $precoStr, string $ca, string $propriedades) => [
            $tipo->id => 'Armadura',
            $raridade->id => 'Comum',
            $preco->id => $precoStr,
            $mecanica->id => "CA {$ca}",
            $detalhes->id => $propriedades,
        ];

        $municao = fn (string $precoStr, string $para) => [
            $tipo->id => 'Munição',
            $raridade->id => 'Comum',
            $preco->id => $precoStr,
            $detalhes->id => "Para: {$para}",
        ];

        $pocao = fn (string $precoStr, string $efeito) => [
            $tipo->id => 'Poção',
            $raridade->id => 'Comum',
            $preco->id => $precoStr,
            $mecanica->id => $efeito,
        ];

        // ── Armas corpo a corpo ──────────────────────────────────────────
        $this->item($itens, $criador, 'Adaga', $arma('5 PP', '1d4 cortante', 'Acuidade, Arremesso, Leve', '1 T'));
        $this->item($itens, $criador, 'Lâmina Retrátil', $arma('1 PO', '1d4 perfurante', 'Acuidade, Furtiva, Leve', '-'));
        $this->item($itens, $criador, 'Espada Curta', $arma('3 PO', '1d6 cortante', 'Acuidade, Leve', '2 T'));
        $this->item($itens, $criador, 'Espada Longa', $arma('5 PO', '1d8 cortante', 'Versátil (1d10)', '3 T'));
        $this->item($itens, $criador, 'Espada Grande', $arma('15 PO', '2d6 cortante', 'Duas Mãos, Pesada', '4 T'));
        $this->item($itens, $criador, 'Manoplas', $arma('2 PO', '1d6 concussão', 'Leve', '-'));
        $this->item($itens, $criador, 'Bordão/Cajado', $arma('2 PP', '1d4 concussão', 'Leve, Versátil (1d6)', '2 T'));
        $this->item($itens, $criador, 'Clava Grande', $arma('3 PP', '1d6 concussão', 'Versátil (1d8)', '3 T'));
        $this->item($itens, $criador, 'Mangual', $arma('3 PO', '1d8 concussão', 'Desarmante', '3 T'));
        $this->item($itens, $criador, 'Maça Estrela', $arma('6 PO', '1d10 concussão', 'Pesada', '3 T'));
        $this->item($itens, $criador, 'Martelo de Batalha', $arma('4 PO', '1d8 concussão', 'Versátil', '3 T'));
        $this->item($itens, $criador, 'Malho', $arma('8 PO', '2d6 concussão', 'Duas Mãos, Pesada', '-'));
        $this->item($itens, $criador, 'Machadinha', $arma('1 PO', '1d6 cortante', 'Arremesso, Leve', '2 T'));
        $this->item($itens, $criador, 'Machado de Combate', $arma('3 PO', '1d8 cortante', 'Versátil (1d10)', '-'));
        $this->item($itens, $criador, 'Machado Grande', $arma('7 PO', '1d12 cortante', 'Duas Mãos, Pesada', '4 T'));
        $this->item($itens, $criador, 'Lança', $arma('4 PP', '1d8 perfurante', 'Alcance (2q), Arremesso', '3 T'));
        $this->item($itens, $criador, 'Alabarda', $arma('8 PO', '1d10 cortante', 'Alcance (2q), Duas Mãos', '-'));
        $this->item($itens, $criador, 'Rapieira', $arma('6 PO', '1d8 perfurante', 'Acuidade', '3 T'));
        $this->item($itens, $criador, 'Chicote', $arma('1 PO', '1d6 cortante', 'Acuidade, Alcance (5q), Desarmante, Leve', '-'));
        $this->item($itens, $criador, 'Tridente', $arma('7 PO', '1d8 perfurante', 'Desarmante', '-'));
        $this->item($itens, $criador, 'Lança de Montaria', $arma('12 PO', '1d12 perfurante', 'Alcance (3q), Duas Mãos, Especial, Pesada', '-'));

        // ── Armas à distância ────────────────────────────────────────────
        $this->item($itens, $criador, 'Funda', $arma('5 PP', '1d4 concussão', 'Distância Curta, Duas Mãos, Leve', '1 T'));
        $this->item($itens, $criador, 'Arco Curto', $arma('5 PO', '1d6 perfurante', 'Distância Média, Duas Mãos', '2 T'));
        $this->item($itens, $criador, 'Arco Longo', $arma('15 PO', '1d8 perfurante', 'Distância Longa, Duas Mãos', '4 T'));
        $this->item($itens, $criador, 'Besta', $arma('10 PO', '1d8 perfurante', 'Distância Longa, Duas Mãos, Leve', '3 T'));
        $this->item($itens, $criador, 'Besta Grande', $arma('20 PO', '1d10 perfurante', 'Distância Longa, Duas Mãos', '4 T'));
        $this->item($itens, $criador, 'Besta de Mão', $arma('12 PO', '1d6 perfurante', 'Distância Média, Furtiva, Leve', '2 T'));
        $this->item($itens, $criador, 'Pistola de Mão', $arma('20 PO', '2d4 perfurante', 'Distância Média, Falha (1), Leve, Recarga (10)', '2 T'));
        $this->item($itens, $criador, 'Revolver', $arma('35 PO', '2d6 perfurante', 'Distância Média, Falha (2), Leve, Recarga (6)', '-'));
        $this->item($itens, $criador, 'Tec Tec', $arma('60 PO', '3d4 perfurante', 'Distância Média, Falha (1), Leve, Recarga (10)', '-'));
        $this->item($itens, $criador, 'Escopeta', $arma('50 PO', '1d8-3d8 perfurante', 'Distância Curta, Duas Mãos, Especial, Falha (2), Recarga (4)', '-'));
        $this->item($itens, $criador, 'Rifle', $arma('50 PO', '2d8 perfurante', 'Distância Extensa, Duas Mãos, Falha (2), Recarga (5)', '4 T'));
        $this->item($itens, $criador, 'Canhão Pequeno', $arma('85 PO', '2d10 perfurante', 'Distância Média, Duas Mãos, Especial, Falha (3), Pesada, Recarga (3)', '-'));
        $this->item($itens, $criador, 'Notícias Ruins', $arma('115 PO', '2d12 perfurante', 'Distância Extensa, Duas Mãos, Falha (3), Pesada, Recarga (5)', '-'));

        // ── Armaduras leves ──────────────────────────────────────────────
        $this->item($itens, $criador, 'Acolchoada', $armadura('2 PO', '11 + Agilidade', '-'));
        $this->item($itens, $criador, 'Armadura de Couro', $armadura('4 PO', '11 + Agilidade', '-'));
        $this->item($itens, $criador, 'Couro Reforçado', $armadura('12 PO', '12 + Agilidade', '-'));

        // ── Armaduras médias ─────────────────────────────────────────────
        $this->item($itens, $criador, 'Armadura de Peles', $armadura('8 PO', '12 + Agilidade (máx. +2)', '-'));
        $this->item($itens, $criador, 'Brunea', $armadura('24 PO', '13 + Agilidade (máx. +2)', 'Força 1, Desvantagem em Furtividade'));
        $this->item($itens, $criador, 'Camisa de Malha', $armadura('40 PO', '13 + Agilidade (máx. +2)', 'Força 1'));
        $this->item($itens, $criador, 'Peitoral', $armadura('55 PO', '14 + Agilidade (máx. +2)', 'Força 1'));
        $this->item($itens, $criador, 'Meia Armadura', $armadura('85 PO', '15 + Agilidade (máx. +2)', 'Força 1, Desvantagem em Furtividade'));

        // ── Armaduras pesadas ────────────────────────────────────────────
        $this->item($itens, $criador, 'Armadura de Anéis', $armadura('35 PO', '14', 'Força 2, Deslocamento -1, Desvantagem em Furtividade'));
        $this->item($itens, $criador, 'Cota de Malha', $armadura('60 PO', '16', 'Força 2, Deslocamento -1, Desvantagem em Furtividade'));
        $this->item($itens, $criador, 'Armadura de Talas', $armadura('110 PO', '17', 'Força 2, Deslocamento -1, Desvantagem em Furtividade'));
        $this->item($itens, $criador, 'Armadura Completa de Placas', $armadura('220 PO', '18', 'Força 3, Deslocamento -1, Desvantagem em Furtividade'));

        // ── Escudos ──────────────────────────────────────────────────────
        $this->item($itens, $criador, 'Escudo de Braço', $armadura('35 PO', '+1 (não usa a mão)', '-'));
        $this->item($itens, $criador, 'Escudo', $armadura('4 PO', '+2 (usa 1 mão)', '-'));
        $this->item($itens, $criador, 'Escudo Reforçado', $armadura('20 PO', '+3 (usa 1 mão)', 'Força 2'));

        // ── Munições ─────────────────────────────────────────────────────
        $this->item($itens, $criador, 'Flecha', $municao('10/5 PP', 'Arcos'));
        $this->item($itens, $criador, 'Setas', $municao('10/5 PP', 'Bestas'));
        $this->item($itens, $criador, 'Balas de Pólvora', $municao('10/2 PO', 'Armas de Fogo'));

        // ── Poções ───────────────────────────────────────────────────────
        $this->item($itens, $criador, 'Poção de Cura', $pocao('15 PO', 'Recupera 2d4+2 Pontos de Vida'));
        $this->item($itens, $criador, 'Poção de Mana', $pocao('25 PO', 'Recupera 1d4+1 Pontos de Mana'));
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
}
