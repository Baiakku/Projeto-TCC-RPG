-- Esquema atual do banco de dados -- Forjado em D20
-- Gerado em 2026-10-06 a partir do SQLite de verdade (sqlite_master), não
-- escrito à mão -- reflete exatamente o que `php artisan migrate` cria hoje.
--
-- SQLite não tem "CREATE DATABASE" nem "USE": o banco inteiro é um único
-- arquivo (database/database.sqlite), criado automaticamente na primeira
-- conexão. Basta rodar as instruções abaixo contra esse arquivo (ou
-- reproduzir via `php artisan migrate`, que é como o projeto realmente
-- versiona o schema -- este .sql é só um retrato pra documentação/apêndice).
--
-- Tabelas internas do framework (sessions, cache, cache_locks, jobs,
-- job_batches, failed_jobs, password_reset_tokens, migrations) foram
-- omitidas -- não fazem parte do domínio da aplicação.

PRAGMA foreign_keys = ON;

-- ============================================================
-- IDENTIDADE -- um usuário, três perfis (ver docs/decisoes-estruturais.md)
-- ============================================================

CREATE TABLE "users" (
    "id" integer primary key autoincrement not null,
    "name" varchar not null,
    "email" varchar not null,
    "email_verified_at" datetime,
    "password" varchar not null,
    "remember_token" varchar,
    "created_at" datetime,
    "updated_at" datetime
);
CREATE UNIQUE INDEX "users_email_unique" on "users" ("email");

CREATE TABLE "mestres" (
    "id" integer primary key autoincrement not null,
    "user_id" integer not null,
    "created_at" datetime,
    "updated_at" datetime,
    foreign key("user_id") references "users"("id") on delete cascade on update cascade
);
CREATE UNIQUE INDEX "mestres_user_id_unique" on "mestres" ("user_id");

CREATE TABLE "jogadores" (
    "id" integer primary key autoincrement not null,
    "user_id" integer not null,
    "created_at" datetime,
    "updated_at" datetime,
    foreign key("user_id") references "users"("id") on delete cascade on update cascade
);
CREATE UNIQUE INDEX "jogadores_user_id_unique" on "jogadores" ("user_id");

CREATE TABLE "criadores" (
    "id" integer primary key autoincrement not null,
    "user_id" integer not null,
    "created_at" datetime,
    "updated_at" datetime,
    foreign key("user_id") references "users"("id") on delete cascade on update cascade
);
CREATE UNIQUE INDEX "criadores_user_id_unique" on "criadores" ("user_id");

-- ============================================================
-- CATÁLOGO -- Sistema -> Modulo -> Campo -> ModuloConteudo
-- (o modelo genérico que sustenta qualquer sistema D20, não só D&D)
-- ============================================================

CREATE TABLE "sistemas" (
    "id" integer primary key autoincrement not null,
    "criador_id" integer not null,
    "sistema_base_id" integer,
    "nome" varchar not null,
    "descricao" text,
    "publico" tinyint(1) not null default '0',
    "codigo_colaboracao" varchar,
    "created_at" datetime,
    "updated_at" datetime,
    foreign key("criador_id") references "criadores"("id") on delete restrict on update cascade,
    foreign key("sistema_base_id") references "sistemas"("id") on delete set null on update cascade
);
CREATE UNIQUE INDEX "sistemas_codigo_colaboracao_unique" on "sistemas" ("codigo_colaboracao");

CREATE TABLE "sistema_colaboradores" (
    "id" integer primary key autoincrement not null,
    "sistema_id" integer not null,
    "criador_id" integer not null,
    "created_at" datetime,
    foreign key("sistema_id") references "sistemas"("id") on delete cascade,
    foreign key("criador_id") references "criadores"("id") on delete cascade
);
CREATE UNIQUE INDEX "sistema_colaboradores_sistema_id_criador_id_unique" on "sistema_colaboradores" ("sistema_id", "criador_id");

