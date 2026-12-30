<?php

use App\Http\Controllers\BibliotecaController;
use App\Http\Controllers\CalendarioController;
use App\Http\Controllers\ContaController;
use App\Http\Controllers\EmailDecisionController;
use App\Http\Controllers\FontesNoticiasController;
use App\Http\Controllers\LigacoesController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\MontagemController;
use App\Http\Controllers\MusicasController;
use App\Http\Controllers\NoticiasIaController;
use App\Http\Controllers\PainelController;
use App\Http\Controllers\ParceirosController;
use App\Http\Controllers\PostDecisionController;
use App\Http\Controllers\PostEditorController;
use App\Http\Controllers\PostImagensController;
use App\Http\Controllers\PostParceirosController;
use App\Http\Controllers\PostRequestController;
use App\Http\Controllers\VideosBibliotecaController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/entrar', [LoginController::class, 'show'])->name('login');
    Route::post('/entrar', [LoginController::class, 'login'])->middleware('throttle:login');
});

// Aprovar / pedir alteração a partir do email: link assinado (válido 7 dias), sem entrar no painel.
Route::middleware(['signed:relative', 'throttle:30,1'])->group(function () {
    Route::get('/email/posts/{post}/{acao}', [EmailDecisionController::class, 'show'])
        ->whereIn('acao', EmailDecisionController::ACOES)->name('email.decisao');
    Route::post('/email/posts/{post}/{acao}', [EmailDecisionController::class, 'store'])
        ->whereIn('acao', EmailDecisionController::ACOES);
});

