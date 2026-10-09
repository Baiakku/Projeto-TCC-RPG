<?php

namespace App\Livewire\Concerns;

use App\Events\FogAtualizada;
use App\Models\MesaFogCelula;
use App\Models\MesaFogGrupo;
use App\Models\MesaFogGrupoCelula;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\On;

/**
 * Névoa de guerra -- revelar/ocultar célula a célula, em retângulo, ou em
 * grupos nomeados salvos ("Casa", "Sala de estar"). O algoritmo de
 * visibilidade em si (quem enxerga o quê, linha de visão através de
 * paredes) fica em App\Support\LinhaDeVisao -- aqui é só a edição manual
 * do mestre. Extraído de App\Livewire\MesaVirtualBoard (ver docs/
 * decisoes-estruturais.md, 2026-10-09) -- faz parte da MESMA classe/
 * instância (trait, não um objeto à parte), só vive num arquivo próprio
 * por assunto. Precisa de `mesa()`/`autorizarMestre()`/
 * `fecharPaineisLaterais()`, que continuam na classe principal.
 */
trait GerenciaNevoaDeGuerra
{
    public bool $editandoFog = false;
    public string $fogPincel = 'revelar'; // 'revelar' | 'ocultar' | 'selecionar'

    /**
     * Clicar no ícone de novo com o painel já aberto FECHA ele (toggle) --
     * mesmo padrão em todo iniciarXxx() que abre painel lateral, ver
     * GerenciaLayoutDaMesa::iniciarEdicaoLayout().
     */
    public function iniciarEdicaoFog(): void
    {
        $this->autorizarMestre();
        $jaAberto = $this->editandoFog;
        $this->fecharPaineisLaterais();
        $this->editandoFog = ! $jaAberto;
    }

    /**
     * Liga/desliga a névoa pra essa mesa. Desligada, todo mundo vê tudo
     * normalmente (comportamento de sempre); ligada, os jogadores só veem o
     * que já foi revelado -- o mestre continua vendo tudo, só que com a
     * névoa esmaecida por cima pra saber o que ainda tá escondido.
     */
    public function alternarFog(): void
    {
        $this->autorizarMestre();

        $mesa = $this->mesa();
        $mesa->update(['fog_ativo' => ! $mesa->fog_ativo]);

        $this->avisarFogAtualizada();
    }

    /**
     * Revela ou oculta 1 célula (1 unidade de mundo -- sempre um quadrado
     * desse tamanho, independente do grid_tipo escolhido pro tabuleiro).
     * Qual das duas coisas faz depende do pincel atual ($fogPincel) -- o
     * terceiro modo ("selecionar") nunca chama isso, ele só acumula células
     * do lado do cliente (ver iniciarPinturaFog()/pintarFogNaPosicao() no
     * blade) até o mestre salvar como grupo.
     */
    public function pintarCelulaFog(int $celX, int $celY): void
    {
        $this->autorizarMestre();

        $mesa = $this->mesa();

        if ($this->fogPincel === 'ocultar') {
            MesaFogCelula::where('mesa_id', $mesa->id)
                ->where('cel_x', $celX)
                ->where('cel_y', $celY)
                ->delete();
        } else {
            MesaFogCelula::firstOrCreate(['mesa_id' => $mesa->id, 'cel_x' => $celX, 'cel_y' => $celY]);
        }

        $this->avisarFogAtualizada();
    }

    /**
     * Pincéis "ocultar" e "revelar" com arraste-retângulo: o mestre arrasta
     * um retângulo do ponto inicial até o ponto atual (ver
     * iniciarRetanguloFog()/atualizarRetanguloFog() no blade) e cada célula
     * ali dentro passa a refletir o pincel ATUAL ao soltar -- 'ocultar'
     * esconde todas, qualquer outro pincel ('revelar') revela todas.
     *
     * Antes, este método sempre INVERTIA cada célula (já revelada virava
     * oculta e vice-versa) não importa qual pincel estivesse ativo. Isso
     * confundia o mestre: com um retângulo cobrindo uma mistura de células
     * já reveladas e já ocultas, o resultado do "Ocultar" dependia do estado
     * anterior de cada célula individual, não do botão escolhido -- parte da
     * área que devia sumir continuava visível, e vice-versa. Como a tela só
     * tem duas opções (Revelar / Ocultar), o esperado é que a área
     * selecionada sempre termine no estado do pincel escolhido, sem exceção.
     */
    public function aplicarRetanguloFog(int $x1, int $y1, int $x2, int $y2): void
    {
        $this->autorizarMestre();

        $mesa = $this->mesa();

        $minX = min($x1, $x2);
        $maxX = max($x1, $x2);
        $minY = min($y1, $y2);
        $maxY = max($y1, $y2);

        // limite de segurança -- um retângulo gigantesco não pode virar
        // milhares de queries numa única requisição.
        abort_if(($maxX - $minX + 1) * ($maxY - $minY + 1) > 10000, 422, 'Área selecionada grande demais.');

        if ($this->fogPincel === 'ocultar') {
            MesaFogCelula::where('mesa_id', $mesa->id)
                ->whereBetween('cel_x', [$minX, $maxX])
                ->whereBetween('cel_y', [$minY, $maxY])
                ->delete();

            $this->avisarFogAtualizada();

            return;
        }

        // 'revelar' -- só insere as células que ainda não existem (a coluna
        // tem unique(mesa_id, cel_x, cel_y); inserir de novo uma célula já
        // revelada estouraria a constraint).
        $existentes = MesaFogCelula::where('mesa_id', $mesa->id)
            ->whereBetween('cel_x', [$minX, $maxX])
            ->whereBetween('cel_y', [$minY, $maxY])
            ->get(['cel_x', 'cel_y'])
            ->map(fn ($c) => $c->cel_x.'_'.$c->cel_y)
            ->flip();

        $novasLinhas = [];

        for ($x = $minX; $x <= $maxX; $x++) {
            for ($y = $minY; $y <= $maxY; $y++) {
                if (! $existentes->has($x.'_'.$y)) {
                    $novasLinhas[] = ['mesa_id' => $mesa->id, 'cel_x' => $x, 'cel_y' => $y];
                }
            }
        }

        if ($novasLinhas !== []) {
            MesaFogCelula::insert($novasLinhas);
        }

        $this->avisarFogAtualizada();
    }