CREATE TABLE "modulos" (
    "id" integer primary key autoincrement not null,
    "sistema_id" integer not null,
    "nome" varchar not null,
    "papel" varchar not null default ('catalogo'),         -- 'catalogo' | 'ficha'
    "papel_catalogo" varchar,                               -- 'classe' | 'raca' | 'condicao' | null
    "ordem" integer not null default ('0'),
    "ativo" tinyint(1) not null default ('1'),
    "visivel_para_jogador" tinyint(1) not null default ('1'),
    "selecao_unica" tinyint(1) not null default '0',
    "ordenar_conteudo_por_campo_id" integer,
    "config_json" text,
    "layout_x" integer not null default '0',
    "layout_y" integer not null default '0',
    "layout_largura" integer not null default '12',
    "layout_altura" integer not null default '3',
    "created_at" datetime,
    "updated_at" datetime,
    foreign key("sistema_id") references "sistemas"("id") on delete cascade on update cascade,
    foreign key("ordenar_conteudo_por_campo_id") references "campos"("id") on delete set null
);

CREATE TABLE "campos" (
    "id" integer primary key autoincrement not null,
    "modulo_id" integer not null,
    "nome" varchar not null,
    "tipo" varchar not null,                                -- texto|numero|lista|booleano|dado|referencia
    "opcoes_json" text,
    "referencia_modulo_id" integer,
    "multiplo" tinyint(1) not null default ('0'),
    "necessario" tinyint(1) not null default ('0'),
    "ordem" integer not null,
    "largura" integer not null default '3',
    "posicao_x" integer not null default '0',
    "posicao_y" integer not null default '0',
    "altura" integer not null default '1',
    "modo" varchar not null default ('livre'),              -- livre|formula|orcamento|tabela
    "formula" text,
    "formula_travada" tinyint(1) not null default ('1'),
    "orcamento_maximo" integer,
    "orcamento_campo_custo_id" integer,
    "rastreia_atual" tinyint(1) not null default ('0'),
    "quantificavel" tinyint(1) not null default ('0'),
    "dado_combinado_id" integer,
    "created_at" datetime,
    "updated_at" datetime,
    foreign key("modulo_id") references "modulos"("id") on delete cascade on update no action,
    foreign key("referencia_modulo_id") references "modulos"("id") on delete restrict on update no action,
    foreign key("orcamento_campo_custo_id") references "campos"("id") on delete restrict on update no action,
    foreign key("dado_combinado_id") references "campos"("id") on delete set null
);

CREATE TABLE "modulo_conteudos" (
    "id" integer primary key autoincrement not null,
    "modulo_id" integer not null,
    "criador_id" integer not null,
    "nome" varchar not null,
    "descricao" text,
    "visibilidade" varchar not null default ('privado'),    -- privado|campanha|publico
    "data_json" text,
    "created_at" datetime,
    "updated_at" datetime,
    foreign key("modulo_id") references "modulos"("id") on delete restrict on update cascade,
    foreign key("criador_id") references "criadores"("id") on delete restrict on update cascade
);

CREATE TABLE "modulo_conteudo_prerequisitos" (
    "id" integer primary key autoincrement not null,
    "conteudo_id" integer not null,
    "tipo" varchar check ("tipo" in ('texto', 'item', 'atributo')) not null,
    "texto" varchar,
    "prerequisito_conteudo_id" integer,
    "atributo" varchar,
    "valor_minimo" integer,
    "ordem" integer not null default '0',
    "created_at" datetime,
    "updated_at" datetime,
    foreign key("conteudo_id") references "modulo_conteudos"("id") on delete cascade on update cascade,
    foreign key("prerequisito_conteudo_id") references "modulo_conteudos"("id") on delete restrict on update cascade
);

-- ============================================================
-- CAMPANHA E SESSÃO
-- ============================================================

