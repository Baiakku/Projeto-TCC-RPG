<?php

namespace App\Livewire\Concerns;

use App\Models\MesaToken;
use App\Models\MesaVirtual;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Configuração da mesa em si -- tipo de grade (quadrada/hexagonal/sem
 * grade), limite de tamanho (em células), e imagem de fundo do mapa.
 * Extraído de App\Livewire\MesaVirtualBoard (ver docs/decisoes-
 * estruturais.md, 2026-10-09) -- faz parte da MESMA classe/instância
 * (trait, não um objeto à parte), só vive num arquivo próprio por
 * assunto. Precisa de `mesa()`/`autorizarMestre()`/
 * `fecharPaineisLaterais()` (classe principal) e `removerToken()`
 * (GerenciaTokens, reaproveitado por `excluirTokensForaDoLimite()`).
 */
trait GerenciaLayoutDaMesa
{
    public bool $editandoLayout = false;
    public string $layoutTipo = MesaVirtual::GRID_SEM_GRID;
    // limite opcional de tamanho do mapa (em células) -- null = sem
    // limite (padrão, mesa infinita). Com largura/altura definidos,
    // App\Models\MesaVirtual::clampDentroDoLimite() passa a valer de
    // verdade pra criar/mover/redimensionar token (ver GerenciaTokens);
    // a câmera continua livre pra navegar além do contorno, só não tem
    // pra onde arrastar um token até lá. Ver docs/decisoes-estruturais.md.
    public ?int $layoutLargura = null;
    public ?int $layoutAltura = null;

    public $novaImagemFundo = null;

    // Tokens que ficariam fora do limite que o mestre está TENTANDO
    // salvar agora (preenchido por salvarLayout() quando bloqueia o
    // salvamento por causa disso) -- ids, não o objeto inteiro, só pra
    // reconsultar fresco nas 3 opções de resolução abaixo.
    public array $tokensForaDoLimiteIds = [];

    // ── layout da mesa (grade quadrada, hexagonal ou livre) ─────────────────

    /**
     * Clicar no ícone de novo com o painel já aberto FECHA ele (toggle),
     * em vez de só continuar aberto -- mesmo espírito de
     * fecharPaineisLaterais() abaixo, só que aplicado ao PRÓPRIO painel
     * clicado. Guarda o estado ANTES de fechar tudo (fecharPaineisLaterais()
     * também zera editandoLayout), senão a negação ficaria sempre
     * invertendo a partir de false.
     */
    public function iniciarEdicaoLayout(): void
    {
        $this->autorizarMestre();
        $jaAberto = $this->editandoLayout;
        $this->fecharPaineisLaterais();
        $this->editandoLayout = ! $jaAberto;
    }

    public function cancelarEdicaoLayout(): void
    {
        $this->editandoLayout = false;
        $this->tokensForaDoLimiteIds = [];
    }

    /**
     * Se o limite que o mestre está tentando salvar deixaria algum token
     * de fora, BLOQUEIA o salvamento e preenche $tokensForaDoLimiteIds
     * (o blade mostra o aviso com as 3 opções de resolução) em vez de
     * aplicar -- nunca encolhe a mesa silenciosamente "perdendo" um
     * token que ficaria fora de alcance de quem o controla.
     */
    public function salvarLayout(): void
    {
        $this->autorizarMestre();

        abort_unless(in_array($this->layoutTipo, [
            MesaVirtual::GRID_SEM_GRID, MesaVirtual::GRID_QUADRADO, MesaVirtual::GRID_HEXAGONAL,
        ], true), 422);

        $novaLargura = $this->layoutLargura && $this->layoutLargura > 0 ? $this->layoutLargura : null;
        $novaAltura = $this->layoutAltura && $this->layoutAltura > 0 ? $this->layoutAltura : null;

        $mesa = $this->mesa();

        $foraDoLimite = $this->tokensForaDoNovoLimite($mesa, $novaLargura, $novaAltura);

        if ($foraDoLimite->isNotEmpty()) {
            $this->tokensForaDoLimiteIds = $foraDoLimite->pluck('id')->all();

            return;
        }

        $this->tokensForaDoLimiteIds = [];

        $mesa->update([
            'grid_tipo' => $this->layoutTipo,
            'largura' => $novaLargura,
            'altura' => $novaAltura,
        ]);

        // reencaixa os tokens que já existem na grade nova, senão eles
        // ficam soltos numa posição que não corresponde a nenhuma célula.
        $mesa->refresh();

        foreach ($mesa->tokens as $token) {
            $celula = $mesa->celulaMaisProxima((float) $token->pos_x, (float) $token->pos_y, $token->tamanho);
            $token->update(['pos_x' => $celula['x'], 'pos_y' => $celula['y']]);
        }

        $this->editandoLayout = false;
    }

