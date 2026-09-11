<?php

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