CREATE TABLE "campanhas" (
    "id" integer primary key autoincrement not null,
    "mestre_id" integer not null,
    "sistema_id" integer not null,
    "nome" varchar not null,
    "descricao" text,
    "codigo" varchar not null,
    "status" varchar not null default 'ativa',
    "created_at" datetime,
    "updated_at" datetime,
    foreign key("mestre_id") references "mestres"("id") on delete restrict on update cascade,
    foreign key("sistema_id") references "sistemas"("id") on delete restrict on update cascade
);
CREATE UNIQUE INDEX "campanhas_codigo_unique" on "campanhas" ("codigo");

CREATE TABLE "campanha_jogadores" (
    "id" integer primary key autoincrement not null,
    "campanha_id" integer not null,
    "jogador_id" integer not null,
    "ficha_id" integer,
    "created_at" datetime,
    "updated_at" datetime,
    foreign key("campanha_id") references "campanhas"("id") on delete cascade on update cascade,
    foreign key("jogador_id") references "jogadores"("id") on delete cascade on update cascade,
    foreign key("ficha_id") references "fichas"("id") on delete set null on update cascade
);

CREATE TABLE "sessoes" (
    "id" integer primary key autoincrement not null,
    "campanha_id" integer not null,
    "nome" varchar not null,
    "status" varchar not null default 'aguardando',         -- preparando|aguardando|em_andamento|encerrada
    "codigo_acesso" varchar,
    "comecou_em" datetime,
    "created_at" datetime,
    "updated_at" datetime,
    foreign key("campanha_id") references "campanhas"("id") on delete cascade on update cascade
);

CREATE TABLE "sessao_jogadores" (
    "id" integer primary key autoincrement not null,
    "sessao_id" integer not null,
    "jogador_id" integer not null,
    "ficha_id" integer,
    "presente" tinyint(1) not null default '1',
    "created_at" datetime,
    "updated_at" datetime,
    foreign key("sessao_id") references "sessoes"("id") on delete cascade on update cascade,
    foreign key("jogador_id") references "jogadores"("id") on delete cascade on update cascade,
    foreign key("ficha_id") references "fichas"("id") on delete set null on update cascade
);
CREATE UNIQUE INDEX "sessao_jogadores_sessao_id_jogador_id_unique" on "sessao_jogadores" ("sessao_id", "jogador_id");

-- ============================================================
-- PERSONAGEM
-- ============================================================

CREATE TABLE "fichas" (
    "id" integer primary key autoincrement not null,
    "jogador_id" integer not null,
    "sistema_id" integer not null,
    "nome" varchar not null,
    "imagem" varchar,
    "created_at" datetime,
    "updated_at" datetime,
    foreign key("jogador_id") references "jogadores"("id") on delete restrict on update cascade,
    foreign key("sistema_id") references "sistemas"("id") on delete restrict on update cascade
);

CREATE TABLE "fichas_campos" (
    "id" integer primary key autoincrement not null,
    "ficha_id" integer not null,
    "campo_id" integer not null,
    "valor" text not null,
    "valor_atual" text,
    "created_at" datetime,
    "updated_at" datetime,
    foreign key("ficha_id") references "fichas"("id") on delete cascade on update cascade,
    foreign key("campo_id") references "campos"("id") on delete cascade on update cascade
);

CREATE TABLE "fichas_conteudos" (
    "id" integer primary key autoincrement not null,
    "ficha_id" integer not null,
    "modulo_conteudo_id" integer not null,
    "level" integer default '1',
    "extra_data_json" text,
    "created_at" datetime,
    "updated_at" datetime,
    foreign key("ficha_id") references "fichas"("id") on delete cascade on update cascade,
    foreign key("modulo_conteudo_id") references "modulo_conteudos"("id") on delete cascade on update cascade
);

-- ============================================================
-- MESA VIRTUAL
-- ============================================================

