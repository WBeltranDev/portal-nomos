<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Retiro del servicio dentro del periodo: Talento Humano registra la fecha de
 * corte, el informe llega hasta esa fecha y los días posteriores no reducen la nota.
 */
class FechaCorteRetiroTest extends TestCase
{
    private string $s;
    private int $anio = 2097;
    private int $idEvaluacion;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Requiere una base MySQL con el esquema institucional aplicado.');
        }

        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class);
        DB::beginTransaction();

        $this->s = 'C' . random_int(10000, 99999);
        $idUsuario = DB::table('usuario')->insertGetId(['username' => "tmp.corte.{$this->s}", 'password' => 'x', 'rol' => 'ADMINISTRADOR', 'activo' => 1]);
        session(['usuario_autenticado' => ['id_usuario' => $idUsuario, 'rol_activo' => 'admin', 'roles' => ['admin'], 'nombre_completo' => 'TH Prueba']]);

        $jefe = $this->persona('jefe');
        $ana = $this->persona('ana');
        $idPeriodo = DB::table('periodo')->insertGetId([
            'id_usuario_apertura' => $idUsuario, 'sistema' => 'RENDIMIENTO_LABORAL', 'anio' => $this->anio, 'semestre' => 2,
            'fecha_inicio' => "{$this->anio}-08-01", 'fecha_fin' => "{$this->anio}-12-31", 'estado' => 'ABIERTO',
        ]);
        $this->idEvaluacion = DB::table('evaluacion')->insertGetId([
            'id_periodo' => $idPeriodo, 'id_vinc_evaluado' => $ana, 'id_vinc_evaluador' => $jefe, 'tipo_evaluacion' => 'SEMESTRE_2',
            'fase_actual' => 4, 'concertacion_firmada' => 1, 'estado' => 'EN_PROCESO', 'es_traslado' => 0,
        ]);
        DB::table('compromiso')->insert([
            'id_evaluacion' => $this->idEvaluacion, 'numero_orden' => 1, 'descripcion' => 'Compromiso de prueba',
            'porcentaje_peso' => 100, 'calificacion_definitiva' => 100,
        ]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    private function persona(string $clave): int
    {
        $idUsuario = DB::table('usuario')->insertGetId(['username' => "tmp.corte.{$clave}.{$this->s}", 'password' => 'x', 'rol' => 'EVALUADO', 'activo' => 1]);
        $idFuncionario = DB::table('funcionario')->insertGetId([
            'id_usuario' => $idUsuario, 'tipo_documento' => 'CEDULA_CIUDADANIA', 'numero_doc' => (string) (7 * 10 ** 9 + (crc32($clave . $this->s) % 10 ** 8)),
            'nombres' => $clave, 'apellidos' => $this->s,
        ]);

        return DB::table('vinculacion')->insertGetId([
            'id_funcionario' => $idFuncionario, 'cargo' => 'PROFESIONAL', 'codigo_cargo' => 1, 'grado_cargo' => 1, 'nivel_jerarquico' => 'PROFESIONAL', 'area' => "AREA {$this->s}",
            'tipo_vinculacion' => 'PROVISIONALIDAD', 'sistema_evaluacion' => 'RENDIMIENTO_LABORAL', 'es_evaluador' => $clave === 'jefe' ? 1 : 0,
            'fecha_ingreso' => '2090-01-01', 'activa' => 1,
        ]);
    }

    private function corte(array $datos)
    {
        return $this->from('/dashboard')->post("/admin/evaluaciones/{$this->idEvaluacion}/fecha-corte", $datos);
    }

    public function test_registra_el_corte_y_el_informe_llega_hasta_el_retiro(): void
    {
        $this->corte(['fecha_corte' => "{$this->anio}-12-18", 'motivo_corte' => 'Renuncia aceptada mediante Resolución 123'])
            ->assertRedirect('/dashboard')->assertSessionHasNoErrors();

        $ev = DB::table('evaluacion')->where('id_evaluacion', $this->idEvaluacion)->first();
        $this->assertSame("{$this->anio}-12-18", $ev->fecha_corte);
        $this->assertSame('TH Prueba', $ev->fecha_corte_registrada_por);
        $this->assertTrue(DB::table('evaluacion_evento')->where('id_evaluacion', $this->idEvaluacion)->where('tipo_evento', 'FECHA_CORTE_REGISTRADA')->exists());

        $info = prepararInformeSemestral($this->idEvaluacion);
        $html = view('reportes.informe-semestral', ['info' => $info, 'generadoEn' => now()])->render();
        $this->assertStringContainsString('Periodo evaluado: 01/08/' . $this->anio . ' al 18/12/' . $this->anio, $html);
        $this->assertStringContainsString('Renuncia aceptada mediante Resolución 123', $html);
        $this->assertStringNotContainsString('al 31/12/' . $this->anio, $html);
    }

    public function test_los_dias_hasta_el_retiro_no_reducen_la_nota(): void
    {
        // Días laborados del 01/08 al 18/12: sin corte, el sistema prorratea.
        DB::table('evaluacion')->where('id_evaluacion', $this->idEvaluacion)->update(['dias_laborados' => 140]);
        $sinCorte = calcularNotaEvaluacion($this->idEvaluacion);
        $this->assertNotNull($sinCorte['nota_prorrateo']);

        $this->corte(['fecha_corte' => "{$this->anio}-12-18", 'motivo_corte' => 'Renuncia'])->assertSessionHasNoErrors();
        $conCorte = calcularNotaEvaluacion($this->idEvaluacion);
        $this->assertNull($conCorte['nota_prorrateo']);
        $this->assertSame($sinCorte['nota_final'], $conCorte['nota_final']);
    }

    public function test_valida_fecha_y_motivo(): void
    {
        $this->corte(['fecha_corte' => "{$this->anio}-12-18"])->assertSessionHasErrors('motivo_corte');
        $this->corte(['fecha_corte' => "{$this->anio}-07-31", 'motivo_corte' => 'x'])->assertSessionHasErrors('fecha_corte');
        $this->corte(['fecha_corte' => "{$this->anio}-12-31", 'motivo_corte' => 'x'])->assertSessionHasErrors('fecha_corte');
        $this->assertNull(DB::table('evaluacion')->where('id_evaluacion', $this->idEvaluacion)->value('fecha_corte'));
    }

    public function test_quitar_el_corte_devuelve_todo_el_periodo(): void
    {
        $this->corte(['fecha_corte' => "{$this->anio}-12-18", 'motivo_corte' => 'Renuncia'])->assertSessionHasNoErrors();
        $this->corte([])->assertSessionHasNoErrors();

        $this->assertNull(DB::table('evaluacion')->where('id_evaluacion', $this->idEvaluacion)->value('fecha_corte'));
        $info = prepararInformeSemestral($this->idEvaluacion);
        $this->assertSame("{$this->anio}-12-31", \Carbon\Carbon::parse($info['periodo']->fecha_fin)->toDateString());
    }

    public function test_solo_talento_humano_registra_el_corte(): void
    {
        session(['usuario_autenticado.rol_activo' => 'evaluador']);
        $this->corte(['fecha_corte' => "{$this->anio}-12-18", 'motivo_corte' => 'Renuncia'])->assertForbidden();
    }

    public function test_el_tablero_de_talento_humano_muestra_la_seccion(): void
    {
        $this->corte(['fecha_corte' => "{$this->anio}-12-18", 'motivo_corte' => 'Renuncia de prueba'])->assertSessionHasNoErrors();
        $this->get('/dashboard')->assertOk()
            ->assertSee('section-retiros', false)
            ->assertSee('Renuncia de prueba')
            ->assertSee('Evaluado hasta 18/12/' . $this->anio);
    }
}
