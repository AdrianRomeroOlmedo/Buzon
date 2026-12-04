<?php

namespace App\Support;

use App\Models\PartidaEscapeRoom;
use Illuminate\Support\Collection;

/**
 * CSV con todas las partidas del escape room «Operación Verdad» para analizarlas fuera del panel.
 *
 * - Una fila por partida: datos de juego, columnas calculadas y respuestas del cuestionario de opinión.
 * - Punto y coma y UTF-8 con BOM, como el CSV que descarga el propio juego (lo abre bien Excel en español).
 * - Un dato vacío es «no disponible», nunca cero.
 */
final class ExportacionEscapeRoom
{
    /**
     * Columnas de `datos` que envía el juego (ver `datosPartida()` en public/juegos/escape-room/app.js),
     * en su orden. `codigo_partida`, `version_web` y `estado` salen de la tabla.
     *
     * @var list<string>
     */
    public const COLUMNAS_DATOS = [
        'fecha_inicio', 'modulos_restaurados', 'tiempo_total_min', 'tiempo_hasta_ahora_min', 'tiempo_agotado',
        'bateria_restante', 'tiempo_activo_min', 'pistas_total', 'pistas_m1', 'pistas_m2', 'pistas_m3',
        'm1_aciertos_primer_intento', 'm1_rondas_respondidas', 'm1_respuestas_incorrectas',
        'm2_aciertos_primer_intento', 'm2_rondas_respondidas', 'm2_respuestas_incorrectas',
        'm3_correctas_primera_comprobacion', 'm3_comprobaciones', 'm3_comprobaciones_con_errores', 'm3_conexiones_incorrectas',
        'm4_correctas_primera_correccion', 'm4_correcciones', 'm4_correcciones_con_errores', 'm4_respuestas_incorrectas',
        'codigos_incorrectos', 'cuestionario_opinion',
    ];

    /** Columnas de `datos` que no se repiten porque ya salen de la tabla. */
    private const DATOS_REPETIDOS = ['codigo_partida', 'version_web', 'estado'];

    /**
     * Escribe el CSV completo (con BOM) en un recurso abierto, p. ej. php://output.
     *
     * @param  resource  $salida
     * @param  Collection<int, PartidaEscapeRoom>  $partidas
     */
    public static function escribir($salida, Collection $partidas): void
    {
        $cabecera = self::cabecera(self::columnasExtra($partidas));

        fwrite($salida, "\u{FEFF}");
        fputcsv($salida, $cabecera, ';', '"', '', "\r\n");
        foreach ($partidas as $partida) {
            $fila = self::fila($partida);
            fputcsv($salida, array_map(fn (string $columna): string => $fila[$columna] ?? '', $cabecera), ';', '"', '', "\r\n");
        }
    }

    /**
     * @return array<string, string>
     */
    private static function fila(PartidaEscapeRoom $partida): array
    {
        $datos = $partida->datos ?? [];
        $opinion = $partida->opinion ?? [];
        $zona = config('app.timezone');

        $fila = [
            'codigo' => $partida->codigo,
            'fecha_aceptacion' => $partida->fecha_aceptacion?->copy()->setTimezone($zona)->format('Y-m-d H:i:s') ?? '',
            'ultimo_envio' => $partida->updated_at?->copy()->setTimezone($zona)->format('Y-m-d H:i:s') ?? '',
            'version_web' => (string) $partida->version_web,
            'version_aviso' => (string) $partida->version_aviso,
            'estado' => (string) $partida->estado,
            'finalizada' => $partida->finalizada ? 'si' : 'no',
            'modulo_abandono' => ! $partida->finalizada && preg_match('/módulo (\d+)/u', (string) $partida->estado, $coincidencia) === 1 ? $coincidencia[1] : '',
        ];

        foreach ($datos as $columna => $valor) {
            if (! in_array($columna, self::DATOS_REPETIDOS, true)) {
                $fila[$columna] = self::texto($valor);
            }
        }

        $fallos = EstadisticasPartidasEscapeRoom::fallosTotales($partida);
        $fila['fallos_total'] = $fallos === null ? '' : (string) $fallos;
        $fila['m1_pct_primer_intento'] = self::porcentaje($datos['m1_aciertos_primer_intento'] ?? null, $datos['m1_rondas_respondidas'] ?? null);
        $fila['m2_pct_primer_intento'] = self::porcentaje($datos['m2_aciertos_primer_intento'] ?? null, $datos['m2_rondas_respondidas'] ?? null);

        $fila['cuestionario_version'] = self::texto($opinion['cuestionario_version'] ?? '');
        $valoradas = [];
        $noValorables = 0;
        foreach (array_keys(CuestionarioOpinionEscapeRoom::ITEMS) as $numero) {
            $valor = trim(self::texto($opinion["item_{$numero}"] ?? ''));
            $fila["item_{$numero}"] = $valor;
            if ($valor === 'NV') {
                $noValorables++;
            } elseif (in_array($valor, ['1', '2', '3', '4', '5'], true)) {
                $valoradas[] = $valor;
            }
        }
        $fila['items_valorados'] = (string) count($valoradas);
        $fila['items_nv'] = (string) $noValorables;
        $fila['respuestas_iguales'] = count($valoradas) >= 2 && count(array_unique($valoradas)) === 1 ? 'si' : 'no';
        foreach (array_keys(CuestionarioOpinionEscapeRoom::ABIERTAS) as $numero) {
            $fila["pregunta_{$numero}"] = trim(self::texto($opinion["pregunta_{$numero}"] ?? ''));
        }

        return $fila;
    }

    /**
     * Columnas de `datos` que no están en COLUMNAS_DATOS (si el juego añade alguna nueva).
     *
     * @param  Collection<int, PartidaEscapeRoom>  $partidas
     * @return list<string>
     */
    private static function columnasExtra(Collection $partidas): array
    {
        return $partidas->flatMap(fn (PartidaEscapeRoom $partida): array => array_keys($partida->datos ?? []))
            ->unique()
            ->reject(fn (string $columna): bool => in_array($columna, [...self::COLUMNAS_DATOS, ...self::DATOS_REPETIDOS], true))
            ->sort()
            ->values()
            ->all();
    }

    /**
     * @param  list<string>  $extra
     * @return list<string>
     */
    private static function cabecera(array $extra): array
    {
        return [
            'codigo', 'fecha_aceptacion', 'ultimo_envio', 'version_web', 'version_aviso', 'estado', 'finalizada', 'modulo_abandono',
            ...self::COLUMNAS_DATOS,
            ...$extra,
            'fallos_total', 'm1_pct_primer_intento', 'm2_pct_primer_intento',
            'cuestionario_version',
            ...array_map(fn (int $numero): string => "item_{$numero}", array_keys(CuestionarioOpinionEscapeRoom::ITEMS)),
            'items_valorados', 'items_nv', 'respuestas_iguales',
            ...array_map(fn (int $numero): string => "pregunta_{$numero}", array_keys(CuestionarioOpinionEscapeRoom::ABIERTAS)),
        ];
    }

    private static function porcentaje(mixed $aciertos, mixed $total): string
    {
        return is_numeric($aciertos) && is_numeric($total) && (int) $total > 0
            ? (string) (int) round((int) $aciertos / (int) $total * 100)
            : '';
    }

    private static function texto(mixed $valor): string
    {
        return match (true) {
            $valor === null => '',
            is_bool($valor) => $valor ? 'si' : 'no',
            default => (string) $valor,
        };
    }
}
