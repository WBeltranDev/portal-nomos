<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Borrado de una evaluación creada por error. Solo procede mientras la
 * concertación no esté firmada por ambas partes: hasta ahí la evaluación no
 * tiene notas, evidencias ni documentos, solo compromisos en borrador.
 *
 * Las evaluaciones que nacieron de un traslado o una delegación, o que tienen
 * un impedimento o un recurso, no se borran: dependen de otros trámites.
 */
class EliminacionEvaluacion
{
    /** Tablas hijas que se vacían antes de borrar la evaluación. */
    private const TABLAS_HIJAS = [
        'compromiso_observacion',
        'bitacora_modificacion_compromiso',
        'solicitud_modificacion_compromiso',
        'evaluacion_eje',
        'eje_misional_calificacion',
        'competencia_evaluada',
        'concertacion_extratiempo',
        'puesto_discrepancia',
        'firma',
        'evaluacion_evento',
    ];

    /**
     * Motivo por el que la evaluación no se puede borrar, o null si se puede.
     * $idsVincEvaluador son las vinculaciones de quien la quiere borrar.
     */
    public function impedimento(object $evaluacion, array $idsVincEvaluador): ?string
    {
        if (! in_array((int) $evaluacion->id_vinc_evaluador, array_map('intval', $idsVincEvaluador), true)) {
            return 'Solo el evaluador a cargo puede eliminar esta evaluación.';
        }

        if ($evaluacion->estado !== 'EN_PROCESO' || (int) $evaluacion->concertacion_firmada === 1 || (int) $evaluacion->fase_actual >= 3) {
            return 'La evaluación ya tiene la concertación firmada; no se puede eliminar.';
        }

        if ((int) ($evaluacion->es_traslado ?? 0) === 1) {
            return 'Esta evaluación quedó bloqueada por un traslado; no se puede eliminar.';
        }

        $id = (int) $evaluacion->id_evaluacion;

        if (Schema::hasTable('traslado') && DB::table('traslado')->where(function ($q) use ($id) {
            foreach (['id_evaluacion_parcial', 'id_evaluacion_origen', 'id_evaluacion_destino'] as $columna) {
                if (Schema::hasColumn('traslado', $columna)) {
                    $q->orWhere($columna, $id);
                }
            }
        })->exists()) {
            return 'Esta evaluación hace parte de un traslado o una delegación; si se creó por error, Talento Humano debe revisarla.';
        }

        if (Schema::hasTable('impedimento_recusacion') && DB::table('impedimento_recusacion')->where('id_evaluacion', $id)->exists()) {
            return 'Esta evaluación tiene un impedimento o una recusación registrados; no se puede eliminar.';
        }

        foreach (['evidencia', 'recurso', 'plan_mejoramiento', 'notificacion_documento'] as $tabla) {
            if (Schema::hasTable($tabla) && DB::table($tabla)->where('id_evaluacion', $id)->exists()) {
                return 'Esta evaluación ya tiene información registrada (evidencias, recursos o documentos); no se puede eliminar.';
            }
        }

        return null;
    }

    /**
     * Borra la evaluación y lo que depende de ella. Devuelve el motivo si no se
     * pudo, o null si se borró.
     */
    public function eliminar(int $idEvaluacion, array $idsVincEvaluador, string $motivo): ?string
    {
        return DB::transaction(function () use ($idEvaluacion, $idsVincEvaluador, $motivo) {
            $evaluacion = DB::table('evaluacion')->where('id_evaluacion', $idEvaluacion)->lockForUpdate()->first();
            if (! $evaluacion) {
                return 'La evaluación no existe.';
            }

            if ($error = $this->impedimento($evaluacion, $idsVincEvaluador)) {
                return $error;
            }

            $compromisos = DB::table('compromiso')->where('id_evaluacion', $idEvaluacion)->pluck('id_compromiso')->all();
            if ($compromisos && Schema::hasTable('compromiso_meta')) {
                DB::table('compromiso_meta')->whereIn('id_compromiso', $compromisos)->delete();
            }

            foreach (self::TABLAS_HIJAS as $tabla) {
                if (Schema::hasTable($tabla) && Schema::hasColumn($tabla, 'id_evaluacion')) {
                    DB::table($tabla)->where('id_evaluacion', $idEvaluacion)->delete();
                }
            }

            DB::table('compromiso')->where('id_evaluacion', $idEvaluacion)->delete();
            DB::table('evaluacion')->where('id_evaluacion', $idEvaluacion)->delete();

            // La bitácora de la evaluación se va con ella: el rastro queda en el
            // log y en el aviso a Talento Humano.
            Log::warning('Evaluación eliminada por el evaluador (creada por error)', [
                'id_evaluacion' => $idEvaluacion,
                'id_periodo' => (int) $evaluacion->id_periodo,
                'tipo_evaluacion' => $evaluacion->tipo_evaluacion,
                'referencia' => $evaluacion->referencia,
                'id_vinc_evaluado' => (int) $evaluacion->id_vinc_evaluado,
                'id_vinc_evaluador' => (int) $evaluacion->id_vinc_evaluador,
                'compromisos_borrados' => count($compromisos),
                'id_usuario' => session('usuario_autenticado.id_usuario'),
                'motivo' => $motivo,
            ]);

            $this->avisarTalentoHumano($evaluacion, $motivo);

            return null;
        });
    }

    private function avisarTalentoHumano(object $evaluacion, string $motivo): void
    {
        if (! Schema::hasTable('notificacion')) {
            return;
        }

        $nombre = fn (int $idVinc) => trim((string) DB::table('vinculacion as v')
            ->join('funcionario as f', 'f.id_funcionario', '=', 'v.id_funcionario')
            ->where('v.id_vinculacion', $idVinc)
            ->selectRaw("CONCAT(f.nombres, ' ', f.apellidos) as nombre")
            ->value('nombre')) ?: "vinculación #{$idVinc}";

        $periodo = DB::table('periodo')->where('id_periodo', $evaluacion->id_periodo)->first(['anio', 'semestre']);
        $textoPeriodo = $periodo ? "{$periodo->anio}-{$periodo->semestre}" : "#{$evaluacion->id_periodo}";
        $tipo = str_replace('_', ' ', (string) $evaluacion->tipo_evaluacion);

        DB::table('notificacion')->insert([
            'tipo' => 'EVALUACION_ELIMINADA',
            'titulo' => 'Evaluación eliminada por el evaluador',
            'mensaje' => mb_substr(
                "{$nombre((int) $evaluacion->id_vinc_evaluador)} eliminó la evaluación {$tipo} de {$nombre((int) $evaluacion->id_vinc_evaluado)} "
                . "(periodo {$textoPeriodo}), creada por error y sin concertación firmada. Motivo: {$motivo}",
                0,
                1000
            ),
            'seccion' => 'evaluaciones',
            'leida' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
