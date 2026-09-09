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
     * Abre uma sessão nova, no estado "aguardando" -- os jogadores já
     * conseguem ver e confirmar presença antes do mestre efetivamente
     * começar a jogar. Só uma sessão aberta por vez por campanha.
     */
    public function abrirSessao(): void
    {
        $this->autorizarMestre($this->campanha);

        if ($this->campanha->sessoes()->abertas()->exists()) {
            return;
        }

        $numero = $this->campanha->sessoes()->count() + 1;

        $this->campanha->sessoes()->create([
            'nome'   => "Sessão {$numero}",
            'status' => Sessao::STATUS_AGUARDANDO,
        ]);
    }

    public function iniciarSessao(int $id): void
    {
        $this->autorizarMestre($this->campanha);

        $sessao = $this->campanha->sessoes()->where('status', Sessao::STATUS_AGUARDANDO)->findOrFail($id);

        $sessao->update([
            'status'     => Sessao::STATUS_EM_ANDAMENTO,
            'comecou_em' => now(),
        ]);
    }

    public function encerrarSessao(int $id): void
    {
        $this->autorizarMestre($this->campanha);

        $sessao = $this->campanha->sessoes()->abertas()->findOrFail($id);

        $sessao->update(['status' => Sessao::STATUS_ENCERRADO]);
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
            'temSessaoAberta' => $this->campanha->sessoes()->abertas()->exists(),
        ]);
    }
}
