<?php

namespace Database\Seeders;

use App\Models\Campanha;
use App\Models\CampanhaJogador;
use App\Models\Criador;
use App\Models\Ficha;
use App\Models\FichaCampo;
use App\Models\Jogador;
use App\Models\Mestre;
use App\Models\Modulo;
use App\Models\ModuloConteudo;
use App\Models\Nota;
use App\Models\Sessao;
use App\Models\SessaoJogador;
use App\Models\Sistema;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        // ── Usuário de teste principal (o que você usa pra logar) ───────────────
        $user = User::factory()->create([
            'name'     => 'Test User',
            'email'    => 'test@example.com',
            'password' => Hash::make('123456'),
        ]);

        $mestre  = Mestre::create(['user_id' => $user->id]);
        $jogador = Jogador::create(['user_id' => $user->id]);
        $criador = Criador::create(['user_id' => $user->id]);

        // ── Sistemas (todos criados pelo user de teste) ──────────────────────────
        $dyd = Sistema::create([
            'criador_id' => $criador->id,
            'nome'       => 'D&D 5e',
            'publico'    => true,
        ]);

        $sistemaTormenta = Sistema::create([
            'criador_id' => $criador->id,
            'nome'       => 'Tormenta20',
            'publico'    => true,
        ]);

        $krigers = Sistema::create([
            'criador_id' => $criador->id,
            'nome'       => 'Krigers',
            'publico'    => true,
        ]);

        // ── Campanhas do mestre de teste ──────────────────────────────────────
        // Sessões aumentadas (20 + 18 = 38) pra bater com o "Sessões Jogadas" do
        // painel do Jogador -- não é um número mágico escondido, é só refletir
        // que o próprio jogador ($jogador) vai comparecer em todas elas mais
        // abaixo, via SessaoJogador.
        $strahd = Campanha::create([
            'mestre_id'  => $mestre->id,
            'sistema_id' => $dyd->id,
            'nome'       => 'A Maldição de Strahd',
            'codigo'     => 'codiguin',
            'status'     => 'ativa',
        ]);

        $theros = Campanha::create([
            'mestre_id'  => $mestre->id,
            'sistema_id' => $dyd->id,
            'nome'       => 'Perdido em Theros',
            'codigo'     => 'tigrinho',
            'status'     => 'pausada',
        ]);

        $campanhaTormenta = Campanha::create([
            'mestre_id'  => $mestre->id,
            'sistema_id' => $sistemaTormenta->id,
            'nome'       => 'Tormenta — O Retorno',
            'codigo'     => 'Herecomsstorm',
            'status'     => 'ativa',
        ]);

        // ── Usuários extras (viram jogadores e, alguns, mestres de outras mesas) ─
        $outrosUsuarios = collect(range(1, 5))->map(fn ($i) => User::factory()->create([
            'name'     => "User{$i}",
            'email'    => "test{$i}@example.com",
            'password' => Hash::make('123456'),
        ]));

        $mestresExtras   = collect();
        $jogadoresExtras = collect();

        foreach ($outrosUsuarios as $u) {
            $mestresExtras->push(Mestre::create(['user_id' => $u->id]));
            $jogadoresExtras->push(Jogador::create(['user_id' => $u->id]));
            Criador::create(['user_id' => $u->id]);
        }

        // ── Fichas de outros jogadores (mesas alheias) ──────────────────────────
        $enzio   = Ficha::create(['jogador_id' => $jogadoresExtras[0]->id, 'nome' => 'Enzio',   'sistema_id' => $dyd->id]);
        $predo   = Ficha::create(['jogador_id' => $jogadoresExtras[1]->id, 'nome' => 'Predo',   'sistema_id' => $dyd->id]);
        $kierlon = Ficha::create(['jogador_id' => $jogadoresExtras[0]->id, 'nome' => 'Kierlon', 'sistema_id' => $sistemaTormenta->id]);

        CampanhaJogador::create(['campanha_id' => $strahd->id, 'jogador_id' => $jogadoresExtras[0]->id, 'ficha_id' => $enzio->id]);
        CampanhaJogador::create(['campanha_id' => $theros->id, 'jogador_id' => $jogadoresExtras[0]->id]);
        CampanhaJogador::create(['campanha_id' => $theros->id, 'jogador_id' => $jogadoresExtras[1]->id, 'ficha_id' => $predo->id]);
        CampanhaJogador::create(['campanha_id' => $campanhaTormenta->id, 'jogador_id' => $jogadoresExtras[0]->id, 'ficha_id' => $kierlon->id]);
        CampanhaJogador::create(['campanha_id' => $campanhaTormenta->id, 'jogador_id' => $jogadoresExtras[1]->id]);
        CampanhaJogador::create(['campanha_id' => $campanhaTormenta->id, 'jogador_id' => $jogadoresExtras[2]->id]);
        CampanhaJogador::create(['campanha_id' => $campanhaTormenta->id, 'jogador_id' => $jogadoresExtras[3]->id]);

        Sessao::factory(20)->create(['campanha_id' => $strahd->id]);
        Sessao::factory(4)->create(['campanha_id' => $theros->id]);
        Sessao::factory(18)->create(['campanha_id' => $campanhaTormenta->id]);

        // ═══════════════════════════════════════════════════════════════════════
        //  MÓDULOS + CATÁLOGO (alimenta o Painel do Criador)
        // ═══════════════════════════════════════════════════════════════════════
        // D&D 5e é o sistema de referência da plataforma -- estrutura completa
        // (atributos de ficha, campos de verdade em cada módulo de catálogo,
        // classe ligada às magias iniciais via Campo::TIPO_REFERENCIA) num
        // seeder dedicado. Ver database/seeders/DndSistemaSeeder.php e
        // docs/decisoes-estruturais.md.
        $dydModulos = (new DndSistemaSeeder())->seed($dyd, $criador);
        $dydClasses = $dydModulos['classes'];
        $dydRacas   = $dydModulos['racas'];
        $dydMagias  = $dydModulos['magias'];
        $dydAntecedentes = $dydModulos['antecedentes'];

        // Completa as 12 classes clássicas do PHB (5 que faltavam) + traços
        // de classe por nível (1-20) + uma lista bem mais ampla de magias --
        // separado da estrutura acima pela mesma razão do Krigers (ver
        // KrigersClassesAdicionaisSeeder): é conteúdo, não estrutura nova.
        // Ver database/seeders/DndClassesEMagiasSeeder.php.
        (new DndClassesEMagiasSeeder())->seed($dyd, $criador, $dydClasses, $dydModulos['habilidades'], $dydMagias);

        // Tormenta20 ganhou o mesmo tratamento do D&D: estrutura completa
        // (atributos, combate com PV/PM/Defesa, perícias treináveis incluindo
        // os testes de resistência, magias por Círculo/Tradição, divindades
        // de Arton, classes e raças do livro básico) num seeder dedicado.
        // Ver database/seeders/TormentaSistemaSeeder.php e
        // docs/decisoes-estruturais.md.
        $tormentaModulos = (new TormentaSistemaSeeder())->seed($sistemaTormenta, $criador);

        // Completa as 14 classes com poderes por nível (1-20) + lista de
        // magias ampliada (1º ao 5º Círculo) -- separado da estrutura acima
        // pela mesma razão do D&D/Krigers: é conteúdo, não estrutura nova.
        // Ver database/seeders/TormentaClassesEMagiasSeeder.php.
        (new TormentaClassesEMagiasSeeder())->seed($sistemaTormenta, $criador, $tormentaModulos['classes'], $tormentaModulos['habilidades'], $tormentaModulos['magias']);

        // "Krigers" é o homebrew de verdade do próprio usuário -- estrutura
        // completa (módulos/campos replicando o que já foi cadastrado à mão
        // pelo Painel do Criador, incluindo a classe Caçador com todas as
        // habilidades) num seeder dedicado, substituindo o antigo
        // placeholder "Kriger" (só nomes soltos, sem Campo nenhum). Ver
        // database/seeders/KrigersSistemaSeeder.php e docs/decisoes-estruturais.md.
        $krigersModulos = (new KrigersSistemaSeeder())->seed($krigers, $criador);

        // Demais 17 classes do homebrew (Furioso, Guerreiro, Mago, etc.) +
        // as 15 Antecedentes do material de regras -- separado da estrutura
        // acima porque é conteúdo transcrito de documentos externos
        // (Google Docs/OneDrive do usuário), não estrutura do sistema. Ver
        // database/seeders/KrigersClassesAdicionaisSeeder.php.
        (new KrigersClassesAdicionaisSeeder())->seed(
            $krigers,
            $criador,
            $krigersModulos['classes'],
            $krigersModulos['habilidades'],
            $krigersModulos['magias'],
            $krigersModulos['antecedentes'],
        );

        // Tabela de equipamento mundano (armas, armaduras/escudos, munições
        // e poções) -- também transcrita de documento externo do usuário,
        // mesma razão de separação da KrigersClassesAdicionaisSeeder acima.
        // Ver database/seeders/KrigersItensSeeder.php.
        (new KrigersItensSeeder())->seed($krigers, $criador, $krigersModulos['itens']);

        // ═══════════════════════════════════════════════════════════════════════
        //  PERSONAGENS DO JOGADOR DE TESTE (alimenta o Painel do Jogador)
        // ═══════════════════════════════════════════════════════════════════════
        $buscarConteudo = fn (Modulo $modulo, string $nome) => ModuloConteudo::where('modulo_id', $modulo->id)
            ->where('nome', $nome)
            ->first();

        // preenche Atributos + Combate + Perícias (módulos papel=ficha) de
        // um personagem de uma vez -- mesmo formato que
        // App\Livewire\Jogador\FichaEditor grava (1 linha por campo, valor
        // sempre string). "Iniciativa"/"Bônus de Proficiência"/perícias/
        // salvaguardas SEM valor bruto aqui de propósito -- são
        // modo=formula travada, calculadas ao vivo, nunca gravadas em
        // FichaCampo (só "Treinado em X" é livre/gravável). is_bool() nos
        // 3 loops -- (string) false vira '' em PHP, não '0'.
        $preencherFicha = function (Ficha $ficha, array $atributos, array $combate, array $pericias = []) use ($dydModulos) {
            $camposAtributos = $dydModulos['atributos']->campos->keyBy('nome');
            $camposCombate   = $dydModulos['combate']->campos->keyBy('nome');
            $camposPericias  = $dydModulos['pericias']->campos->keyBy('nome');

            $gravar = fn ($campos, $nome, $valor) => FichaCampo::create([
                'ficha_id' => $ficha->id, 'campo_id' => $campos[$nome]->id,
                'valor' => is_bool($valor) ? ($valor ? '1' : '0') : (string) $valor,
            ]);

            foreach ($atributos as $nome => $valor) {
                $gravar($camposAtributos, $nome, $valor);
            }

            foreach ($combate as $nome => $valor) {
                $gravar($camposCombate, $nome, $valor);
            }

            foreach ($pericias as $nome => $valor) {
                $gravar($camposPericias, "Treinado em {$nome}", $valor);
            }
        };

        $aldric = Ficha::create(['jogador_id' => $jogador->id, 'nome' => 'Aldric', 'sistema_id' => $dyd->id]);
        $aldric->conteudos()->attach($buscarConteudo($dydClasses, 'Guerreiro')->id, ['level' => 7]);
        $aldric->conteudos()->attach($buscarConteudo($dydRacas, 'Elfo')->id);
        $aldric->conteudos()->attach($buscarConteudo($dydAntecedentes, 'Soldado')->id);
        $preencherFicha(
            $aldric,
            [
                'Força' => 18, 'Destreza' => 14, 'Constituição' => 16, 'Inteligência' => 10, 'Sabedoria' => 12, 'Carisma' => 8,
                'Treinado em Salvaguarda de Força' => true, 'Treinado em Salvaguarda de Constituição' => true,
            ],
            ['Pontos de Vida' => 68, 'Classe de Armadura' => 18, 'Deslocamento (m)' => 9, 'Inspiração' => false],
            ['Atletismo' => true, 'Intimidação' => true, 'Percepção' => true]
        );

        $sylaveth = Ficha::create(['jogador_id' => $jogador->id, 'nome' => 'Sylaveth', 'sistema_id' => $dyd->id]);
        $sylaveth->conteudos()->attach($buscarConteudo($dydClasses, 'Mago')->id, ['level' => 5]);
        $sylaveth->conteudos()->attach($buscarConteudo($dydRacas, 'Humano')->id);
        $sylaveth->conteudos()->attach($buscarConteudo($dydAntecedentes, 'Sábio')->id);
        $sylaveth->conteudos()->attach($buscarConteudo($dydMagias, 'Bola de Fogo')->id);
        $sylaveth->conteudos()->attach($buscarConteudo($dydMagias, 'Mísseis Mágicos')->id);
        $preencherFicha(
            $sylaveth,
            [
                'Força' => 8, 'Destreza' => 14, 'Constituição' => 12, 'Inteligência' => 18, 'Sabedoria' => 10, 'Carisma' => 12,
                'Treinado em Salvaguarda de Inteligência' => true, 'Treinado em Salvaguarda de Sabedoria' => true,
            ],
            ['Pontos de Vida' => 27, 'Classe de Armadura' => 12, 'Deslocamento (m)' => 9, 'Inspiração' => true],
            ['Arcanismo' => true, 'História' => true, 'Investigação' => true]
        );

        $brenn = Ficha::create(['jogador_id' => $jogador->id, 'nome' => 'Brenn', 'sistema_id' => $dyd->id]);
        $brenn->conteudos()->attach($buscarConteudo($dydClasses, 'Druida')->id, ['level' => 3]);
        $brenn->conteudos()->attach($buscarConteudo($dydRacas, 'Anão')->id);
        $brenn->conteudos()->attach($buscarConteudo($dydAntecedentes, 'Herói do Povo')->id);
        $preencherFicha(
            $brenn,
            [
                'Força' => 10, 'Destreza' => 12, 'Constituição' => 16, 'Inteligência' => 10, 'Sabedoria' => 16, 'Carisma' => 8,
                'Treinado em Salvaguarda de Inteligência' => true, 'Treinado em Salvaguarda de Sabedoria' => true,
            ],
            ['Pontos de Vida' => 24, 'Classe de Armadura' => 14, 'Deslocamento (m)' => 7.5, 'Inspiração' => false],
            ['Natureza' => true, 'Sobrevivência' => true, 'Lidar com Animais' => true]
        );

        // 4º personagem (mantido do arquivo original, agora completa o total de 4)
        Ficha::create(['jogador_id' => $jogador->id, 'nome' => 'HIM', 'sistema_id' => $krigers->id]);

        // Jogador de teste entra em 2 campanhas (as mesmas que ele mesmo mestra,
        // só que aqui como participante) -- bate com "Campanhas: 2" do painel
        CampanhaJogador::create(['campanha_id' => $strahd->id, 'jogador_id' => $jogador->id, 'ficha_id' => $aldric->id]);
        CampanhaJogador::create(['campanha_id' => $campanhaTormenta->id, 'jogador_id' => $jogador->id, 'ficha_id' => $brenn->id]);

        // "Sessões Jogadas": presença em TODAS as sessões dessas 2 campanhas
        // (20 do Strahd + 18 da Tormenta = 38, batendo com o painel estático)
        foreach (Sessao::where('campanha_id', $strahd->id)->get() as $sessao) {
            SessaoJogador::create([
                'sessao_id'  => $sessao->id,
                'jogador_id' => $jogador->id,
                'ficha_id'   => $aldric->id,
                'presente'   => true,
            ]);
        }

        foreach (Sessao::where('campanha_id', $campanhaTormenta->id)->get() as $sessao) {
            SessaoJogador::create([
                'sessao_id'  => $sessao->id,
                'jogador_id' => $jogador->id,
                'ficha_id'   => $brenn->id,
                'presente'   => true,
            ]);
        }

        // ═══════════════════════════════════════════════════════════════════════
        //  NOTAS DO MESTRE DE TESTE (alimenta o Painel do Mestre + backlinks)
        // ═══════════════════════════════════════════════════════════════════════
        $notaVilao = Nota::create([
            'autor_id'     => $user->id,
            'campanha_id'  => $strahd->id,
            'contexto'     => 'mestre',
            'titulo'       => 'Conde Strahd von Zarovich',
            'conteudo'     => "O antagonista principal da campanha. Vampiro ancestral, governante de Barovia.\n\nVeja também [[Castelo Ravenloft]].",
            'tipo'         => 'npc',
            'visibilidade' => 'privada',
            'favorita'     => true,
        ]);

        $notaCastelo = Nota::create([
            'autor_id'     => $user->id,
            'campanha_id'  => $strahd->id,
            'contexto'     => 'mestre',
            'titulo'       => 'Castelo Ravenloft',
            'conteudo'     => 'A fortaleza de [[Conde Strahd von Zarovich]], no topo da montanha.',
            'tipo'         => 'cidade',
            'visibilidade' => 'privada',
            'fixada'       => true,
        ]);

        Nota::create([
            'autor_id'     => $user->id,
            'campanha_id'  => $theros->id,
            'contexto'     => 'mestre',
            'titulo'       => 'Panteão de Theros',
            'conteudo'     => 'Os deuses gregos que regem esse plano de existência.',
            'tipo'         => 'lore',
            'visibilidade' => 'jogadores',
        ]);

        // O parser de [[links]] roda no evento "saved" do model Nota, mas
        // WithoutModelEvents desliga isso durante o seed -- por isso chamamos
        // na mão, só pra essas duas que realmente se citam.
        // $notaVilao->sincronizarLinks();
        // $notaCastelo->sincronizarLinks();

        // ═══════════════════════════════════════════════════════════════════════
        //  NOTAS DO JOGADOR DE TESTE (alimenta "Notas: 7" no Painel do Jogador)
        // ═══════════════════════════════════════════════════════════════════════
        $notasJogador = [
            ['titulo' => 'Inventário de Aldric',        'tipo' => 'personagem', 'campanha_id' => $strahd->id,  'favorita' => true],
            ['titulo' => 'Grimório de Sylaveth',        'tipo' => 'personagem', 'campanha_id' => $strahd->id],
            ['titulo' => 'Ervas de Brenn',              'tipo' => 'personagem', 'campanha_id' => $campanhaTormenta->id],
            ['titulo' => 'Aliança com os Vistani',      'tipo' => 'lore',       'campanha_id' => $strahd->id,  'fixada' => true],
            ['titulo' => 'Mapa de Barovia (rascunho)',  'tipo' => 'lore',       'campanha_id' => $strahd->id],
            ['titulo' => 'Ideias pra próxima sessão',   'tipo' => 'geral',      'campanha_id' => null],
            ['titulo' => 'Lembrete: comprar poções',    'tipo' => 'geral',      'campanha_id' => null],
        ];

        foreach ($notasJogador as $n) {
            Nota::create([
                'autor_id'     => $user->id,
                'campanha_id'  => $n['campanha_id'],
                'contexto'     => 'jogador',
                'titulo'       => $n['titulo'],
                'conteudo'     => 'Anotação de exemplo para "' . $n['titulo'] . '".',
                'tipo'         => $n['tipo'],
                'visibilidade' => 'privada',
                'favorita'     => $n['favorita'] ?? false,
                'fixada'       => $n['fixada'] ?? false,
            ]);
        }

        // ── Campanhas de OUTROS mestres usando os sistemas do criador ───────────
        // "Usos pela Comunidade" no Painel do Criador.
        Campanha::create([
            'mestre_id'  => $mestresExtras[0]->id,
            'sistema_id' => $dyd->id,
            'nome'       => 'Mesa de Sábado',
            'codigo'     => 'sabado1',
            'status'     => 'ativa',
        ]);

        Campanha::create([
            'mestre_id'  => $mestresExtras[1]->id,
            'sistema_id' => $dyd->id,
            'nome'       => 'Ecos de Barovia',
            'codigo'     => 'ecos001',
            'status'     => 'ativa',
        ]);

        Campanha::create([
            'mestre_id'  => $mestresExtras[2]->id,
            'sistema_id' => $sistemaTormenta->id,
            'nome'       => 'Guardiões de Arton',
            'codigo'     => 'arton001',
            'status'     => 'ativa',
        ]);

        // ═══════════════════════════════════════════════════════════════════════
        //  ESTRUTURAS + LAYOUTS DE EXEMPLO (alimenta "Minhas Estruturas"/
        //  "Explorar Estruturas" e "Meus Layouts"/"Explorar Layouts" no
        //  painel do Mestre). Ver database/seeders/MapasEEstruturasSeeder.php.
        // ═══════════════════════════════════════════════════════════════════════
        (new MapasEEstruturasSeeder())->seed($mestre, $mestresExtras);
    }
}