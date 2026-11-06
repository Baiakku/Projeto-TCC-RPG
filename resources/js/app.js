import './bootstrap';
import './echo';
import { copiarParaClipboard } from './clipboard';
import { fichaLayoutEditor } from './ficha-layout-editor';
import { layoutModulosEditor } from './layout-modulos-editor';
import { altoContrasteAtivo, alternarAltoContraste } from './alto-contraste';

// Alpine (`@click="..."`/`x-data="..."` inline na blade) roda no escopo
// global, não no escopo de módulo ES -- precisa estar em `window` pra ser
// chamável de lá.
window.copiarParaClipboard = copiarParaClipboard;
window.fichaLayoutEditor = fichaLayoutEditor;
window.layoutModulosEditor = layoutModulosEditor;
window.altoContrasteAtivo = altoContrasteAtivo;
window.alternarAltoContraste = alternarAltoContraste;