CREATE TABLE "mesas_virtuais" (
    "id" integer primary key autoincrement not null,
    "sessao_id" integer not null,
    "nome" varchar not null,
    "grid_tipo" varchar not null default ('quadrado'),      -- quadrado|hexagonal|sem_grid
    "largura" integer,
    "altura" integer,
    "imagem_fundo" varchar,
    "config_json" text,
    "combate_ativo" tinyint(1) not null default '0',
    "combate_rodada" integer not null default '1',
    "combate_turno_token_id" integer,
    "fog_ativo" tinyint(1) not null default '0',
    "created_at" datetime,
    "updated_at" datetime,
    foreign key("sessao_id") references "sessoes"("id") on delete cascade on update cascade,
    foreign key("combate_turno_token_id") references "mesa_tokens"("id") on delete set null
);
CREATE UNIQUE INDEX "mesas_virtuais_sessao_id_unique" on "mesas_virtuais" ("sessao_id");

CREATE TABLE "mesa_tokens" (
    "id" integer primary key autoincrement not null,
    "mesa_id" integer not null,
    "nome" varchar not null,
    "cor" varchar not null default ('#C9A84C'),
    "tamanho" integer not null default '1',
    "imagem" varchar,
    "iniciativa" integer,
    "ficha_id" integer,
    "modulo_conteudo_id" integer,
    "atributos_json" text,
    "controlado_por_jogador_id" integer,
    "pos_x" double not null default ('0.5'),
    "pos_y" double not null default ('0.5'),
    "visivel" tinyint(1) not null default ('1'),
    "ordem" integer not null default ('0'),
    "created_at" datetime,
    "updated_at" datetime,
    foreign key("mesa_id") references "mesas_virtuais"("id") on delete cascade on update cascade,
    foreign key("ficha_id") references "fichas"("id") on delete set null on update cascade,
    foreign key("modulo_conteudo_id") references "modulo_conteudos"("id") on delete set null,
    foreign key("controlado_por_jogador_id") references "jogadores"("id") on delete set null on update cascade
);

CREATE TABLE "mesa_token_condicoes" (
    "id" integer primary key autoincrement not null,
    "mesa_token_id" integer not null,
    "modulo_conteudo_id" integer not null,
    "created_at" datetime,
    "updated_at" datetime,
    foreign key("mesa_token_id") references "mesa_tokens"("id") on delete cascade,
    foreign key("modulo_conteudo_id") references "modulo_conteudos"("id") on delete cascade
);
CREATE UNIQUE INDEX "mesa_token_condicoes_mesa_token_id_modulo_conteudo_id_unique" on "mesa_token_condicoes" ("mesa_token_id", "modulo_conteudo_id");

CREATE TABLE "mesa_paredes" (
    "id" integer primary key autoincrement not null,
    "mesa_id" integer not null,
    "x1" float not null,
    "y1" float not null,
    "x2" float not null,
    "y2" float not null,
    "eh_porta" tinyint(1) not null default '0',
    "aberta" tinyint(1) not null default '0',
    "eh_janela" tinyint(1) not null default '0',
    "created_at" datetime,
    "updated_at" datetime,
    foreign key("mesa_id") references "mesas_virtuais"("id") on delete cascade
);

CREATE TABLE "mesa_desenhos" (
    "id" integer primary key autoincrement not null,
    "mesa_id" integer not null,
    "autor_user_id" integer,
    "autor_nome" varchar not null,
    "autor_tipo" varchar not null,
    "tipo" varchar not null,
    "dados" text not null,
    "persistente" tinyint(1) not null default '0',
    "created_at" datetime,
    "updated_at" datetime,
    foreign key("mesa_id") references "mesas_virtuais"("id") on delete cascade,
    foreign key("autor_user_id") references "users"("id") on delete set null
);