    /**
     * Apaga todas as áreas já reveladas de uma vez -- a mesa é infinita, não
     * tem como "revelar tudo" (não existe um "tudo" numa grade sem fim), mas
     * "esconder tudo de novo" é só apagar as células já reveladas.
     */
    public function ocultarTudoFog(): void
    {
        $this->autorizarMestre();

        MesaFogCelula::where('mesa_id', $this->mesa()->id)->delete();

        $this->avisarFogAtualizada();
    }

    /**
     * Salva a seleção atual (montada do lado do cliente, célula por célula,
     * enquanto o pincel "selecionar" está ativo) como um grupo nomeado --
     * ex: "Casa", "Sala de estar". Não mexe no estado revelado/oculto de
     * nenhuma célula, só guarda a FORMA pra poder revelar/ocultar tudo de
     * uma vez depois (ver alternarGrupoFog()).
     *
     * $celulas chega do JS como uma lista de pares [x, y].
     */
    public function criarGrupoFog(string $nome, array $celulas): void
    {
        $this->autorizarMestre();

        $nome = trim($nome);

        if ($nome === '' || empty($celulas)) {
            return;
        }

        // mesmo teto de aplicarRetanguloFog() -- $celulas vem do cliente sem
        // limite nenhum; sem essa trava, uma seleção grande demais (bug no
        // JS ou requisição adulterada) faria um insert em massa desnecessário.
        abort_if(count($celulas) > 10000, 422, 'Grupo grande demais.');

        $grupo = MesaFogGrupo::create([
            'mesa_id' => $this->mesa()->id,
            'nome' => mb_substr($nome, 0, 80),
        ]);

        $linhas = [];
        foreach ($celulas as $par) {
            if (! is_array($par) || count($par) !== 2) {
                continue;
            }

            $linhas[] = [
                'grupo_id' => $grupo->id,
                'cel_x' => (int) $par[0],
                'cel_y' => (int) $par[1],
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        if ($linhas !== []) {
            MesaFogGrupoCelula::insert($linhas);
        }
    }

    /**
     * Revela ($revelar = true) ou oculta ($revelar = false) TODAS as
     * células de um grupo salvo de uma vez -- é o "revelar o cômodo inteiro
     * com um clique" que o mestre pediu, em vez de pintar célula por
     * célula toda sessão.
     */
    public function alternarGrupoFog(int $grupoId, bool $revelar): void
    {
        $this->autorizarMestre();

        $mesa = $this->mesa();
        $grupo = MesaFogGrupo::where('mesa_id', $mesa->id)->findOrFail($grupoId);

        // 1 transação só pro grupo inteiro -- em vez de 1 lock de escrita
        // por célula (grupo grande = muitas idas e vindas disputando o
        // mesmo arquivo SQLite com outros jogadores conectados na mesma
        // mesa), o SQLite só precisa segurar o lock uma vez.
        DB::transaction(function () use ($grupo, $mesa, $revelar) {
            foreach ($grupo->celulas as $celula) {
                if ($revelar) {
                    MesaFogCelula::firstOrCreate([
                        'mesa_id' => $mesa->id, 'cel_x' => $celula->cel_x, 'cel_y' => $celula->cel_y,
                    ]);
                } else {
                    MesaFogCelula::where('mesa_id', $mesa->id)
                        ->where('cel_x', $celula->cel_x)
                        ->where('cel_y', $celula->cel_y)
                        ->delete();
                }
            }
        });

        $this->avisarFogAtualizada();
    }

    /**
     * Apaga só o atalho nomeado -- as células continuam com o estado atual
     * (reveladas ou não), isso aqui não esconde nem revela nada, só some
     * com o grupo da lista.
     */
    public function excluirGrupoFog(int $grupoId): void
    {
        $this->autorizarMestre();

        MesaFogGrupo::where('mesa_id', $this->mesa()->id)->where('id', $grupoId)->delete();
    }

    protected function avisarFogAtualizada(): void
    {
        try {
            FogAtualizada::dispatch($this->sessao->id);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    #[On('echo-private:mesa.{sessao.id},FogAtualizada')]
    public function onFogAtualizada(): void
    {
        // mesma ideia do onTokenMovido() -- só precisa disparar um novo
        // render(), que busca o estado da névoa de novo direto do banco.
    }
}