    /**
     * Tokens que ficariam fora de um limite largura/altura ainda não
     * salvo (os valores que o mestre está tentando aplicar agora) --
     * testa o footprint INTEIRO do token (centro +/- metade do tamanho,
     * ver MesaVirtual::dentroDoLimite()), não só o ponto central, senão
     * um token grande encostando na borda contaria como "dentro" mesmo
     * com metade dele pra fora. Sem limite nenhum sendo definido (os
     * dois null), devolve vazio sem nem tocar o banco.
     */
    protected function tokensForaDoNovoLimite(MesaVirtual $mesa, ?int $novaLargura, ?int $novaAltura): Collection
    {
        if ($novaLargura === null && $novaAltura === null) {
            return collect();
        }

        $mesaComLimiteNovo = (clone $mesa)->fill(['largura' => $novaLargura, 'altura' => $novaAltura]);

        return $mesa->tokens->reject(
            fn (MesaToken $t) => $mesaComLimiteNovo->dentroDoLimite((float) $t->pos_x, (float) $t->pos_y, $t->tamanho)
        )->values();
    }

    /**
     * Opção "Mover manualmente" do aviso -- só descarta o aviso, sem
     * salvar nada. O painel continua aberto e a mesa continua clicável
     * por trás dele (ver docs/decisoes-estruturais.md), então o mestre
     * arrasta os tokens indicados pra dentro da área antes de clicar em
     * "Salvar" de novo.
     */
    public function dispensarAvisoLimiteTokens(): void
    {
        $this->autorizarMestre();

        $this->tokensForaDoLimiteIds = [];
    }

    /**
     * Opção "Mover pra borda mais próxima" -- empurra cada token fora do
     * novo limite pra posição válida mais próxima de onde ele já estava
     * (mesmo clampDentroDoLimite() que criar/mover/redimensionar token
     * já usa, ver GerenciaTokens) e tenta salvar de novo -- agora que
     * ninguém mais fica de fora, salvarLayout() aplica normalmente.
     */
    public function moverTokensParaBorda(): void
    {
        $this->autorizarMestre();

        $mesa = $this->mesa();
        $novaLargura = $this->layoutLargura && $this->layoutLargura > 0 ? $this->layoutLargura : null;
        $novaAltura = $this->layoutAltura && $this->layoutAltura > 0 ? $this->layoutAltura : null;

        $mesaComLimiteNovo = (clone $mesa)->fill(['largura' => $novaLargura, 'altura' => $novaAltura]);

        $tokens = MesaToken::where('mesa_id', $mesa->id)->whereIn('id', $this->tokensForaDoLimiteIds)->get();

        foreach ($tokens as $token) {
            $celula = $mesaComLimiteNovo->clampDentroDoLimite((float) $token->pos_x, (float) $token->pos_y, $token->tamanho);
            $token->update(['pos_x' => $celula['x'], 'pos_y' => $celula['y']]);
        }

        $this->salvarLayout();
    }

    /**
     * Opção "Excluir os tokens de fora" -- reaproveita removerToken()
     * (GerenciaTokens) token por token, herdando de graça os mesmos
     * cuidados que ele já tem (passar a vez se for quem está no turno,
     * apagar imagem do disco), depois tenta salvar de novo.
     */
    public function excluirTokensForaDoLimite(): void
    {
        $this->autorizarMestre();

        foreach ($this->tokensForaDoLimiteIds as $tokenId) {
            $this->removerToken($tokenId);
        }

        $this->salvarLayout();
    }