CREATE TABLE "mesa_fog_celulas" (
    "id" integer primary key autoincrement not null,
    "mesa_id" integer not null,
    "cel_x" integer not null,
    "cel_y" integer not null,
    "created_at" datetime,
    "updated_at" datetime,
    foreign key("mesa_id") references "mesas_virtuais"("id") on delete cascade
);
CREATE UNIQUE INDEX "mesa_fog_celulas_mesa_id_cel_x_cel_y_unique" on "mesa_fog_celulas" ("mesa_id", "cel_x", "cel_y");

CREATE TABLE "mesa_fog_grupos" (
    "id" integer primary key autoincrement not null,
    "mesa_id" integer not null,
    "nome" varchar not null,
    "created_at" datetime,
    "updated_at" datetime,
    foreign key("mesa_id") references "mesas_virtuais"("id") on delete cascade
);

CREATE TABLE "mesa_fog_grupo_celulas" (
    "id" integer primary key autoincrement not null,
    "grupo_id" integer not null,
    "cel_x" integer not null,
    "cel_y" integer not null,
    "created_at" datetime,
    "updated_at" datetime,
    foreign key("grupo_id") references "mesa_fog_grupos"("id") on delete cascade
);
CREATE UNIQUE INDEX "mesa_fog_grupo_celulas_grupo_id_cel_x_cel_y_unique" on "mesa_fog_grupo_celulas" ("grupo_id", "cel_x", "cel_y");

-- ============================================================
-- MAPAS SALVOS E ESTRUTURAS REUTILIZÁVEIS
-- ============================================================

CREATE TABLE "mesa_layouts" (
    "id" integer primary key autoincrement not null,
    "mestre_id" integer not null,
    "nome" varchar not null,
    "descricao" text,
    "grid_tipo" varchar not null default 'quadrado',
    "imagem_fundo" varchar,
    "config_json" text,
    "publico" tinyint(1) not null default '0',
    "created_at" datetime,
    "updated_at" datetime,
    foreign key("mestre_id") references "mestres"("id") on delete cascade
);

CREATE TABLE "mesa_layout_paredes" (
    "id" integer primary key autoincrement not null,
    "mesa_layout_id" integer not null,
    "x1" float not null,
    "y1" float not null,
    "x2" float not null,
    "y2" float not null,
    "created_at" datetime,
    "updated_at" datetime,
    foreign key("mesa_layout_id") references "mesa_layouts"("id") on delete cascade
);

CREATE TABLE "mesa_layout_grupos" (
    "id" integer primary key autoincrement not null,
    "mesa_layout_id" integer not null,
    "nome" varchar not null,
    "created_at" datetime,
    "updated_at" datetime,
    foreign key("mesa_layout_id") references "mesa_layouts"("id") on delete cascade
);

CREATE TABLE "mesa_layout_grupo_celulas" (
    "id" integer primary key autoincrement not null,
    "grupo_id" integer not null,
    "cel_x" integer not null,
    "cel_y" integer not null,
    "created_at" datetime,
    "updated_at" datetime,
    foreign key("grupo_id") references "mesa_layout_grupos"("id") on delete cascade
);
CREATE UNIQUE INDEX "mesa_layout_grupo_celulas_grupo_id_cel_x_cel_y_unique" on "mesa_layout_grupo_celulas" ("grupo_id", "cel_x", "cel_y");

CREATE TABLE "estruturas" (
    "id" integer primary key autoincrement not null,
    "mestre_id" integer not null,
    "nome" varchar not null,
    "descricao" text,
    "grid_tipo" varchar not null default 'quadrado',
    "publico" tinyint(1) not null default '0',
    "created_at" datetime,
    "updated_at" datetime,
    foreign key("mestre_id") references "mestres"("id") on delete cascade
);

CREATE TABLE "estrutura_paredes" (
    "id" integer primary key autoincrement not null,
    "estrutura_id" integer not null,
    "x1" float not null,
    "y1" float not null,
    "x2" float not null,
    "y2" float not null,
    "eh_porta" tinyint(1) not null default '0',
    "eh_janela" tinyint(1) not null default '0',
    "created_at" datetime,
    "updated_at" datetime,
    foreign key("estrutura_id") references "estruturas"("id") on delete cascade
);

