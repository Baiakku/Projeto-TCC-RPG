import { GridStack } from 'gridstack';
import 'gridstack/dist/gridstack.min.css';

// Componente Alpine que liga o GridStack.js num container já renderizado
// pelo Blade com os atributos gs-x/gs-y/gs-w/gs-h/gs-id de cada campo (ver
// resources/views/livewire/criador/_ficha-layout-editor.blade.php) -- o
// GridStack detecta esses itens sozinho ao inicializar em cima do
// elemento, não precisa passar a lista de novo em JS.
//
// x-data="window.fichaLayoutEditor()" recria o grid inteiro toda vez que o
// elemento é montado -- o wire:key no wrapper muda sempre que a ordem/
// posição/tamanho/nome/tipo de algum campo muda (ver o blade), o que faz o
// Livewire SUBSTITUIR o nó inteiro (não só atualizar atributos), remontando
// este x-data do zero com o HTML mais recente do servidor. Mais simples e
// mais robusto do que tentar sincronizar manualmente add/remove/resize via
// eventos -- o servidor sempre acaba sendo a fonte da verdade de novo.
// save() OMITE x/y/w/h quando o valor bate com o default (x=0, y=0, w=1,
// h=1) -- ex: todo campo com 1 linha de altura simplesmente não tem a
// chave "h" no retorno. Sem o "?? " aqui, um campo assim vira {id, w} só,
// e o isset() do lado do servidor (salvarLayout()) descartava a linha
// inteira -- bug real, achado testando um arrasto de verdade num browser.
// Compartilhado com layout-modulos-editor.js.
export function posicoesDoGrid(grid) {
    return grid.save(false).map((item) => ({
        id: parseInt(item.id, 10),
        x: item.x ?? 0,
        y: item.y ?? 0,
        w: item.w ?? 1,
        h: item.h ?? 1,
    }));
}

export function fichaLayoutEditor() {
    return {
        grid: null,

        init() {
            this.grid = GridStack.init({
                column: 12,
                cellHeight: 70,
                margin: 8,
                float: true, // posição livre -- não empurra/compacta os outros campos sozinho
                animate: true,
                oneColumnSize: 640, // mesmo breakpoint "sm" do resto do app -- empilha tudo numa coluna só
                // sem isso, o "puxador" de redimensionar (canto inferior
                // direito) só aparece com o mouse parado bem em cima do
                // pixel exato dele -- bug real relatado pelo usuário ("não
                // consigo redimensionar, só arrastar"): o recurso existia
                // e funcionava, só que ninguém achava o alvo de 20x20px
                // que ficava invisível até esse hover preciso.
                alwaysShowResizeHandle: true,
            }, this.$el.querySelector('.grid-stack'));

            // dispara em dragstop/resizestop (não a cada pixel movido) --
            // manda a posição de TODOS os campos de uma vez. ATENÇÃO: só
            // vale quando este grid NÃO está aninhado -- no Layout da
            // Ficha ele fica dentro do grid de módulos, e aí o GridStack
            // manda o evento pro grid externo (quem salva nesse caso é
            // layout-modulos-editor.js).
            this.grid.on('change', () => {
                this.$wire.call('salvarLayout', posicoesDoGrid(this.grid));
            });

            // o wrapper inteiro é substituído (não só atualizado) toda vez
            // que o wire:key muda -- sem isso, a instância antiga do
            // GridStack ficaria com listener solto no elemento removido.
            // $cleanup nem sempre existe (depende da build do Alpine
            // embutida no bundle do Livewire) -- degrada pra "sem cleanup
            // explícito" em vez de quebrar o init() inteiro nesse caso.
            if (typeof this.$cleanup === 'function') {
                this.$cleanup(() => this.grid?.destroy(false));
            }
        },
    };
}
