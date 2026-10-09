# Forjado em D20

Trabalho de Conclusão de Curso — uma plataforma web de mesa virtual para RPG de mesa, construída com Laravel e Livewire.

## Sobre o projeto

O **Forjado em D20** é uma plataforma onde mestres e jogadores organizam campanhas de RPG de mesa online, e criadores publicam sistemas de regras (classes, raças, magias, itens) para a comunidade usar. A ideia central é dar suporte ao ciclo completo de uma campanha: criar o sistema de regras, montar a campanha, convidar jogadores, gerenciar sessões de jogo e manter anotações organizadas — tudo em um só lugar.

O projeto foi desenvolvido como Trabalho de Conclusão de Curso.

## Funcionalidades

A plataforma tem três papéis, que qualquer usuário pode assumir (um mesmo usuário pode ser mestre de uma campanha e jogador em outra):

- **Mestre**
  - Cria e gerencia campanhas, cada uma com um código de convite único.
  - Abre, inicia e encerra sessões de jogo, acompanhando quais jogadores confirmaram presença.
  - Escreve notas de campanha (NPCs, locais, tramas) organizadas em pastas e subpastas, com links entre notas no estilo `[[Nome da Nota]]` (referências clicáveis, com autocomplete ao digitar).

- **Jogador**
  - Entra em campanhas usando o código de convite do mestre.
  - Confirma presença nas sessões abertas pelo mestre, pela própria tela.
  - Mantém suas próprias notas, também organizáveis em pastas.

- **Criador**
  - Publica sistemas de RPG (regras próprias ou baseadas em outro sistema existente).
  - Organiza o conteúdo de um sistema em módulos e itens de catálogo (classes, raças, magias, equipamentos etc.), com controle de visibilidade pública ou privada.
  - Pode explorar e reaproveitar sistemas publicados por outros criadores.

## Tecnologias

- **Backend**: PHP 8.2+, [Laravel 12](https://laravel.com)
- **Frontend reativo**: [Livewire 4](https://livewire.laravel.com) + [Alpine.js](https://alpinejs.dev)
- **Estilo**: [Tailwind CSS](https://tailwindcss.com)
- **Build**: [Vite](https://vitejs.dev)
- **Banco de dados**: SQLite (padrão de desenvolvimento; compatível com MySQL/PostgreSQL)
- **Markdown**: [league/commonmark](https://commonmark.thephpleague.com/), para o conteúdo das notas

## Pré-requisitos

- PHP >= 8.2 com as extensões usuais do Laravel (`mbstring`, `openssl`, `pdo_sqlite`, `curl`, `fileinfo`)
- [Composer](https://getcomposer.org)
- Node.js >= 18 e npm

## Como rodar localmente

```bash
# 1. Clonar o repositório
git clone https://github.com/Baiakku/Projeto-TCC-RPG.git
cd Projeto-TCC-RPG

# 2. Instalar tudo e preparar o ambiente (copia .env, gera a chave,
#    cria o banco SQLite, roda as migrations, instala e builda o front-end)
composer run setup

# 3. Subir o ambiente de desenvolvimento inteiro de uma vez só (servidor
#    web, fila, logs, Vite observando mudanças E o servidor Reverb --
#    necessário pra mesa virtual funcionar em tempo real)
composer run dev
```

A aplicação fica disponível em `http://localhost:8000`.

`.env.example` já vem com credenciais do Reverb prontas pra uso local
(não são segredo de verdade -- só precisam bater entre servidor e
cliente na mesma máquina) -- `composer run setup` já copia isso direto
pro `.env`, sem precisar editar nada à mão.

<details>
<summary>Rodando cada passo manualmente (sem os scripts do Composer)</summary>

```bash
# Instalar dependências do PHP
composer install

# Configurar o ambiente
cp .env.example .env
php artisan key:generate

# Criar o banco SQLite e rodar as migrations
touch database/database.sqlite
php artisan migrate

# Instalar dependências do front-end e compilar os assets
npm install
npm run build

# Subir o servidor de desenvolvimento
php artisan serve

# Em outro terminal -- servidor Reverb, necessário pra mesa virtual em
# tempo real (chat, mover token, névoa de guerra etc.)
php artisan reverb:start

# Em outro terminal, se for mexer no front-end -- Vite observando
# alterações e recarregando automaticamente
npm run dev
```

</details>

## Rodando os testes

```bash
php artisan test
```

## Estrutura do projeto

Segue a estrutura padrão do Laravel, com alguns pontos específicos deste projeto:

- `app/Http/Controllers/{Mestre,Jogador,Criador}` — controllers separados por papel de usuário.
- `app/Livewire/{Mestre,Jogador,Criador}` — componentes Livewire (listagens, formulários e painéis reativos) de cada papel.
- `app/Models` — Sistema, Campanha, Sessão, Nota, Ficha e demais entidades do domínio.
- `resources/views/{mestre,jogador,criador}` — telas de cada papel.
- `routes/web.php` — rotas agrupadas por papel, com prefixo e middleware de autenticação.

## Equipe

Desenvolvido por Gabriel Mazuco e Baiakku, como Trabalho de Conclusão de Curso.
