<?php

use App\Models\Campanha;
use App\Models\Sessao;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

Broadcast::channel('mesa.{sessaoId}', function ($user, $sessaoId) {
    $sessao = Sessao::with('campanha')->find($sessaoId);

    if (! $sessao) {
        return false;
    }

    if ($user->mestre && $sessao->campanha->mestre_id === $user->mestre->id) {
        return true;
    }

    return $user->jogador && $user->jogador->campanhas()->where('campanhas.id', $sessao->campanha_id)->exists();
});

// Mesma regra de acesso de "mesa.{sessaoId}" acima, só que escopada pela
// CAMPANHA em vez da sessão -- usada por quem ainda não tem nenhuma sessão
// aberta pra assinar (App\Livewire\Jogador\SessaoPainel, na tela "Minha
// Campanha"). Ver App\Events\SessaoStatusAtualizado.
Broadcast::channel('campanha.{campanhaId}', function ($user, $campanhaId) {
    $campanha = Campanha::find($campanhaId);

    if (! $campanha) {
        return false;
    }

    if ($user->mestre && $campanha->mestre_id === $user->mestre->id) {
        return true;
    }

    return $user->jogador && $user->jogador->campanhas()->where('campanhas.id', $campanha->id)->exists();
});
