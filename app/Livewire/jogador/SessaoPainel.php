<?php

namespace App\Livewire\Jogador;

use App\Models\Campanha;
use App\Models\Sessao;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Component;

class SessaoPainel extends Component
{
    public Campanha $campanha;

    public function mount(Campanha $campanha): void
    {
        $this->autorizarParticipante($campanha);

        $this->campanha = $campanha;
    }

    /**
     * Vazio de propósito, mesmo raciocínio de MesaVirtualBoard::
     * onTokenMovido() -- só precisamos FORÇAR um novo render() pra pegar a
     * sessão aberta/status novo direto do banco, sem o jogador precisar
     * recarregar a página quando o mestre abre/inicia/encerra uma sessão
     * (ver App\Events\SessaoStatusAtualizado).
     */
    #[On('echo-private:campanha.{campanha.id},SessaoStatusAtualizado')]
    public function onSessaoStatusAtualizado(): void
    {
        //
    }

    protected function autorizarParticipante(Campanha $campanha): void
    {
        $jogador = Auth::user()->jogador;

        abort_unless(
            $jogador && $jogador->campanhas()->where('campanhas.id', $campanha->id)->exists(),
            403
        );
    }

    public function render()
    {
        // preparando fica de fora de propósito -- o jogador nem sabe que
        // existe até o mestre abrir. A presença é confirmada automaticamente
        // ao entrar na mesa (ver MesaVirtualBoard::confirmarPresenca()).
        $sessaoAberta = $this->campanha->sessoes()->abertas()->latest()->first();

        $historico = $this->campanha->sessoes()
            ->where('status', Sessao::STATUS_ENCERRADO)
            ->latest()
            ->take(5)
            ->get();

        return view('livewire.jogador.sessao-painel', compact('sessaoAberta', 'historico'));
    }
}
