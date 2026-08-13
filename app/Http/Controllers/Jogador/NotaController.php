<?php

namespace App\Http\Controllers\Jogador;

use App\Http\Controllers\Controller;

class NotaController extends Controller
{
    public function index()
    {
        return view('jogador.notas.index');
    }
}
