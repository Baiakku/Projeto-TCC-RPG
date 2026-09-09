<?php

namespace App\Livewire\Jogador;

use App\Models\Campanha;
use App\Models\CampanhaJogador;
use App\Models\Sessao;
use App\Models\SessaoJogador;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class SessaoPainel extends Component
{
    public Campanha $campanha;

    public function mount(Campanha $campanha): void
    {
        $this->autorizarParticipante($campanha);

        $this->campanha = $campanha;
    }

    protected function autorizarParticipante(Campanha $campanha): void
    {
        $jogador = Auth::user()->jogador;

        abort_unless(
            $jogador && $jogador->campanhas()->where('campanhas.id', $campanha->id)->exists(),
            403
        );
    }

    /**
     * Confirma presença na sessão aberta -- usa a ficha já vinculada à
     * campanha (se houver; criação de fichas ainda não existe no app).
     * Clicar de novo não duplica (firstOrCreate na chave sessão+jogador).
     */
    public function entrarNaSessao(int $sessaoId): void
    {
        $this->autorizarParticipante($this->campanha);

        $jogador = Auth::user()->jogador;

        $sessao = $this->campanha->sessoes()->abertas()->findOrFail($sessaoId);

        $vinculo = CampanhaJogador::where('campanha_id', $this->campanha->id)
            ->where('jogador_id', $jogador->id)
            ->first();

        SessaoJogador::firstOrCreate(
            ['sessao_id' => $sessao->id, 'jogador_id' => $jogador->id],
            ['ficha_id' => $vinculo?->ficha_id, 'presente' => true]
        );
    }

    public function render()
    {
        $jogador = Auth::user()->jogador;

        $sessaoAberta = $this->campanha->sessoes()->abertas()->latest()->first();

        $jaConfirmou = $sessaoAberta
            ? SessaoJogador::where('sessao_id', $sessaoAberta->id)->where('jogador_id', $jogador->id)->exists()
            : false;

        $historico = $this->campanha->sessoes()
            ->where('status', Sessao::STATUS_ENCERRADO)
            ->latest()
            ->take(5)
            ->get();

        return view('livewire.jogador.sessao-painel', compact('sessaoAberta', 'jaConfirmou', 'historico'));
    }
}
