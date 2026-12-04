<?php

use App\Http\Controllers\Admin\OpinionEscapeRoomController;
use App\Http\Controllers\Admin\PartidaEscapeRoomAdminController;
use App\Http\Controllers\Admin\SugerenciaAdminController;
use App\Http\Controllers\PartidaEscapeRoomController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProyectoController;
use App\Http\Controllers\RecursoController;
use App\Http\Controllers\SugerenciaController;
use App\Models\Proyecto;
use App\Support\InstagramUltimoPost;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

Route::get('/', fn () => view('inicio', [
    'proyectos' => Proyecto::publicados()->take(3)->get(),
]))->name('inicio');
Route::get('/proyectos', [ProyectoController::class, 'index'])->name('proyectos.index');
Route::get('/proyectos/{proyecto}', [ProyectoController::class, 'show'])->name('proyectos.show');
Route::get('/recursos', [RecursoController::class, 'index'])->name('recursos.index');
Route::get('/recursos/{recurso}', [RecursoController::class, 'show'])->name('recursos.show');
// Imagen del último post de Instagram, servida desde aquí para no cargar nada de Meta en la landing.
Route::get('/redes/instagram.jpg', function (InstagramUltimoPost $instagram) {
    abort_unless($instagram->tieneImagen(), 404);

    return response()->file(Storage::disk('local')->path(InstagramUltimoPost::RUTA_IMAGEN), [
        'Cache-Control' => 'public, max-age=3600',
    ]);
})->name('redes.instagram.imagen');
Route::get('/buzon', [SugerenciaController::class, 'create'])->name('sugerencias.create');
Route::post('/sugerencias', [SugerenciaController::class, 'store'])
    ->middleware('throttle:buzon')
    ->name('sugerencias.store');

Route::view('/privacidad', 'privacidad')->name('privacidad');
// Escape room del 30 de noviembre: es una web estática independiente (public/juegos/escape-room/),
// publicable también en GitHub Pages. Se apunta a index.html y no a la carpeta porque Laravel quita la
// barra final de las redirecciones, y sin ella fallarían las rutas relativas del juego (styles.css…).
Route::redirect('/escape-room', '/juegos/escape-room/index.html')->name('escape-room');
// Guía docente del escape room: página estática con sus PDF (guía completa y ficha del alumnado).
Route::redirect('/escape-room/guia-docente', '/juegos/escape-room/guia-docente/index.html')->name('escape-room.guia-docente');
// Métricas de las partidas, solo si se ha aceptado el aviso del juego. La página del juego es estática y no
// lleva token CSRF; no hay sesión ni cuenta que proteger: la petición solo guarda la propia partida.
Route::post('/escape-room/partidas', [PartidaEscapeRoomController::class, 'store'])
    ->withoutMiddleware(ValidateCsrfToken::class)
    ->middleware('throttle:escape-room')
    ->name('escape-room.partidas.store');

Route::get('/dashboard', function () {
    return view('dashboard');
})->middleware(['auth', 'verified'])->name('dashboard');

// Panel de revisión: solo usuarios con es_revisor = true (ver AppServiceProvider).
Route::middleware(['auth', 'verified', 'can:revisar-sugerencias'])->group(function () {
    Route::get('/sugerencias', [SugerenciaAdminController::class, 'index'])->name('admin.sugerencias.index');
    // withTrashed: permite abrir también las sugerencias que están en la papelera.
    Route::get('/sugerencias/{sugerencia}', [SugerenciaAdminController::class, 'show'])
        ->withTrashed()
        ->name('admin.sugerencias.show');
    Route::get('/escape-room/partidas', [PartidaEscapeRoomAdminController::class, 'index'])
        ->name('admin.escape-room.partidas');
    Route::get('/escape-room/partidas/exportar', [PartidaEscapeRoomAdminController::class, 'exportar'])
        ->name('admin.escape-room.partidas.exportar');
    Route::get('/escape-room/opiniones', [OpinionEscapeRoomController::class, 'index'])
        ->name('admin.escape-room.opiniones');
    Route::view('/metricas-ia', 'admin.metricas-ia')->name('admin.metricas-ia');
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
