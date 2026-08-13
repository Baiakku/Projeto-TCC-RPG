{{-- resources/views/mestre/campanhas/index.blade.php --}}
{{-- Como fica a view APÓS a refatoração — só HTML puro, sem CSS ou JS inline --}}

@extends('layouts.app')

@section('title', 'Campanhas — RPG D20')

{{-- dados dos sistemas passados para o JS sem expor no HTML --}}
@push('scripts')
    @vite('resources/js/campanhas.js')
@endpush

@section('content')

{{-- breadcrumb via componente --}}
<x-breadcrumb :items="[
    ['label' => 'Painel',    'route' => 'mestre.painel'],
    ['label' => 'Campanhas', 'route' => null],
]" />

{{-- cabeçalho --}}
<div class="top-bar animate-in">
    <div>
        <h1 class="page-title">Minhas Campanhas</h1>
        <p class="page-sub">
            {{ $totalCampanhas }}
            {{ Str::plural('campanha', $totalCampanhas ) }}
            encontrada{{ $totalCampanhas != 1 ? 's' : '' }}
            @if(request('busca'))
                para "<strong>{{ request('busca') }}</strong>"
            @endif
        </p>
    </div>
    <a href="{{ route('mestre.campanhas.create') }}" class="btn-primary">
        <svg width="13" height="13" viewBox="0 0 13 13" fill="none" stroke="currentColor" stroke-width="1.8">
            <path d="M6.5 1v11M1 6.5h11"/>
        </svg>
        Nova Campanha
    </a>
</div>

{{-- alert de sucesso --}}
@if (session('success'))
    <div class="alert alert-success animate-in">{{ session('success') }}</div>
@endif

{{-- toolbar --}}
<div class="toolbar animate-in">
    <form method="GET" action="{{ route('mestre.campanhas.index') }}" class="search-wrap" id="search-form">
        <svg viewBox="0 0 14 14" fill="none" stroke="currentColor" stroke-width="1.5">
            <circle cx="6" cy="6" r="4"/><path d="M10 10l2.5 2.5" stroke-linecap="round"/>
        </svg>
        <input type="text" name="busca" class="search-input"
               placeholder="Buscar campanhas..."
               value="{{ request('busca') }}" autocomplete="off">
        @if(request('status'))
            <input type="hidden" name="status" value="{{ request('status') }}">
        @endif
    </form>

    <div class="filters">
        <a href="{{ route('mestre.campanhas.index', array_filter(['busca' => request('busca')])) }}"
           class="filter-btn {{ !request('status') ? 'active' : '' }}">Todas</a>
        <a href="{{ route('mestre.campanhas.index', array_filter(['status' => 'ativa',     'busca' => request('busca')])) }}"
           class="filter-btn f-ativa {{ request('status') == 'ativa' ? 'active' : '' }}">Ativas</a>
        <a href="{{ route('mestre.campanhas.index', array_filter(['status' => 'pausada',   'busca' => request('busca')])) }}"
           class="filter-btn f-pausada {{ request('status') == 'pausada' ? 'active' : '' }}">Pausadas</a>
        <a href="{{ route('mestre.campanhas.index', array_filter(['status' => 'encerrada', 'busca' => request('busca')])) }}"
           class="filter-btn f-encerrada {{ request('status') == 'encerrada' ? 'active' : '' }}">Encerradas</a>
    </div>
</div>