// auth.session: quando a palavra-passe muda, as sessões abertas noutros computadores terminam.
Route::middleware(['auth', 'auth.session'])->group(function () {
    Route::get('/', [PainelController::class, 'index'])->name('painel');
    Route::get('/ia/estado', [PainelController::class, 'estadoIa'])->name('ia.estado');
    Route::post('/sair', [LoginController::class, 'logout'])->name('logout');

    Route::post('/posts/{post}/aprovar', [PostDecisionController::class, 'approve'])->name('posts.approve');
    Route::post('/posts/{post}/rejeitar', [PostDecisionController::class, 'reject'])->name('posts.reject');
    Route::post('/posts/{post}/alterar', [PostDecisionController::class, 'requestChange'])->name('posts.change');
    Route::post('/posts/{post}/desfazer', [PostDecisionController::class, 'undo'])->name('posts.undo');
    Route::post('/posts/{post}/publicar-de-novo', [PostDecisionController::class, 'retryPublish'])->name('posts.retryPublish');
    Route::post('/posts/{post}/trocar-ideia', [PostDecisionController::class, 'swapIdea'])->name('posts.swap')->middleware('throttle:ia');
    Route::post('/posts/{post}/descartar', [PostDecisionController::class, 'discard'])->name('posts.discard');
    Route::post('/posts/{post}/ia-fazer', [PostDecisionController::class, 'aiMake'])->name('posts.aiMake')->middleware('throttle:ia');

    Route::get('/calendario', [CalendarioController::class, 'index'])->name('calendario');
    Route::post('/calendario/propor-ideias', [CalendarioController::class, 'proporIdeias'])->name('calendario.propor')->middleware('throttle:ia');

    // Biblioteca da NEXUS (fotos próprias, produtos, logótipos de parceiros).
    Route::get('/biblioteca', [BibliotecaController::class, 'index'])->name('biblioteca');
    Route::post('/biblioteca', [BibliotecaController::class, 'store'])->name('biblioteca.store');
    Route::get('/biblioteca/lista', [BibliotecaController::class, 'lista'])->name('biblioteca.lista');
    Route::post('/biblioteca/videos', [VideosBibliotecaController::class, 'store'])->name('biblioteca.videos.store');
    Route::get('/biblioteca/videos/estado', [VideosBibliotecaController::class, 'estado'])->name('biblioteca.videos.estado');
    Route::post('/biblioteca/{imagem}', [BibliotecaController::class, 'update'])->name('biblioteca.update')->whereNumber('imagem');
    Route::post('/biblioteca/{imagem}/remover', [BibliotecaController::class, 'destroy'])->name('biblioteca.destroy');
    Route::get('/musicas', [MusicasController::class, 'index'])->name('musicas');
    Route::post('/musicas', [MusicasController::class, 'store'])->name('musicas.store');
    Route::post('/musicas/bocados', [MusicasController::class, 'bocado'])->name('musicas.bocados');
    Route::post('/musicas/{musica}/remover', [MusicasController::class, 'destroy'])->name('musicas.destroy');
    Route::post('/posts/{post}/biblioteca', [BibliotecaController::class, 'usar'])->name('posts.biblioteca');

    // A minha conta (os utilizadores e os acessos gerem-se na Gestão do portal; a página Utilizadores saiu a 17 dez).
    Route::get('/conta', [ContaController::class, 'show'])->name('conta');
    Route::post('/conta', [ContaController::class, 'update'])->name('conta.update');
    Route::post('/conta/palavra-passe', [ContaController::class, 'password'])->name('conta.password')->middleware('throttle:10,1');

    // Criar e editar posts no painel (modelos + legenda + data).
    Route::get('/posts/novo', [PostEditorController::class, 'create'])->name('posts.create');
    Route::post('/posts', [PostEditorController::class, 'store'])->name('posts.store');
    Route::get('/posts/{post}/editar', [PostEditorController::class, 'edit'])->name('posts.edit');
    Route::post('/posts/{post}/editar', [PostEditorController::class, 'update'])->name('posts.update');
    Route::post('/posts/{post}/montagem', [MontagemController::class, 'update'])->name('posts.montagem');
    Route::post('/posts/{post}/montagem/ia', [MontagemController::class, 'ia'])->name('posts.montagem.ia')->middleware('throttle:ia');
    Route::get('/posts/{post}/montagem/estado', [MontagemController::class, 'estado'])->name('posts.montagem.estado');
    Route::get('/montagens/biblioteca', [MontagemController::class, 'biblioteca'])->name('montagens.biblioteca');
    Route::post('/posts/{post}/modelo', [PostEditorController::class, 'useTemplate'])->name('posts.template');
    Route::post('/posts/{post}/imagens', [PostImagensController::class, 'upload'])->name('posts.upload');
    Route::post('/posts/{post}/enviar', [PostEditorController::class, 'submit'])->name('posts.submit');
    Route::post('/posts/{post}/eliminar', [PostEditorController::class, 'destroy'])->name('posts.destroy');
    Route::post('/posts/{post}/parceiros', [PostParceirosController::class, 'partners'])->name('posts.partners');
    Route::get('/posts/{post}/email-parceiros', [PostParceirosController::class, 'partnersPreview'])->name('posts.partnersPreview');
    Route::post('/posts/{post}/parceiros/teste', [PostParceirosController::class, 'partnersTest'])->name('posts.partnersTest')->middleware('throttle:10,1');

    // Notícias de IA: resumo do agente (segunda e quinta-feira)
    Route::get('/noticias-ia', [NoticiasIaController::class, 'index'])->name('noticias');
    Route::post('/noticias-ia/{noticia}/interesse', [NoticiasIaController::class, 'interesse'])->name('noticias.interesse')
        ->whereNumber('noticia');
    Route::post('/noticias-ia/recolher', [NoticiasIaController::class, 'recolher'])->name('noticias.recolher')->middleware('throttle:6,1');
    Route::post('/noticias-ia/fontes', [FontesNoticiasController::class, 'store'])->name('noticias.fontes.store')->middleware('throttle:10,1');
    Route::delete('/noticias-ia/fontes/{fonte}', [FontesNoticiasController::class, 'destroy'])->name('noticias.fontes.destroy');

    // Ligar redes: as contas da Meta onde o painel publica (só administradores do portal)
    Route::middleware('can:ligar-redes')->prefix('ligacoes')->group(function () {
        Route::get('/', [LigacoesController::class, 'index'])->name('ligacoes');
        Route::post('/app', [LigacoesController::class, 'app'])->name('ligacoes.app');
        Route::post('/ligar', [LigacoesController::class, 'ligar'])->name('ligacoes.ligar');
        Route::get('/volta', [LigacoesController::class, 'volta'])->name('ligacoes.volta')->middleware('throttle:20,1');
        Route::post('/pagina', [LigacoesController::class, 'pagina'])->name('ligacoes.pagina');
        Route::post('/redes/{rede}', [LigacoesController::class, 'rede'])->name('ligacoes.rede')->whereIn('rede', array_keys(LigacoesController::REDES));
        Route::post('/testar', [LigacoesController::class, 'testar'])->name('ligacoes.testar')->middleware('throttle:10,1');
        Route::post('/desligar', [LigacoesController::class, 'desligar'])->name('ligacoes.desligar');
    });

    // Parceiros: quem recebe os posts por email
    Route::get('/parceiros', [ParceirosController::class, 'index'])->name('parceiros');
    Route::post('/parceiros', [ParceirosController::class, 'store'])->name('parceiros.store');
    Route::post('/parceiros/importar', [ParceirosController::class, 'importar'])->name('parceiros.importar');
    Route::post('/parceiros/{parceiro}/estado', [ParceirosController::class, 'estado'])->name('parceiros.estado');
    Route::post('/parceiros/{parceiro}/remover', [ParceirosController::class, 'destroy'])->name('parceiros.destroy');
    Route::post('/posts/{post}/data', [PostEditorController::class, 'reschedule'])->name('posts.date');
    Route::get('/imagens/procurar', [PostImagensController::class, 'searchImages'])->name('images.search')->middleware('throttle:60,1');
    Route::post('/posts/{post}/imagens/pexels', [PostImagensController::class, 'useStockImage'])->name('posts.stock');
    Route::post('/posts/{post}/imagens/endereco', [PostImagensController::class, 'fromUrl'])->name('posts.fromUrl')->middleware('throttle:20,1');
    Route::post('/posts/{post}/legenda-ia', [PostEditorController::class, 'captionAi'])->name('posts.captionAi')->middleware('throttle:30,1');
    Route::post('/posts/{post}/outra-foto', [PostImagensController::class, 'otherPhoto'])->name('posts.otherPhoto')->middleware('throttle:20,1');

    Route::post('/pedidos', [PostRequestController::class, 'store'])->name('requests.store')->middleware('throttle:ia');
    Route::post('/pedidos/{pedido}/repetir', [PostRequestController::class, 'retry'])->name('requests.retry')->middleware('throttle:ia');
});
