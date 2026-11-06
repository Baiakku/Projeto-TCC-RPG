{{--
    Botão de alto contraste pras telas avulsas de antes do login -- ver
    partials/alto-contraste-estilo.blade.php pro porquê de não dar pra
    reaproveitar o window.alternarAltoContraste()/sidebar.blade.php do
    app autenticado aqui (páginas sem Alpine, sem Livewire, sem @vite
    nenhum -- de propósito standalone). JS puro, mesma CHAVE de
    localStorage ('altoContraste') e mesma classe (.alto-contraste no
    <html>) do resto do site -- ligar aqui ou lá dentro do app conta
    como a mesma preferência, já que é o mesmo navegador/origem.
--}}
<button
    type="button"
    id="alto-contraste-botao"
    style="position:fixed; top:14px; right:14px; z-index:50; display:flex; align-items:center; gap:.4rem; padding:.45rem .8rem; border-radius:3px; border:1px solid rgba(201,168,76,.4); background:rgba(10,10,15,.75); color:rgba(201,168,76,.8); font-family:'Cinzel',serif; font-size:.62rem; letter-spacing:.12em; text-transform:uppercase; cursor:pointer;"
>Alto contraste</button>
<style>
    html.alto-contraste #alto-contraste-botao {
        border-color: var(--gold) !important;
        background: rgba(201,168,76,.22) !important;
        color: var(--gold) !important;
    }
</style>
<script>
(function () {
    var btn = document.getElementById('alto-contraste-botao');

    function atualizarTexto() {
        btn.textContent = document.documentElement.classList.contains('alto-contraste')
            ? 'Contraste: ligado'
            : 'Alto contraste';
    }

    atualizarTexto();

    btn.addEventListener('click', function () {
        var ativo = !document.documentElement.classList.contains('alto-contraste');
        document.documentElement.classList.toggle('alto-contraste', ativo);
        try {
            localStorage.setItem('altoContraste', ativo ? '1' : '0');
        } catch (e) {}
        atualizarTexto();
    });
})();
</script>
