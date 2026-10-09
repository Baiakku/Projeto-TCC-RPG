<?php

namespace App\Livewire\Concerns;

use App\Events\DesenhoAtualizado;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;

/**
 * Régua de medição (linha/cone/círculo) e desenho livre. Ao contrário
 * de paredes/névoa/layout, estas ações NÃO são exclusivas do mestre --
 * tanto mestre quanto jogador podem desenhar a própria régua pra
 * conferir alcance de magia/habilidade (ver docs/decisoes-
 * estruturais.md). A geometria de "quantos tokens estão dentro da
 * área" roda inteiramente no cliente (Alpine); aqui só guarda/
 * retransmite a forma em unidades de mundo. Extraído de
 * App\Livewire\MesaVirtualBoard (ver docs/decisoes-estruturais.md,
 * 2026-10-09) -- faz parte da MESMA classe/instância (trait, não um
 * objeto à parte), só vive num arquivo próprio por assunto. Precisa de
 * `mesa()`/`autorizarMestre()` (classe principal) e `autorAtual()`
 * (GerenciaChatERolagens).
 */
trait GerenciaDesenhos
{
    /**
     * @return int id do desenho criado -- o Alpine usa esse retorno (via
     *             $wire.call(), que devolve uma Promise) pra saber qual
     *             registro apagar depois do timeout, no modo "some sozinho"
     *             (ver finalizarDesenhoForma() no blade).
     */
    public function criarDesenho(string $tipo, array $dados, bool $persistente): int
    {
        abort_unless(in_array($tipo, ['linha', 'cone', 'circulo', 'livre'], true), 422);

        $desenho = $this->mesa()->desenhos()->create([
            ...$this->autorAtual(),
            'tipo' => $tipo,
            'dados' => $this->validarDadosDesenho($tipo, $dados),
            'persistente' => $persistente,
        ]);

        $this->avisarDesenhoAtualizado();

        return $desenho->id;
    }

    /**
     * Só quem desenhou (comparando o usuário autenticado, não o papel --
     * um jogador não apaga o desenho de OUTRO jogador) ou o mestre da
     * campanha pode remover -- mesmo espírito de MesaToken::
     * podeSerMovidoPor(), só que comparando o user_id bruto em vez de um id
     * de jogador/mestre, porque autor_user_id é simétrico pros dois papéis
     * (ver App\Models\ChatMensagem, mesmo padrão de autoria).
     */
    public function removerDesenho(int $desenhoId): void
    {
        $desenho = $this->mesa()->desenhos()->findOrFail($desenhoId);

        abort_unless($desenho->autor_user_id === Auth::id() || $this->papel === 'mestre', 403);

        $desenho->delete();

        $this->avisarDesenhoAtualizado();
    }

    public function limparTodosDesenhos(): void
    {
        $this->autorizarMestre();

        $this->mesa()->desenhos()->delete();

        $this->avisarDesenhoAtualizado();
    }

    /**
     * Validação defensiva e leve -- este método é chamado por QUALQUER
     * jogador autenticado (não só mestre, ver criarDesenho() acima), então
     * não dá pra confiar cegamente no array vindo do cliente. Não precisa
     * ser exaustiva, só evitar NaN/infinito ou valores absurdos quebrando o
     * desenho pra todo mundo na mesa.
     */
    protected function validarDadosDesenho(string $tipo, array $dados): array
    {
        $numero = function (string $chave) use ($dados) {
            $valor = $dados[$chave] ?? null;

            abort_unless(is_numeric($valor), 422);

            $valor = (float) $valor;

            abort_unless(is_finite($valor) && abs($valor) <= 10000, 422);

            return $valor;
        };

        return match ($tipo) {
            'linha' => [
                'x1' => $numero('x1'), 'y1' => $numero('y1'),
                'x2' => $numero('x2'), 'y2' => $numero('y2'),
                'largura' => max(0.1, min(10, $numero('largura'))),
            ],
            'cone' => [
                'origemX' => $numero('origemX'), 'origemY' => $numero('origemY'),
                'alvoX' => $numero('alvoX'), 'alvoY' => $numero('alvoY'),
            ],
            'circulo' => [
                'origemX' => $numero('origemX'), 'origemY' => $numero('origemY'),
                'raio' => max(0.1, $numero('raio')),
            ],
            'livre' => [
                'pontos' => collect($dados['pontos'] ?? [])
                    ->take(300)
                    ->map(function ($ponto) {
                        abort_unless(is_array($ponto) && is_numeric($ponto['x'] ?? null) && is_numeric($ponto['y'] ?? null), 422);

                        return ['x' => (float) $ponto['x'], 'y' => (float) $ponto['y']];
                    })
                    ->values()
                    ->all(),
            ],
            default => abort(422),
        };
    }

    protected function avisarDesenhoAtualizado(): void
    {
        try {
            DesenhoAtualizado::dispatch($this->sessao->id);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    #[On('echo-private:mesa.{sessao.id},DesenhoAtualizado')]
    public function onDesenhoAtualizado(): void
    {
        // vazio de propósito -- mesma ideia do onParedeAtualizado().
    }
}