{{-- lista --}}
@if ($campanhas->isEmpty())
    <div class="empty-state animate-in">
        <div class="empty-icon">
            <svg viewBox="0 0 32 32" fill="none" stroke="#C0441A" stroke-width="1.4">
                <path d="M4 20V8l8-4 8 4v12"/><path d="M9 20v-6h5v6"/>
                <path d="M16 12v8l4 2 4-2v-8l-4-2-4 2z"/>
            </svg>
        </div>
        <div class="empty-title">
            {{ request('busca') || request('status') ? 'Nenhuma campanha encontrada' : 'Sua primeira aventura aguarda' }}
        </div>
        <p class="empty-sub">
            @if(request('busca'))
                Nenhuma campanha com esse nome. Tente outra busca.
            @elseif(request('status'))
                Nenhuma campanha com status "{{ request('status') }}".
            @else
                Crie sua primeira campanha e convide seus jogadores.
            @endif
        </p>
        <a href="{{ request('busca') || request('status') ? route('mestre.campanhas.index') : route('mestre.campanhas.create') }}"
           class="btn-primary" style="display:inline-flex">
            {{ request('busca') || request('status') ? 'Limpar filtros' : '+ Criar Primeira Campanha' }}
        </a>
    </div>

@else
    <div class="camp-grid animate-in">
        @foreach ($campanhas as $campanha)
            <div class="camp-card">
                <div class="camp-icon">
                    <svg viewBox="0 0 20 20" fill="none" stroke="#C0441A" stroke-width="1.4">
                        <path d="M3 17V6l7-3 7 3v11"/><path d="M8 17v-5h4v5"/>
                    </svg>
                </div>
                <div class="camp-info">
                    <a href="{{ route('mestre.campanhas.show', $campanha) }}" class="camp-nome">
                        {{ $campanha->nome }}
                    </a>
                    <div class="camp-meta">
                        <span class="camp-meta-item">
                            <svg viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="6" cy="6" r="4"/><path d="M4 8l1.5-4L8 7l1-2"/></svg>
                            {{ $campanha->sistema->nome }}
                        </span>
                        <span class="camp-meta-item">
                            <svg viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="5" cy="4" r="2"/><path d="M1 11c0-2.2 1.8-4 4-4"/><circle cx="9" cy="5" r="1.5"/><path d="M7 11c0-1.7 1-3 2-3"/></svg>
                            {{ $campanha->jogadores_count }} {{ Str::plural('jogador', $campanha->jogadores_count) }}
                        </span>
                        <span class="camp-meta-item">
                            <svg viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="6" cy="6" r="4"/><path d="M6 3.5v2.5l1.5 1.5"/></svg>
                            {{ $campanha->created_at->diffForHumans() }}
                        </span>
                    </div>
                </div>
                <span class="badge badge-{{ $campanha->status }}">
                    {{ ucfirst($campanha->status) }}
                </span>
                <div class="camp-actions">
                    <a href="{{ route('mestre.campanhas.show', $campanha) }}"
                       class="btn-icon btn-view" title="Ver">
                        <svg viewBox="0 0 13 13" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M1 6.5s2.2-4.5 5.5-4.5S12 6.5 12 6.5s-2.2 4.5-5.5 4.5S1 6.5 1 6.5z"/><circle cx="6.5" cy="6.5" r="1.8"/></svg>
                    </a>
                    <a href="{{ route('mestre.campanhas.edit', $campanha) }}"
                       class="btn-icon btn-edit" title="Editar">
                        <svg viewBox="0 0 13 13" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M8.5 2l2.5 2.5-7 7H1.5v-2.5l7-7z"/></svg>
                    </a>
                    <button class="btn-icon btn-del" title="Excluir"
                            onclick="confirmarExclusao({{ $campanha->id }}, '{{ addslashes($campanha->nome) }}')">
                        <svg viewBox="0 0 13 13" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M2 4h9M4.5 4V2.5h4V4M4 4l.7 6.5h3.6L9 4"/></svg>
                    </button>
                </div>
            </div>
        @endforeach
    </div>

    {{-- paginação --}}
@endif

{{-- modal de confirmação (componente reutilizável) --}}
<x-modal-confirm id="modal-del" title="Excluir Campanha" confirm-label="Sim, excluir">
    Tem certeza que deseja excluir <strong id="modal-nome-item"></strong>?<br><br>
    Esta ação removerá permanentemente todos os dados da campanha.
</x-modal-confirm>
@endsection