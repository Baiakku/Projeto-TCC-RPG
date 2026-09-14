<?php

namespace App\Livewire\Criador;

use App\Models\Sistema;
use App\Support\ModelosDeConteudo;
use Livewire\Component;

/**
 * Picker de LAYOUTS pré-cadastrados (App\Support\ModelosDeConteudo) --
 * embutido em resources/views/criador/sistemas/edit.blade.php, só
 * quando o Sistema ainda não tem nenhum módulo (decisão do usuário: essa
 * oferta aparece "ao criar um Sistema novo", não como ação sempre
 * disponível depois). Cada categoria marcada cria só Módulo + Campo
 * (nenhum ModuloConteudo -- ver ModelosDeConteudo). Ver
 * docs/decisoes-estruturais.md.
 */
class ImportarConteudoModelo extends Component
{
    public Sistema $sistema;

    /** @var array<int, string> */
    public array $selecionados = [];

    public function importar(): void
    {
        if ($this->selecionados === []) {
            return;
        }

        $resultado = ModelosDeConteudo::importar($this->sistema, $this->selecionados);

        session()->flash('success', "{$resultado['modulos']} módulo(s) importado(s) com sucesso! Agora é só preencher com o seu próprio conteúdo.");

        $this->redirect(route('criador.sistemas.modulos.index', $this->sistema));
    }
}
