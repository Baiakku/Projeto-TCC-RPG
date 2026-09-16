import './bootstrap';
import './echo';
import { copiarParaClipboard } from './clipboard';

// Alpine (`@click="..."` inline na blade) roda no escopo global, não no
// escopo de módulo ES -- precisa estar em `window` pra ser chamável de lá.
window.copiarParaClipboard = copiarParaClipboard;