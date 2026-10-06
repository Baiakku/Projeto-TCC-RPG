<?php

namespace App\Livewire\Jogador;

use App\Models\Campanha;
use App\Models\CampanhaJogador;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class CampanhasIndex extends Component
{
    public string $busca = '';
    public string $codigoConvite = '';
    public ?string $erroEntrar = null;

    protected function query()
    {
        $jogador = Auth::user()->jogador;

        $q = $jogador->campanhas()
            ->with(['mestre.user:id,name', 'sistema:id,nome'])
            ->withCount('sessoes')
            ->orderBy('campanhas.nome');

        if ($this->busca !== '') {
            $q->where('campanhas.nome', 'like', '%' . $this->busca . '%');
        }

        return $q;
    }

    public function entrar(): void
    {
        $this->erroEntrar = null;
        $codigo = trim($this->codigoConvite);

        if ($codigo === '') {
            $this->erroEntrar = 'Informe um código de convite.';
            return;
        }

        $campanha = Campanha::where('codigo', strtoupper($codigo))->first();

        if (! $campanha) {
            $this->erroEntrar = 'Código de convite inválido.';
            return;
        }

        $jogador = Auth::user()->jogador;

        if ($jogador->campanhas()->where('campanhas.id', $campanha->id)->exists()) {
            $this->erroEntrar = 'Você já faz parte dessa campanha.';
            return;
        }

        CampanhaJogador::create([
            'campanha_id' => $campanha->id,
            'jogador_id'  => $jogador->id,
        ]);

        $this->codigoConvite = '';
        session()->flash('success', "Você entrou em \"{$campanha->nome}\"!");
    }

    public function render()
    {
        return view('livewire.jogador.campanhas-index', [
            'campanhas' => $this->query()->get(),
        ]);
    }
}