    /**
     * Retorna a calibração nova (largura/altura/offsetX/offsetY) pro
     * Alpine sincronizar `fundoLargura`/`fundoAltura`/`fundoOffsetX`/
     * `fundoOffsetY` direto, sem precisar adivinhar os mesmos números
     * calculados aqui (ver o botão "Enviar"/"Enviar fundo" no blade) --
     * mesmo motivo de LayoutEditor::criarParede() devolver a parede
     * criada em vez de só `void`.
     *
     * @return array{largura:float,altura:float,offsetX:float,offsetY:float}
     */
    public function salvarImagemFundo(): array
    {
        $this->autorizarMestre();

        $this->validate([
            'novaImagemFundo' => 'required|image|max:5120',
        ]);

        $mesa = $this->mesa();

        // apaga a imagem antiga do disco pra não acumular arquivo órfão
        // toda vez que o mestre troca o mapa da mesa.
        if ($mesa->imagem_fundo) {
            Storage::disk('public')->delete($mesa->imagem_fundo);
        }

        // chute inicial de tamanho (em células): 10 de largura, altura
        // pela proporção natural do arquivo -- o mestre ajusta depois
        // arrastando as alças (ver estiloImagemFundo() no blade). Lido
        // ANTES do ->store() só por segurança (não depende de o arquivo
        // ainda estar no caminho temporário depois de mover).
        $dimensoes = @getimagesize($this->novaImagemFundo->getRealPath());
        $largura = 10.0;
        $altura = ($dimensoes && $dimensoes[0] > 0) ? $largura * ($dimensoes[1] / $dimensoes[0]) : 10.0;

        // offsetX/Y negativos (metade da largura/altura) CENTRALIZAM a
        // imagem no ponto onde a câmera já está -- sem isso, o canto
        // superior-esquerdo dela cairia bem no centro da câmera,
        // deixando a imagem inteira meio fora da área visível
        // (precisaria mover a câmera ou arrastar a imagem só pra
        // conseguir ver/redimensionar ela a primeira vez).
        $fundo = ['largura' => $largura, 'altura' => $altura, 'offsetX' => -$largura / 2, 'offsetY' => -$altura / 2];

        $config = $mesa->config_json ?? [];
        // reseta o ajuste de posição/tamanho -- a calibração antiga (se
        // tinha) foi feita pra uma imagem diferente, não faz sentido
        // reaproveitar pra essa nova.
        $config['fundo'] = $fundo;

        $mesa->update([
            'imagem_fundo' => $this->novaImagemFundo->store('mesas-fundos', 'public'),
            'config_json' => $config,
        ]);

        $this->novaImagemFundo = null;

        return $fundo;
    }

    public function removerImagemFundo(): void
    {
        $this->autorizarMestre();

        $mesa = $this->mesa();

        if ($mesa->imagem_fundo) {
            Storage::disk('public')->delete($mesa->imagem_fundo);

            $config = $mesa->config_json ?? [];
            unset($config['fundo']);

            $mesa->update(['imagem_fundo' => null, 'config_json' => $config]);
        }
    }

    /**
     * Ajuste de posição/tamanho da imagem de fundo -- o mestre arrasta a
     * imagem (reposiciona), as alças nos cantos/bordas (redimensiona
     * mantendo ou não a proporção) e a roda do mouse (redimensiona
     * uniforme) direto no tabuleiro, tudo client-side no Alpine (ver
     * estiloImagemFundo() no blade); isso aqui só é chamado quando ele
     * clica "Salvar ajuste", uma vez, não a cada pixel de arraste.
     * largura/altura em células (unidade de mundo), não pixel.
     */
    public function salvarCalibracaoFundo(float $largura, float $altura, float $offsetX, float $offsetY): void
    {
        $this->autorizarMestre();

        abort_if($largura <= 0 || $altura <= 0, 422);

        $mesa = $this->mesa();

        $config = $mesa->config_json ?? [];
        $config['fundo'] = compact('largura', 'altura', 'offsetX', 'offsetY');

        $mesa->update(['config_json' => $config]);
    }
}
