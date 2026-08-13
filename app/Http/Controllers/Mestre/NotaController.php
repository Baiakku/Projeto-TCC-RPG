<?php

namespace App\Http\Controllers\Mestre;

use App\Http\Controllers\Controller;

class NotaController extends Controller
{
    public function index()
    {
        // Igual ao index de campanhas: esse método só entrega a "casca" da
        // página. Busca, criação, edição, exclusão -- tudo isso é responsabilidade
        // do <livewire:mestre.notas-index /> embutido na view.
        return view('mestre.notas.index');
    }
}