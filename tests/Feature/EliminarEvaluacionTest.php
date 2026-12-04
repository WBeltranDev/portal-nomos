<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Evaluación creada por error: el evaluador la puede eliminar solo mientras la
 * concertación no esté firmada. Y no se abre una evaluación nueva en un
 * semestre que ya está calificado.
 *
 * Corre dentro de una transacción que se revierte al terminar.
 */
class EliminarEvaluacionTest extends TestCase
{
    private int $idFuncEvaluador;
    private int $idVincEvaluador;
    private int $idVincEvaluado;
    private int $idPeriodo;
    private int $idEvaluacion;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Requiere una base MySQL con el esquema institucional aplicado.');
        }

        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class);
        DB::beginTransaction();

        $sufijo = 'E' . random_int(10000, 99999);
        $this->idVincEvaluado = $this->crearVinculacion($this->crearFuncionario("{$sufijo}A"), false);
        $this->idFuncEvaluador = $this->crearFuncionario("{$sufijo}B");
        $this->idVincEvaluador = $this->crearVinculacion($this->idFuncEvaluador, true);

        DB::table('evaluador_asignacion')->insert([
            'id_vinc_evaluador' => $this->idVincEvaluador,
            'id_vinc_evaluado' => $this->idVincEvaluado,
            'fecha_asignacion' => now(),
        ]);

        $this->idPeriodo = DB::table('periodo')->insertGetId([
            'id_usuario_apertura' => null,
            'sistema' => 'RENDIMIENTO_LABORAL',
            'anio' => 2099,
            'semestre' => 1,
            'fecha_inicio' => '2099-01-01',
            'fecha_fin' => '2099-06-30',
            'estado' => 'ABIERTO',
        ]);

        $this->idEvaluacion = $this->crearEvaluacion('SEMESTRE_1', 'EN_PROCESO', 1, 0);

        DB::table('compromiso')->insert([
            'id_evaluacion' => $this->idEvaluacion,
            'descripcion' => 'Compromiso en borrador',
            'porcentaje_peso' => 10,
        ]);
        registrarEventoEvaluacion($this->idEvaluacion, 'EVALUACION_ABIERTA');

        session(['usuario_autenticado' => [
            'id_usuario' => (int) DB::table('funcionario')->where('id_funcionario', $this->idFuncEvaluador)->value('id_usuario'),
            'id_funcionario' => $this->idFuncEvaluador,
            'rol_activo' => 'evaluador',
            'roles' => ['evaluador'],
        ]]);
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    private function crearFuncionario(string $doc): int
    {
        $idUsuario = DB::table('usuario')->insertGetId([
            'username' => 'tmp.elim.' . strtolower($doc),
            'password' => bcrypt('temporal'),
            'rol' => 'FUNCIONARIO',
            'activo' => 1,
        ]);

        return DB::table('funcionario')->insertGetId([
            'id_usuario' => $idUsuario,
            'tipo_documento' => 'CEDULA_CIUDADANIA',
            'numero_doc' => $doc,
            'nombres' => 'Tmp',
            'apellidos' => $doc,
        ]);
    }

    private function crearVinculacion(int $idFuncionario, bool $esEvaluador): int
    {
        return DB::table('vinculacion')->insertGetId([
            'id_funcionario' => $idFuncionario,
            'cargo' => 'PROFESIONAL',
            'codigo_cargo' => 1,
            'grado_cargo' => 1,
            'nivel_jerarquico' => 'PROFESIONAL',
            'area' => 'PRUEBA',
            'tipo_vinculacion' => 'PROVISIONALIDAD',
            'sistema_evaluacion' => 'RENDIMIENTO_LABORAL',
            'es_evaluador' => $esEvaluador ? 1 : 0,
            'fecha_ingreso' => '2026-01-01',
            'activa' => 1,
        ]);
    }

    private function crearEvaluacion(string $tipo, string $estado, int $fase, int $firmada): int
    {
        return DB::table('evaluacion')->insertGetId([
            'id_periodo' => $this->idPeriodo,
            'id_vinc_evaluado' => $this->idVincEvaluado,
            'id_vinc_evaluador' => $this->idVincEvaluador,
            'tipo_evaluacion' => $tipo,
            'fase_actual' => $fase,
            'concertacion_firmada' => $firmada,
            'estado' => $estado,
        ]);
    }

    private function eliminar(int $id, string $motivo = 'Se creó por error en un semestre calificado')
    {
        return $this->from('/dashboard')->post("/evaluaciones/{$id}/eliminar", ['motivo' => $motivo]);
    }

    public function test_elimina_la_evaluacion_sin_concertacion_firmada_y_avisa_a_talento_humano(): void
    {
        $this->eliminar($this->idEvaluacion)->assertRedirect('/dashboard')->assertSessionHasNoErrors();

        $this->assertFalse(DB::table('evaluacion')->where('id_evaluacion', $this->idEvaluacion)->exists());
        $this->assertFalse(DB::table('compromiso')->where('id_evaluacion', $this->idEvaluacion)->exists());
        $this->assertFalse(DB::table('evaluacion_evento')->where('id_evaluacion', $this->idEvaluacion)->exists());
        $this->assertTrue(DB::table('notificacion')->where('tipo', 'EVALUACION_ELIMINADA')->where('mensaje', 'like', '%Se creó por error%')->exists());
    }

    public function test_elimina_aunque_solo_haya_firmado_el_evaluador(): void
    {
        DB::table('firma')->insert(['id_evaluacion' => $this->idEvaluacion, 'tipo_firma' => 'CONCERTACION_EVALUADOR', 'id_vinc_firmante' => $this->idVincEvaluador, 'fecha_firma' => now()]);
        DB::table('evaluacion')->where('id_evaluacion', $this->idEvaluacion)->update(['fase_actual' => 2]);

        $this->eliminar($this->idEvaluacion)->assertSessionHasNoErrors();

        $this->assertFalse(DB::table('evaluacion')->where('id_evaluacion', $this->idEvaluacion)->exists());
    }

    public function test_no_elimina_con_la_concertacion_firmada(): void
    {
        DB::table('evaluacion')->where('id_evaluacion', $this->idEvaluacion)->update(['concertacion_firmada' => 1, 'fase_actual' => 3]);

        $this->eliminar($this->idEvaluacion)->assertSessionHasErrors('evaluacion');

        $this->assertTrue(DB::table('evaluacion')->where('id_evaluacion', $this->idEvaluacion)->exists());
    }

    public function test_no_elimina_una_evaluacion_de_otro_evaluador(): void
    {
        $otro = $this->crearVinculacion($this->crearFuncionario('E' . random_int(10000, 99999) . 'C'), true);
        DB::table('evaluacion')->where('id_evaluacion', $this->idEvaluacion)->update(['id_vinc_evaluador' => $otro]);

        $this->eliminar($this->idEvaluacion)->assertSessionHasErrors('evaluacion');

        $this->assertTrue(DB::table('evaluacion')->where('id_evaluacion', $this->idEvaluacion)->exists());
    }

    public function test_no_elimina_con_un_impedimento_registrado(): void
    {
        DB::table('impedimento_recusacion')->insert([
            'id_evaluacion' => $this->idEvaluacion,
            'id_vinc_solicitante' => $this->idVincEvaluador,
            'tipo' => 'IMPEDIMENTO',
            'motivo' => 'Prueba',
            'estado' => 'PENDIENTE',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->eliminar($this->idEvaluacion)->assertSessionHasErrors('evaluacion');

        $this->assertTrue(DB::table('evaluacion')->where('id_evaluacion', $this->idEvaluacion)->exists());
    }

    public function test_exige_motivo(): void
    {
        $this->eliminar($this->idEvaluacion, '')->assertSessionHasErrors('motivo');

        $this->assertTrue(DB::table('evaluacion')->where('id_evaluacion', $this->idEvaluacion)->exists());
    }

    public function test_no_crea_semestral_si_el_semestre_ya_tiene_una_parcial_calificada(): void
    {
        DB::table('evaluacion')->where('id_evaluacion', $this->idEvaluacion)->update(['tipo_evaluacion' => 'PARCIAL', 'estado' => 'CALIFICADA', 'fase_actual' => 5, 'concertacion_firmada' => 1]);
        $periodo = DB::table('periodo')->where('id_periodo', $this->idPeriodo)->first();

        $this->assertNotNull(motivoSemestreYaCalificado($this->idVincEvaluado, $periodo, 'SEMESTRE_1'));
        $this->assertNull(motivoSemestreYaCalificado($this->idVincEvaluado, $periodo, 'PARCIAL'), 'Entre tramos sí se abre otra parcial.');
    }

    public function test_no_crea_parcial_si_el_semestre_ya_se_califico_completo(): void
    {
        DB::table('evaluacion')->where('id_evaluacion', $this->idEvaluacion)->update(['estado' => 'CALIFICADA', 'fase_actual' => 5, 'concertacion_firmada' => 1]);
        $periodo = DB::table('periodo')->where('id_periodo', $this->idPeriodo)->first();

        $this->assertNotNull(motivoSemestreYaCalificado($this->idVincEvaluado, $periodo, 'PARCIAL'));
    }

    public function test_no_crea_evaluacion_si_el_semestre_tiene_nota_importada(): void
    {
        DB::table('evaluacion_evento')->where('id_evaluacion', $this->idEvaluacion)->delete();
        DB::table('evaluacion')->where('id_evaluacion', $this->idEvaluacion)->delete();
        $idLote = DB::table('nota_importada_lote')->insertGetId(['anio' => 2099, 'semestre' => 1, 'total' => 1, 'estado' => 'APLICADO', 'created_at' => now()]);
        DB::table('nota_semestre_importada')->insert([
            'id_lote' => $idLote,
            'id_vinculacion' => $this->idVincEvaluado,
            'anio' => 2099,
            'semestre' => 1,
            'sistema' => 'RENDIMIENTO_LABORAL',
            'nota' => 4.5,
            'created_at' => now(),
        ]);

        $this->from('/dashboard')->post('/evaluador/asignaciones', [
            'id_periodo' => $this->idPeriodo,
            'id_vinc_evaluado' => $this->idVincEvaluado,
            'tipo_evaluacion' => 'SEMESTRE_1',
        ])->assertSessionHasErrors('asignaciones');

        $this->assertFalse(DB::table('evaluacion')->where('id_vinc_evaluado', $this->idVincEvaluado)->exists());
    }

    public function test_sin_calificacion_previa_no_bloquea(): void
    {
        $periodo = DB::table('periodo')->where('id_periodo', $this->idPeriodo)->first();

        $this->assertNull(motivoSemestreYaCalificado($this->idVincEvaluado, $periodo, 'SEMESTRE_1'));
    }
}
