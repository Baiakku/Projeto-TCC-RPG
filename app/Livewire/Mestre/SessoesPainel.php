<?php

namespace App\Livewire\Mestre;

use App\Models\Campanha;
use App\Models\Sessao;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class SessoesPainel extends Component
{
    public Campanha $campanha;

    public function mount(Campanha $campanha): void
    {
        $this->autorizarMestre($campanha);

        $this->campanha = $campanha;
    }

    protected function autorizarMestre(Campanha $campanha): void
    {
        abort_if($campanha->mestre_id !== Auth::user()->mestre?->id, 403);
    }

    /**
     * Cria a sessão já em "preparando" -- os jogadores não veem nem sabem
     * que ela existe até o mestre clicar em "Abrir para Jogadores" lá na
     * mesa. Só uma sessão ativa (preparando/aguardando/em_andamento) por vez.
     * Manda o mestre direto pra mesa, já que é lá que se prepara/gerencia
     * a sessão -- esse painel só lista o histórico.
     */
    public function prepararSessao()
    {
        $this->autorizarMestre($this->campanha);

        if ($this->campanha->sessoes()->ativasParaMestre()->exists()) {
            return;
        }

        $numero = $this->campanha->sessoes()->count() + 1;

        $sessao = $this->campanha->sessoes()->create([
            'nome'   => "Sessão {$numero}",
            'status' => Sessao::STATUS_PREPARANDO,
        ]);

        return redirect()->route('mestre.campanhas.sessoes.mesa', [$this->campanha, $sessao]);
    }

    public function render()
    {
        $sessoes = $this->campanha->sessoes()
            ->with('participantes.jogador.user:id,name')
            ->latest()
            ->take(8)
            ->get();

        return view('livewire.mestre.sessoes-painel', [
            'sessoes' => $sessoes,
            'sessaoAtiva' => $sessoes->first(fn ($s) => $s->status !== Sessao::STATUS_ENCERRADO),
        ]);
    }
}
