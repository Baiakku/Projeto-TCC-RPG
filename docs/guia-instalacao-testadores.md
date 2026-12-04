# Guia de Instalação para Testadores

Esse guia é para quem **não é desenvolvedor** e só quer baixar o
**Forjado em D20** do GitHub e rodar no próprio computador pra testar.
Segue os passos na ordem — não precisa entender o que cada comando faz,
só copiar e colar.

Funciona em Windows, Mac e Linux. Os prints/caminhos abaixo são focados
em Windows; em Mac/Linux os comandos do terminal são os mesmos, só muda
como você instala os programas da etapa 1.

## 1. Instalar os programas necessários

O site precisa de 4 programas instalados no computador antes de rodar.
Baixe e instale cada um (pode deixar todas as opções padrão do
instalador, sem precisar mexer em nada extra):

| Programa | Pra que serve | Link |
|---|---|---|
| **Git** | baixar o código do GitHub | https://git-scm.com/downloads |
| **PHP 8.2 ou mais novo** | rodar o site | https://windows.php.net/download/ (seção "Thread Safe") |
| **Composer** | instalar as dependências do PHP | https://getcomposer.org/download/ |
| **Node.js (versão LTS)** | compilar o visual do site (CSS/JS) | https://nodejs.org |

> **Mais fácil (Windows/Mac): use o [Laravel Herd](https://herd.laravel.com/windows)
> no lugar do PHP avulso.** Ele já instala o PHP certinho com tudo
> habilitado, em um único instalador, sem precisar editar nenhuma
> configuração. Se usar o Herd, você ainda precisa instalar Git,
> Composer e Node separadamente.

Depois de instalar tudo, abra um terminal (no Windows, procure por
"PowerShell" ou "Prompt de Comando" no menu iniciar) e digite, um de
cada vez, pra conferir se está tudo certo:

```
git --version
php --version
composer --version
node --version
```

Se algum desses der erro tipo "não é reconhecido como comando", o
instalador não configurou o PATH direito — vale reiniciar o computador
depois de instalar e testar de novo antes de seguir.

## 2. Baixar o projeto

No terminal, navegue até a pasta onde quer colocar o projeto (ex: Área
de Trabalho) e rode:

```bash
git clone https://github.com/Baiakku/Projeto-TCC-RPG.git
cd Projeto-TCC-RPG
```

> Se preferir não usar Git, dá pra clicar no botão verde **"Code" →
> "Download ZIP"** na página do GitHub e extrair a pasta manualmente —
> só que aí, quando sair uma atualização do site, você vai ter que
> baixar o ZIP de novo em vez de só atualizar.

## 3. Instalar e preparar o site

Ainda dentro da pasta `Projeto-TCC-RPG`, rode:

```bash
composer run setup
```

Esse comando sozinho já faz tudo: instala as dependências do PHP,
cria o arquivo de configuração, gera o banco de dados (SQLite — um
arquivo só, não precisa instalar nenhum servidor de banco separado) e
compila o visual do site. Pode demorar alguns minutos na primeira vez.

## 4. Rodar o site

```bash
composer run dev
```

Esse comando deixa o terminal "ocupado" rodando o site — é esperado,
não é erro. Enquanto ele estiver rodando assim, abra o navegador em:

```
http://localhost:8000
```

Pra parar o site, volte no terminal e aperte `Ctrl + C`.

## 5. Testando

Na primeira tela, clique em **"Registrar"** pra criar uma conta (é só
local, no seu computador — não precisa de e-mail de verdade válido,
pode ser qualquer e-mail fictício). Depois disso você já escolhe se
quer entrar como Mestre, Jogador ou Criador e começar a testar.

A mesa virtual (chat, tokens, rolagem de dados em tempo real) só
funciona com o `composer run dev` rodando — ele já sobe tudo junto,
não precisa de nenhuma configuração extra.

## Problemas comuns

- **"php não é reconhecido como comando" / "composer não é
  reconhecido"** — o PATH não foi configurado pelo instalador. Reinicie
  o computador e tente de novo; se continuar, reinstale marcando a
  opção de adicionar ao PATH (no instalador do PHP do Windows, isso é
  manual — prefira o Laravel Herd, que já resolve isso sozinho).
- **Erro mencionando `pdo_sqlite` ou extensão não encontrada** — abra o
  arquivo `php.ini` (o instalador mostra o caminho dele) e tire o `;`
  na frente da linha `extension=pdo_sqlite`, salve e rode os comandos
  de novo.
- **"Port 8000 already in use"** — alguma coisa já está usando essa
  porta. Troque o comando por `php artisan serve --port=8080` e acesse
  `http://localhost:8080` no lugar.
- **Quiser testar de novo do zero** (apagar contas/campanhas de teste)
  — apague o arquivo `database/database.sqlite` e rode
  `php artisan migrate` de novo.

## Dúvidas ou bugs encontrados

Qualquer erro ou comportamento estranho, anota a mensagem de erro (ou
tira um print) e me manda — isso é exatamente o tipo de feedback que
ajuda a melhorar o projeto antes da entrega.
