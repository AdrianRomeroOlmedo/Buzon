<?php

namespace Tests\Feature;

use App\Models\PartidaEscapeRoom;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExportacionEscapeRoomTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    /**
     * @return array<string, array<string, string>> Filas del CSV por código de partida.
     */
    private function leerCsv(string $contenido): array
    {
        $this->assertStringStartsWith("\u{FEFF}", $contenido);

        $csv = fopen('php://memory', 'r+b');
        fwrite($csv, substr($contenido, 3));
        rewind($csv);
        $cabecera = fgetcsv($csv, null, ';', '"', '');
        $filas = [];
        while (($linea = fgetcsv($csv, null, ';', '"', '')) !== false) {
            $fila = array_combine($cabecera, $linea);
            $filas[$fila['codigo']] = $fila;
        }
        fclose($csv);

        return $filas;
    }

    private function revisor(): User
    {
        return User::factory()->revisor()->create();
    }

    public function test_solo_los_revisores_exportan_las_partidas(): void
    {
        $this->get(route('admin.escape-room.partidas.exportar'))->assertRedirect(route('login'));

        $this->actingAs(User::factory()->create())
            ->get(route('admin.escape-room.partidas.exportar'))
            ->assertForbidden();
    }

    public function test_la_pagina_enlaza_la_exportacion_con_el_filtro_aplicado(): void
    {
        PartidaEscapeRoom::factory()->create();

        $this->actingAs($this->revisor())
            ->get(route('admin.escape-room.partidas', ['finalizadas' => 1]))
            ->assertOk()
            ->assertSee(route('admin.escape-room.partidas.exportar', ['finalizadas' => 1]), false);
    }

    public function test_exporta_datos_columnas_calculadas_y_opinion(): void
    {
        PartidaEscapeRoom::factory()->create([
            'codigo' => 'OV-AAAA-AAAA',
            'estado' => 'Finalizada',
            'finalizada' => true,
            'datos' => [
                'codigo_partida' => 'OV-AAAA-AAAA', 'estado' => 'Finalizada', 'tiempo_total_min' => 18,
                'm1_aciertos_primer_intento' => 2, 'm1_rondas_respondidas' => 3, 'm1_respuestas_incorrectas' => 1,
                'm3_conexiones_incorrectas' => 2, 'codigos_incorrectos' => 0, 'cuestionario_opinion' => 'si',
            ],
            'opinion' => [
                'cuestionario_version' => 'Propuesta 1', 'item_1' => '4', 'item_2' => '4', 'item_3' => 'NV',
                'pregunta_13' => "La nave; sobre todo \"Vere\"\ny las pistas",
            ],
        ]);
        PartidaEscapeRoom::factory()->create([
            'codigo' => 'OV-BBBB-BBBB',
            'estado' => 'En curso, en el módulo 3',
            'datos' => ['estado' => 'En curso, en el módulo 3', 'tiempo_hasta_ahora_min' => 12, 'columna_nueva' => 'x'],
        ]);

        $respuesta = $this->actingAs($this->revisor())->get(route('admin.escape-room.partidas.exportar'));

        $respuesta->assertOk()->assertDownload();
        $this->assertStringStartsWith('text/csv', $respuesta->headers->get('Content-Type'));
        $partidas = $this->leerCsv($respuesta->streamedContent());

        $finalizada = $partidas['OV-AAAA-AAAA'];
        $this->assertSame('si', $finalizada['finalizada']);
        $this->assertSame('18', $finalizada['tiempo_total_min']);
        $this->assertSame('', $finalizada['tiempo_hasta_ahora_min']);
        $this->assertSame('67', $finalizada['m1_pct_primer_intento']);
        $this->assertSame('3', $finalizada['fallos_total']);
        $this->assertSame('NV', $finalizada['item_3']);
        $this->assertSame('2', $finalizada['items_valorados']);
        $this->assertSame('1', $finalizada['items_nv']);
        $this->assertSame('si', $finalizada['respuestas_iguales']);
        $this->assertSame("La nave; sobre todo \"Vere\"\ny las pistas", $finalizada['pregunta_13']);

        $this->assertSame('3', $partidas['OV-BBBB-BBBB']['modulo_abandono']);
        $this->assertSame('x', $partidas['OV-BBBB-BBBB']['columna_nueva']);
    }

    public function test_respeta_el_filtro_de_solo_finalizadas(): void
    {
        PartidaEscapeRoom::factory()->create(['codigo' => 'OV-FINA-LIZA', 'estado' => 'Finalizada', 'finalizada' => true]);
        PartidaEscapeRoom::factory()->create(['codigo' => 'OV-ENCU-RSO1']);

        $respuesta = $this->actingAs($this->revisor())->get(route('admin.escape-room.partidas.exportar', ['finalizadas' => 1]));

        $this->assertSame(['OV-FINA-LIZA'], array_keys($this->leerCsv($respuesta->streamedContent())));
    }
}
