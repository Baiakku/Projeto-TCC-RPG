<?php

namespace App\Livewire\Concerns;

use App\Events\MensagemEnviada;
use App\Models\ChatMensagem;
use App\Support\RolagemDados;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;

/**
 * Chat da sessão, rolagem de dados e o painel de histórico de
 * rolagens. `autorAtual()`/`avisarNovaMensagem()` também são usados
 * fora daqui (GerenciaTokens::rolarValorFichaToken(), GerenciaDesenhos::
 * criarDesenho()). Extraído de App\Livewire\MesaVirtualBoard (ver docs/
 * decisoes-estruturais.md, 2026-10-09) -- faz parte da MESMA classe/
 * instância (trait, não um objeto à parte), só vive num arquivo próprio
 * por assunto. Precisa de `fecharPaineisLaterais()` (classe principal).
 */
trait GerenciaChatERolagens
{
    public string $novaMensagem = '';
    public string $novaRolagem = '';
    // "modo oculto" do mestre -- enquanto ligado, toda rolagem feita fica
    // visível só pra ele (ver rolarDados()/render()). Só tem efeito quando
    // $this->papel === 'mestre'; jogador nem vê essa opção.
    public bool $rolagemOculta = false;

    // Painel "Histórico" -- lista TODAS as rolagens da sessão (tipo=rolagem
    // de ChatMensagem), diferente do chat normal que mostra só as últimas
    // 200 mensagens (mistura texto e rolagem). Disponível pra mestre E
    // jogador -- rolar dado não é privilégio de ninguém, ver render().
    public bool $verHistoricoRolagens = false;
    public string $filtroAutorHistorico = ''; // '' = todo mundo

    protected function autorAtual(): array
    {
        $user = Auth::user();

        return [
            'autor_user_id' => $user->id,
            'autor_nome' => $user->name,
            'autor_tipo' => $this->papel,
        ];
    }

    public function enviarMensagem(): void
    {
        $texto = trim($this->novaMensagem);

        if ($texto === '') {
            return;
        }

        $mensagem = ChatMensagem::create([
            ...$this->autorAtual(),
            'sessao_id' => $this->sessao->id,
            'tipo' => ChatMensagem::TIPO_MENSAGEM,
            'texto' => mb_substr($texto, 0, 1000),
        ]);

        $this->novaMensagem = '';

        $this->avisarNovaMensagem($mensagem);
    }

    /**
     * Interpreta a notação (ex: "1d20+5") e rola de verdade no servidor --
     * nunca confia num resultado calculado no navegador, senão dava pra
     * forjar rolagem só editando o JS.
     */
    public function rolarDados(): void
    {
        $expressao = trim($this->novaRolagem);

        if ($expressao === '') {
            return;
        }

        try {
            $resultado = RolagemDados::rolar($expressao);
        } catch (\InvalidArgumentException $e) {
            $this->addError('novaRolagem', $e->getMessage());

            return;
        }

        // só o mestre pode rolar oculto -- se um jogador de alguma forma
        // mandar essa flag como true (ex: adulterando o payload do
        // Livewire), ela é ignorada aqui.
        $oculta = $this->papel === 'mestre' && $this->rolagemOculta;

        $mensagem = ChatMensagem::create([
            ...$this->autorAtual(),
            'sessao_id' => $this->sessao->id,
            'tipo' => ChatMensagem::TIPO_ROLAGEM,
            'texto' => $resultado['formatado'],
            'rolagem_total' => $resultado['total'],
            'oculta' => $oculta,
        ]);

        $this->novaRolagem = '';
        $this->resetErrorBag('novaRolagem');

        $this->avisarNovaMensagem($mensagem);
    }

    protected function avisarNovaMensagem(ChatMensagem $mensagem): void
    {
        try {
            MensagemEnviada::dispatch($this->sessao->id, $mensagem->id);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    #[On('echo-private:mesa.{sessao.id},MensagemEnviada')]
    public function onMensagemEnviada(): void
    {
        // mesma ideia do onTokenMovido() -- só precisa disparar um novo
        // render(), que busca as mensagens de novo direto do banco.
    }

    /**
     * Abre o painel de histórico de rolagens -- sem autorizarMestre()
     * de propósito, qualquer um na mesa (mestre ou jogador) pode ver o
     * histórico (o jogador só enxerga as próprias rolagens ocultas, as de
     * outro continuam escondidas -- mesmo filtro que render() já aplica
     * pro chat normal).
     */
    /**
     * Clicar no ícone de novo com o painel já aberto FECHA ele (toggle) --
     * mesmo padrão em todo iniciarXxx() que abre painel lateral, ver
     * GerenciaLayoutDaMesa::iniciarEdicaoLayout(). Sem autorizarMestre()
     * de propósito (ver docblock da prop verHistoricoRolagens) -- mestre
     * e jogador podem os dois ver o histórico.
     */
    public function iniciarHistoricoRolagens(): void
    {
        $jaAberto = $this->verHistoricoRolagens;
        $this->fecharPaineisLaterais();
        $this->verHistoricoRolagens = ! $jaAberto;
        $this->filtroAutorHistorico = '';
    }
}
