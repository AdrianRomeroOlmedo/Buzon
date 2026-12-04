<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PartidaEscapeRoom;
use App\Support\EstadisticasPartidasEscapeRoom;
use App\Support\ExportacionEscapeRoom;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PartidaEscapeRoomAdminController extends Controller
{
    /**
     * Métricas de juego de las partidas: tiempos, fallos y pistas, en conjunto y partida a partida.
     */
    public function index(Request $request): View
    {
        $soloFinalizadas = $request->boolean('finalizadas');

        return view('admin.escape-room.partidas', [
            'resumen' => EstadisticasPartidasEscapeRoom::resumen($this->partidas($soloFinalizadas)->latest('fecha_aceptacion')->get()),
            'modulos' => EstadisticasPartidasEscapeRoom::MODULOS,
            'soloFinalizadas' => $soloFinalizadas,
        ]);
    }

    /**
     * Descarga en CSV las mismas partidas que se ven en la página (todas o solo las finalizadas).
     */
    public function exportar(Request $request): StreamedResponse
    {
        $soloFinalizadas = $request->boolean('finalizadas');
        $partidas = $this->partidas($soloFinalizadas)->orderBy('fecha_aceptacion')->orderBy('id')->get();
        $nombre = 'operacion-verdad-partidas'.($soloFinalizadas ? '-finalizadas' : '').'-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($partidas): void {
            $salida = fopen('php://output', 'wb');
            ExportacionEscapeRoom::escribir($salida, $partidas);
            fclose($salida);
        }, $nombre, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return Builder<PartidaEscapeRoom>
     */
    private function partidas(bool $soloFinalizadas): Builder
    {
        return PartidaEscapeRoom::query()->when($soloFinalizadas, fn (Builder $consulta) => $consulta->where('finalizada', true));
    }
}