-- ============================================================
-- CHAT E ROLAGENS
-- ============================================================

CREATE TABLE "chat_mensagens" (
    "id" integer primary key autoincrement not null,
    "sessao_id" integer not null,
    "autor_user_id" integer,
    "autor_nome" varchar not null,
    "autor_tipo" varchar not null,                          -- mestre|jogador
    "tipo" varchar not null default 'mensagem',             -- mensagem|rolagem
    "texto" text not null,
    "rolagem_total" integer,
    "oculta" tinyint(1) not null default '0',
    "created_at" datetime,
    "updated_at" datetime,
    foreign key("sessao_id") references "sessoes"("id") on delete cascade,
    foreign key("autor_user_id") references "users"("id") on delete set null
);

-- ============================================================
-- ANOTAÇÕES
-- ============================================================

CREATE TABLE "nota_pastas" (
    "id" integer primary key autoincrement not null,
    "autor_id" integer not null,
    "parent_id" integer,
    "nome" varchar not null,
    "cor" varchar not null default ('#C9A84C'),
    "created_at" datetime,
    "updated_at" datetime,
    foreign key("autor_id") references "users"("id") on delete cascade on update cascade,
    foreign key("parent_id") references "nota_pastas"("id") on delete set null on update cascade
);

CREATE TABLE "notas" (
    "id" integer primary key autoincrement not null,
    "autor_id" integer not null,
    "campanha_id" integer,
    "pasta_id" integer,
    "parent_id" integer,
    "entidade_type" varchar,
    "entidade_id" integer,
    "contexto" varchar not null,                            -- pessoal|mestre|jogador|criador
    "titulo" varchar not null,
    "conteudo" text not null,
    "tipo" varchar not null default ('geral'),
    "cor" varchar not null default ('#C9A84C'),
    "favorita" tinyint(1) not null default ('0'),
    "fixada" tinyint(1) not null default ('0'),
    "arquivada" tinyint(1) not null default ('0'),
    "visibilidade" varchar not null default ('privada'),    -- privada|jogadores|mestre|publico
    "created_at" datetime,
    "updated_at" datetime,
    foreign key("autor_id") references "users"("id") on delete restrict on update cascade,
    foreign key("campanha_id") references "campanhas"("id") on delete set null on update cascade,
    foreign key("pasta_id") references "nota_pastas"("id") on delete set null on update cascade,
    foreign key("parent_id") references "notas"("id") on delete set null on update cascade
);
CREATE INDEX "notas_entidade_type_entidade_id_index" on "notas" ("entidade_type", "entidade_id");

-- ============================================================
-- AVENTURAS (módulos/capítulos narrativos de um sistema)
-- ============================================================

CREATE TABLE "aventuras" (
    "id" integer primary key autoincrement not null,
    "sistema_id" integer not null,
    "autor_id" integer not null,
    "titulo" varchar not null,
    "resumo" text,
    "nivel_min" integer,
    "nivel_max" integer,
    "capa" varchar,
    "visibilidade" varchar check ("visibilidade" in ('privado', 'publico')) not null default 'privado',
    "created_at" datetime,
    "updated_at" datetime,
    foreign key("sistema_id") references "sistemas"("id") on delete restrict on update cascade,
    foreign key("autor_id") references "users"("id") on delete restrict on update cascade
);

CREATE TABLE "aventura_capitulos" (
    "id" integer primary key autoincrement not null,
    "aventura_id" integer not null,
    "titulo" varchar not null,
    "conteudo" text not null,
    "ordem" integer not null default '0',
    "created_at" datetime,
    "updated_at" datetime,
    foreign key("aventura_id") references "aventuras"("id") on delete cascade on update cascade
);
