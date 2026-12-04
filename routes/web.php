<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;


if (!function_exists('getTargetCompromisosWeight')) {
function getTargetCompromisosWeight($id_evaluacion) {
    $evaluacion = DB::table('evaluacion as ev')
        ->join('vinculacion as ve', 've.id_vinculacion', '=', 'ev.id_vinc_evaluado')
        ->join('periodo as p', 'p.id_periodo', '=', 'ev.id_periodo')
        ->where('ev.id_evaluacion', $id_evaluacion)
        ->select('ev.*', 've.aplica_eje_misional', 'p.sistema')
        ->first();

    if (!$evaluacion) return defaultPonderacionesConfig()['RENDIMIENTO_LABORAL']['peso_compromisos'];

    $ponderaciones = getPonderacionesConfig();
    $sistema = strtoupper(trim((string) $evaluacion->sistema));
    $configSistema = $ponderaciones[$sistema] ?? $ponderaciones['RENDIMIENTO_LABORAL'];
    $target = (float) $configSistema['peso_compromisos'];

    if ($sistema === 'ACUERDO_GESTION' && $evaluacion->aplica_eje_misional) {
        $ejes = getEvaluacionEjes($id_evaluacion);

        // Docencia es el eje base y siempre aplica; los ejes que NO apliquen
        // devuelven su porcentaje a compromisos.
        if (empty($ejes['investigacion'])) {
            $target += (float) ($configSistema['peso_investigacion'] ?? 0);
        }
        if (empty($ejes['proyeccion_social'])) {
            $target += (float) ($configSistema['peso_proyeccion_social'] ?? 0);
        }
    } elseif ($sistema === 'ACUERDO_GESTION' && !$evaluacion->aplica_eje_misional) {
        // El funcionario no tiene eje misional: docencia, investigación y
        // proyección social no aplican, todo su peso vuelve a compromisos.
        $target += (float) ($configSistema['peso_docencia'] ?? 0)
            + (float) ($configSistema['peso_investigacion'] ?? 0)
            + (float) ($configSistema['peso_proyeccion_social'] ?? 0);
    }

    return max(0.0, $target);
}
}

if (!function_exists('resolveOpenPeriodForVinculacion')) {
function resolveOpenPeriodForVinculacion(int $idVinculacion, ?int $idPeriodo = null, ?string $tipoEvaluacion = null) {
    $vinculacion = DB::table('vinculacion')->where('id_vinculacion', $idVinculacion)->first();
    if (! $vinculacion || ! $vinculacion->sistema_evaluacion) {
        return null;
    }
    $sistema = strtoupper(trim((string) $vinculacion->sistema_evaluacion));

    $query = DB::table('periodo as p')
        ->whereRaw('UPPER(TRIM(p.sistema)) = ?', [$sistema])
        ->where('p.estado', 'ABIERTO');

    if (in_array($tipoEvaluacion, ['SEMESTRE_1', 'SEMESTRE_2'], true)) {
        $targetSemestre = $tipoEvaluacion === 'SEMESTRE_1' ? 1 : 2;

        if (! empty($idPeriodo)) {
            $specificPeriod = (clone $query)->where('p.id_periodo', $idPeriodo)->where('p.semestre', $targetSemestre)->first();
            if ($specificPeriod) {
                return $specificPeriod;
            }
        }

        $query->where('p.semestre', $targetSemestre);
    } elseif (! empty($idPeriodo)) {
        $specificPeriod = (clone $query)->where('p.id_periodo', $idPeriodo)->first();
        if ($specificPeriod) {
            return $specificPeriod;
        }
    }

    return $query->select('p.*')->orderByDesc('p.id_periodo')->first();
}
}

if (!function_exists('getEvaluadorAsignaciones')) {
function getEvaluadorAsignaciones(): array {
    if (!Schema::hasTable('evaluador_asignacion')) {
        return [];
    }

    return DB::table('evaluador_asignacion')
        ->orderBy('id_asignacion')
        ->get()
        ->map(fn ($a) => [
            'id_vinc_evaluador' => (int) $a->id_vinc_evaluador,
            'id_vinc_evaluado' => (int) $a->id_vinc_evaluado,
            'fecha_asignacion' => $a->fecha_asignacion,
        ])
        ->all();
}
}

if (!function_exists('esEvaluableAlgunaVinculacion')) {
/**
 * Una persona es evaluada si alguna de sus vinculaciones tiene evaluador
 * asignado o ya tiene evaluaciones como evaluado. Quien no es evaluado por
 * nadie (el Rector) entra solo como evaluador, sin la vista de evaluado.
 */
function esEvaluableAlgunaVinculacion(array $idsVinculacion): bool {
    if (empty($idsVinculacion)) {
        return false;
    }

    return DB::table('evaluador_asignacion')->whereIn('id_vinc_evaluado', $idsVinculacion)->exists()
        || DB::table('evaluacion')->whereIn('id_vinc_evaluado', $idsVinculacion)->exists();
}
}

if (!function_exists('esEvaluadorDeAlgunaEvaluacion')) {
/**
 * Quien recibe una evaluación por impedimento o recusación (por ejemplo el
 * superior jerárquico) la atiende como evaluador aunque su vinculación no esté
 * marcada como evaluador ni tenga personas asignadas: el rol sale de la propia
 * evaluación.
 */
function esEvaluadorDeAlgunaEvaluacion(array $idsVinculacion): bool {
    if (empty($idsVinculacion)) {
        return false;
    }

    return DB::table('evaluacion')
        ->whereIn('id_vinc_evaluador', $idsVinculacion)
        ->where('es_traslado', 0)
        ->exists();
}
}

if (!function_exists('evaluadosCedidosPorImpedimento')) {
/**
 * Evaluados cuya evaluación vigente pasó a otro evaluador por un impedimento o
 * recusación aprobados de este evaluador. La asignación general no cambia (el
 * reemplazo vale solo para esa evaluación), pero mientras la evaluación siga
 * con el reemplazo el evaluador inicial no debe poder abrirla de nuevo.
 *
 * @return int[] ids de vinculación de los evaluados
 */
function evaluadosCedidosPorImpedimento(int $idVincEvaluador): array {
    if (! Schema::hasTable('evaluacion_evento')) {
        return [];
    }

    return DB::table('evaluacion_evento as evt')
        ->join('evaluacion as ev', 'ev.id_evaluacion', '=', 'evt.id_evaluacion')
        ->where('evt.tipo_evento', 'IMPEDIMENTO_RESUELTO')
        ->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(evt.datos, '$.id_vinc_evaluador_anterior')) = ?", [(string) $idVincEvaluador])
        ->where('ev.id_vinc_evaluador', '!=', $idVincEvaluador)
        ->where('ev.es_traslado', 0)
        ->where('ev.estado', '!=', 'CERRADA')
        ->distinct()
        ->pluck('ev.id_vinc_evaluado')
        ->map(fn ($id) => (int) $id)
        ->all();
}
}

if (!function_exists('evaluadorTieneEvaluadoAsignado')) {
function evaluadorTieneEvaluadoAsignado(int $idVincEvaluador, int $idVincEvaluado): bool {
    if (!Schema::hasTable('evaluador_asignacion')) {
        return false;
    }

    return DB::table('evaluador_asignacion')
        ->where('id_vinc_evaluador', $idVincEvaluador)
        ->where('id_vinc_evaluado', $idVincEvaluado)
        ->exists();
}
}

if (!function_exists('guardarEvaluadorAsignacion')) {
function guardarEvaluadorAsignacion(int $idVincEvaluador, int $idVincEvaluado): void {
    if (!Schema::hasTable('evaluador_asignacion')) {
        return;
    }

    DB::table('evaluador_asignacion')->insertOrIgnore([
        'id_vinc_evaluador' => $idVincEvaluador,
        'id_vinc_evaluado' => $idVincEvaluado,
        'fecha_asignacion' => now(),
    ]);
}
}

// --- S8: AUDITORIA DE PERIODOS ---
if (!function_exists('registrarAuditoriaPeriodo')) {
function registrarAuditoriaPeriodo(int $idPeriodo, string $accion, ?array $cambios = null): void {
    if (!Schema::hasTable('periodo_auditoria')) {
        return;
    }

    DB::table('periodo_auditoria')->insert([
        'id_periodo' => $idPeriodo,
        'id_usuario' => session('usuario_autenticado.id_usuario') ?? null,
        'accion' => $accion,
        'cambios' => $cambios ? json_encode($cambios) : null,
    ]);
}
}

// --- S8: DELEGACIONES DE FUNCIONES DEL CARGO ---
if (!function_exists('nombreFuncionarioVinc')) {
function nombreFuncionarioVinc(int $idVinc): string {
    $r = DB::table('vinculacion as v')
        ->leftJoin('funcionario as f', 'f.id_funcionario', '=', 'v.id_funcionario')
        ->where('v.id_vinculacion', $idVinc)
        ->select('f.nombres', 'f.apellidos', 'v.cargo')
        ->first();

    if (! $r) {
        return "Vinculación #{$idVinc}";
    }

    $nombre = trim(($r->nombres ?? '') . ' ' . ($r->apellidos ?? ''));

    return trim($nombre . ($r->cargo ? " ({$r->cargo})" : ''));
}
}

if (!function_exists('notificarVinculacion')) {
/** S14 - Aviso personal en la plataforma para el usuario de una vinculación. */
function notificarVinculacion(int $idVinc, string $tipo, string $titulo, string $mensaje, string $seccion): void {
    if (! Schema::hasColumn('notificacion', 'id_usuario_destino')) {
        return;
    }

    $idUsuario = DB::table('vinculacion as v')
        ->join('funcionario as f', 'f.id_funcionario', '=', 'v.id_funcionario')
        ->where('v.id_vinculacion', $idVinc)
        ->value('f.id_usuario');

    if (! $idUsuario) {
        return;
    }

    DB::table('notificacion')->insert([
        'tipo' => $tipo,
        'titulo' => mb_substr($titulo, 0, 255),
        'mensaje' => $mensaje,
        'seccion' => $seccion,
        'id_usuario_destino' => $idUsuario,
        'leida' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}
}

if (!function_exists('registrarEventoEvaluacion')) {
/**
 * S14 (regla 11) - Agrega un evento a la bitácora de la evaluación. El actor es
 * el usuario de la sesión. $datos guarda solo valores clave (ids, estados,
 * notas, decisiones), nunca textos completos.
 */
function registrarEventoEvaluacion(int $idEvaluacion, string $tipo, array $datos = [], ?string $estadoAnterior = null, ?string $estadoNuevo = null): void {
    static $soportado = null;
    $soportado ??= Schema::hasTable('evaluacion_evento');

    if (! $soportado) {
        return;
    }

    DB::table('evaluacion_evento')->insert([
        'id_evaluacion' => $idEvaluacion,
        'tipo_evento' => $tipo,
        'id_usuario_actor' => session('usuario_autenticado.id_usuario'),
        'rol_actor' => session('usuario_autenticado.rol_activo'),
        'estado_anterior' => $estadoAnterior,
        'estado_nuevo' => $estadoNuevo,
        'datos' => $datos ? json_encode($datos, JSON_UNESCAPED_UNICODE) : null,
        'created_at' => now(),
    ]);
}
}

if (!function_exists('notificacionesTalentoHumano')) {
/** Notificaciones de Talento Humano: las que no tienen destinatario personal. */
function notificacionesTalentoHumano() {
    return DB::table('notificacion')
        ->when(Schema::hasColumn('notificacion', 'id_usuario_destino'), fn ($q) => $q->whereNull('id_usuario_destino'));
}
}

if (!function_exists('plazaDelDelegante')) {
/** Plaza que ocupa hoy el titular que delega: la delegación queda ligada al cargo, no a la persona. */
function plazaDelDelegante(int $idDelegante): ?int {
    $idPuesto = app(\App\Services\OcupacionPuestos::class)->plazaVigente($idDelegante)?->id_puesto;

    return $idPuesto ? (int) $idPuesto : null;
}
}

if (!function_exists('ultimoOcupanteDeVacante')) {
/**
 * Último ocupante de una plaza que hoy está vacante: su vinculación (inactiva)
 * es el titular formal de la delegación, porque las personas a cargo siguen
 * asignadas a su nombre. Null si la plaza tiene ocupante o nunca lo tuvo.
 */
function ultimoOcupanteDeVacante(int $idPuesto): ?int {
    if (app(\App\Services\OcupacionPuestos::class)->ocupante($idPuesto)) {
        return null;
    }

    $id = DB::table('puesto_ocupacion')->where('id_puesto', $idPuesto)->orderByDesc('id_puesto_ocupacion')->value('id_vinculacion');

    return $id ? (int) $id : null;
}
}

if (!function_exists('reasignarEvaluadorDirecto')) {
/**
 * Cambia de inmediato el evaluador de una persona, sin tramos: su asignación y
 * sus evaluaciones abiertas pasan al nuevo evaluador. Se usa cuando el evaluador
 * de origen ya no está y no puede calificar un tramo.
 */
function reasignarEvaluadorDirecto(int $idEvaluado, int $idEvaluadorNuevo, int $idDelegacion, string $origen, ?int $idEvaluadorAnterior = null, ?string $motivo = null): void {
    // Con evaluador anterior solo se reemplaza su asignación (la del titular se conserva).
    DB::table('evaluador_asignacion')
        ->where('id_vinc_evaluado', $idEvaluado)
        ->when($idEvaluadorAnterior, fn ($q) => $q->where('id_vinc_evaluador', $idEvaluadorAnterior))
        ->delete();
    if (! DB::table('evaluador_asignacion')->where('id_vinc_evaluado', $idEvaluado)->where('id_vinc_evaluador', $idEvaluadorNuevo)->exists()) {
        DB::table('evaluador_asignacion')->insert([
            'id_vinc_evaluador' => $idEvaluadorNuevo,
            'id_vinc_evaluado' => $idEvaluado,
            'fecha_asignacion' => now(),
        ]);
    }

    $abiertas = DB::table('evaluacion')
        ->where('id_vinc_evaluado', $idEvaluado)
        ->where('estado', 'EN_PROCESO')
        ->where('id_vinc_evaluador', '!=', $idEvaluadorNuevo)
        ->when($idEvaluadorAnterior, fn ($q) => $q->where('id_vinc_evaluador', $idEvaluadorAnterior))
        ->get(['id_evaluacion', 'id_vinc_evaluador']);

    foreach ($abiertas as $evaluacion) {
        DB::table('evaluacion')->where('id_evaluacion', $evaluacion->id_evaluacion)->update([
            'id_vinc_evaluador' => $idEvaluadorNuevo,
            'id_vinc_suplente' => null,
        ]);
        registrarEventoEvaluacion((int) $evaluacion->id_evaluacion, 'CAMBIO_EVALUADOR', array_filter([
            'origen' => $origen,
            'id_delegacion' => $idDelegacion,
            'id_vinc_evaluador_anterior' => (int) $evaluacion->id_vinc_evaluador,
            'id_vinc_evaluador_nuevo' => $idEvaluadorNuevo,
            'motivo' => $motivo,
        ], fn ($v) => $v !== null));
    }
}
}

if (!function_exists('personasAjustablesDeDelegacion')) {
/**
 * Personas cuyo evaluador Talento Humano puede cambiar a mano dentro de una
 * delegación: el delegado y las personas a cargo que la delegación le dejó y que
 * siguen con él.
 *
 * @return int[]
 */
function personasAjustablesDeDelegacion(object $delegacion): array {
    $detalle = $delegacion->detalle_transferencia
        ? (is_array($delegacion->detalle_transferencia) ? $delegacion->detalle_transferencia : json_decode($delegacion->detalle_transferencia, true))
        : [];
    $candidatos = array_merge(
        $detalle['evaluados_transferidos'] ?? [],
        DB::table('traslado')->where('id_delegacion', $delegacion->id_delegacion)->where('id_vinc_evaluador_nuevo', $delegacion->id_vinc_delegado)
            ->where('estado', 'CONFIRMADO')->pluck('id_vinc_funcionario')->all()
    );

    $conElDelegado = $candidatos
        ? DB::table('evaluador_asignacion')->where('id_vinc_evaluador', $delegacion->id_vinc_delegado)->whereIn('id_vinc_evaluado', array_unique($candidatos))->pluck('id_vinc_evaluado')->all()
        : [];

    return array_values(array_unique(array_map('intval', array_merge([(int) $delegacion->id_vinc_delegado], $conElDelegado))));
}
}

if (!function_exists('delegacionActivaTraslapada')) {
function delegacionActivaTraslapada(int $idDelegante, string $fechaInicio, ?string $fechaFin = null, int $exceptId = 0, ?int $idPuestoVacante = null): bool {
    // S14 (fase E): también choca con otra delegación de la misma plaza, aunque
    // la haya hecho un ocupante anterior.
    $idPuesto = $idPuestoVacante ?? app(\App\Services\OcupacionPuestos::class)->plazaVigente($idDelegante)?->id_puesto;

    $query = DB::table('delegacion')
        ->where(fn ($q) => $q->where('id_vinc_delegante', $idDelegante)
            ->when($idPuesto, fn ($q2) => $q2->orWhere('id_puesto', $idPuesto)))
        ->whereIn('estado', ['PROGRAMADA', 'ACTIVA', 'POR_FINALIZAR'])
        ->where('id_delegacion', '!=', $exceptId);

    if (empty($fechaFin)) {
        return $query->where(function ($q) use ($fechaInicio) {
            $q->whereNull('fecha_fin')
                ->orWhere('fecha_fin', '>=', $fechaInicio);
        })->exists();
    }

    return $query->where(function ($q) use ($fechaInicio, $fechaFin) {
        $q->where(function ($q1) use ($fechaFin) {
            $q1->whereNull('fecha_fin')
                ->where('fecha_inicio', '<=', $fechaFin);
        })->orWhere(function ($q2) use ($fechaInicio, $fechaFin) {
            $q2->whereNotNull('fecha_fin')
                ->where('fecha_inicio', '<=', $fechaFin)
                ->where('fecha_fin', '>=', $fechaInicio);
        });
    })->exists();
}
}

if (!function_exists('activarDelegacion')) {
function activarDelegacion($delegacion): void {
    $idDelegante = (int) $delegacion->id_vinc_delegante;
    $idDelegado = (int) $delegacion->id_vinc_delegado;

    // 1) Transferir las asignaciones del delegante al delegado (solo las que el
    //    delegado no posea previamente). Las filas originales del delegante se
    //    conservan: la titularidad nunca cambia.
    $evaluadosDelegante = DB::table('evaluador_asignacion')
        ->where('id_vinc_evaluador', $idDelegante)
        ->pluck('id_vinc_evaluado')->all();
    $evaluadosDelegado = DB::table('evaluador_asignacion')
        ->where('id_vinc_evaluador', $idDelegado)
        ->pluck('id_vinc_evaluado')->all();
    // El delegado nunca queda como su propio evaluado.
    $transferidos = array_values(array_diff($evaluadosDelegante, $evaluadosDelegado, [$idDelegado]));

    foreach ($transferidos as $idEvaluado) {
        DB::table('evaluador_asignacion')->insert([
            'id_vinc_evaluador' => $idDelegado,
            'id_vinc_evaluado' => $idEvaluado,
            'fecha_asignacion' => now(),
        ]);
    }

    // 2) Delegación corta (30 días o menos): no hay tramos. Las evaluaciones
    //    abiertas del delegante las atiende el delegado durante la vigencia; se
    //    marca al titular en id_vinc_suplente para la devolución.
    $evaluacionesDelegadas = DB::table('evaluacion')
        ->where('id_vinc_evaluador', $idDelegante)
        ->where('id_vinc_evaluado', '!=', $idDelegado)
        ->where('estado', 'EN_PROCESO')
        ->pluck('id_evaluacion');

    DB::table('evaluacion')
        ->whereIn('id_evaluacion', $evaluacionesDelegadas)
        ->update([
            'id_vinc_evaluador' => $idDelegado,
            'id_vinc_suplente' => $idDelegante,
        ]);

    foreach ($evaluacionesDelegadas as $idEvaluacion) {
        registrarEventoEvaluacion((int) $idEvaluacion, 'CAMBIO_EVALUADOR', [
            'origen' => 'DELEGACION_CORTA',
            'id_delegacion' => (int) $delegacion->id_delegacion,
            'id_vinc_evaluador_anterior' => $idDelegante,
            'id_vinc_evaluador_nuevo' => $idDelegado,
        ]);
    }

    DB::table('delegacion')->where('id_delegacion', $delegacion->id_delegacion)->update([
        'detalle_transferencia' => json_encode([
            'evaluados_transferidos' => $transferidos,
        ]),
        'updated_at' => now(),
    ]);
}
}

if (!function_exists('revertirDelegacion')) {
/**
 * Fin de una delegación corta. Las evaluaciones que siguen abiertas pasan al
 * sucesor que eligió Talento Humano (por defecto el titular). Si el sucesor no
 * es el titular, también recibe sus asignaciones: no se devuelve trabajo a
 * quien ya no ocupa el cargo.
 */
function revertirDelegacion($delegacion, ?int $idSucesor = null): void {
    $detalle = $delegacion->detalle_transferencia ? json_decode($delegacion->detalle_transferencia, true) : [];
    $evaluados = $detalle['evaluados_transferidos'] ?? [];
    $periodoParcialIds = $detalle['periodo_parcial_ids'] ?? [];
    $idSucesor ??= (int) $delegacion->id_vinc_delegante;

    // 1) Las evaluaciones abiertas pasan al sucesor. Las calificadas quedan con
    //    quien las calificó.
    $evaluacionesDevueltas = DB::table('evaluacion')
        ->where('id_vinc_evaluador', $delegacion->id_vinc_delegado)
        ->where('id_vinc_suplente', $delegacion->id_vinc_delegante)
        ->where('estado', 'EN_PROCESO')
        ->pluck('id_evaluacion');

    DB::table('evaluacion')
        ->whereIn('id_evaluacion', $evaluacionesDevueltas)
        ->update([
            'id_vinc_evaluador' => $idSucesor,
            'id_vinc_suplente' => null,
        ]);

    foreach ($evaluacionesDevueltas as $idEvaluacion) {
        registrarEventoEvaluacion((int) $idEvaluacion, 'CAMBIO_EVALUADOR', [
            'origen' => 'FIN_DELEGACION_CORTA',
            'id_delegacion' => (int) $delegacion->id_delegacion,
            'id_vinc_evaluador_anterior' => (int) $delegacion->id_vinc_delegado,
            'id_vinc_evaluador_nuevo' => $idSucesor,
        ]);
    }

    // 2) Se eliminan las asignaciones creadas por la delegación.
    if ($evaluados) {
        DB::table('evaluador_asignacion')
            ->where('id_vinc_evaluador', $delegacion->id_vinc_delegado)
            ->whereIn('id_vinc_evaluado', $evaluados)
            ->delete();
    }

    // 3) Si el sucesor no es el titular, recibe las asignaciones del titular.
    if ($idSucesor !== (int) $delegacion->id_vinc_delegante) {
        $yaAsignados = DB::table('evaluador_asignacion')->where('id_vinc_evaluador', $idSucesor)->pluck('id_vinc_evaluado')->all();
        DB::table('evaluador_asignacion')
            ->where('id_vinc_evaluador', $delegacion->id_vinc_delegante)
            ->whereIn('id_vinc_evaluado', $yaAsignados)
            ->delete();
        DB::table('evaluador_asignacion')
            ->where('id_vinc_evaluador', $delegacion->id_vinc_delegante)
            ->update(['id_vinc_evaluador' => $idSucesor, 'fecha_asignacion' => now()]);
    }

    // 4) Delegaciones anteriores a S14: se cierran los periodos parciales que abrieron.
    foreach ($periodoParcialIds as $ppId) {
        DB::table('periodo_parcial')->where('id_periodo_parcial', $ppId)->update(['estado' => 'CERRADO']);
    }
}
}

if (!function_exists('delegacionEsLarga')) {
/** S14 - Una delegación de más de 30 días, o sin fecha final, se maneja por tramos. */
function delegacionEsLarga(string $fechaInicio, ?string $fechaFin): bool {
    if (empty($fechaFin)) {
        return true;
    }

    return \Carbon\Carbon::parse($fechaInicio)->diffInDays(\Carbon\Carbon::parse($fechaFin)) + 1 > 30;
}
}

if (!function_exists('resolverSucesorDelegacion')) {
/**
 * S14 - Quién recibe el trabajo al terminar una delegación: el que elija
 * Talento Humano o, por defecto, el titular si sigue activo. Si el titular ya
 * no está activo, la elección es obligatoria. Retorna el id o un mensaje.
 */
function resolverSucesorDelegacion($delegacion, ?int $idSucesor): int|string {
    // S14 (fase E): con el modelo de plazas activo, el sucesor por defecto es
    // quien ocupa hoy la plaza delegada, no el delegante (pudo haberla dejado).
    if (! $idSucesor && ! empty($delegacion->id_puesto) && app(\App\Services\ModeloPuestos::class)->activo()) {
        $idSucesor = app(\App\Services\OcupacionPuestos::class)->ocupante((int) $delegacion->id_puesto);
        if (! $idSucesor) {
            return 'La plaza delegada está vacante: selecciona quién asume sus evaluaciones.';
        }
    }

    $idSucesor ??= DB::table('vinculacion')->where('id_vinculacion', $delegacion->id_vinc_delegante)->where('activa', 1)->exists()
        ? (int) $delegacion->id_vinc_delegante
        : null;

    if (! $idSucesor) {
        return 'El titular ya no está activo: selecciona quién asume sus evaluaciones.';
    }
    if ($idSucesor === (int) $delegacion->id_vinc_delegado) {
        return 'El sucesor no puede ser el mismo delegado.';
    }
    if (! DB::table('vinculacion')->where('id_vinculacion', $idSucesor)->where('activa', 1)->exists()) {
        return 'El sucesor debe tener una vinculación activa.';
    }

    return $idSucesor;
}
}

if (!function_exists('programarCambiosDelegacion')) {
/**
 * S14 - Programa, como traslados ligados a la delegación, los cambios de
 * evaluador de una delegación larga: cada persona a cargo pasa de $idVincOrigen
 * a $idVincNuevo y el delegado pasa a $idVincEvaluadorDelegado. Todo o nada:
 * ante el primer error se lanza la excepción y la transacción del llamador se
 * revierte.
 */
function programarCambiosDelegacion($delegacion, array $evaluados, int $idVincOrigen, int $idVincNuevo, ?int $idVincEvaluadorDelegado, string $fecha): void {
    $motivo = 'Delegación #' . $delegacion->id_delegacion . (!empty($delegacion->motivo) ? ' - ' . $delegacion->motivo : '');

    foreach ($evaluados as $idEvaluado) {
        $res = programarTraslado([
            'id_vinc_funcionario' => $idEvaluado,
            'id_vinc_evaluador_nuevo' => $idVincNuevo,
            'fecha_traslado' => $fecha,
            'motivo' => substr($motivo, 0, 500),
        ], $idVincOrigen, (int) $delegacion->id_delegacion, false);

        if (isset($res['error'])) {
            throw new \RuntimeException($res['error']);
        }
    }

    // El delegado conserva su evaluador salvo que Talento Humano indique lo contrario.
    if (! $idVincEvaluadorDelegado) {
        return;
    }

    $res = programarTraslado([
        'id_vinc_funcionario' => (int) $delegacion->id_vinc_delegado,
        'id_vinc_evaluador_nuevo' => $idVincEvaluadorDelegado,
        'fecha_traslado' => $fecha,
        'motivo' => substr($motivo, 0, 500),
    ], null, (int) $delegacion->id_delegacion);

    if (isset($res['error'])) {
        throw new \RuntimeException($res['error']);
    }
}
}

if (!function_exists('pendientesDelegacion')) {
/** S14 - Funcionarios cuyo tramo aún no tiene nota en los cambios programados de la delegación. */
function pendientesDelegacion(int $idDelegacion): array {
    return DB::table('traslado')
        ->where('id_delegacion', $idDelegacion)
        ->where('estado', 'PROGRAMADO')
        ->get()
        ->filter(function ($t) {
            if ((int) $t->dias_laborados === 0 || ! $t->id_periodo) {
                return false;
            }
            $origen = $t->id_evaluacion_origen
                ? DB::table('evaluacion')->where('id_evaluacion', $t->id_evaluacion_origen)->first()
                : buscarEvaluacionVigenteTraslado((int) $t->id_periodo, (int) $t->id_vinc_funcionario, (int) $t->id_vinc_evaluador_origen);

            return ! $origen || ! evaluacionTieneNota($origen);
        })
        ->map(fn ($t) => nombreFuncionarioVinc((int) $t->id_vinc_funcionario))
        ->values()
        ->all();
}
}

if (!function_exists('confirmarCambiosDelegacion')) {
/**
 * S14 - Confirma juntos todos los cambios programados de la delegación (todo o
 * nada) y la deja en $estadoFinal. Retorna null o el motivo que lo impide.
 */
function confirmarCambiosDelegacion(int $idDelegacion, string $estadoFinal): ?string {
    $pendientes = pendientesDelegacion($idDelegacion);
    if ($pendientes) {
        return 'Faltan ' . count($pendientes) . ' tramo(s) por calificar: ' . implode(', ', $pendientes) . '.';
    }

    try {
        DB::transaction(function () use ($idDelegacion, $estadoFinal) {
            $ids = DB::table('traslado')->where('id_delegacion', $idDelegacion)->where('estado', 'PROGRAMADO')->pluck('id_traslado');
            foreach ($ids as $idTraslado) {
                $error = confirmarTraslado((int) $idTraslado);
                if ($error) {
                    throw new \RuntimeException($error);
                }
            }

            DB::table('delegacion')->where('id_delegacion', $idDelegacion)->update([
                'estado' => $estadoFinal,
                'updated_at' => now(),
            ]);
        });
    } catch (\RuntimeException $e) {
        return $e->getMessage();
    }

    return null;
}
}

if (!function_exists('getEvaluacionEjes')) {
function getEvaluacionEjes(int $idEvaluacion): array {
    if (!Schema::hasTable('evaluacion_eje')) {
        return ['investigacion' => false, 'proyeccion_social' => false];
    }

    $row = DB::table('evaluacion_eje')->where('id_evaluacion', $idEvaluacion)->first();

    return [
        'investigacion' => (bool) ($row->investigacion ?? false),
        'proyeccion_social' => (bool) ($row->proyeccion_social ?? false),
    ];
}
}

if (!function_exists('guardarEvaluacionEjes')) {
function guardarEvaluacionEjes(int $idEvaluacion, bool $investigacion, bool $proyeccionSocial): void {
    if (!Schema::hasTable('evaluacion_eje')) {
        return;
    }

    DB::table('evaluacion_eje')->updateOrInsert(
        ['id_evaluacion' => $idEvaluacion],
        [
            'investigacion' => (int) $investigacion,
            'proyeccion_social' => (int) $proyeccionSocial,
        ]
    );
}
}

if (!function_exists('getEvaluacionObservaciones')) {
function getEvaluacionObservaciones(int $idEvaluacion): array {
    if (!Schema::hasTable('compromiso_observacion')) {
        return [];
    }

    return DB::table('compromiso_observacion')
        ->where('id_evaluacion', $idEvaluacion)
        ->orderBy('id_compromiso')
        ->get()
        ->map(fn ($observacion) => [
            'id_observacion' => $observacion->id_observacion,
            'id_evaluacion' => $observacion->id_evaluacion,
            'id_compromiso' => $observacion->id_compromiso,
            'id_vinc_evaluador' => $observacion->id_vinc_evaluador,
            'texto' => $observacion->texto,
            'autor' => 'evaluador',
            'confirmada' => (bool) $observacion->confirmada,
            'fecha_inclusion' => $observacion->fecha_inclusion,
            'fecha_actualizacion' => $observacion->fecha_actualizacion,
            'fecha_confirmacion' => $observacion->fecha_confirmacion,
        ])
        ->toArray();
}
}

if (!function_exists('guardarEvaluacionObservacion')) {
function guardarEvaluacionObservacion(int $idEvaluacion, int $idCompromiso, int $idVincEvaluador, string $texto, bool $confirmar = false): array {
    abort_unless(Schema::hasTable('compromiso_observacion'), 500, 'Falta ejecutar la migración de observaciones.');

    $actual = DB::table('compromiso_observacion')
        ->where('id_evaluacion', $idEvaluacion)
        ->where('id_compromiso', $idCompromiso)
        ->first();

    if ($actual && (bool) $actual->confirmada) {
        abort(403, 'La observación de este compromiso ya fue confirmada y no se puede modificar.');
    }

    $now = date('Y-m-d H:i:s');
    $values = [
        'id_compromiso' => $idCompromiso,
        'id_evaluacion' => $idEvaluacion,
        'id_vinc_evaluador' => $idVincEvaluador,
        'texto' => trim($texto),
        'confirmada' => $confirmar,
        'fecha_actualizacion' => $now,
        'fecha_confirmacion' => $confirmar ? $now : null,
    ];

    if ($actual) {
        DB::table('compromiso_observacion')
            ->where('id_observacion', $actual->id_observacion)
            ->update($values);
    } else {
        DB::table('compromiso_observacion')->insert(array_merge($values, [
            'fecha_inclusion' => $now,
        ]));
    }

    return (array) DB::table('compromiso_observacion')
        ->where('id_evaluacion', $idEvaluacion)
        ->where('id_compromiso', $idCompromiso)
        ->first();
}
}

Route::get('/', function () {
    return view('login');
});

Route::post('/login', function (Request $request) {
    $credentials = $request->validate([
        'usuario' => ['required', 'string', 'max:255'],
        'password' => ['required', 'string'],
    ]);

    $identificador = trim($credentials['usuario']);
    $mensajeError = 'Cédula, usuario o contraseña incorrectos.';

    // Los funcionarios ingresan con su cédula (con o sin puntos y espacios). El
    // resto de cuentas, que no tienen cédula (administradores de Talento
    // Humano), ingresan con su usuario; el correo de un funcionario no sirve.
    $cedula = preg_replace('/[\s.]/', '', $identificador);
    if (preg_match('/^\d+$/', $cedula)) {
        $user = DB::table('usuario as u')
            ->join('funcionario as f', 'f.id_usuario', '=', 'u.id_usuario')
            ->where('f.numero_doc', $cedula)
            ->where('u.activo', 1)
            ->first(['u.*']);
    } else {
        $nombreUsuario = strtolower($identificador);
        $user = DB::table('usuario as u')
            ->leftJoin('funcionario as f', 'f.id_usuario', '=', 'u.id_usuario')
            ->whereNull('f.id_funcionario')
            ->where(DB::raw('LOWER(TRIM(u.username))'), $nombreUsuario)
            ->where('u.activo', 1)
            ->first(['u.*']);
    }

    if (! $user) {
        return back()->withErrors(['login' => $mensajeError])->onlyInput('usuario');
    }

    $storedPassword = (string) $user->password;
    $passwordValid = str_starts_with($storedPassword, '$2y$') || str_starts_with($storedPassword, '$argon2')
        ? Hash::check($credentials['password'], $storedPassword)
        : hash_equals($storedPassword, $credentials['password']);

    if (! $passwordValid) {
        return back()->withErrors(['login' => $mensajeError])->onlyInput('usuario');
    }

    $funcionario = DB::table('funcionario')
        ->where('id_usuario', $user->id_usuario)
        ->first();

    $request->session()->regenerate();

    $roles = [];

    if ($user->rol === 'ADMINISTRADOR') {
        $roles[] = 'admin';
    }

    if ($funcionario) {
        $vinculaciones = DB::table('vinculacion')
            ->where('id_funcionario', $funcionario->id_funcionario)
            ->where('activa', 1)
            ->get();

        $tieneVinculacionActiva = $vinculaciones->isNotEmpty();
        $esEvaluadorPorVinculacion = $vinculaciones->contains(
            fn ($vinculacion) => (bool) $vinculacion->es_evaluador
        );
        $esDelegadoActivo = false;
        $tieneAsignacionesEvaluador = false;
        
        if ($tieneVinculacionActiva) {
            $vincIds = $vinculaciones->pluck('id_vinculacion')->all();
            if (esEvaluableAlgunaVinculacion($vincIds)) {
                $roles[] = 'evaluado';
            }
            $esDelegadoActivo = DB::table('delegacion')
                ->whereIn('id_vinc_delegado', $vincIds)
                ->where('estado', 'ACTIVA')
                ->exists();
            $tieneAsignacionesEvaluador = DB::table('evaluador_asignacion')
                ->whereIn('id_vinc_evaluador', $vincIds)
                ->exists()
                || esEvaluadorDeAlgunaEvaluacion($vincIds);
        }

        $esEvaluadorActivo = $user->rol === 'EVALUADOR';
        if ($esEvaluadorActivo || $esEvaluadorPorVinculacion || $esDelegadoActivo || $tieneAsignacionesEvaluador) {
            $roles[] = 'evaluador';
        }
    }

    $roles = array_values(array_unique($roles));

    if (empty($roles)) {
        $roles[] = 'evaluado';
    }

    $request->session()->put('usuario_autenticado', [
        'id_usuario' => $user->id_usuario,
        'identificacion' => $funcionario->numero_doc ?? $user->username,
        'id_funcionario' => $funcionario->id_funcionario ?? null,
        'nombres' => $funcionario->nombres ?? 'Usuario',
        'apellidos' => $funcionario->apellidos ?? 'Admin',
        'roles' => $roles,
        'rol_activo' => null,
    ]);

    if (count($roles) === 1) {
        $request->session()->put('usuario_autenticado.rol_activo', $roles[0]);
        return redirect('/dashboard');
    }

    return redirect('/seleccionar-rol');
})->name('login.store');

Route::post('/logout', function (Request $request) {
    $request->session()->forget('usuario_autenticado');
    $request->session()->invalidate();
    $request->session()->regenerateToken();
    return redirect('/');
})->name('logout');

Route::get('/seleccionar-rol', function () {
    abort_unless(session()->has('usuario_autenticado'), 403);
    $usuario = session('usuario_autenticado');
    $roles = $usuario['roles'] ?? [];

    if (count($roles) <= 1) {
        return redirect('/dashboard');
    }

    return view('select-role', ['roles' => $roles]);
});

Route::post('/seleccionar-rol', function (Request $request) {
    $data = $request->validate([
        'rol' => ['required', 'in:evaluado,evaluador,admin'],
    ]);

    $roles = session('usuario_autenticado.roles', []);
    abort_unless(in_array($data['rol'], $roles, true), 403);

    $request->session()->put('usuario_autenticado.rol_activo', $data['rol']);
    return redirect('/dashboard');
})->name('role.select');

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\UsuarioController;
use App\Http\Controllers\PlazaController;
use App\Http\Controllers\CargaPlantaController;

Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

// --- CRUD DE USUARIOS, CARGOS Y DEPENDENCIAS (S9) ---
Route::post('/admin/usuarios', [UsuarioController::class, 'store'])->name('admin.usuarios.store');
Route::post('/admin/funcionarios/{id}/disable', [UsuarioController::class, 'disable'])->name('admin.funcionarios.disable');
Route::post('/admin/funcionarios/{id}/enable', [UsuarioController::class, 'enable'])->name('admin.funcionarios.enable');
Route::post('/admin/vinculaciones/{id}/vacancia', [UsuarioController::class, 'vacancia'])->name('admin.vinculaciones.vacancia');
Route::post('/admin/vinculaciones/{id}/jefe', [UsuarioController::class, 'actualizarJefeSuperior'])->name('admin.vinculaciones.jefe');
Route::post('/admin/cargos', [UsuarioController::class, 'storeCargo'])->name('admin.cargos.store');
Route::post('/admin/cargos/{id}/toggle', [UsuarioController::class, 'toggleCargo'])->name('admin.cargos.toggle');
Route::post('/admin/dependencias', [UsuarioController::class, 'storeDependencia'])->name('admin.dependencias.store');
Route::post('/admin/dependencias/{id}/toggle', [UsuarioController::class, 'toggleDependencia'])->name('admin.dependencias.toggle');

// Filas de la matriz de calificaciones de un año (filtro por año de la matriz).
Route::get('/admin/matriz-calificaciones', function (Request $request) {
    abort_unless(session('usuario_autenticado.rol_activo') === 'admin', 403);
    $anio = (int) $request->query('anio');
    abort_unless($anio >= 2000 && $anio <= 2100, 422, 'Año inválido.');

    return view('partials.matriz-filas', ['filas' => \App\Http\Controllers\DashboardController::construirMatrizCalificaciones($anio)]);
})->name('admin.matriz.filas');

// --- Catálogo de plazas (S14, modelo de puestos fases A-B) ---
Route::get('/admin/plazas', [PlazaController::class, 'index'])->name('admin.plazas.index');
Route::get('/admin/plazas/vacantes', [PlazaController::class, 'vacantes'])->name('admin.plazas.vacantes');
// Carga de la planta oficial (Excel de TH): ensayo, aplicación, pendientes y documento oficial.
Route::post('/admin/plazas/carga/analizar', [CargaPlantaController::class, 'analizar'])->name('admin.plazas.carga.analizar');

// --- Traslados en bloque (rotación) ---
Route::get('/admin/traslados/lote/plantilla', [\App\Http\Controllers\TrasladoLoteController::class, 'plantilla'])->name('admin.traslados.lote.plantilla');
Route::post('/admin/traslados/lote/analizar', [\App\Http\Controllers\TrasladoLoteController::class, 'analizar'])->name('admin.traslados.lote.analizar');
Route::post('/admin/traslados/lote/programar', [\App\Http\Controllers\TrasladoLoteController::class, 'programar'])->name('admin.traslados.lote.programar');
Route::get('/admin/notas-importadas/plantilla', [\App\Http\Controllers\NotasImportadasController::class, 'plantilla'])->name('admin.notas-importadas.plantilla');
Route::post('/admin/notas-importadas/analizar', [\App\Http\Controllers\NotasImportadasController::class, 'analizar'])->name('admin.notas-importadas.analizar');
Route::post('/admin/notas-importadas/aplicar', [\App\Http\Controllers\NotasImportadasController::class, 'aplicar'])->name('admin.notas-importadas.aplicar');
Route::get('/admin/notas-importadas/lotes', [\App\Http\Controllers\NotasImportadasController::class, 'index'])->name('admin.notas-importadas.lotes');
Route::post('/admin/notas-importadas/lote/{id}/revertir', [\App\Http\Controllers\NotasImportadasController::class, 'revertir'])->name('admin.notas-importadas.revertir');
Route::get('/admin/traslados/lotes', [\App\Http\Controllers\TrasladoLoteController::class, 'index'])->name('admin.traslados.lotes');
Route::post('/admin/traslados/lote/{id}/confirmar', [\App\Http\Controllers\TrasladoLoteController::class, 'confirmar'])->name('admin.traslados.lote.confirmar');
Route::post('/admin/traslados/lote/{id}/cancelar', [\App\Http\Controllers\TrasladoLoteController::class, 'cancelar'])->name('admin.traslados.lote.cancelar');
Route::post('/admin/plazas/carga/aplicar', [CargaPlantaController::class, 'aplicar'])->name('admin.plazas.carga.aplicar');
Route::get('/admin/plazas/pendientes', [CargaPlantaController::class, 'pendientes'])->name('admin.plazas.pendientes');
Route::post('/admin/plazas/pendientes/{id}', [CargaPlantaController::class, 'resolverPendiente'])->whereNumber('id')->name('admin.plazas.pendientes.resolver');
Route::get('/admin/plazas/planta-revision', [CargaPlantaController::class, 'plantaRevision'])->name('admin.plazas.planta-revision');
Route::get('/admin/plazas/documento-oficial',[CargaPlantaController::class, 'documento'])->name('admin.plazas.documento');
Route::post('/admin/plazas/generar', [PlazaController::class, 'generar'])->name('admin.plazas.generar');
Route::post('/admin/plazas/validar-masivo', [PlazaController::class, 'validarMasivo'])->name('admin.plazas.validar-masivo');
Route::post('/admin/plazas/modo', [PlazaController::class, 'cambiarModo'])->name('admin.plazas.modo');
Route::post('/admin/plazas/observar', [PlazaController::class, 'observar'])->name('admin.plazas.observar');
Route::post('/admin/plazas/diferencias/{id}/revisar', [PlazaController::class, 'revisarDiferencia'])->whereNumber('id')->name('admin.plazas.diferencias.revisar');
Route::post('/admin/plazas/relevos/{id}', [PlazaController::class, 'decidirRelevo'])->whereNumber('id')->name('admin.plazas.relevos.decidir');
Route::post('/admin/plazas/{id}/validar', [PlazaController::class, 'validar'])->whereNumber('id')->name('admin.plazas.validar');
Route::post('/admin/plazas/{id}', [PlazaController::class, 'actualizar'])->whereNumber('id')->name('admin.plazas.actualizar');

// --- RUTAS DE EVALUADOR / EVALUADO (S9) ---
Route::post('/evaluacion/{id}/desacuerdo', function (\Illuminate\Http\Request $request, $id) {
    $data = $request->validate([
        'desacuerdo' => 'required|string',
        'compromisos_desacuerdo' => 'nullable|array',
        'compromisos_desacuerdo.*' => 'integer'
    ]);

    $auth = session('usuario_autenticado');
    abort_unless($auth && ($auth['rol_activo'] ?? null) === 'evaluado', 403);

    $evaluacion = \Illuminate\Support\Facades\DB::table('evaluacion')->where('id_evaluacion', $id)->first();
    abort_unless($evaluacion, 404);
    abort_if($evaluacion->es_traslado, 422, 'Esta evaluación fue bloqueada por traslado y solo se puede consultar.');
    abort_if(evaluacionBloqueadaPorImpedimento($evaluacion->id_evaluacion), 422, 'Esta evaluación está bloqueada por un impedimento o recusación pendiente.');
    abort_if($evaluacion->concertacion_firmada || $evaluacion->estado === 'CALIFICADA', 422, 'El desacuerdo solo puede registrarse antes de firmar la concertación.');

    $esEvaluado = \Illuminate\Support\Facades\DB::table('vinculacion')
        ->where('id_vinculacion', $evaluacion->id_vinc_evaluado)
        ->where('id_funcionario', $auth['id_funcionario'] ?? null)
        ->exists();
    abort_unless($esEvaluado, 403);

    $textoDesacuerdo = trim($data['desacuerdo']);
    
    if (!empty($data['compromisos_desacuerdo'])) {
        $compromisos = \Illuminate\Support\Facades\DB::table('compromiso')
            ->whereIn('id_compromiso', $data['compromisos_desacuerdo'])
            ->where('id_evaluacion', $id)
            ->get();
            
        if ($compromisos->isNotEmpty()) {
            $nombres = $compromisos->map(function($c) {
                return "#{$c->numero_orden} - " . str()->limit($c->descripcion, 50);
            })->implode(', ');
            $textoDesacuerdo = "Compromisos en desacuerdo: " . $nombres . "\n\nMotivo: " . $textoDesacuerdo;
        }
    }

    \Illuminate\Support\Facades\DB::table('evaluacion')
        ->where('id_evaluacion', $id)
        ->update(['desacuerdo_evaluado' => $textoDesacuerdo]);

    registrarEventoEvaluacion((int) $id, 'DESACUERDO_REGISTRADO', [
        'compromisos' => array_values(array_map('intval', $data['compromisos_desacuerdo'] ?? [])),
    ]);

    return back()->with('success', 'Su desacuerdo ha sido registrado.');
})->name('evaluacion.desacuerdo');

Route::post('/evaluacion/{id}/impedimento', function (\Illuminate\Http\Request $request, $id) {
    $auth = session('usuario_autenticado');
    abort_unless($auth && in_array($auth['rol_activo'] ?? null, ['evaluado', 'evaluador'], true), 403);

    $evaluacion = \Illuminate\Support\Facades\DB::table('evaluacion')->where('id_evaluacion', $id)->first();
    $esParticipante = $evaluacion && \Illuminate\Support\Facades\DB::table('vinculacion')
        ->whereIn('id_vinculacion', [$evaluacion->id_vinc_evaluado, $evaluacion->id_vinc_evaluador])
        ->where('id_funcionario', $auth['id_funcionario'] ?? null)
        ->exists();
    abort_unless($esParticipante, 403);
    // Se puede declarar desde la concertación hasta antes de calificar
    // (seguimiento y evidencias incluidos). Calificada, la vía son los recursos.
    abort_unless(
        $evaluacion
        && $evaluacion->estado === 'EN_PROCESO'
        && (int) $evaluacion->fase_actual < 5,
        422,
        'El impedimento o la recusación solo puede declararse antes de calificar la evaluación. Una vez calificada, procede el recurso.'
    );
    abort_if($evaluacion->es_traslado, 422, 'Esta evaluación quedó bloqueada por traslado y solo se puede consultar.');
    abort_if(evaluacionBloqueadaPorImpedimento($evaluacion->id_evaluacion), 422, 'Ya hay un impedimento o recusación pendiente para esta evaluación.');

    $data = $request->validate([
        'tipo' => 'required|in:IMPEDIMENTO,RECUSACION',
        'motivo' => 'required|string',
        'evidencia_url' => 'nullable|url|max:1000',
    ]);
    
    $vinc = \Illuminate\Support\Facades\DB::table('vinculacion')->where('id_funcionario', $auth['id_funcionario'] ?? null)->where('activa', 1)->first();
    abort_unless($vinc, 403);

    $solicitud = \App\Models\ImpedimentoRecusacion::create([
        'id_evaluacion' => $id,
        'id_vinc_solicitante' => $vinc->id_vinculacion,
        'tipo' => $data['tipo'],
        'motivo' => $data['motivo'],
        'evidencia_url' => trim($data['evidencia_url'] ?? '') ?: null,
        'estado' => 'PENDIENTE'
    ]);
    registrarEventoEvaluacion((int) $id, 'IMPEDIMENTO_SOLICITADO', [
        'id_impedimento' => $solicitud->getKey(),
        'tipo' => $data['tipo'],
    ]);
    return back()->with('success', 'Solicitud registrada correctamente. Queda en espera de revisión por Talento Humano.');
})->name('evaluacion.impedimento');

// Evaluación creada por error: el evaluador a cargo la puede eliminar mientras
// la concertación no esté firmada. El servicio vuelve a comprobar todo.
Route::post('/evaluaciones/{id}/eliminar', function (Request $request, int $id) {
    $auth = session('usuario_autenticado');
    abort_unless($auth && ($auth['rol_activo'] ?? null) === 'evaluador', 403);

    $data = $request->validate([
        'motivo' => ['required', 'string', 'min:10', 'max:500'],
    ], [
        'motivo.required' => 'Indica por qué se elimina la evaluación.',
        'motivo.min' => 'El motivo debe tener al menos 10 caracteres.',
    ]);

    $misVinculaciones = DB::table('vinculacion')
        ->where('id_funcionario', $auth['id_funcionario'] ?? null)
        ->pluck('id_vinculacion')
        ->all();

    $error = app(\App\Services\EliminacionEvaluacion::class)->eliminar($id, $misVinculaciones, trim($data['motivo']));

    if ($error) {
        return back()->withErrors(['evaluacion' => $error]);
    }

    return back()->with('success', 'La evaluación se eliminó. Si corresponde, ya puedes crear la evaluación correcta.');
})->name('evaluacion.eliminar');

Route::post('/cambiar-contrasena', function (Request $request) {
    abort_unless(session()->has('usuario_autenticado'), 403);

    $data = $request->validate([
        'current_password' => ['required', 'string'],
        'password' => ['required', 'string', 'min:6', 'confirmed'],
    ]);

    $auth = session('usuario_autenticado');

    $user = DB::table('usuario as u')
        ->where('u.id_usuario', $auth['id_usuario'])
        ->first();

    if (! $user) {
        return back()->withErrors(['password' => 'No se encontró el perfil autenticado.']);
    }

    $storedPassword = (string) $user->password;
    $currentValid = str_starts_with($storedPassword, '$2y$') || str_starts_with($storedPassword, '$argon2')
        ? Hash::check($data['current_password'], $storedPassword)
        : hash_equals($storedPassword, $data['current_password']);

    if (! $currentValid) {
        return back()->withErrors(['current_password' => 'La Contraseña actual no coincide.']);
    }

    DB::table('usuario')
        ->where('id_usuario', $auth['id_usuario'])
        ->update(['password' => Hash::make($data['password'])]);

    return back()->with('password_updated', true);
})->name('password.update');

Route::post('/usuarios/{id_usuario}/reset-contrasena', function (Request $request, int $id_usuario) {
    $auth = session('usuario_autenticado');
    abort_unless($auth && ($auth['rol_activo'] ?? null) === 'admin', 403);

    $tempPassword = substr(str_replace(['+', '/', '='], '', base64_encode(random_bytes(10))), 0, 10);

    $updated = DB::table('usuario')
        ->where('id_usuario', $id_usuario)
        ->update(['password' => Hash::make($tempPassword)]);

    abort_unless($updated, 404);

    return back()->with([
        'temp_password' => $tempPassword,
        'temp_password_user' => $id_usuario,
    ]);
})->name('usuarios.reset-password');

Route::post('/evaluador/asignaciones', function (Request $request) {
    abort_unless(session('usuario_autenticado.rol_activo') === 'evaluador', 403);

    $data = $request->validate([
        'id_periodo' => ['nullable', 'integer', 'exists:periodo,id_periodo'],
        'id_vinc_evaluado' => ['required', 'integer', 'exists:vinculacion,id_vinculacion'],
        'tipo_evaluacion' => ['required', 'in:SEMESTRE_1,SEMESTRE_2,PARCIAL'],
        'dias_laborados' => ['nullable', 'integer', 'min:1'],
        'referencia' => ['nullable', 'string', 'max:200'],
        'investigacion' => ['nullable', 'boolean'],
        'proyeccion_social' => ['nullable', 'boolean'],
    ]);

    $auth = session('usuario_autenticado');
    $miVinc = DB::table('vinculacion')
        ->where('id_funcionario', $auth['id_funcionario'])
        ->where('activa', 1)
        ->where('es_evaluador', 1)
        ->orderByDesc('id_vinculacion')
        ->first();

    if (! $miVinc) {
        return back()->withErrors(['asignaciones' => 'No tienes una vinculación activa como evaluador.']);
    }

    $evaluadoVinc = DB::table('vinculacion')
        ->where('id_vinculacion', $data['id_vinc_evaluado'])
        ->where('activa', 1)
        ->first();

    if (! $evaluadoVinc) {
        return back()->withErrors(['asignaciones' => 'El funcionario a evaluar no cuenta con una vinculación activa.']);
    }

    if (! evaluadorTieneEvaluadoAsignado($miVinc->id_vinculacion, (int) $data['id_vinc_evaluado'])) {
        return back()->withErrors(['asignaciones' => 'Este funcionario no está asignado a tu perfil de evaluador.']);
    }

    if (in_array((int) $data['id_vinc_evaluado'], evaluadosCedidosPorImpedimento((int) $miVinc->id_vinculacion), true)) {
        return back()->withErrors(['asignaciones' => 'La evaluación de este funcionario fue reasignada a otro evaluador por un impedimento o recusación aprobados; ya no la puedes abrir.']);
    }

    $periodo = resolveOpenPeriodForVinculacion((int) $data['id_vinc_evaluado'], $data['id_periodo'] ?? null, $data['tipo_evaluacion']);

    if (! $periodo) {
        return back()->withErrors(['asignaciones' => 'No hay un período abierto correspondiente al sistema de evaluación y ciclo seleccionado. Contacte al administrador.']);
    }

    if (strtoupper(trim((string) $periodo->sistema)) !== strtoupper(trim((string) $evaluadoVinc->sistema_evaluacion))) {
        return back()->withErrors(['asignaciones' => 'El sistema de evaluación del período abierto no coincide con el del funcionario.']);
    }

    // Un semestre solo puede tener una evaluación por ciclo. Las parciales se
    // controlan más abajo contra el tramo (periodo_parcial).
    $exists = $data['tipo_evaluacion'] !== 'PARCIAL' && DB::table('evaluacion')
        ->where('id_periodo', $periodo->id_periodo)
        ->where('id_vinc_evaluado', $data['id_vinc_evaluado'])
        ->where('tipo_evaluacion', $data['tipo_evaluacion'])
        ->exists();

    if ($exists) {
        return back()->withErrors(['asignaciones' => 'Ya existe una evaluación para este funcionario en este periodo y ciclo.']);
    }

    // Nunca dos evaluaciones abiertas a la vez: la vigente del funcionario en
    // el periodo debe calificarse antes de abrir otra.
    $tieneAbierta = DB::table('evaluacion')
        ->where('id_periodo', $periodo->id_periodo)
        ->where('id_vinc_evaluado', $data['id_vinc_evaluado'])
        ->where('es_traslado', 0)
        ->where('estado', 'EN_PROCESO')
        ->exists();

    if ($tieneAbierta) {
        return back()->withErrors(['asignaciones' => 'El funcionario ya tiene una evaluación abierta en este periodo. Debe calificarse antes de abrir otra.']);
    }

    if ($motivoCalificado = motivoSemestreYaCalificado((int) $data['id_vinc_evaluado'], $periodo, $data['tipo_evaluacion'])) {
        return back()->withErrors(['asignaciones' => $motivoCalificado]);
    }

    // S6 — Bloqueo del flujo del evaluador: no se abre un nuevo ciclo si el
    // evaluado tiene un plan de mejoramiento pendiente por concertar y firmar.
    if (evaluadoTienePlanMejoramientoPendiente((int) $data['id_vinc_evaluado'], (int) $periodo->id_periodo)) {
        return back()->withErrors(['asignaciones' => 'El evaluado tiene un plan de mejoramiento pendiente por concertar y firmar de una evaluación anterior. Debes resolverlo antes de crear una nueva evaluación.']);
    }

    $referenciaEvaluacion = trim($data['referencia'] ?? '') ?: null;
    $diasLaborados = $data['dias_laborados'] ?? null;

    if ($data['tipo_evaluacion'] === 'PARCIAL') {
        $periodosParciales = DB::table('periodo_parcial')
            ->where('id_periodo', $periodo->id_periodo)
            ->where('id_vinc_funcionario', $data['id_vinc_evaluado'])
            ->where('estado', 'ABIERTO')
            ->orderBy('fecha_inicio')
            ->get();

        $periodoParcial = $periodosParciales->first(function ($tramo) use ($periodo, $data) {
            return !DB::table('evaluacion')
                ->where('id_periodo', $periodo->id_periodo)
                ->where('id_vinc_evaluado', $data['id_vinc_evaluado'])
                ->where('tipo_evaluacion', 'PARCIAL')
                ->where('referencia', $tramo->referencia)
                ->exists();
        });

        if (! $periodoParcial) {
            return back()->withErrors(['asignaciones' => 'El funcionario no tiene un periodo parcial abierto. Debe crearlo el administrador en la sección de periodos.']);
        }

        if (! $referenciaEvaluacion) {
            $referenciaEvaluacion = $periodoParcial->referencia;
        }

        $diasTramo = null;
        if ($periodoParcial->fecha_inicio && $periodoParcial->fecha_fin) {
            $diasTramo = max(1, \Carbon\Carbon::parse($periodoParcial->fecha_inicio)->diffInDays(\Carbon\Carbon::parse($periodoParcial->fecha_fin)) + 1);
        }

        if ($diasLaborados === null) {
            $diasLaborados = $diasTramo;
        }

        if ($diasLaborados === null) {
            return back()->withErrors(['asignaciones' => 'No se pudo calcular los días laborados del tramo parcial. Verifica que el periodo parcial tenga fecha de inicio y de fin.']);
        }

        if ($diasTramo !== null && $diasLaborados > $diasTramo) {
            return back()->withErrors(['asignaciones' => 'Los días laborados (' . $diasLaborados . ') no pueden superar la duración total del tramo parcial (' . $diasTramo . ' días según sus fechas).']);
        }
    }

    $auditaDias = $data['tipo_evaluacion'] === 'PARCIAL'
        && is_int($diasTramo ?? null)
        && $diasLaborados !== null
        && $diasLaborados !== $diasTramo;

    $evaluacionId = DB::table('evaluacion')->insertGetId([
        'id_periodo' => $periodo->id_periodo,
        'id_vinc_evaluado' => $data['id_vinc_evaluado'],
        'id_vinc_evaluador' => $miVinc->id_vinculacion,
        'tipo_evaluacion' => $data['tipo_evaluacion'],
        'fase_actual' => 1,
        'concertacion_firmada' => 0,
        'estado' => 'EN_PROCESO',
        'dias_laborados' => $diasLaborados,
        'referencia' => $referenciaEvaluacion,
        'dias_laborados_ajustado_por' => $auditaDias ? ($auth['id_usuario'] ?? null) : null,
        'dias_laborados_ajustado_el' => $auditaDias ? date('Y-m-d H:i:s') : null,
    ]);

    if (strtoupper(trim((string) $periodo->sistema)) === 'ACUERDO_GESTION' && $evaluadoVinc->aplica_eje_misional) {
        guardarEvaluacionEjes((int) $evaluacionId, (bool) ($data['investigacion'] ?? false), (bool) ($data['proyeccion_social'] ?? false));
    }

    registrarEventoEvaluacion((int) $evaluacionId, 'EVALUACION_ABIERTA', [
        'tipo_evaluacion' => $data['tipo_evaluacion'],
        'id_vinc_evaluador' => (int) $miVinc->id_vinculacion,
        'dias_laborados' => $diasLaborados,
    ], null, 'EN_PROCESO');

    return back()->with('success_asignacion', 'Evaluación creada. Ya puedes iniciar la concertación.');
})->name('evaluador.asignaciones.store');


if (!function_exists('errorPlazosPeriodo')) {
/** Coherencia de los plazos de un periodo: concertar antes de calificar y ambos dentro del periodo. */
function errorPlazosPeriodo(array $data): ?string {
    $concertacion = $data['fecha_fin_concertacion'] ?? null;
    $calificacion = $data['fecha_fin_calificacion'] ?? null;

    if ($concertacion && $concertacion > $data['fecha_fin']) {
        return 'El cierre de concertación no puede ser posterior al fin del periodo.';
    }
    if ($calificacion && $concertacion && $calificacion < $concertacion) {
        return 'El cierre de calificación no puede ser anterior al cierre de concertación.';
    }

    return null;
}
}

if (!function_exists('mensajeFaltantesCalificacion')) {
/** Mensaje que nombra lo que falta por calificar antes de calcular la nota final. */
function mensajeFaltantesCalificacion(array $pendientes): string {
    $etiquetasEjes = ['DOCENCIA' => 'Docencia', 'INVESTIGACION' => 'Investigación', 'PROYECCION_SOCIAL' => 'Proyección social'];
    $partes = [];

    if (! empty($pendientes['compromisos_sin_calificar'])) {
        $partes[] = $pendientes['compromisos_sin_calificar'] . ' compromiso(s) sin calificar (pestaña Compromisos)';
    }
    if (! empty($pendientes['competencias_comunes_faltantes'])) {
        $partes[] = 'competencias comunes: ' . implode(', ', $pendientes['competencias_comunes_faltantes']);
    }
    if (! empty($pendientes['competencias_nivel_faltantes'])) {
        $partes[] = 'competencias del nivel jerárquico: ' . implode(', ', $pendientes['competencias_nivel_faltantes']);
    }
    if (! empty($pendientes['ejes_faltantes'])) {
        $partes[] = 'ejes misionales: ' . implode(', ', array_map(fn ($e) => $etiquetasEjes[$e] ?? $e, $pendientes['ejes_faltantes']));
    }

    return $partes
        ? 'Faltan por calificar antes de calcular la nota final: ' . implode('; ', $partes) . '.'
        : 'Faltan calificaciones por registrar antes de calcular la nota final.';
}
}

if (!function_exists('extratiempoVigente')) {
/** Talento Humano autorizó tiempo adicional vigente para concertar o calificar esta evaluación. */
function extratiempoVigente(int $idEvaluacion, string $tipo): bool {
    if (! Schema::hasTable('concertacion_extratiempo')) {
        return false;
    }

    return DB::table('concertacion_extratiempo')
        ->where('id_evaluacion', $idEvaluacion)
        ->where('activo', 1)
        ->where('fecha_limite', '>=', date('Y-m-d'))
        ->when(Schema::hasColumn('concertacion_extratiempo', 'tipo'), fn ($q) => $q->where('tipo', $tipo))
        ->exists();
}
}

if (!function_exists('mensajePlazoCalificacionVencido')) {
/**
 * Mensaje de bloqueo si el periodo tiene cierre de calificación vencido y la
 * evaluación no tiene extratiempo vigente; null si puede calificarse.
 */
function mensajePlazoCalificacionVencido(object $evaluacion): ?string {
    $limite = DB::table('periodo')->where('id_periodo', $evaluacion->id_periodo)->value('fecha_fin_calificacion');

    if (! $limite || date('Y-m-d') <= $limite || extratiempoVigente((int) $evaluacion->id_evaluacion, 'CALIFICACION')) {
        return null;
    }

    return 'La fecha límite de calificación de este periodo finalizó (' . \Carbon\Carbon::parse($limite)->format('d/m/Y') . '). Solicita a Talento Humano la habilitación de calificación extratiempo.';
}
}

// --- ADMINISTRACIN DE PERIODOS ---
Route::post('/admin/periodos', function (Request $request) {
    abort_unless(session('usuario_autenticado.rol_activo') === 'admin', 403);

    $data = $request->validate([
        'sistema' => ['required', 'in:RENDIMIENTO_LABORAL,ACUERDO_GESTION'],
        'anio' => ['required', 'integer', 'min:2020', 'max:2100'],
        'semestre' => ['required', 'integer', 'in:1,2'],
        'fecha_inicio' => ['required', 'date'],
        'fecha_fin' => ['required', 'date', 'after:fecha_inicio'],
        'fecha_fin_concertacion' => ['nullable', 'date', 'after_or_equal:fecha_inicio'],
        'fecha_fin_calificacion' => ['nullable', 'date', 'after_or_equal:fecha_inicio'],
        'descripcion' => ['nullable', 'string', 'max:200'],
    ]);

    if ($error = errorPlazosPeriodo($data)) {
        return back()->withErrors(['periodo' => $error]);
    }

    $exists = DB::table('periodo')
        ->where('sistema', $data['sistema'])
        ->where('anio', $data['anio'])
        ->where('semestre', $data['semestre'])
        ->exists();

    if ($exists) {
        return back()->withErrors(['periodo' => 'Este periodo ya existe.']);
    }

    $traslape = DB::table('periodo')
        ->where('sistema', $data['sistema'])
        ->where('anio', $data['anio'])
        ->where('fecha_inicio', '<=', $data['fecha_fin'])
        ->where('fecha_fin', '>=', $data['fecha_inicio'])
        ->first();

    if ($traslape) {
        $semLabel = $traslape->semestre == 1 ? 'Semestre A' : 'Semestre B';
        return back()->withErrors(['periodo' => "Las fechas se traslapan con el {$semLabel} ({$traslape->fecha_inicio} a {$traslape->fecha_fin}). Ajusta las fechas para evitar el cruce entre semestres."]);
    }

    $idPeriodo = DB::table('periodo')->insertGetId([
        'id_usuario_apertura' => session('usuario_autenticado.id_usuario'),
        'sistema' => $data['sistema'],
        'anio' => $data['anio'],
        'semestre' => $data['semestre'],
        'fecha_inicio' => $data['fecha_inicio'],
        'fecha_fin' => $data['fecha_fin'],
        'fecha_fin_concertacion' => $data['fecha_fin_concertacion'] ?? null,
        'fecha_fin_calificacion' => $data['fecha_fin_calificacion'] ?? null,
        'descripcion' => trim($data['descripcion'] ?? '') ?: null,
        'estado' => 'ABIERTO',
    ]);

    registrarAuditoriaPeriodo($idPeriodo, 'CREAR', [
        'sistema' => $data['sistema'],
        'anio' => $data['anio'],
        'semestre' => $data['semestre'],
        'fecha_inicio' => $data['fecha_inicio'],
        'fecha_fin' => $data['fecha_fin'],
        'fecha_fin_concertacion' => $data['fecha_fin_concertacion'] ?? null,
        'fecha_fin_calificacion' => $data['fecha_fin_calificacion'] ?? null,
    ]);

    return back()->with('success_periodo', 'Periodo creado exitosamente.');
})->name('admin.periodos.store');

Route::post('/admin/periodos/{id}/toggle', function (int $id) {
    abort_unless(session('usuario_autenticado.rol_activo') === 'admin', 403);

    $periodo = DB::table('periodo')->where('id_periodo', $id)->first();
    abort_unless($periodo, 404);

    $nuevoEstado = $periodo->estado === 'ABIERTO' ? 'CERRADO' : 'ABIERTO';

    DB::table('periodo')
        ->where('id_periodo', $id)
        ->update(['estado' => $nuevoEstado]);

    registrarAuditoriaPeriodo($id, $nuevoEstado === 'ABIERTO' ? 'ABRIR' : 'CERRAR', [
        'estado' => ['antes' => $periodo->estado, 'despues' => $nuevoEstado],
    ]);

    return back()->with('success_periodo', 'Estado del periodo actualizado.');
})->name('admin.periodos.toggle');

// --- EDICION DE PERIODOS (S8): fechas, estado y descripcion con auditoria ---
Route::post('/admin/periodos/{id}', function (Request $request, int $id) {
    abort_unless(session('usuario_autenticado.rol_activo') === 'admin', 403);

    $periodo = DB::table('periodo')->where('id_periodo', $id)->first();
    abort_unless($periodo, 404);

    $data = $request->validate([
        'fecha_inicio' => ['required', 'date'],
        'fecha_fin' => ['required', 'date', 'after:fecha_inicio'],
        'estado' => ['required', 'in:ABIERTO,CERRADO'],
        'descripcion' => ['nullable', 'string', 'max:200'],
        'fecha_fin_concertacion' => ['nullable', 'date', 'after_or_equal:fecha_inicio'],
        'fecha_fin_calificacion' => ['nullable', 'date', 'after_or_equal:fecha_inicio'],
    ]);

    if ($error = errorPlazosPeriodo($data)) {
        return back()->withErrors(['periodo' => $error]);
    }

    $semestreContrario = $periodo->semestre == 1 ? 2 : 1;
    $solape = DB::table('periodo')
        ->where('sistema', $periodo->sistema)
        ->where('anio', $periodo->anio)
        ->where('semestre', $semestreContrario)
        ->where('fecha_inicio', '<=', $data['fecha_fin'])
        ->where('fecha_fin', '>=', $data['fecha_inicio'])
        ->exists();

    if ($solape) {
        $semLabel = $semestreContrario == 1 ? 'Semestre A' : 'Semestre B';
        return back()->withErrors(['periodo' => "Las fechas se traslapan con el {$semLabel}. Ajusta las fechas para evitar el cruce entre semestres."]);
    }

    $antes = [
        'fecha_inicio' => $periodo->fecha_inicio,
        'fecha_fin' => $periodo->fecha_fin,
        'estado' => $periodo->estado,
        'descripcion' => $periodo->descripcion,
        'fecha_fin_concertacion' => $periodo->fecha_fin_concertacion ?? null,
        'fecha_fin_calificacion' => $periodo->fecha_fin_calificacion ?? null,
    ];
    $despues = [
        'fecha_inicio' => $data['fecha_inicio'],
        'fecha_fin' => $data['fecha_fin'],
        'estado' => $data['estado'],
        'descripcion' => ($data['descripcion'] ?? null) ?: null,
        'fecha_fin_concertacion' => $data['fecha_fin_concertacion'] ?? null,
        'fecha_fin_calificacion' => $data['fecha_fin_calificacion'] ?? null,
    ];

    DB::table('periodo')->where('id_periodo', $id)->update($despues);

    $cambios = [];
    foreach ($despues as $campo => $valor) {
        if ($antes[$campo] != $valor) {
            $cambios[$campo] = ['antes' => $antes[$campo], 'despues' => $valor];
        }
    }

    if ($cambios) {
        $soloEstado = count($cambios) === 1 && isset($cambios['estado']);
        $accion = $soloEstado ? ($data['estado'] === 'ABIERTO' ? 'ABRIR' : 'CERRAR') : 'EDITAR';
        registrarAuditoriaPeriodo($id, $accion, $cambios);
    }

    return back()->with('success_periodo', 'Periodo actualizado correctamente.');
})->name('admin.periodos.update');

// --- GET: Historial de auditoria de un periodo (admin) ---
Route::get('/admin/periodos/{id}/auditoria', function (int $id) {
    abort_unless(session('usuario_autenticado.rol_activo') === 'admin', 403);

    return DB::table('periodo_auditoria as pa')
        ->leftJoin('usuario as u', 'u.id_usuario', '=', 'pa.id_usuario')
        ->leftJoin('funcionario as f', 'f.id_usuario', '=', 'u.id_usuario')
        ->where('pa.id_periodo', $id)
        ->select('pa.*', 'u.username as email', 'f.nombres', 'f.apellidos')
        ->orderByDesc('pa.id_periodo_auditoria')
        ->get()
        ->map(function ($r) {
            $r->cambios = $r->cambios ? json_decode($r->cambios, true) : null;
            $nombre = trim(($r->nombres ?? '') . ' ' . ($r->apellidos ?? ''));
            $r->usuario_nombre = $nombre ?: ($r->email ?: 'Administrador');

            return $r;
        });
})->name('admin.periodos.auditoria');

// --- PERIODOS PARCIALES ---
// Crea un periodo PARCIAL para un funcionario que no estuvo desde el inicio
// del semestre (ingreso a mitad de periodo o traslado). El evaluador asignado
// podrá seleccionarla únicamente para ese funcionario.
Route::post('/admin/periodos-parciales', function (Request $request) {
    abort_unless(session('usuario_autenticado.rol_activo') === 'admin', 403);

    $data = $request->validate([
        'id_periodo' => ['required', 'integer', 'exists:periodo,id_periodo'],
        'id_vinc_funcionario' => ['required', 'integer', 'exists:vinculacion,id_vinculacion'],
        'fecha_inicio' => ['required', 'date'],
        'fecha_fin' => ['required', 'date', 'after_or_equal:fecha_inicio'],
        'referencia' => ['nullable', 'string', 'max:200'],
    ]);

    $periodo = DB::table('periodo')->where('id_periodo', $data['id_periodo'])->first();
    abort_unless($periodo, 404);

    $funcionario = DB::table('vinculacion')
        ->where('id_vinculacion', $data['id_vinc_funcionario'])
        ->where('activa', 1)
        ->first();
    abort_unless($funcionario, 403);

    if (strtoupper(trim((string) $funcionario->sistema_evaluacion)) !== strtoupper(trim((string) $periodo->sistema))) {
        return back()->withErrors(['periodo_parcial' => 'El sistema de evaluación del funcionario no coincide con el del periodo base seleccionado.']);
    }

    if ($data['fecha_inicio'] < $periodo->fecha_inicio || $data['fecha_fin'] > $periodo->fecha_fin) {
        return back()->withErrors(['periodo_parcial' => 'Las fechas del período parcial deben estar dentro de la vigencia del período base seleccionado.']);
    }


    $existe = DB::table('periodo_parcial')
        ->where('id_periodo', $data['id_periodo'])
        ->where('id_vinc_funcionario', $data['id_vinc_funcionario'])
        ->where('estado', 'ABIERTO')
        ->exists();

    if ($existe) {
        return back()->withErrors(['periodo_parcial' => 'El funcionario ya tiene un periodo parcial abierto en este semestre.']);
    }

    DB::table('periodo_parcial')->insert([
        'id_periodo' => (int) $data['id_periodo'],
        'id_vinc_funcionario' => (int) $data['id_vinc_funcionario'],
        'fecha_inicio' => $data['fecha_inicio'],
        'fecha_fin' => $data['fecha_fin'],
        'referencia' => trim($data['referencia'] ?? '') ?: null,
        'estado' => 'ABIERTO',
        'id_usuario_apertura' => session('usuario_autenticado.id_usuario') ?? null,
    ]);

    return back()->with('success_periodo', 'Periodo parcial creado exitosamente.');
})->name('admin.periodos-parciales.store');

Route::post('/admin/periodos-parciales/{id}/toggle', function (int $id) {
    abort_unless(session('usuario_autenticado.rol_activo') === 'admin', 403);

    $pp = DB::table('periodo_parcial')->where('id_periodo_parcial', $id)->first();
    abort_unless($pp, 404);

    $nuevoEstado = $pp->estado === 'ABIERTO' ? 'CERRADO' : 'ABIERTO';

    DB::table('periodo_parcial')->where('id_periodo_parcial', $id)->update(['estado' => $nuevoEstado]);

    return back()->with('success_periodo', 'Estado del periodo parcial actualizado.');
})->name('admin.periodos-parciales.toggle');


// --- PONDERACIONES DE SISTEMAS ---
Route::post('/admin/ponderaciones', function (Request $request) {
    abort_unless(session('usuario_autenticado.rol_activo') === 'admin', 403);

    $data = $request->validate([
        'sistema' => ['required', 'in:RENDIMIENTO_LABORAL,ACUERDO_GESTION'],
        'peso_compromisos' => ['required', 'numeric', 'min:0', 'max:100'],
        'peso_competencias' => ['required', 'numeric', 'min:0', 'max:100'],
        'peso_docencia' => ['nullable', 'numeric', 'min:0', 'max:100'],
        'peso_investigacion' => ['nullable', 'numeric', 'min:0', 'max:100'],
        'peso_proyeccion_social' => ['nullable', 'numeric', 'min:0', 'max:100'],
    ]);

    if ($data['sistema'] === 'RENDIMIENTO_LABORAL') {
        $data['peso_docencia'] = 0;
        $data['peso_investigacion'] = 0;
        $data['peso_proyeccion_social'] = 0;
    } else {
        foreach (['peso_docencia', 'peso_investigacion', 'peso_proyeccion_social'] as $campo) {
            if (!isset($data[$campo])) {
                return back()->withErrors(['ponderaciones' => 'Los pesos de Docencia, Horas de Investigación y Proyección Social son obligatorios para Acuerdos de Gestión.']);
            }
        }
    }

    $sum = $data['peso_compromisos'] + $data['peso_competencias'] + $data['peso_docencia'] + $data['peso_investigacion'] + $data['peso_proyeccion_social'];
    if (abs($sum - 100.0) > 0.01) {
        return back()->withErrors(['ponderaciones' => 'La suma de las ponderaciones debe ser exactamente 100%.']);
    }

    DB::table('ponderacion')->updateOrInsert(
        ['sistema' => $data['sistema']],
        [
            'peso_compromisos' => (float) $data['peso_compromisos'],
            'peso_competencias' => (float) $data['peso_competencias'],
            'peso_docencia' => (float) $data['peso_docencia'],
            'peso_investigacion' => (float) $data['peso_investigacion'],
            'peso_proyeccion_social' => (float) $data['peso_proyeccion_social'],
        ]
    );

    return back()->with('success_ponderacion', 'Ponderaciones actualizadas correctamente.');
})->name('admin.ponderaciones.update');


// --- ASIGNACIN DE evaluacionES ---
Route::post('/admin/asignaciones', function (Request $request) {
    abort_unless(session('usuario_autenticado.rol_activo') === 'admin', 403);

    $data = $request->validate([
        'id_vinc_evaluado' => ['required', 'array', 'min:1'],
        'id_vinc_evaluado.*' => ['required', 'integer', 'exists:vinculacion,id_vinculacion'],
        'id_vinc_evaluador' => ['required', 'integer', 'exists:vinculacion,id_vinculacion'],
    ]);

    $idsEvaluados = array_values(array_unique(array_map('intval', $data['id_vinc_evaluado'])));

    $evaluador = DB::table('vinculacion')
        ->where('id_vinculacion', $data['id_vinc_evaluador'])
        ->where('activa', 1)
        ->where('es_evaluador', 1)
        ->first();

    abort_unless($evaluador, 403);

    if (in_array((int) $data['id_vinc_evaluador'], $idsEvaluados, true)) {
        return back()->withErrors(['asignaciones' => 'El evaluador no puede asignarse a sí mismo como evaluado.']);
    }

    $evaluados = DB::table('vinculacion')
        ->whereIn('id_vinculacion', $idsEvaluados)
        ->where('activa', 1)
        ->get();

    abort_unless($evaluados->count() === count($idsEvaluados), 403);

    $contador = 0;
    foreach ($evaluados as $evaluado) {
        guardarEvaluadorAsignacion((int) $data['id_vinc_evaluador'], (int) $evaluado->id_vinculacion);
        $contador++;
    }

    $sufijo = $contador === 1 ? '' : 's';
    return back()->with('success_asignacion', $contador . ' evaluado' . $sufijo . ' asignado' . $sufijo . ' al evaluador correctamente.');
})->name('admin.asignaciones.store');

// --- S6: GESTIÓN DE TRASLADOS ---
// Copia los compromisos de una evaluación a otra como borrador por concertar
// (p. ej. los del funcionario al que reemplaza un trasladado). Cada copia
// conserva la referencia a su compromiso de origen (plan 3.4); las evidencias
// no se copian: quedan en la evaluación original.
if (!function_exists('copiarCompromisosEvaluacion')) {
    function copiarCompromisosEvaluacion(int $idEvaluacionOrigen, int $idEvaluacionDestino): void
    {
        DB::table('compromiso')->where('id_evaluacion', $idEvaluacionDestino)->delete();

        $compromisos = DB::table('compromiso')
            ->where('id_evaluacion', $idEvaluacionOrigen)
            ->orderBy('numero_orden')
            ->get();

        $conReferencia = Schema::hasColumn('compromiso', 'id_compromiso_origen');

        foreach ($compromisos as $compromiso) {
            $nuevoCompromisoId = DB::table('compromiso')->insertGetId([
                'id_evaluacion' => $idEvaluacionDestino,
                'numero_orden' => $compromiso->numero_orden,
                'descripcion' => $compromiso->descripcion,
                'porcentaje_peso' => $compromiso->porcentaje_peso,
            ] + ($conReferencia ? [
                'id_compromiso_origen' => $compromiso->id_compromiso,
                'es_copia' => 1,
            ] : []));

            $metas = DB::table('compromiso_meta')
                ->where('id_compromiso', $compromiso->id_compromiso)
                ->pluck('meta');

            foreach ($metas as $meta) {
                DB::table('compromiso_meta')->insert([
                    'id_compromiso' => $nuevoCompromisoId,
                    'meta' => $meta,
                ]);
            }
        }

        if ($compromisos->isNotEmpty()) {
            registrarEventoEvaluacion($idEvaluacionDestino, 'COMPROMISOS_COPIADOS', [
                'cantidad' => $compromisos->count(),
                'id_evaluacion_origen' => $idEvaluacionOrigen,
                'id_vinc_funcionario_origen' => (int) DB::table('evaluacion')->where('id_evaluacion', $idEvaluacionOrigen)->value('id_vinc_evaluado'),
            ]);
        }
    }
}

if (!function_exists('evaluacionAnteriorEvaluadoPuesto')) {
    /**
     * Encuentra la evaluación SEMESTRE del evaluado anterior del puesto que
     * ocupa el nuevo evaluador, para heredar sus compromisos al trasladado.
     */
    function evaluacionAnteriorEvaluadoPuesto(int $idVincEvaluador, int $idVincEvaluadoExcluido, int $idPeriodo, ?string $cargoNuevo = null, ?string $areaNueva = null)
    {
        $query = DB::table('evaluacion as ev')
            ->join('vinculacion as ve', 've.id_vinculacion', '=', 'ev.id_vinc_evaluado')
            ->where('ev.id_periodo', $idPeriodo)
            ->where('ev.id_vinc_evaluador', $idVincEvaluador)
            ->where('ev.id_vinc_evaluado', '!=', $idVincEvaluadoExcluido)
            ->whereIn('ev.tipo_evaluacion', ['SEMESTRE_1', 'SEMESTRE_2'])
            ->whereExists(function ($sub) {
                $sub->select(DB::raw(1))
                    ->from('compromiso')
                    ->whereColumn('compromiso.id_evaluacion', 'ev.id_evaluacion');
            })
            ->select('ev.id_evaluacion', 've.cargo', 've.area');

        if (! empty($cargoNuevo) || ! empty($areaNueva)) {
            $query->orderByRaw(
                '(CASE WHEN ve.cargo = ? THEN 1 WHEN ve.area = ? THEN 1 ELSE 0 END) DESC',
                [$cargoNuevo ?? '', $areaNueva ?? '']
            );
        }

        return $query->orderByDesc('ev.id_evaluacion')->first();
    }
}

if (!function_exists('evaluacionTieneNota')) {
    /** Una evaluación tiene nota cuando fue calificada, aunque luego esté en apelación o cerrada. */
    function evaluacionTieneNota(object $evaluacion): bool
    {
        return in_array($evaluacion->estado, ['CALIFICADA', 'APELACION', 'CERRADA'], true);
    }
}

if (!function_exists('buscarEvaluacionVigenteTraslado')) {
    /** Evaluación vigente del funcionario con el evaluador de origen en el periodo del traslado. */
    function buscarEvaluacionVigenteTraslado(int $idPeriodo, int $idVincFuncionario, int $idVincEvaluador): ?object
    {
        return DB::table('evaluacion')
            ->where('id_periodo', $idPeriodo)
            ->where('id_vinc_evaluado', $idVincFuncionario)
            ->where('id_vinc_evaluador', $idVincEvaluador)
            ->whereIn('tipo_evaluacion', ['SEMESTRE_1', 'SEMESTRE_2', 'PARCIAL'])
            ->where('es_traslado', 0)
            ->orderByDesc('id_evaluacion')
            ->first();
    }
}

if (!function_exists('fechaLimiteRecursos')) {
    /**
     * Último día en que el evaluado puede radicar recursos sobre una nota: N
     * días hábiles (lunes a viernes) después de firmar la notificación o, si
     * aún no la firma, después de que se calificó. Null si no hay fecha de
     * partida (datos anteriores a la bitácora).
     */
    function fechaLimiteRecursos(int $idEvaluacion): ?\Carbon\Carbon
    {
        $inicio = DB::table('firma')
            ->where('id_evaluacion', $idEvaluacion)
            ->where('tipo_firma', 'NOTIFICACION_EVALUADO')
            ->value('fecha_firma');

        if (! $inicio && Schema::hasTable('evaluacion_evento')) {
            $inicio = DB::table('evaluacion_evento')
                ->where('id_evaluacion', $idEvaluacion)
                ->where('tipo_evento', 'EVALUACION_CALIFICADA')
                ->max('created_at');
        }

        if (! $inicio) {
            return null;
        }

        $limite = \Carbon\Carbon::parse($inicio)->startOfDay();
        $pendientes = max(0, (int) config('serag.dias_habiles_recursos', 5));
        while ($pendientes > 0) {
            $limite->addDay();
            if ($limite->isWeekday()) {
                $pendientes--;
            }
        }

        return $limite;
    }
}

if (!function_exists('motivoRecursosAbiertos')) {
    /** Por qué el tramo de origen de un traslado aún puede tener recursos; null si ya no. */
    function motivoRecursosAbiertos(int $idEvaluacion): ?string
    {
        if (DB::table('recurso')->where('id_evaluacion', $idEvaluacion)->where('decision', 'PENDIENTE')->exists()) {
            return 'El tramo de origen tiene un recurso pendiente de decisión. Debe resolverse antes de confirmar el traslado.';
        }

        $limite = fechaLimiteRecursos($idEvaluacion);
        if ($limite && now()->startOfDay()->lte($limite)) {
            return 'El tramo de origen aún está dentro del plazo para recursos del evaluado (hasta el '
                . $limite->format('d/m/Y') . '). Confirma el traslado cuando venza o se resuelvan.';
        }

        return null;
    }
}

if (!function_exists('confirmarTraslado')) {
    /**
     * S14 - Paso 2 del traslado: exige la evaluación del tramo de origen con
     * nota, abre la evaluación PARCIAL del cargo nuevo (a concertar de nuevo) y
     * reasigna al funcionario. Retorna null si se confirmó, o el motivo por el
     * que todavía no se puede confirmar.
     */
    function confirmarTraslado(int $idTraslado): ?string
    {
        try {
            return confirmarTrasladoEnTransaccion($idTraslado);
        } catch (\RuntimeException $e) {
            return $e->getMessage();
        }
    }
}

if (!function_exists('confirmarTrasladoEnTransaccion')) {
    /** Cuerpo de confirmarTraslado: todo o nada; una excepción revierte el traslado completo. */
    function confirmarTrasladoEnTransaccion(int $idTraslado): ?string
    {
        return DB::transaction(function () use ($idTraslado) {
            $traslado = DB::table('traslado')->where('id_traslado', $idTraslado)->lockForUpdate()->first();

            if (! $traslado || $traslado->estado !== 'PROGRAMADO') {
                return 'El traslado no existe o ya fue resuelto.';
            }

            $periodo = $traslado->id_periodo ? DB::table('periodo')->where('id_periodo', $traslado->id_periodo)->first() : null;
            $evaluado = DB::table('vinculacion')->where('id_vinculacion', $traslado->id_vinc_funcionario)->first();
            // CAMBIO: cambia el evaluador. PAUSA: cierra el tramo del titular que
            // se ausenta, sin evaluación nueva. REANUDACION: abre la evaluación
            // al regresar, con el mismo evaluador.
            $tipo = $traslado->tipo ?? 'CAMBIO';
            $origen = null;
            $diasDestino = 0;

            if ($periodo) {
                // Sin excepción: el tramo laborado en origen se concierta y califica.
                if ((int) $traslado->dias_laborados > 0) {
                    $origen = $traslado->id_evaluacion_origen
                        ? DB::table('evaluacion')->where('id_evaluacion', $traslado->id_evaluacion_origen)->first()
                        : buscarEvaluacionVigenteTraslado((int) $periodo->id_periodo, (int) $traslado->id_vinc_funcionario, (int) $traslado->id_vinc_evaluador_origen);

                    if (! $origen || ! evaluacionTieneNota($origen)) {
                        return 'El evaluador de origen debe concertar y calificar la evaluación del tramo antes de confirmar el traslado.';
                    }

                    // El evaluado conserva su derecho a recursos sobre el tramo de origen:
                    // la evaluación se bloquea al confirmar, así que antes debe vencer el
                    // plazo y no haber recursos pendientes (solo traslados de evaluador).
                    if (($traslado->tipo ?? 'CAMBIO') === 'CAMBIO' && empty($traslado->id_delegacion)
                        && ($motivoRecursos = motivoRecursosAbiertos((int) $origen->id_evaluacion))) {
                        return $motivoRecursos;
                    }
                }

                $fechaTraslado = new \DateTime($traslado->fecha_traslado);
                $fechaFin = new \DateTime($periodo->fecha_fin);
                $diasDestino = $tipo === 'PAUSA' || $fechaTraslado > $fechaFin ? 0 : $fechaTraslado->diff($fechaFin)->days + 1;

                $duplicada = $diasDestino > 0 && DB::table('evaluacion')
                    ->where('id_periodo', $periodo->id_periodo)
                    ->where('id_vinc_evaluado', $traslado->id_vinc_funcionario)
                    ->where('id_vinc_evaluador', $traslado->id_vinc_evaluador_nuevo)
                    ->where('tipo_evaluacion', 'PARCIAL')
                    ->exists();

                if ($duplicada) {
                    return 'El funcionario ya tiene una evaluación parcial con el evaluador de destino en este periodo.';
                }
            }

            // S14 (fase F): la plaza destino debe seguir vacante al confirmar.
            $ocupaciones = app(\App\Services\OcupacionPuestos::class);
            $idPuestoDestino = ! empty($traslado->id_puesto_destino) ? (int) $traslado->id_puesto_destino : null;
            if ($idPuestoDestino && ($ocupante = $ocupaciones->ocupante($idPuestoDestino)) && $ocupante !== (int) $traslado->id_vinc_funcionario) {
                return 'La plaza destino ya la ocupa otra persona: cancela el traslado y prográmalo con otra plaza.';
            }

            // La evaluación de origen creada después de programar se vincula ahora.
            if ($origen && ! $traslado->id_evaluacion_origen) {
                DB::table('traslado')->where('id_traslado', $idTraslado)->update([
                    'id_evaluacion_origen' => $origen->id_evaluacion,
                    'dias_origen_previos' => $origen->dias_laborados,
                ]);
                DB::table('evaluacion')
                    ->where('id_evaluacion', $origen->id_evaluacion)
                    ->update(['dias_laborados' => $traslado->dias_laborados]);
            }

            $idEvaluacionDestino = null;
            if ($periodo && $diasDestino > 0) {
                $idEvaluacionDestino = DB::table('evaluacion')->insertGetId([
                    'id_periodo' => $periodo->id_periodo,
                    'id_vinc_evaluado' => $traslado->id_vinc_funcionario,
                    'id_vinc_evaluador' => $traslado->id_vinc_evaluador_nuevo,
                    'tipo_evaluacion' => 'PARCIAL',
                    'fase_actual' => 1,
                    'concertacion_firmada' => 0,
                    'estado' => 'EN_PROCESO',
                    'es_parcial' => 1,
                    'dias_laborados' => $diasDestino,
                    'referencia' => $traslado->referencia,
                ]);

                // Si reemplaza a alguien del mismo sistema, sus compromisos se copian
                // como borrador: igual se conciertan y firman de nuevo.
                $sistemaEvaluado = strtoupper(trim((string) ($evaluado->sistema_evaluacion ?? 'RENDIMIENTO_LABORAL')));
                $vincReemplazado = $traslado->id_vinc_reemplazado
                    ? DB::table('vinculacion')->where('id_vinculacion', $traslado->id_vinc_reemplazado)->first()
                    : null;

                $compromisosCopiados = false;
                if ($vincReemplazado && strtoupper(trim((string) ($vincReemplazado->sistema_evaluacion ?? ''))) === $sistemaEvaluado) {
                    $anteriorDelPuesto = DB::table('evaluacion')
                        ->where('id_periodo', $periodo->id_periodo)
                        ->where('id_vinc_evaluado', $vincReemplazado->id_vinculacion)
                        ->whereIn('tipo_evaluacion', ['SEMESTRE_1', 'SEMESTRE_2', 'PARCIAL'])
                        ->orderByDesc('id_evaluacion')
                        ->first();

                    if ($anteriorDelPuesto) {
                        copiarCompromisosEvaluacion($anteriorDelPuesto->id_evaluacion, $idEvaluacionDestino);
                        $compromisosCopiados = true;
                    }
                }

                // Cambio de evaluador de la misma persona: el nuevo evaluador
                // recibe la concertación del tramo anterior como borrador (los
                // compromisos se revisan y se firman de nuevo en el tramo).
                if ($tipo === 'CAMBIO' && ! $compromisosCopiados && $origen) {
                    copiarCompromisosEvaluacion((int) $origen->id_evaluacion, $idEvaluacionDestino);
                }

                // Al regresar, el titular parte de los compromisos de su tramo
                // previo a la ausencia (como borrador a concertar de nuevo).
                if ($tipo === 'REANUDACION') {
                    $tramoPrevio = DB::table('traslado')
                        ->where('id_vinc_funcionario', $traslado->id_vinc_funcionario)
                        ->where('tipo', 'PAUSA')
                        ->where('estado', 'CONFIRMADO')
                        ->whereNotNull('id_evaluacion_origen')
                        ->orderByDesc('id_traslado')
                        ->value('id_evaluacion_origen');

                    if ($tramoPrevio) {
                        copiarCompromisosEvaluacion((int) $tramoPrevio, $idEvaluacionDestino);
                    }
                }
            }

            // Pausa y reanudación conservan el evaluador, la dependencia y el cargo.
            if ($tipo === 'CAMBIO') {
                // Reasignar el funcionario al nuevo evaluador
                DB::table('evaluador_asignacion')
                    ->where('id_vinc_evaluado', $traslado->id_vinc_funcionario)
                    ->delete();

                DB::table('evaluador_asignacion')->insert([
                    'id_vinc_evaluador' => $traslado->id_vinc_evaluador_nuevo,
                    'id_vinc_evaluado' => $traslado->id_vinc_funcionario,
                    'fecha_asignacion' => now(),
                ]);

                // Actualizar dependencia/cargo en la vinculación activa
                $vinculacionUpdate = [];
                if (! empty($traslado->area_nuevo)) {
                    $vinculacionUpdate['area'] = trim($traslado->area_nuevo);
                }
                if (! empty($traslado->cargo_nuevo)) {
                    $vinculacionUpdate['cargo'] = trim($traslado->cargo_nuevo);
                }
                if ($vinculacionUpdate) {
                    DB::table('vinculacion')->where('id_vinculacion', $traslado->id_vinc_funcionario)->update($vinculacionUpdate);
                }

                // Deja la plaza de origen vacante y ocupa la de destino.
                if ($idPuestoDestino) {
                    $ultimoDiaOrigen = \Carbon\Carbon::parse($traslado->fecha_traslado)->subDay()->toDateString();
                    $ocupaciones->cerrar((int) $traslado->id_vinc_funcionario, $ultimoDiaOrigen, "Traslado #{$idTraslado}");
                    if ($error = $ocupaciones->ocupar($idPuestoDestino, (int) $traslado->id_vinc_funcionario, $traslado->fecha_traslado, "Traslado #{$idTraslado}")) {
                        throw new \RuntimeException($error);
                    }
                }
            }

            DB::table('traslado')->where('id_traslado', $idTraslado)->update([
                'estado' => 'CONFIRMADO',
                'id_evaluacion_destino' => $idEvaluacionDestino,
                'id_usuario_resuelve' => session('usuario_autenticado.id_usuario') ?? null,
                'resuelto_at' => now(),
            ]);

            // S14 (regla 11): bitácora del cierre del tramo y de la evaluación nueva.
            $origenCambio = match ($tipo) {
                'PAUSA' => 'AUSENCIA',
                'REANUDACION' => 'REGRESO',
                default => ! empty($traslado->id_delegacion) ? 'DELEGACION' : 'TRASLADO',
            };
            $datosCambio = [
                'origen' => $origenCambio,
                'id_traslado' => $idTraslado,
                'id_delegacion' => $traslado->id_delegacion ?? null,
                'fecha_cambio' => $traslado->fecha_traslado,
                'id_vinc_evaluador_anterior' => (int) $traslado->id_vinc_evaluador_origen,
                'id_vinc_evaluador_nuevo' => (int) $traslado->id_vinc_evaluador_nuevo,
            ];
            $idOrigen = $origen->id_evaluacion ?? $traslado->id_evaluacion_origen;
            if ($idOrigen) {
                registrarEventoEvaluacion((int) $idOrigen, 'TRAMO_CERRADO', $datosCambio + ['dias_laborados' => (int) $traslado->dias_laborados]);
            }
            if ($idEvaluacionDestino) {
                registrarEventoEvaluacion((int) $idEvaluacionDestino, 'EVALUACION_ABIERTA', $datosCambio + [
                    'tipo_evaluacion' => 'PARCIAL',
                    'dias_laborados' => $diasDestino,
                ], null, 'EN_PROCESO');
            }

            // S14 (regla 9): el evaluado y el nuevo evaluador se enteran del cambio.
            $motivo = ! empty($traslado->id_delegacion) ? 'una delegación de funciones' : 'un traslado';
            $fecha = \Carbon\Carbon::parse($traslado->fecha_traslado)->format('d/m/Y');
            $nuevaEvaluacion = $idEvaluacionDestino ? ' Se abrió una nueva evaluación para concertar compromisos.' : '';

            // La pausa no cambia el evaluador; al regresar se avisa de la evaluación nueva.
            if ($tipo === 'PAUSA') {
                return null;
            }
            if ($tipo === 'REANUDACION') {
                if ($idEvaluacionDestino) {
                    notificarVinculacion(
                        (int) $traslado->id_vinc_funcionario,
                        'NUEVA_EVALUACION',
                        'Nueva evaluación al regresar',
                        "Desde tu regreso el {$fecha} se abrió una nueva evaluación con " . nombreFuncionarioVinc((int) $traslado->id_vinc_evaluador_nuevo) . '. Tus compromisos anteriores quedaron como borrador para concertar.',
                        'evaluaciones'
                    );
                    notificarVinculacion(
                        (int) $traslado->id_vinc_evaluador_nuevo,
                        'NUEVO_EVALUADO',
                        'Regreso de una persona a cargo',
                        nombreFuncionarioVinc((int) $traslado->id_vinc_funcionario) . " regresó el {$fecha}. Concierta sus compromisos en la nueva evaluación.",
                        'evaluaciones-evaluador'
                    );
                }

                return null;
            }

            notificarVinculacion(
                (int) $traslado->id_vinc_funcionario,
                'CAMBIO_EVALUADOR',
                'Cambio de evaluador',
                "Desde el {$fecha}, por {$motivo}, tu evaluador es " . nombreFuncionarioVinc((int) $traslado->id_vinc_evaluador_nuevo) . ".{$nuevaEvaluacion}",
                'evaluaciones'
            );
            notificarVinculacion(
                (int) $traslado->id_vinc_evaluador_nuevo,
                'NUEVO_EVALUADO',
                'Nueva persona a cargo',
                'Desde el ' . $fecha . ', por ' . $motivo . ', evalúas a ' . nombreFuncionarioVinc((int) $traslado->id_vinc_funcionario) . '.' . ($idEvaluacionDestino ? ' Concierta sus compromisos en la nueva evaluación.' : ''),
                'evaluaciones-evaluador'
            );

            return null;
        });
    }
}

if (!function_exists('programarTraslado')) {
    /**
     * S14 - Paso 1 del traslado: calcula los días del tramo de origen, ubica la
     * evaluación vigente que el evaluador de origen debe calificar y registra
     * el traslado PROGRAMADO. Lo usan el traslado de Talento Humano y las
     * delegaciones largas (cada cambio de evaluador queda ligado a la delegación).
     *
     * Retorna ['error' => mensaje] o ['id_traslado', 'dias', 'listo'], donde
     * 'listo' indica que ya se puede confirmar (sin tramo o con nota de origen).
     */
    function programarTraslado(array $data, ?int $idVincEvaluadorOrigen = null, ?int $idDelegacion = null, bool $exigirEvaluador = true, string $tipo = 'CAMBIO', array $opciones = []): array
    {
        // PAUSA cierra el tramo sin cambiar de evaluador; REANUDACION abre la
        // evaluación nueva al regresar, sin tramo de origen que calificar.
        $evaluado = DB::table('vinculacion')
            ->where('id_vinculacion', $data['id_vinc_funcionario'])
            ->where('activa', 1)
            ->first();

        if (! $evaluado) {
            return ['error' => 'El funcionario no tiene una vinculación activa.'];
        }

        $nombre = nombreFuncionarioVinc((int) $evaluado->id_vinculacion);

        $evaluadorNuevo = DB::table('vinculacion')
            ->where('id_vinculacion', $data['id_vinc_evaluador_nuevo'])
            ->where('activa', 1)
            ->when($exigirEvaluador, fn ($q) => $q->where('es_evaluador', 1))
            ->first();

        if (! $evaluadorNuevo) {
            return ['error' => 'El nuevo evaluador debe tener una vinculación activa' . ($exigirEvaluador ? ' como evaluador.' : '.')];
        }

        // Evaluador origen: el asignado actualmente al funcionario
        $evaluadorOrigenId = $idVincEvaluadorOrigen;
        if (! $evaluadorOrigenId) {
            foreach (getEvaluadorAsignaciones() as $asig) {
                if ((int) $asig['id_vinc_evaluado'] === (int) $data['id_vinc_funcionario']) {
                    $evaluadorOrigenId = (int) $asig['id_vinc_evaluador'];
                    break;
                }
            }
        }

        if (! $evaluadorOrigenId) {
            return ['error' => "{$nombre} no tiene un evaluador asignado. Asigna un evaluador antes de registrar el cambio."];
        }

        // En un lote de traslados la persona puede conservar su evaluador (cambia de área, no de jefe).
        if ($tipo === 'CAMBIO' && empty($opciones['permitir_mismo_evaluador']) && $evaluadorOrigenId === (int) $data['id_vinc_evaluador_nuevo']) {
            return ['error' => "El evaluador nuevo de {$nombre} no puede ser el mismo que su evaluador actual."];
        }

        if (DB::table('traslado')->where('id_vinc_funcionario', $data['id_vinc_funcionario'])->where('estado', 'PROGRAMADO')->exists()) {
            return ['error' => "{$nombre} ya tiene un traslado o cambio de evaluador programado. Confírmalo o cancélalo antes de registrar otro."];
        }

        // S14 (fase F): si la persona ya tiene plaza y el traslado cambia su
        // dependencia o cargo, TH elige una plaza destino vacante.
        $ocupaciones = app(\App\Services\OcupacionPuestos::class);
        $plazaOrigen = $ocupaciones->plazaVigente((int) $data['id_vinc_funcionario']);
        $idPuestoDestino = ! empty($data['id_puesto_destino']) ? (int) $data['id_puesto_destino'] : null;
        $cambiaDePuesto = $tipo === 'CAMBIO' && (! empty($data['area_nuevo']) || ! empty($data['cargo_nuevo']));

        if ($plazaOrigen && $cambiaDePuesto && ! $idPuestoDestino) {
            return ['error' => "{$nombre} ocupa la plaza {$plazaOrigen->codigo_plaza}: elige la plaza destino del traslado."];
        }
        if ($idPuestoDestino) {
            if ($plazaOrigen && (int) $plazaOrigen->id_puesto === $idPuestoDestino) {
                return ['error' => 'La plaza destino es la misma que ocupa hoy.'];
            }
            // En un lote, la plaza puede estar ocupada por alguien que también sale en el mismo lote.
            $ocupanteDestino = $ocupaciones->ocupante($idPuestoDestino);
            if ($ocupanteDestino && ! in_array($ocupanteDestino, array_map('intval', $opciones['ocupantes_que_salen'] ?? []), true)) {
                return ['error' => 'La plaza destino ya tiene un ocupante vigente: elige una plaza vacante.'];
            }
        }

        // El periodo de aplicación se determina por la fecha del traslado: se prioriza
        // el periodo ABIERTO del sistema del funcionario cuyo rango contiene la fecha
        // (ahí es donde trabajó). Si la fecha no cae en ningún periodo abierto, se
        // conserva el fallback previo.
        $sistemaEvaluado = strtoupper(trim((string) ($evaluado->sistema_evaluacion ?? 'RENDIMIENTO_LABORAL')));

        $periodo = DB::table('periodo')
            ->whereRaw('UPPER(TRIM(sistema)) = ?', [$sistemaEvaluado])
            ->where('estado', 'ABIERTO')
            ->whereDate('fecha_inicio', '<=', $data['fecha_traslado'])
            ->whereDate('fecha_fin', '>=', $data['fecha_traslado'])
            ->orderByDesc('id_periodo')
            ->first();

        if (! $periodo) {
            $periodo = DB::table('evaluacion as ev')
                ->join('periodo as p', 'p.id_periodo', '=', 'ev.id_periodo')
                ->where('ev.id_vinc_evaluado', $data['id_vinc_funcionario'])
                ->whereIn('ev.tipo_evaluacion', ['SEMESTRE_1', 'SEMESTRE_2'])
                ->where('p.estado', 'ABIERTO')
                ->orderByDesc('p.id_periodo')
                ->select('p.*')
                ->first();
        }

        if (! $periodo) {
            $periodo = resolveOpenPeriodForVinculacion((int) $data['id_vinc_funcionario']);
        }

        // Aquí solo se programa: la evaluación del cargo nuevo se abre al confirmar.
        $diasTramo = null;
        $evaluacionOrigen = null;

        if ($periodo) {
            $fechaInicio = new \DateTime($periodo->fecha_inicio);
            $fechaFin = new \DateTime($periodo->fecha_fin);
            $fechaTraslado = new \DateTime($data['fecha_traslado']);

            if ($fechaTraslado < $fechaInicio) {
                return ['error' => 'La fecha del cambio no puede ser anterior al inicio del periodo vigente (' . $periodo->fecha_inicio . ').'];
            }

            // Un cambio posterior al cierre deja todo el periodo en el cargo de origen.
            if ($fechaTraslado > $fechaFin) {
                $fechaTraslado = (clone $fechaFin)->modify('+1 day');
            }

            // El tramo de origen inicia con el periodo o con el último traslado
            // confirmado en él (dos o más traslados en el mismo periodo).
            $ultimoTraslado = DB::table('traslado')
                ->where('id_vinc_funcionario', $data['id_vinc_funcionario'])
                ->where('id_periodo', $periodo->id_periodo)
                ->where('estado', 'CONFIRMADO')
                ->max('fecha_traslado');
            $inicioTramo = $ultimoTraslado ? max($fechaInicio, new \DateTime($ultimoTraslado)) : $fechaInicio;

            if ($fechaTraslado < $inicioTramo) {
                return ['error' => "La fecha del cambio de {$nombre} no puede ser anterior a su último traslado en este periodo (" . $inicioTramo->format('Y-m-d') . ').'];
            }

            // Regla: la fecha registrada es el primer día en la nueva área;
            // el tramo anterior finaliza el día inmediatamente anterior.
            $diasTramo = $inicioTramo->diff($fechaTraslado)->days;

            // Al reanudar no hay tramo de origen: los días desde la pausa son de ausencia.
            if ($tipo === 'REANUDACION') {
                $diasTramo = 0;
            } else {
                $evaluacionOrigen = buscarEvaluacionVigenteTraslado((int) $periodo->id_periodo, (int) $data['id_vinc_funcionario'], $evaluadorOrigenId);

                // Lote de traslados: sin evaluación en el periodo no hay tramo que calificar.
                if (! empty($opciones['sin_origen_ok']) && ! $evaluacionOrigen) {
                    $diasTramo = 0;
                }
            }
        }

        $vincularOrigen = $evaluacionOrigen && $diasTramo > 0;

        $idTraslado = DB::transaction(function () use ($data, $evaluado, $periodo, $diasTramo, $evaluacionOrigen, $vincularOrigen, $evaluadorOrigenId, $idDelegacion, $tipo, $plazaOrigen, $idPuestoDestino, $opciones) {
            if ($vincularOrigen) {
                // Los días del tramo ponderan su nota en el promedio del semestre.
                DB::table('evaluacion')
                    ->where('id_evaluacion', $evaluacionOrigen->id_evaluacion)
                    ->update(['dias_laborados' => $diasTramo]);
            } elseif ($evaluacionOrigen) {
                // Cambio el mismo día en que inicia el tramo: no hubo tiempo
                // laborado en origen y la evaluación queda solo de consulta.
                DB::table('evaluacion')
                    ->where('id_evaluacion', $evaluacionOrigen->id_evaluacion)
                    ->update(['es_traslado' => 1]);
            }

            $idTraslado = DB::table('traslado')->insertGetId([
                'id_vinc_funcionario' => (int) $data['id_vinc_funcionario'],
                'estado' => 'PROGRAMADO',
                'tipo' => $tipo,
                'id_periodo' => $periodo->id_periodo ?? null,
                'id_delegacion' => $idDelegacion,
                'id_lote' => $opciones['id_lote'] ?? null,
                'id_puesto_origen' => $plazaOrigen->id_puesto ?? null,
                'id_puesto_destino' => $idPuestoDestino,
                'id_vinc_evaluador_origen' => $evaluadorOrigenId,
                'id_vinc_evaluador_nuevo' => (int) $data['id_vinc_evaluador_nuevo'],
                'id_vinc_reemplazado' => $data['id_vinc_reemplazado'] ?? null,
                'area_origen' => $evaluado->area,
                'cargo_origen' => $evaluado->cargo,
                'area_nuevo' => $data['area_nuevo'] ?? null,
                'cargo_nuevo' => $data['cargo_nuevo'] ?? null,
                'fecha_traslado' => $data['fecha_traslado'],
                'dias_laborados' => $diasTramo,
                'id_evaluacion_origen' => $vincularOrigen ? $evaluacionOrigen->id_evaluacion : null,
                'dias_origen_previos' => $vincularOrigen ? $evaluacionOrigen->dias_laborados : null,
                'resolucion' => $data['resolucion'] ?? null,
                'motivo' => $data['motivo'] ?? null,
                'referencia' => trim($data['referencia'] ?? '') ?: null,
                'id_usuario_registra' => session('usuario_autenticado.id_usuario') ?? null,
            ]);

            if ($evaluacionOrigen) {
                registrarEventoEvaluacion(
                    (int) $evaluacionOrigen->id_evaluacion,
                    $vincularOrigen ? 'CAMBIO_EVALUADOR_PROGRAMADO' : 'ANULADA_POR_TRASLADO',
                    [
                        'id_traslado' => $idTraslado,
                        'tipo' => $tipo,
                        'id_delegacion' => $idDelegacion,
                        'fecha_cambio' => $data['fecha_traslado'],
                        'id_vinc_evaluador_nuevo' => (int) $data['id_vinc_evaluador_nuevo'],
                        'dias_laborados' => ['antes' => $evaluacionOrigen->dias_laborados, 'despues' => $diasTramo],
                    ]
                );
            }

            return $idTraslado;
        });

        return [
            'id_traslado' => $idTraslado,
            'dias' => $diasTramo,
            'listo' => ! $periodo || $diasTramo === 0 || ($evaluacionOrigen && evaluacionTieneNota($evaluacionOrigen)),
        ];
    }
}

Route::post('/admin/traslados', function (Request $request) {
    abort_unless(session('usuario_autenticado.rol_activo') === 'admin', 403);

    $data = $request->validate([
        'id_vinc_funcionario' => ['required', 'integer', 'exists:vinculacion,id_vinculacion'],
        'id_vinc_evaluador_nuevo' => ['required', 'integer', 'exists:vinculacion,id_vinculacion', 'different:id_vinc_funcionario'],
        'id_vinc_reemplazado' => ['nullable', 'integer', 'exists:vinculacion,id_vinculacion', 'different:id_vinc_funcionario'],
        'fecha_traslado' => ['required', 'date', 'after_or_equal:today'],
        'area_nuevo' => ['nullable', 'string', 'max:250'],
        'cargo_nuevo' => ['nullable', 'string', 'max:200'],
        'resolucion' => ['nullable', 'string', 'max:200'],
        'motivo' => ['nullable', 'string', 'max:500'],
        'referencia' => ['nullable', 'string', 'max:200'],
        'id_puesto_destino' => ['nullable', 'integer', 'exists:puesto,id_puesto'],
    ], [
        'fecha_traslado.after_or_equal' => 'La fecha del traslado no puede ser anterior a la fecha actual. Solo se puede declarar el día que se realiza o comienza.',
    ]);

    $programado = programarTraslado($data);
    if (isset($programado['error'])) {
        return back()->withErrors(['traslados' => $programado['error']]);
    }

    // Sin tramo que calificar, o con la nota de origen ya registrada, el
    // traslado se confirma de inmediato.
    if ($programado['listo']) {
        $error = confirmarTraslado($programado['id_traslado']);
        if ($error) {
            return back()->withErrors(['traslados' => 'El traslado quedó programado, pero no se pudo confirmar: ' . $error]);
        }

        return back()->with('success_traslado', 'Traslado registrado y confirmado. Se abrió la evaluación en el cargo nuevo.');
    }

    return back()->with('success_traslado', "Traslado programado. El evaluador de origen debe concertar y calificar el tramo de {$programado['dias']} días; con la nota registrada, confirma el traslado para abrir la evaluación en el cargo nuevo.");
})->name('admin.traslados.store');

// --- GET: Histórico de traslados (admin) ---
Route::get('/admin/traslados', function () {
    abort_unless(session('usuario_autenticado.rol_activo') === 'admin', 403);

    return DB::table('traslado as t')
        ->join('vinculacion as vf', 'vf.id_vinculacion', '=', 't.id_vinc_funcionario')
        ->join('funcionario as ff', 'ff.id_funcionario', '=', 'vf.id_funcionario')
        ->leftJoin('vinculacion as veo', 'veo.id_vinculacion', '=', 't.id_vinc_evaluador_origen')
        ->leftJoin('funcionario as feo', 'feo.id_funcionario', '=', 'veo.id_funcionario')
        ->leftJoin('vinculacion as ven', 'ven.id_vinculacion', '=', 't.id_vinc_evaluador_nuevo')
        ->leftJoin('funcionario as fen', 'fen.id_funcionario', '=', 'ven.id_funcionario')
        ->leftJoin('vinculacion as vr', 'vr.id_vinculacion', '=', 't.id_vinc_reemplazado')
        ->leftJoin('funcionario as fr', 'fr.id_funcionario', '=', 'vr.id_funcionario')
        ->leftJoin('evaluacion as evp', 'evp.id_evaluacion', '=', 't.id_evaluacion_parcial')
        ->leftJoin('evaluacion as evo', 'evo.id_evaluacion', '=', 't.id_evaluacion_origen')
        ->select('t.*', DB::raw('COALESCE(t.referencia, evp.referencia) as referencia'), 'evo.estado as origen_estado', 'evo.calificacion_final as origen_calificacion', 'ff.nombres as funcionario_nombres', 'ff.apellidos as funcionario_apellidos', 'feo.nombres as origen_nombres', 'feo.apellidos as origen_apellidos', 'fen.nombres as nuevo_nombres', 'fen.apellidos as nuevo_apellidos', 'fr.nombres as reemplazado_nombres', 'fr.apellidos as reemplazado_apellidos')
        ->orderByDesc('t.id_traslado')
        ->get()
        ->map(function ($t) {
            // Un traslado de evaluador no se confirma con recursos abiertos en el tramo de origen.
            $t->bloqueo_recursos = null;
            $t->plazo_recursos_hasta = null;
            if ($t->estado === 'PROGRAMADO' && ($t->tipo ?? 'CAMBIO') === 'CAMBIO' && empty($t->id_delegacion) && $t->id_evaluacion_origen && in_array($t->origen_estado, ['CALIFICADA', 'APELACION', 'CERRADA'], true)) {
                $t->bloqueo_recursos = motivoRecursosAbiertos((int) $t->id_evaluacion_origen);
                $limite = fechaLimiteRecursos((int) $t->id_evaluacion_origen);
                $t->plazo_recursos_hasta = $limite ? $limite->format('d/m/Y') : null;
            }

            return $t;
        });
})->name('admin.traslados.index');

if (!function_exists('cancelarTraslado')) {
    /**
     * S14 - Cancela un traslado PROGRAMADO y devuelve a la evaluación de origen
     * sus días previos. Solo mientras el tramo de origen no tenga nota: después
     * el tramo ya se cerró y solo se puede confirmar. Retorna null o el motivo.
     */
    function cancelarTraslado(int $idTraslado): ?string
    {
        $traslado = DB::table('traslado')->where('id_traslado', $idTraslado)->where('estado', 'PROGRAMADO')->first();
        if (! $traslado) {
            return 'El traslado no existe o ya fue resuelto.';
        }

        $origen = $traslado->id_evaluacion_origen
            ? DB::table('evaluacion')->where('id_evaluacion', $traslado->id_evaluacion_origen)->first()
            : null;

        if ($origen && evaluacionTieneNota($origen)) {
            return 'La evaluación de ' . nombreFuncionarioVinc((int) $traslado->id_vinc_funcionario) . ' ya fue calificada para este tramo; el cambio no se puede cancelar, solo confirmar.';
        }

        DB::transaction(function () use ($idTraslado, $traslado, $origen) {
            if ($origen) {
                DB::table('evaluacion')
                    ->where('id_evaluacion', $origen->id_evaluacion)
                    ->update(['dias_laborados' => $traslado->dias_origen_previos]);

                registrarEventoEvaluacion((int) $origen->id_evaluacion, 'CAMBIO_EVALUADOR_CANCELADO', [
                    'id_traslado' => $idTraslado,
                    'id_delegacion' => $traslado->id_delegacion ?? null,
                    'dias_laborados' => ['antes' => $origen->dias_laborados, 'despues' => $traslado->dias_origen_previos],
                ]);
            }

            DB::table('traslado')->where('id_traslado', $idTraslado)->update([
                'estado' => 'CANCELADO',
                'id_usuario_resuelve' => session('usuario_autenticado.id_usuario') ?? null,
                'resuelto_at' => now(),
            ]);
        });

        return null;
    }
}

// Los cambios de evaluador de una delegación se resuelven juntos desde la delegación.
if (!function_exists('trasladoDeDelegacion')) {
    function trasladoDeDelegacion(int $idTraslado): bool
    {
        return Schema::hasColumn('traslado', 'id_delegacion')
            && DB::table('traslado')->where('id_traslado', $idTraslado)->whereNotNull('id_delegacion')->exists();
    }
}

if (!function_exists('trasladoDeLote')) {
    /** Número del lote al que pertenece un traslado programado, o null si es individual. */
    function trasladoDeLote(int $idTraslado): ?int
    {
        if (! Schema::hasColumn('traslado', 'id_lote')) {
            return null;
        }

        $lote = DB::table('traslado')->where('id_traslado', $idTraslado)->value('id_lote');

        return $lote ? (int) $lote : null;
    }
}

// --- POST: Confirmar traslado programado (S14 - paso 2) ---
Route::post('/admin/traslados/{id}/confirmar', function (int $id) {
    abort_unless(session('usuario_autenticado.rol_activo') === 'admin', 403);

    if ($lote = trasladoDeLote($id)) {
        return response()->json(['message' => "Este traslado hace parte del lote #{$lote}; confírmalo desde Traslados en bloque."], 422);
    }

    if (trasladoDeDelegacion($id)) {
        return response()->json(['message' => 'Este cambio hace parte de una delegación; confírmalo desde Delegaciones.'], 422);
    }

    $error = confirmarTraslado($id);
    if ($error) {
        return response()->json(['message' => $error], 422);
    }

    return response()->json(['success' => true, 'message' => 'Traslado confirmado. Se abrió la evaluación en el cargo nuevo.']);
})->name('admin.traslados.confirmar');

// --- POST: Cancelar traslado programado (S14) ---
Route::post('/admin/traslados/{id}/cancelar', function (int $id) {
    abort_unless(session('usuario_autenticado.rol_activo') === 'admin', 403);

    if (trasladoDeDelegacion($id)) {
        return response()->json(['message' => 'Este cambio hace parte de una delegación; cancélalo desde Delegaciones.'], 422);
    }

    if ($lote = trasladoDeLote($id)) {
        return response()->json(['message' => "Este traslado hace parte del lote #{$lote}; cancélalo desde Traslados en bloque."], 422);
    }

    $error = cancelarTraslado($id);
    if ($error) {
        return response()->json(['message' => $error], 422);
    }

    return response()->json(['success' => true, 'message' => 'Traslado cancelado.']);
})->name('admin.traslados.cancelar');

// --- POST: Habilitar extratiempo de concertación o de calificación (Admin - S9) ---
Route::post('/admin/evaluaciones/{id}/extratiempo', function (Request $request, int $id) {
    abort_unless(session('usuario_autenticado.rol_activo') === 'admin', 403);

    $evaluacion = DB::table('evaluacion')->where('id_evaluacion', $id)->first();
    abort_unless($evaluacion, 404);

    $data = $request->validate([
        'justificacion' => ['required', 'string', 'max:1000'],
        'fecha_limite' => ['required', 'date', 'after_or_equal:today'],
        'tipo' => ['nullable', 'in:CONCERTACION,CALIFICACION'],
    ]);
    $tipo = $data['tipo'] ?? 'CONCERTACION';

    if (Schema::hasTable('concertacion_extratiempo')) {
        DB::table('concertacion_extratiempo')->insert([
            'id_evaluacion' => $id,
            'tipo' => $tipo,
            'justificacion' => trim($data['justificacion']),
            'autorizado_por' => session('usuario_autenticado.nombre_completo') ?? 'Talento Humano',
            'fecha_limite' => $data['fecha_limite'],
            'activo' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    registrarEventoEvaluacion($id, 'EXTRATIEMPO_HABILITADO', ['fecha_limite' => $data['fecha_limite'], 'tipo' => $tipo]);

    return back()->with('success', ($tipo === 'CALIFICACION' ? 'Calificación' : 'Concertación') . ' en extratiempo habilitada correctamente.');
})->name('admin.evaluaciones.extratiempo');

// --- POST: Fecha de corte por retiro del servicio (admin) ---
// El funcionario se retira dentro del periodo (renuncia, por ejemplo): la
// evaluación se cierra en la fecha de retiro. El informe muestra el periodo
// evaluado hasta esa fecha y los días posteriores no reducen la nota. Sin
// fecha_corte se quita el corte.
Route::post('/admin/evaluaciones/{id}/fecha-corte', function (Request $request, int $id) {
    abort_unless(session('usuario_autenticado.rol_activo') === 'admin', 403);

    $evaluacion = DB::table('evaluacion as ev')
        ->join('periodo as p', 'p.id_periodo', '=', 'ev.id_periodo')
        ->where('ev.id_evaluacion', $id)
        ->select('ev.id_evaluacion', 'ev.fecha_corte', 'ev.motivo_corte', 'ev.es_traslado', 'p.fecha_inicio', 'p.fecha_fin')
        ->first();
    abort_unless($evaluacion, 404);

    $data = $request->validate([
        'fecha_corte' => ['nullable', 'date'],
        'motivo_corte' => ['required_with:fecha_corte', 'nullable', 'string', 'max:500'],
    ], [
        'motivo_corte.required_with' => 'Indica el motivo y el soporte del retiro (por ejemplo, la resolución que acepta la renuncia).',
    ]);

    if ((int) $evaluacion->es_traslado === 1) {
        return back()->withErrors(['fecha_corte' => 'Esta evaluación es un tramo de traslado: registra el corte en la evaluación vigente del funcionario.']);
    }

    if (empty($data['fecha_corte'])) {
        if (! $evaluacion->fecha_corte) {
            return back()->withErrors(['fecha_corte' => 'Esta evaluación no tiene fecha de corte.']);
        }
        DB::table('evaluacion')->where('id_evaluacion', $id)->update([
            'fecha_corte' => null,
            'motivo_corte' => null,
            'fecha_corte_registrada_el' => null,
            'fecha_corte_registrada_por' => null,
        ]);
        registrarEventoEvaluacion($id, 'FECHA_CORTE_QUITADA', ['fecha_corte' => $evaluacion->fecha_corte]);

        return back()->with('success', 'Se quitó la fecha de corte: la evaluación vuelve a cubrir todo el periodo.');
    }

    $fechaCorte = \Carbon\Carbon::parse($data['fecha_corte'])->toDateString();
    $inicio = \Carbon\Carbon::parse($evaluacion->fecha_inicio)->toDateString();
    $fin = \Carbon\Carbon::parse($evaluacion->fecha_fin)->toDateString();
    if ($fechaCorte < $inicio || $fechaCorte >= $fin) {
        return back()->withErrors(['fecha_corte' => 'La fecha de corte debe estar dentro del periodo (' . \Carbon\Carbon::parse($inicio)->format('d/m/Y') . ' al ' . \Carbon\Carbon::parse($fin)->subDay()->format('d/m/Y') . '). Si el retiro es el último día del periodo no hace falta corte.']);
    }

    DB::table('evaluacion')->where('id_evaluacion', $id)->update([
        'fecha_corte' => $fechaCorte,
        'motivo_corte' => trim($data['motivo_corte']),
        'fecha_corte_registrada_el' => now(),
        'fecha_corte_registrada_por' => session('usuario_autenticado.nombre_completo') ?? 'Talento Humano',
    ]);
    registrarEventoEvaluacion($id, 'FECHA_CORTE_REGISTRADA', [
        'fecha_corte' => ['antes' => $evaluacion->fecha_corte, 'despues' => $fechaCorte],
    ]);

    return back()->with('success', 'Fecha de corte registrada: la evaluación y su informe quedan hasta el ' . \Carbon\Carbon::parse($fechaCorte)->format('d/m/Y') . '.');
})->name('admin.evaluaciones.fecha-corte');


// --- GET: Evaluador actual de un funcionario (admin) ---
Route::get('/admin/traslados/evaluador-actual/{id_vinc_evaluado}', function (int $idVincEvaluado) {
    abort_unless(session('usuario_autenticado.rol_activo') === 'admin', 403);

    foreach (getEvaluadorAsignaciones() as $asig) {
        if ((int) $asig['id_vinc_evaluado'] === $idVincEvaluado) {
            return DB::table('vinculacion as v')
                ->leftJoin('funcionario as f', 'f.id_funcionario', '=', 'v.id_funcionario')
                ->where('v.id_vinculacion', $asig['id_vinc_evaluador'])
                ->select('v.id_vinculacion', 'v.cargo', 'v.area', 'f.nombres', 'f.apellidos')
                ->first();
        }
    }

    return response()->json(null);
})->name('admin.traslados.evaluador-actual');

// --- DELEGACIONES DE FUNCIONES DEL CARGO (S8) ---
// Una delegación es temporal: el delegado ejerce como evaluador de los
// evaluados del delegante durante la vigencia. No altera la titularidad del
// cargo ni la responsabilidad de firma final del titular cuando este retorna.
Route::post('/admin/delegaciones', function (Request $request) {
    abort_unless(session('usuario_autenticado.rol_activo') === 'admin', 403);

    $data = $request->validate([
        'id_puesto_delegante' => ['nullable', 'integer', 'exists:puesto,id_puesto'],
        'id_vinc_delegante' => ['required_without:id_puesto_delegante', 'nullable', 'integer', 'exists:vinculacion,id_vinculacion'],
        'id_vinc_delegado' => ['required', 'integer', 'exists:vinculacion,id_vinculacion'],
        'area' => ['nullable', 'string', 'max:255'],
        'motivo' => ['nullable', 'string', 'max:500'],
        'acto_administrativo' => ['required', 'string', 'max:500'],
        'acto_administrativo_numero' => ['nullable', 'string', 'max:100'],
        'acto_administrativo_fecha' => ['nullable', 'date'],
        'acto_administrativo_url' => ['nullable', 'string', 'max:1000'],
        'fecha_inicio' => ['required', 'date'],
        'fecha_fin' => ['nullable', 'date', 'after_or_equal:fecha_inicio'],
        'id_vinc_superior_delegado' => ['nullable', 'integer', 'exists:vinculacion,id_vinculacion'],
        'delegado_cambia_evaluador' => ['nullable', 'boolean'],
    ]);
    // Regla general: el delegado conserva su evaluador (la delegación no es un traslado).
    $delegadoCambia = (bool) ($data['delegado_cambia_evaluador'] ?? false);

    // La delegación es de un cargo (plaza): quien la ejerce es su ocupante vigente.
    $idPuestoDelegante = ! empty($data['id_puesto_delegante']) ? (int) $data['id_puesto_delegante'] : null;
    // Cargo vacante: el titular ya no está, así que no hay tramo que calificar. Su
    // último ocupante (inactivo) es el titular formal y las personas a cargo pasan
    // directamente al delegado.
    $sinTitular = false;
    if ($idPuestoDelegante) {
        $ocupante = app(\App\Services\OcupacionPuestos::class)->ocupante($idPuestoDelegante);
        if (! $ocupante) {
            $ocupante = ultimoOcupanteDeVacante($idPuestoDelegante);
            if (! $ocupante) {
                return registrarDelegacionDePlazaSinOcupante($data, $idPuestoDelegante);
            }
            $sinTitular = true;
        }
        $data['id_vinc_delegante'] = $ocupante;
    }

    $delegante = DB::table('vinculacion')->where('id_vinculacion', $data['id_vinc_delegante'])->when(! $sinTitular, fn ($q) => $q->where('activa', 1))->first();
    $delegado = DB::table('vinculacion')->where('id_vinculacion', $data['id_vinc_delegado'])->where('activa', 1)->first();

    if (! $delegante || ! $delegado) {
        return back()->withErrors(['delegaciones' => 'Ambos funcionarios deben estar vinculados y activos.']);
    }
    if ($delegante->id_vinculacion === $delegado->id_vinculacion) {
        return back()->withErrors(['delegaciones' => 'El delegante y el delegado no pueden ser el mismo funcionario.']);
    }
    if (! DB::table('evaluador_asignacion')->where('id_vinc_evaluador', $delegante->id_vinculacion)->exists()) {
        return back()->withErrors(['delegaciones' => 'El delegante no tiene personas a cargo para delegar.']);
    }
    $fechaFin = !empty($data['fecha_fin']) ? $data['fecha_fin'] : null;
    if (delegacionActivaTraslapada($delegante->id_vinculacion, $data['fecha_inicio'], $fechaFin, 0, $sinTitular ? $idPuestoDelegante : null)) {
        return back()->withErrors(['delegaciones' => 'El delegante ya tiene una delegación activa que se traslapa con estas fechas.']);
    }

    if ($sinTitular) {
        return registrarDelegacionDeVacante($data, $delegante, $delegado, $fechaFin, $delegadoCambia, (int) $idPuestoDelegante);
    }

    if (delegacionEsLarga($data['fecha_inicio'], $fechaFin)) {
        return registrarDelegacionLarga($data, $delegante, $delegado, $fechaFin, $delegadoCambia);
    }

    $conflicto = DB::table('evaluacion as de')
        ->join('evaluacion as ve', function ($j) use ($delegado) {
            $j->on('de.id_periodo', '=', 've.id_periodo')
                ->on('de.id_vinc_evaluado', '=', 've.id_vinc_evaluado')
                ->on('de.tipo_evaluacion', '=', 've.tipo_evaluacion')
                ->where('ve.id_vinc_evaluador', '=', $delegado->id_vinculacion)
                ->where('ve.estado', '!=', 'CALIFICADA');
        })
        ->where('de.id_vinc_evaluador', $delegante->id_vinculacion)
        ->where('de.estado', '!=', 'CALIFICADA')
        ->exists();

    if ($conflicto) {
        return back()->withErrors(['delegaciones' => 'El delegado ya tiene evaluaciones abiertas con los mismos evaluados en el mismo periodo.']);
    }

    $insertData = [
        'id_vinc_delegante' => $delegante->id_vinculacion,
        'id_vinc_delegado' => $delegado->id_vinculacion,
        'motivo' => trim($data['motivo'] ?? '') ?: null,
        'acto_administrativo' => trim($data['acto_administrativo'] ?? '') ?: null,
        'acto_administrativo_numero' => trim($data['acto_administrativo_numero'] ?? '') ?: null,
        'acto_administrativo_fecha' => $data['acto_administrativo_fecha'] ?? null,
        'acto_administrativo_url' => trim($data['acto_administrativo_url'] ?? '') ?: null,
        'fecha_inicio' => $data['fecha_inicio'],
        'fecha_fin' => $fechaFin,
        'estado' => 'ACTIVA',
        'id_puesto' => plazaDelDelegante((int) $delegante->id_vinculacion),
        'id_usuario_registra' => session('usuario_autenticado.id_usuario') ?? null,
        'created_at' => now(),
        'updated_at' => now(),
    ];

    if (Schema::hasTable('delegacion') && Schema::hasColumn('delegacion', 'area')) {
        $insertData['area'] = trim($data['area'] ?? '') ?: ($delegante->area ?? null);
    }

    $idDelegacion = DB::table('delegacion')->insertGetId($insertData);

    activarDelegacion((object) [
        'id_delegacion' => $idDelegacion,
        'id_vinc_delegante' => $delegante->id_vinculacion,
        'id_vinc_delegado' => $delegado->id_vinculacion,
        'fecha_inicio' => $data['fecha_inicio'],
        'fecha_fin' => $fechaFin,
        'motivo' => trim($data['motivo'] ?? '') ?: null,
    ]);

    return back()->with('success_delegacion', 'Delegación activada correctamente.');
})->name('admin.delegaciones.store');

if (!function_exists('registrarDelegacionDePlazaSinOcupante')) {
/**
 * Delegación de un cargo que nunca tuvo ocupante (p. ej. una jefatura sin
 * proveer): no hay titular ni personas que traspasar. El delegado queda como
 * responsable de la plaza durante la vigencia; no se mueve ninguna evaluación.
 */
function registrarDelegacionDePlazaSinOcupante(array $data, int $idPuesto) {
    $delegado = DB::table('vinculacion')->where('id_vinculacion', $data['id_vinc_delegado'])->where('activa', 1)->first();
    if (! $delegado) {
        return back()->withErrors(['delegaciones' => 'El delegado debe estar vinculado y activo.']);
    }
    $fechaFin = ! empty($data['fecha_fin']) ? $data['fecha_fin'] : null;
    if (delegacionActivaTraslapada(0, $data['fecha_inicio'], $fechaFin, 0, $idPuesto)) {
        return back()->withErrors(['delegaciones' => 'El cargo ya tiene una delegación activa que se traslapa con estas fechas.']);
    }

    DB::table('delegacion')->insert([
        'id_vinc_delegante' => null,
        'id_vinc_delegado' => $delegado->id_vinculacion,
        'motivo' => trim($data['motivo'] ?? '') ?: null,
        'area' => trim($data['area'] ?? '') ?: ($delegado->area ?? null),
        'acto_administrativo' => trim($data['acto_administrativo'] ?? '') ?: null,
        'acto_administrativo_numero' => trim($data['acto_administrativo_numero'] ?? '') ?: null,
        'acto_administrativo_fecha' => $data['acto_administrativo_fecha'] ?? null,
        'acto_administrativo_url' => trim($data['acto_administrativo_url'] ?? '') ?: null,
        'fecha_inicio' => $data['fecha_inicio'],
        'fecha_fin' => $fechaFin,
        'estado' => 'ACTIVA',
        'es_larga' => 0,
        'sin_titular' => 1,
        'delegado_cambia_evaluador' => 0,
        'id_puesto' => $idPuesto,
        'id_usuario_registra' => session('usuario_autenticado.id_usuario') ?? null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return back()->with('success_delegacion', 'Delegación del cargo vacante registrada. El cargo nunca tuvo ocupante, así que no se movió ninguna evaluación.');
}
}

if (!function_exists('registrarDelegacionDeVacante')) {
/**
 * Delegación de un cargo vacante: sin tramos, sin importar su duración. Las
 * personas a cargo del último ocupante pasan de inmediato al delegado. Si el
 * delegado cambia de evaluador, el cambio también es directo: el evaluador que
 * tenía el titular ya no está para calificar su tramo.
 */
function registrarDelegacionDeVacante(array $data, object $delegante, object $delegado, ?string $fechaFin, bool $delegadoCambia, int $idPuesto) {
    $idSuperior = 0;
    $evaluadorOriginal = (int) DB::table('evaluador_asignacion')->where('id_vinc_evaluado', $delegado->id_vinculacion)->orderBy('id_asignacion')->value('id_vinc_evaluador');
    $delegadoDepende = $evaluadorOriginal === (int) $delegante->id_vinculacion;

    if ($delegadoCambia) {
        $idSuperior = (int) ($data['id_vinc_superior_delegado'] ?? 0);
        if (! $idSuperior) {
            return back()->withErrors(['delegaciones' => 'Indicaste que el delegado cambia de evaluador: selecciona el superior que lo evaluará mientras ejerce el cargo.']);
        }
        if ($idSuperior === (int) $delegado->id_vinculacion) {
            return back()->withErrors(['delegaciones' => 'El delegado no puede ser su propio superior.']);
        }
        if (DB::table('evaluador_asignacion')->where('id_vinc_evaluador', $delegante->id_vinculacion)->where('id_vinc_evaluado', $idSuperior)->exists()) {
            return back()->withErrors(['delegaciones' => 'El superior del delegado no puede ser una de las personas a cargo del cargo vacante: el delegado las evalúa y se evaluarían entre sí.']);
        }
        if (! DB::table('vinculacion')->where('id_vinculacion', $idSuperior)->where('activa', 1)->exists()) {
            return back()->withErrors(['delegaciones' => 'El superior del delegado debe tener una vinculación activa.']);
        }
    } elseif ($delegadoDepende) {
        return back()->withErrors(['delegaciones' => 'El delegado era evaluado por el cargo vacante y quedó sin evaluador: indica que el delegado cambia de evaluador y elige su superior.']);
    }

    DB::transaction(function () use ($data, $delegante, $delegado, $fechaFin, $delegadoCambia, $idPuesto, $idSuperior, $evaluadorOriginal) {
        $idDelegacion = DB::table('delegacion')->insertGetId([
            'id_vinc_delegante' => $delegante->id_vinculacion,
            'id_vinc_delegado' => $delegado->id_vinculacion,
            'motivo' => trim($data['motivo'] ?? '') ?: null,
            'area' => trim($data['area'] ?? '') ?: ($delegante->area ?? null),
            'acto_administrativo' => trim($data['acto_administrativo'] ?? '') ?: null,
            'acto_administrativo_numero' => trim($data['acto_administrativo_numero'] ?? '') ?: null,
            'acto_administrativo_fecha' => $data['acto_administrativo_fecha'] ?? null,
            'acto_administrativo_url' => trim($data['acto_administrativo_url'] ?? '') ?: null,
            'fecha_inicio' => $data['fecha_inicio'],
            'fecha_fin' => $fechaFin,
            'estado' => 'ACTIVA',
            'es_larga' => 0,
            'sin_titular' => 1,
            'delegado_cambia_evaluador' => $delegadoCambia ? 1 : 0,
            'id_puesto' => $idPuesto,
            'id_vinc_superior_delegado' => $idSuperior ?: null,
            'id_vinc_evaluador_original_delegado' => $delegadoCambia && $evaluadorOriginal ? $evaluadorOriginal : null,
            'id_usuario_registra' => session('usuario_autenticado.id_usuario') ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($delegadoCambia) {
            reasignarEvaluadorDirecto((int) $delegado->id_vinculacion, $idSuperior, $idDelegacion, 'DELEGACION_VACANTE');
        }

        activarDelegacion((object) [
            'id_delegacion' => $idDelegacion,
            'id_vinc_delegante' => $delegante->id_vinculacion,
            'id_vinc_delegado' => $delegado->id_vinculacion,
            'fecha_inicio' => $data['fecha_inicio'],
            'fecha_fin' => $fechaFin,
            'motivo' => trim($data['motivo'] ?? '') ?: null,
        ]);
    });

    return back()->with('success_delegacion', 'Delegación del cargo vacante activada. Las personas a cargo pasaron al delegado sin tramos' . ($delegadoCambia ? ' y el delegado cambió de evaluador.' : '.'));
}
}

if (!function_exists('registrarDelegacionLarga')) {
/**
 * S14 - Delegación de más de 30 días: se programa y espera a que se califiquen
 * los tramos de todas las personas a cargo del titular y el del delegado en su
 * cargo original. Con todas las notas se confirma (aquí mismo si ya están).
 */
function registrarDelegacionLarga(array $data, object $delegante, object $delegado, ?string $fechaFin, bool $delegadoCambia = false) {
    $idSuperior = 0;
    $evaluadorOriginal = 0;

    if ($delegadoCambia) {
        $idSuperior = (int) ($data['id_vinc_superior_delegado'] ?? 0);
        if (! $idSuperior) {
            return back()->withErrors(['delegaciones' => 'Indicaste que el delegado cambia de evaluador: selecciona el superior que lo evaluará mientras ejerce el cargo.']);
        }
        if ($idSuperior === (int) $delegado->id_vinculacion) {
            return back()->withErrors(['delegaciones' => 'El delegado no puede ser su propio superior.']);
        }
        if ($idSuperior === (int) $delegante->id_vinculacion) {
            return back()->withErrors(['delegaciones' => 'El titular que delega no puede evaluar al delegado: elige otro superior.']);
        }
        if (DB::table('evaluador_asignacion')->where('id_vinc_evaluador', $delegante->id_vinculacion)->where('id_vinc_evaluado', $idSuperior)->exists()) {
            return back()->withErrors(['delegaciones' => 'El superior del delegado no puede ser una de las personas a cargo del titular: durante la delegación el delegado las evalúa y se evaluarían entre sí.']);
        }

        $evaluadorOriginal = (int) DB::table('evaluador_asignacion')->where('id_vinc_evaluado', $delegado->id_vinculacion)->orderBy('id_asignacion')->value('id_vinc_evaluador');
        if (! $evaluadorOriginal) {
            return back()->withErrors(['delegaciones' => 'El delegado no tiene evaluador asignado en su cargo original; asígnalo antes de delegar.']);
        }
    } elseif (DB::table('evaluador_asignacion')->where('id_vinc_evaluador', $delegante->id_vinculacion)->where('id_vinc_evaluado', $delegado->id_vinculacion)->exists()) {
        // Si el titular es quien evalúa al delegado, no puede conservarlo: el titular se ausenta.
        return back()->withErrors(['delegaciones' => 'El delegado es evaluado por el titular que se ausenta: necesita un nuevo evaluador. Indica que el delegado cambia de evaluador y elige su superior.']);
    }

    // Personas a cargo del titular; el delegado, si es una de ellas, va por su propio cambio.
    $evaluados = DB::table('evaluador_asignacion')
        ->where('id_vinc_evaluador', $delegante->id_vinculacion)
        ->where('id_vinc_evaluado', '!=', $delegado->id_vinculacion)
        ->pluck('id_vinc_evaluado')
        ->map(fn ($id) => (int) $id)
        ->unique()
        ->values()
        ->all();

    try {
        $idDelegacion = DB::transaction(function () use ($data, $delegante, $delegado, $fechaFin, $idSuperior, $evaluadorOriginal, $evaluados, $delegadoCambia) {
            $idDelegacion = DB::table('delegacion')->insertGetId([
                'id_vinc_delegante' => $delegante->id_vinculacion,
                'id_vinc_delegado' => $delegado->id_vinculacion,
                'motivo' => trim($data['motivo'] ?? '') ?: null,
                'area' => trim($data['area'] ?? '') ?: ($delegante->area ?? null),
                'acto_administrativo' => trim($data['acto_administrativo'] ?? '') ?: null,
                'acto_administrativo_numero' => trim($data['acto_administrativo_numero'] ?? '') ?: null,
                'acto_administrativo_fecha' => $data['acto_administrativo_fecha'] ?? null,
                'acto_administrativo_url' => trim($data['acto_administrativo_url'] ?? '') ?: null,
                'fecha_inicio' => $data['fecha_inicio'],
                'fecha_fin' => $fechaFin,
                'estado' => 'PROGRAMADA',
                'es_larga' => 1,
                'delegado_cambia_evaluador' => $delegadoCambia ? 1 : 0,
                'id_puesto' => plazaDelDelegante((int) $delegante->id_vinculacion),
                'id_vinc_superior_delegado' => $idSuperior ?: null,
                'id_vinc_evaluador_original_delegado' => $evaluadorOriginal ?: null,
                'id_usuario_registra' => session('usuario_autenticado.id_usuario') ?? null,
                'detalle_transferencia' => json_encode(['evaluados_transferidos' => $evaluados]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $delegacion = DB::table('delegacion')->where('id_delegacion', $idDelegacion)->first();
            programarCambiosDelegacion($delegacion, $evaluados, (int) $delegante->id_vinculacion, (int) $delegado->id_vinculacion, $idSuperior ?: null, $data['fecha_inicio']);

            // El titular que se ausenta también cierra su tramo (pausa con su
            // mismo evaluador). Si no tiene evaluador, no se evalúa y se omite.
            $evaluadorTitular = (int) DB::table('evaluador_asignacion')
                ->where('id_vinc_evaluado', $delegante->id_vinculacion)
                ->orderBy('id_asignacion')
                ->value('id_vinc_evaluador');
            if ($evaluadorTitular) {
                $pausa = programarTraslado([
                    'id_vinc_funcionario' => (int) $delegante->id_vinculacion,
                    'id_vinc_evaluador_nuevo' => $evaluadorTitular,
                    'fecha_traslado' => $data['fecha_inicio'],
                    'motivo' => substr('Ausencia del titular - Delegación #' . $idDelegacion . (!empty($data['motivo']) ? ' - ' . trim($data['motivo']) : ''), 0, 500),
                ], $evaluadorTitular, $idDelegacion, false, 'PAUSA');

                if (isset($pausa['error'])) {
                    throw new \RuntimeException($pausa['error']);
                }
            }

            return $idDelegacion;
        });
    } catch (\RuntimeException $e) {
        return back()->withErrors(['delegaciones' => $e->getMessage()]);
    }

    if (! confirmarCambiosDelegacion($idDelegacion, 'ACTIVA')) {
        return back()->with('success_delegacion', 'Delegación activada: todos los tramos ya tenían nota.');
    }

    return back()->with('success_delegacion', 'Delegación programada. El titular debe calificar el tramo de sus ' . count($evaluados) . ' persona(s) a cargo'
        . ($delegadoCambia ? ' y el evaluador actual del delegado debe calificar su tramo' : '') . '; con todas las notas, confirma el inicio.');
}
}

// --- Actualizar o ampliar vigencia / datos de una delegacion (D-01, D-02) ---
Route::match(['put', 'post'], '/admin/delegaciones/{id}', function (Request $request, int $id) {
    abort_unless(session('usuario_autenticado.rol_activo') === 'admin', 403);

    $delegacion = DB::table('delegacion')->where('id_delegacion', $id)->first();
    abort_unless($delegacion, 404);

    $data = $request->validate([
        'fecha_inicio' => ['sometimes', 'nullable', 'date'],
        'fecha_fin' => ['nullable', 'date'],
        'motivo' => ['nullable', 'string', 'max:500'],
        'acto_administrativo' => ['sometimes', 'required', 'string', 'max:500'],
        'acto_administrativo_numero' => ['nullable', 'string', 'max:100'],
        'acto_administrativo_fecha' => ['nullable', 'date'],
        'acto_administrativo_url' => ['nullable', 'string', 'max:1000'],
    ]);

    $fechaInicio = !empty($data['fecha_inicio']) ? $data['fecha_inicio'] : $delegacion->fecha_inicio;
    $fechaFin = !empty($data['fecha_fin']) ? $data['fecha_fin'] : null;

    if ($fechaFin && $fechaFin < $fechaInicio) {
        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['message' => 'La fecha final debe ser posterior o igual a la fecha de inicio.'], 422);
        }
        return back()->withErrors(['delegaciones' => 'La fecha final debe ser posterior o igual a la fecha de inicio.']);
    }

    // S14: una delegación corta no se amplía a más de 30 días (se finaliza y se
    // programa una larga); una larga no cambia su inicio porque sus tramos ya
    // se calcularon con esa fecha.
    $errorVigencia = null;
    if (empty($delegacion->es_larga) && delegacionEsLarga($fechaInicio, $fechaFin) && ! delegacionEsLarga((string) $delegacion->fecha_inicio, $delegacion->fecha_fin)) {
        $errorVigencia = 'Una delegación de 30 días o menos no se puede ampliar a más de 30 días: finalízala y programa una delegación nueva, que exigirá calificar los tramos.';
    } elseif (! empty($delegacion->es_larga) && $fechaInicio !== (string) $delegacion->fecha_inicio) {
        $errorVigencia = 'La fecha de inicio de una delegación de más de 30 días no se puede cambiar: cancélala y prográmala de nuevo.';
    }

    if ($errorVigencia) {
        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['message' => $errorVigencia], 422);
        }
        return back()->withErrors(['delegaciones' => $errorVigencia]);
    }

    if (in_array($delegacion->estado, ['PROGRAMADA', 'ACTIVA', 'POR_FINALIZAR'], true) && delegacionActivaTraslapada((int) $delegacion->id_vinc_delegante, $fechaInicio, $fechaFin, $id, $delegacion->id_vinc_delegante ? null : (int) $delegacion->id_puesto)) {
        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['message' => 'La nueva vigencia se traslapa con otra delegación activa del mismo titular.'], 422);
        }
        return back()->withErrors(['delegaciones' => 'La nueva vigencia se traslapa con otra delegación activa del mismo titular.']);
    }

    DB::table('delegacion')->where('id_delegacion', $id)->update([
        'fecha_inicio' => $fechaInicio,
        'fecha_fin' => $fechaFin,
        'motivo' => array_key_exists('motivo', $data) ? (trim((string) $data['motivo']) ?: null) : $delegacion->motivo,
        'acto_administrativo' => array_key_exists('acto_administrativo', $data) ? (trim((string) $data['acto_administrativo']) ?: null) : $delegacion->acto_administrativo,
        'acto_administrativo_numero' => array_key_exists('acto_administrativo_numero', $data) ? (trim((string) $data['acto_administrativo_numero']) ?: null) : $delegacion->acto_administrativo_numero,
        'acto_administrativo_fecha' => array_key_exists('acto_administrativo_fecha', $data) ? ($data['acto_administrativo_fecha'] ?: null) : $delegacion->acto_administrativo_fecha,
        'acto_administrativo_url' => array_key_exists('acto_administrativo_url', $data) ? (trim((string) $data['acto_administrativo_url']) ?: null) : $delegacion->acto_administrativo_url,
        'updated_at' => now(),
    ]);

    // Si hay tramos de periodo parcial asociados, sincronizar fecha_fin
    if ($fechaFin && $delegacion->detalle_transferencia) {
        $detalle = json_decode($delegacion->detalle_transferencia, true);
        $ppIds = $detalle['periodo_parcial_ids'] ?? [];
        if (!empty($ppIds)) {
            DB::table('periodo_parcial')->whereIn('id_periodo_parcial', $ppIds)->update(['fecha_fin' => $fechaFin]);
        }
    }

    if ($request->wantsJson() || $request->ajax()) {
        return response()->json(['success' => true, 'message' => 'Delegación actualizada correctamente.']);
    }

    return back()->with('success_delegacion', 'Delegación actualizada correctamente.');
})->name('admin.delegaciones.update');

// --- Finalizar una delegacion: el trabajo pasa al sucesor (por defecto el titular) ---
// Corta: se resuelve de inmediato. Larga: se programan los cambios de regreso y
// se espera a que el delegado califique sus tramos y el superior califique al
// delegado; con todas las notas se confirma (aquí mismo si ya están).
Route::post('/admin/delegaciones/{id}/finalizar', function (Request $request, int $id) {
    abort_unless(session('usuario_autenticado.rol_activo') === 'admin', 403);

    $delegacion = DB::table('delegacion')->where('id_delegacion', $id)->where('estado', 'ACTIVA')->first();
    abort_unless($delegacion, 404);

    $data = $request->validate([
        'id_vinc_sucesor' => ['nullable', 'integer', 'exists:vinculacion,id_vinculacion'],
        'id_vinc_evaluador_regreso' => ['nullable', 'integer', 'exists:vinculacion,id_vinculacion'],
        'fecha_regreso' => ['nullable', 'date'],
    ]);

    // Cargo que nunca tuvo ocupante: no hay trabajo que devolver, solo se cierra.
    if (empty($delegacion->id_vinc_delegante)) {
        DB::table('delegacion')->where('id_delegacion', $id)->update(['estado' => 'FINALIZADA', 'updated_at' => now()]);

        return response()->json(['success' => true, 'message' => 'Delegación finalizada. El cargo no tenía personas a cargo que reasignar.']);
    }

    $idSucesor = resolverSucesorDelegacion($delegacion, isset($data['id_vinc_sucesor']) ? (int) $data['id_vinc_sucesor'] : null);
    if (is_string($idSucesor)) {
        return response()->json(['message' => $idSucesor], 422);
    }

    if (empty($delegacion->es_larga)) {
        $idEvaluadorRegresoDirecto = ! empty($delegacion->sin_titular) && ! empty($delegacion->delegado_cambia_evaluador) && ! empty($data['id_vinc_evaluador_regreso'])
            ? (int) $data['id_vinc_evaluador_regreso']
            : null;

        DB::transaction(function () use ($delegacion, $id, $idSucesor, $idEvaluadorRegresoDirecto) {
            revertirDelegacion($delegacion, $idSucesor);

            // Cargo vacante: el delegado vuelve al evaluador que se le indique, sin tramo.
            if ($idEvaluadorRegresoDirecto) {
                reasignarEvaluadorDirecto((int) $delegacion->id_vinc_delegado, $idEvaluadorRegresoDirecto, (int) $id, 'FIN_DELEGACION_VACANTE');
            }

            DB::table('delegacion')->where('id_delegacion', $id)->update([
                'estado' => 'FINALIZADA',
                'id_vinc_sucesor' => $idSucesor,
                'updated_at' => now(),
            ]);
        });

        return response()->json(['success' => true, 'message' => 'Delegación finalizada. Las evaluaciones pendientes pasaron a ' . nombreFuncionarioVinc($idSucesor) . '.']);
    }

    $fechaRegreso = $data['fecha_regreso']
        ?? ($delegacion->fecha_fin ? \Carbon\Carbon::parse($delegacion->fecha_fin)->addDay()->toDateString() : now()->toDateString());
    if ($fechaRegreso <= (string) $delegacion->fecha_inicio) {
        return response()->json(['message' => 'La fecha de regreso debe ser posterior al inicio de la delegación.'], 422);
    }

    // Solo si el delegado cambió de evaluador al empezar, vuelve al suyo al terminar.
    $idEvaluadorRegreso = ! empty($delegacion->delegado_cambia_evaluador)
        ? (int) ($data['id_vinc_evaluador_regreso'] ?? $delegacion->id_vinc_evaluador_original_delegado)
        : null;

    // Personas que la delegación dejó a cargo del delegado y que siguen con él.
    $evaluados = DB::table('traslado as t')
        ->join('evaluador_asignacion as ea', function ($j) use ($delegacion) {
            $j->on('ea.id_vinc_evaluado', '=', 't.id_vinc_funcionario')
                ->where('ea.id_vinc_evaluador', '=', $delegacion->id_vinc_delegado);
        })
        ->where('t.id_delegacion', $id)
        ->where('t.estado', 'CONFIRMADO')
        ->where('t.id_vinc_evaluador_nuevo', $delegacion->id_vinc_delegado)
        ->distinct()
        ->pluck('t.id_vinc_funcionario')
        ->map(fn ($v) => (int) $v)
        ->all();

    try {
        DB::transaction(function () use ($delegacion, $id, $evaluados, $idSucesor, $idEvaluadorRegreso, $fechaRegreso) {
            programarCambiosDelegacion($delegacion, $evaluados, (int) $delegacion->id_vinc_delegado, $idSucesor, $idEvaluadorRegreso, $fechaRegreso);

            // Si el titular regresa (es el sucesor), reanuda con una evaluación
            // nueva y su mismo evaluador. Si se retiró, no hay nada que reanudar.
            $pausa = DB::table('traslado')->where('id_delegacion', $id)->where('tipo', 'PAUSA')->where('estado', 'CONFIRMADO')->first();
            if ($pausa && $idSucesor === (int) $delegacion->id_vinc_delegante) {
                $evaluadorTitular = (int) (DB::table('evaluador_asignacion')
                    ->where('id_vinc_evaluado', $delegacion->id_vinc_delegante)
                    ->orderBy('id_asignacion')
                    ->value('id_vinc_evaluador') ?: $pausa->id_vinc_evaluador_nuevo);

                $reanudacion = programarTraslado([
                    'id_vinc_funcionario' => (int) $delegacion->id_vinc_delegante,
                    'id_vinc_evaluador_nuevo' => $evaluadorTitular,
                    'fecha_traslado' => $fechaRegreso,
                    'motivo' => 'Regreso del titular - Delegación #' . $id,
                ], $evaluadorTitular, $id, false, 'REANUDACION');

                if (isset($reanudacion['error'])) {
                    throw new \RuntimeException($reanudacion['error']);
                }
            }

            DB::table('delegacion')->where('id_delegacion', $id)->update([
                'estado' => 'POR_FINALIZAR',
                'id_vinc_sucesor' => $idSucesor,
                'fecha_regreso' => $fechaRegreso,
                'updated_at' => now(),
            ]);
        });
    } catch (\RuntimeException $e) {
        return response()->json(['message' => $e->getMessage()], 422);
    }

    if (! confirmarCambiosDelegacion($id, 'FINALIZADA')) {
        return response()->json(['success' => true, 'message' => 'Delegación finalizada: todos los tramos ya tenían nota.']);
    }

    return response()->json(['success' => true, 'message' => 'Fin de la delegación programado. El delegado debe calificar los tramos de las personas a cargo y el superior debe calificar el tramo del delegado; con todas las notas, confirma el fin.']);
})->name('admin.delegaciones.finalizar');

// --- POST: Confirmar inicio o fin de una delegación larga (S14) ---
Route::post('/admin/delegaciones/{id}/confirmar', function (int $id) {
    abort_unless(session('usuario_autenticado.rol_activo') === 'admin', 403);

    $delegacion = DB::table('delegacion')->where('id_delegacion', $id)->whereIn('estado', ['PROGRAMADA', 'POR_FINALIZAR'])->first();
    abort_unless($delegacion, 404, 'La delegación no tiene cambios por confirmar.');

    $inicio = $delegacion->estado === 'PROGRAMADA';
    $error = confirmarCambiosDelegacion($id, $inicio ? 'ACTIVA' : 'FINALIZADA');
    if ($error) {
        return response()->json(['message' => $error], 422);
    }

    return response()->json(['success' => true, 'message' => $inicio
        ? 'Delegación activada. El delegado ya puede concertar con las personas a cargo.'
        : 'Delegación finalizada. Las personas a cargo y el delegado quedaron con sus nuevos evaluadores.']);
})->name('admin.delegaciones.confirmar');

// --- POST: Ajuste manual de quién califica dentro de una delegación vigente ---
// Talento Humano cambia a mano el evaluador del delegado o de una persona a cargo
// sin cancelar y rehacer la delegación. Es directo (sin tramos) y queda registrado.
Route::post('/admin/delegaciones/{id}/ajustar-evaluador', function (Request $request, int $id) {
    abort_unless(session('usuario_autenticado.rol_activo') === 'admin', 403);

    $delegacion = DB::table('delegacion')->where('id_delegacion', $id)->first();
    abort_unless($delegacion, 404);
    if ($delegacion->estado !== 'ACTIVA') {
        return response()->json(['message' => 'Solo se ajusta el evaluador de una delegación vigente (activa).'], 422);
    }

    $data = $request->validate([
        'id_vinc_evaluado' => ['required', 'integer', 'exists:vinculacion,id_vinculacion'],
        'id_vinc_evaluador_nuevo' => ['required', 'integer', 'exists:vinculacion,id_vinculacion'],
        'motivo' => ['required', 'string', 'max:500'],
    ], [
        'motivo.required' => 'Escribe el motivo del cambio de evaluador.',
    ]);

    $idEvaluado = (int) $data['id_vinc_evaluado'];
    $idNuevo = (int) $data['id_vinc_evaluador_nuevo'];
    $idDelegado = (int) $delegacion->id_vinc_delegado;
    $ajustables = personasAjustablesDeDelegacion($delegacion);

    if (! in_array($idEvaluado, $ajustables, true)) {
        return response()->json(['message' => 'Esa persona no está a cargo del delegado dentro de esta delegación.'], 422);
    }
    if ($idNuevo === $idEvaluado) {
        return response()->json(['message' => 'Una persona no puede ser su propio evaluador.'], 422);
    }
    if (! DB::table('vinculacion')->where('id_vinculacion', $idNuevo)->where('activa', 1)->exists()) {
        return response()->json(['message' => 'El nuevo evaluador debe tener una vinculación activa.'], 422);
    }
    // Quien evalúa al delegado no puede ser una de las personas que el delegado evalúa.
    if ($idEvaluado === $idDelegado && in_array($idNuevo, $ajustables, true)) {
        return response()->json(['message' => 'El evaluador del delegado no puede ser una persona a cargo del delegado: se evaluarían entre sí.'], 422);
    }

    // El evaluador actual: el del delegado (su asignación) o, para una persona a cargo, el propio delegado.
    $idActual = $idEvaluado === $idDelegado
        ? (int) DB::table('evaluador_asignacion')->where('id_vinc_evaluado', $idDelegado)->orderBy('id_asignacion')->value('id_vinc_evaluador')
        : $idDelegado;
    if ($idActual === $idNuevo) {
        return response()->json(['message' => 'Esa persona ya es evaluada por ese evaluador.'], 422);
    }

    DB::transaction(function () use ($delegacion, $id, $idEvaluado, $idNuevo, $idActual, $data) {
        reasignarEvaluadorDirecto($idEvaluado, $idNuevo, $id, 'AJUSTE_DELEGACION', $idActual ?: null, trim($data['motivo']));

        $detalle = $delegacion->detalle_transferencia ? json_decode($delegacion->detalle_transferencia, true) : [];
        $detalle['ajustes'][] = [
            'fecha' => now()->toDateTimeString(),
            'id_vinc_evaluado' => $idEvaluado,
            'id_vinc_evaluador_anterior' => $idActual ?: null,
            'id_vinc_evaluador_nuevo' => $idNuevo,
            'motivo' => trim($data['motivo']),
            'id_usuario' => session('usuario_autenticado.id_usuario'),
        ];
        DB::table('delegacion')->where('id_delegacion', $id)->update(['detalle_transferencia' => json_encode($detalle), 'updated_at' => now()]);

        notificarVinculacion($idEvaluado, 'CAMBIO_EVALUADOR', 'Cambio de evaluador', 'Talento Humano cambió quién te califica mientras dura una delegación: ' . nombreFuncionarioVinc($idNuevo) . ' es ahora tu evaluador.', 'evaluaciones');
        notificarVinculacion($idNuevo, 'EVALUACION_REASIGNADA', 'Nueva persona a tu cargo', 'Talento Humano te asignó como evaluador de ' . nombreFuncionarioVinc($idEvaluado) . ' dentro de una delegación.', 'evaluaciones-evaluador');
    });

    return response()->json(['success' => true, 'message' => nombreFuncionarioVinc($idNuevo) . ' es ahora quien califica a ' . nombreFuncionarioVinc($idEvaluado) . '.']);
})->name('admin.delegaciones.ajustar-evaluador');

// --- POST: Cancelar el inicio o el fin programado de una delegación larga (S14) ---
// Solo mientras ningún tramo tenga nota: después ya se cerraron y solo se confirma.
Route::post('/admin/delegaciones/{id}/cancelar', function (int $id) {
    abort_unless(session('usuario_autenticado.rol_activo') === 'admin', 403);

    $delegacion = DB::table('delegacion')->where('id_delegacion', $id)->whereIn('estado', ['PROGRAMADA', 'POR_FINALIZAR'])->first();
    abort_unless($delegacion, 404, 'La delegación no tiene cambios por cancelar.');

    $ids = DB::table('traslado')->where('id_delegacion', $id)->where('estado', 'PROGRAMADO')->pluck('id_traslado');
    $conNota = DB::table('traslado as t')
        ->join('evaluacion as ev', 'ev.id_evaluacion', '=', 't.id_evaluacion_origen')
        ->whereIn('t.id_traslado', $ids)
        ->whereIn('ev.estado', ['CALIFICADA', 'APELACION', 'CERRADA'])
        ->exists();

    if ($conNota) {
        return response()->json(['message' => 'Ya hay tramos calificados para este cambio; no se puede cancelar, solo confirmar.'], 422);
    }

    $inicio = $delegacion->estado === 'PROGRAMADA';
    DB::transaction(function () use ($ids, $id, $inicio) {
        foreach ($ids as $idTraslado) {
            if ($error = cancelarTraslado((int) $idTraslado)) {
                throw new \RuntimeException($error);
            }
        }

        DB::table('delegacion')->where('id_delegacion', $id)->update(array_merge(
            ['estado' => $inicio ? 'CANCELADA' : 'ACTIVA', 'updated_at' => now()],
            $inicio ? [] : ['id_vinc_sucesor' => null, 'fecha_regreso' => null]
        ));
    });

    return response()->json(['success' => true, 'message' => $inicio
        ? 'Delegación cancelada.'
        : 'Fin de la delegación cancelado: sigue activa.']);
})->name('admin.delegaciones.cancelar');

// --- GET: Historico de delegaciones (admin) ---
Route::get('/admin/delegaciones', function () {
    abort_unless(session('usuario_autenticado.rol_activo') === 'admin', 403);

    $today = \Carbon\Carbon::now()->startOfDay();

    return DB::table('delegacion as d')
        ->leftJoin('vinculacion as vd', 'vd.id_vinculacion', '=', 'd.id_vinc_delegante')
        ->leftJoin('funcionario as fd', 'fd.id_funcionario', '=', 'vd.id_funcionario')
        ->leftJoin('vinculacion as vg', 'vg.id_vinculacion', '=', 'd.id_vinc_delegado')
        ->leftJoin('funcionario as fg', 'fg.id_funcionario', '=', 'vg.id_funcionario')
        ->select(
            'd.*',
            'fd.nombres as delegante_nombres',
            'fd.apellidos as delegante_apellidos',
            'fd.numero_doc as delegante_documento',
            'fd.correo_cargo as delegante_correo',
            'vd.cargo as delegante_cargo',
            'vd.area as delegante_area',
            'vd.nivel_jerarquico as delegante_nivel',
            'fg.nombres as delegado_nombres',
            'fg.apellidos as delegado_apellidos',
            'fg.numero_doc as delegado_documento',
            'fg.correo_cargo as delegado_correo',
            'vg.cargo as delegado_cargo',
            'vg.area as delegado_area',
            'vg.nivel_jerarquico as delegado_nivel'
        )
        ->orderByDesc('d.id_delegacion')
        ->get()
        ->map(function ($r) use ($today) {
            $r->detalle_transferencia = $r->detalle_transferencia ? json_decode($r->detalle_transferencia, true) : null;
            if ($r->fecha_fin) {
                $fechaFin = \Carbon\Carbon::parse($r->fecha_fin)->startOfDay();
                $diasRestantes = (int) $today->diffInDays($fechaFin, false);

                $r->dias_restantes = $diasRestantes;
                $r->alerta_vencimiento_un_dia = ($r->estado === 'ACTIVA' && $diasRestantes === 1);
                $r->alerta_vencimiento_hoy = ($r->estado === 'ACTIVA' && $diasRestantes === 0);
                $r->alerta_vencida = ($r->estado === 'ACTIVA' && $diasRestantes < 0);
                $r->fecha_fin_formateada = \Carbon\Carbon::parse($r->fecha_fin)->format('d/m/Y');
            } else {
                $r->dias_restantes = null;
                $r->alerta_vencimiento_un_dia = false;
                $r->alerta_vencimiento_hoy = false;
                $r->alerta_vencida = false;
                $r->fecha_fin_formateada = 'Vigencia abierta';
            }
            $r->fecha_inicio_formateada = \Carbon\Carbon::parse($r->fecha_inicio)->format('d/m/Y');
            $r->acto_administrativo_fecha_formateada = $r->acto_administrativo_fecha
                ? \Carbon\Carbon::parse($r->acto_administrativo_fecha)->format('d/m/Y')
                : null;

            // S14: datos para decidir el fin y seguir los tramos por calificar.
            $r->titular_activo = DB::table('vinculacion')->where('id_vinculacion', $r->id_vinc_delegante)->where('activa', 1)->exists();
            if (empty($r->id_vinc_delegante) && ! empty($r->id_puesto)) {
                $plaza = DB::table('puesto as p')->join('cargo as c', 'c.id_cargo', '=', 'p.id_cargo')->join('dependencia as dp', 'dp.id_dependencia', '=', 'p.id_dependencia')
                    ->where('p.id_puesto', $r->id_puesto)->first(['p.codigo_plaza', 'c.nombre as cargo', 'dp.nombre as dependencia']);
                $r->delegante_nombres = 'Cargo vacante';
                $r->delegante_apellidos = $plaza ? '(' . $plaza->codigo_plaza . ', sin ocupante previo)' : '(sin ocupante previo)';
                $r->delegante_cargo = $plaza->cargo ?? null;
                $r->delegante_area = $plaza->dependencia ?? null;
            }
            $r->superior_nombre = !empty($r->id_vinc_superior_delegado) ? nombreFuncionarioVinc((int) $r->id_vinc_superior_delegado) : null;
            $r->sucesor_nombre = !empty($r->id_vinc_sucesor) ? nombreFuncionarioVinc((int) $r->id_vinc_sucesor) : null;
            $r->tramos_pendientes = in_array($r->estado, ['PROGRAMADA', 'POR_FINALIZAR'], true)
                ? pendientesDelegacion((int) $r->id_delegacion)
                : [];
            $r->personas_ajustables = $r->estado === 'ACTIVA'
                ? collect(personasAjustablesDeDelegacion($r))->map(function ($idVinc) use ($r) {
                    $idDelegado = (int) $r->id_vinc_delegado;
                    $idEvaluador = $idVinc === $idDelegado
                        ? DB::table('evaluador_asignacion')->where('id_vinc_evaluado', $idVinc)->orderBy('id_asignacion')->value('id_vinc_evaluador')
                        : $idDelegado;

                    return [
                        'id_vinculacion' => $idVinc,
                        'nombre' => nombreFuncionarioVinc($idVinc),
                        'es_delegado' => $idVinc === $idDelegado,
                        'evaluador_actual' => $idEvaluador ? nombreFuncionarioVinc((int) $idEvaluador) : null,
                    ];
                })->values()->all()
                : [];

            return $r;
        });
})->name('admin.delegaciones.index');

// --- GET: Evaluadores disponibles (delegante/delegado candidatos, admin, D-03) ---
Route::get('/admin/delegaciones/evaluadores', function () {
    abort_unless(session('usuario_autenticado.rol_activo') === 'admin', 403);

    return DB::table('vinculacion as v')
        ->join('funcionario as f', 'f.id_funcionario', '=', 'v.id_funcionario')
        ->where('v.activa', 1)
        ->select('v.id_vinculacion', 'v.sistema_evaluacion', 'v.cargo', 'v.area', 'v.nivel_jerarquico', 'v.es_evaluador', 'f.nombres', 'f.apellidos')
        ->orderBy('f.nombres')
        ->get();
})->name('admin.delegaciones.evaluadores');

// --- POST: Resolver Impedimento o Recusación (Talento Humano / Admin) ---
Route::post('/admin/impedimentos/{id}/resolver', function (Request $request, int $id) {
    abort_unless(session('usuario_autenticado.rol_activo') === 'admin', 403);

    $solicitud = DB::table('impedimento_recusacion')->where('id_impedimento', $id)->where('estado', 'PENDIENTE')->first();
    abort_unless($solicitud, 404, 'La solicitud no existe o ya fue resuelta.');

    // Aprobar exige reasignar: una solicitud APROBADA siempre queda con nuevo
    // evaluador, por eso solo las PENDIENTES bloquean la evaluación.
    $data = $request->validate([
        'estado' => ['required', 'in:APROBADO,RECHAZADO'],
        'respuesta' => ['required', 'string'],
        'id_vinc_nuevo_evaluador' => ['nullable', 'required_if:estado,APROBADO', 'integer', 'exists:vinculacion,id_vinculacion'],
    ], [
        'id_vinc_nuevo_evaluador.required_if' => 'Debe seleccionar el nuevo evaluador para aprobar la solicitud.',
    ]);

    // El reemplazo no puede ser quien tiene hoy la evaluación (impedido o recusado), el
    // propio evaluado ni una persona a cargo del evaluado.
    if ($data['estado'] === 'APROBADO') {
        $evaluacionImpedida = DB::table('evaluacion')->where('id_evaluacion', $solicitud->id_evaluacion)->first();
        $idNuevo = (int) $data['id_vinc_nuevo_evaluador'];
        if ($evaluacionImpedida && $idNuevo === (int) $evaluacionImpedida->id_vinc_evaluador) {
            return response()->json(['message' => 'El nuevo evaluador no puede ser quien tiene hoy la evaluación (el evaluador impedido o recusado).'], 422);
        }
        if ($evaluacionImpedida && $idNuevo === (int) $evaluacionImpedida->id_vinc_evaluado) {
            return response()->json(['message' => 'El evaluado no puede ser su propio evaluador.'], 422);
        }
        if ($evaluacionImpedida && DB::table('evaluador_asignacion')->where('id_vinc_evaluador', $evaluacionImpedida->id_vinc_evaluado)->where('id_vinc_evaluado', $idNuevo)->exists()) {
            return response()->json(['message' => 'El nuevo evaluador es una persona a cargo del evaluado: se evaluarían entre sí.'], 422);
        }
    }

    DB::transaction(function () use ($id, $solicitud, $data) {
        // 1. Actualizar solicitud
        DB::table('impedimento_recusacion')->where('id_impedimento', $id)->update([
            'estado' => $data['estado'],
            'respuesta_admin' => $data['respuesta'],
            'id_usuario_admin' => session('usuario_autenticado.id_usuario'),
            'updated_at' => now(),
        ]);

        $evaluadorAnterior = (int) DB::table('evaluacion')->where('id_evaluacion', $solicitud->id_evaluacion)->value('id_vinc_evaluador');
        registrarEventoEvaluacion((int) $solicitud->id_evaluacion, 'IMPEDIMENTO_RESUELTO', array_filter([
            'id_impedimento' => $id,
            'tipo' => $solicitud->tipo,
            'decision' => $data['estado'],
            'id_vinc_evaluador_anterior' => $data['estado'] === 'APROBADO' ? $evaluadorAnterior : null,
            'id_vinc_evaluador_nuevo' => $data['estado'] === 'APROBADO' ? (int) $data['id_vinc_nuevo_evaluador'] : null,
        ], fn ($v) => $v !== null));

        // 2. Si se aprueba y se elige un nuevo evaluador, reasignar
        if ($data['estado'] === 'APROBADO' && !empty($data['id_vinc_nuevo_evaluador'])) {
            $evaluacion = DB::table('evaluacion')->where('id_evaluacion', $solicitud->id_evaluacion)->first();

            if ($evaluacion) {
                // Obtener info del nuevo evaluador
                $nuevoEvaluador = DB::table('vinculacion as v')
                    ->join('funcionario as f', 'f.id_funcionario', '=', 'v.id_funcionario')
                    ->where('v.id_vinculacion', $data['id_vinc_nuevo_evaluador'])
                    ->select('f.nombres', 'f.apellidos', 'v.cargo')
                    ->first();

                // Obtener info del evaluado
                $evaluado = DB::table('vinculacion as v')
                    ->join('funcionario as f', 'f.id_funcionario', '=', 'v.id_funcionario')
                    ->where('v.id_vinculacion', $evaluacion->id_vinc_evaluado)
                    ->select('f.nombres', 'f.apellidos')
                    ->first();

                // Obtener info del periodo
                $periodo = DB::table('periodo')->where('id_periodo', $evaluacion->id_periodo)->first();

                // Reasignar evaluador
                DB::table('evaluacion')->where('id_evaluacion', $solicitud->id_evaluacion)->update([
                    'id_vinc_evaluador' => $data['id_vinc_nuevo_evaluador'],
                ]);

                // Transferir las observaciones del evaluador anterior al nuevo
                DB::table('compromiso_observacion')
                    ->where('id_evaluacion', $solicitud->id_evaluacion)
                    ->update([
                        'id_vinc_evaluador' => $data['id_vinc_nuevo_evaluador'],
                    ]);

                // S14 (regla 9): avisos personales al nuevo evaluador y al evaluado.
                $nombreEvaluado = $evaluado ? "{$evaluado->nombres} {$evaluado->apellidos}" : 'el funcionario';
                $nombreNuevo = $nuevoEvaluador ? "{$nuevoEvaluador->nombres} {$nuevoEvaluador->apellidos}" : 'un nuevo evaluador';
                $periodoTxt = $periodo ? "{$periodo->sistema} {$periodo->anio}/{$periodo->semestre}" : '';
                $tipoTxt = $solicitud->tipo === 'IMPEDIMENTO' ? 'Impedimento' : 'Recusación';
                $articuloImp = $solicitud->tipo === 'IMPEDIMENTO' ? 'un' : 'una';
                $generoTxt = $solicitud->tipo === 'IMPEDIMENTO' ? 'aprobado' : 'aprobada';

                notificarVinculacion(
                    (int) $data['id_vinc_nuevo_evaluador'],
                    'IMPEDIMENTO_APROBADO',
                    "Evaluación reasignada - {$tipoTxt} #{$id}",
                    "Se le ha asignado la evaluación de {$nombreEvaluado} ({$periodoTxt}) debido a {$articuloImp} {$tipoTxt} {$generoTxt}. Revise los compromisos y continúe el proceso.",
                    'evaluaciones-evaluador'
                );
                notificarVinculacion(
                    (int) $evaluacion->id_vinc_evaluado,
                    'CAMBIO_EVALUADOR',
                    'Cambio de evaluador',
                    "Por {$articuloImp} {$tipoTxt} {$generoTxt}, tu evaluación del periodo {$periodoTxt} continúa con {$nombreNuevo}. Tus compromisos, evidencias y firmas se conservan.",
                    'evaluaciones'
                );
            }
        }
    });

    return response()->json(['success' => true, 'message' => 'Solicitud resuelta.']);
});


// --- CONCERTACIÓN DE COMPROMISOS (S3) ---
Route::get('/evaluaciones/{id}/compromisos', function (int $id) {
    abort_unless(session()->has('usuario_autenticado'), 403);

    $evaluacion = DB::table('evaluacion')->where('id_evaluacion', $id)->first();
    abort_unless($evaluacion, 404);

    $auth = session('usuario_autenticado');
    $rolActivo = $auth['rol_activo'] ?? null;
    if ($rolActivo !== 'admin') {
        $puedeVer = DB::table('vinculacion')
            ->whereIn('id_vinculacion', [$evaluacion->id_vinc_evaluado, $evaluacion->id_vinc_evaluador])
            ->where('id_funcionario', $auth['id_funcionario'] ?? null)
            ->exists();

        abort_unless($puedeVer, 403, mensajeSinAccesoEvaluacion($evaluacion ?? null));
    }

    $compromisos = DB::table('compromiso')
        ->where('id_evaluacion', $id)
        ->orderBy('numero_orden')
        ->get();

    // S14 (plan 3.4): todos ven si el compromiso es copia; el origen (evaluación y
    // funcionario reemplazado) solo lo ve Talento Humano.
    $esTalentoHumano = $rolActivo === 'admin';
    foreach ($compromisos as $c) {
        $c->metas = DB::table('compromiso_meta')
            ->where('id_compromiso', $c->id_compromiso)
            ->pluck('meta')
            ->toArray();

        $c->es_copia = (bool) ($c->es_copia ?? false);
        $c->copia_ajustada = (bool) ($c->copia_ajustada ?? false);
        if ($esTalentoHumano && ! empty($c->id_compromiso_origen)) {
            $original = DB::table('compromiso')->where('id_compromiso', $c->id_compromiso_origen)->first(['id_evaluacion', 'numero_orden']);
            $c->origen = $original ? [
                'id_evaluacion' => (int) $original->id_evaluacion,
                'numero_orden' => (int) $original->numero_orden,
                'funcionario' => nombreFuncionarioVinc((int) DB::table('evaluacion')->where('id_evaluacion', $original->id_evaluacion)->value('id_vinc_evaluado')),
            ] : null;
        } else {
            unset($c->id_compromiso_origen);
        }
    }

    $evidencias = DB::table('evidencia')
        ->where('id_evaluacion', $id)
        ->orderByDesc('fecha_inclusion')
        ->get();

    $evaluadoFirmado = DB::table('firma')
        ->where('id_evaluacion', $id)
        ->where('tipo_firma', 'CONCERTACION_EVALUADO')
        ->first();

    $evaluadorFirmado = DB::table('firma')
        ->where('id_evaluacion', $id)
        ->where('tipo_firma', 'CONCERTACION_EVALUADOR')
        ->first();

    return response()->json([
        'compromisos' => $compromisos,
        'evidencias' => $evidencias,
        'observaciones' => getEvaluacionObservaciones($id),
        'estado_evaluacion' => $evaluacion->estado,
        'estado' => [
            'evaluado_firmado' => (bool) $evaluadoFirmado,
            'evaluador_firmado' => (bool) $evaluadorFirmado,
            'notificacion_firmada' => notificacionCalificacionFirmada($id),
            'congelada' => (bool) $evaluacion->concertacion_firmada,
            'traslado' => (bool) $evaluacion->es_traslado,
            'calificada' => $evaluacion->estado === 'CALIFICADA',
            'fase_actual' => $evaluacion->fase_actual,
        ],
    ]);
});

Route::get('/evaluaciones/{id}/ejes', function (int $id) {
    abort_unless(session()->has('usuario_autenticado'), 403);

    return response()->json(getEvaluacionEjes($id));
});

Route::post('/evaluaciones/{id}/ejes', function (Request $request, int $id) {
    abort_unless(session('usuario_autenticado.rol_activo') === 'evaluador', 403);

    $evaluacion = DB::table('evaluacion')->where('id_evaluacion', $id)->first();
    abort_unless($evaluacion, 404);

    $auth = session('usuario_autenticado');
    $puedeEditar = DB::table('vinculacion')
        ->where('id_vinculacion', $evaluacion->id_vinc_evaluador)
        ->where('id_funcionario', $auth['id_funcionario'] ?? null)
        ->exists();

    abort_unless($puedeEditar, 403, mensajeSinAccesoEvaluacion($evaluacion ?? null));

    abort_if($evaluacion->es_traslado, 422, 'Esta evaluación quedó bloqueada por traslado y solo se puede consultar.');
    abort_if(evaluacionBloqueadaPorImpedimento($evaluacion->id_evaluacion), 422, 'Esta evaluación está bloqueada por un impedimento o recusación pendiente.');

    $data = $request->validate([
        'investigacion' => ['required', 'boolean'],
        'proyeccion_social' => ['required', 'boolean'],
    ]);

    guardarEvaluacionEjes((int) $id, (bool) $data['investigacion'], (bool) $data['proyeccion_social']);

    registrarEventoEvaluacion($id, 'EJES_DEFINIDOS', [
        'investigacion' => (bool) $data['investigacion'],
        'proyeccion_social' => (bool) $data['proyeccion_social'],
    ]);

    return response()->json(['success' => true]);
});

Route::get('/evaluaciones/{id}/observaciones', function (int $id) {
    abort_unless(session()->has('usuario_autenticado'), 403);

    $evaluacion = DB::table('evaluacion')->where('id_evaluacion', $id)->first();
    abort_unless($evaluacion, 404);

    $auth = session('usuario_autenticado');
    $rolActivo = $auth['rol_activo'] ?? null;

    if ($rolActivo !== 'admin') {
        $puedeVer = DB::table('vinculacion')
            ->whereIn('id_vinculacion', [$evaluacion->id_vinc_evaluado, $evaluacion->id_vinc_evaluador])
            ->where('id_funcionario', $auth['id_funcionario'] ?? null)
            ->exists();

        abort_unless($puedeVer, 403, mensajeSinAccesoEvaluacion($evaluacion ?? null));
    }

    return response()->json([
        'observaciones' => getEvaluacionObservaciones($id),
    ]);
});

Route::post('/evaluaciones/{id}/observaciones', function (Request $request, int $id) {
    abort_unless(session('usuario_autenticado.rol_activo') === 'evaluador', 403);

    $evaluacion = DB::table('evaluacion')->where('id_evaluacion', $id)->first();
    abort_unless($evaluacion, 404);
    abort_if($evaluacion->es_traslado, 422, 'Esta evaluación quedó bloqueada por traslado y solo se puede consultar.');
    abort_if(evaluacionBloqueadaPorImpedimento($evaluacion->id_evaluacion), 422, 'Esta evaluación está bloqueada por un impedimento o recusación pendiente.');
    abort_unless($evaluacion->concertacion_firmada, 403, 'La concertación debe estar firmada por ambas partes antes de registrar observaciones.');
    abort_if($evaluacion->estado === 'CALIFICADA' || (int) $evaluacion->fase_actual >= 5, 422, 'Ya se calculó la nota final; las observaciones de compromiso quedaron congeladas.');

    $auth = session('usuario_autenticado');
    $puedeEditar = DB::table('vinculacion')
        ->where('id_vinculacion', $evaluacion->id_vinc_evaluador)
        ->where('id_funcionario', $auth['id_funcionario'] ?? null)
        ->exists();

    abort_unless($puedeEditar, 403, mensajeSinAccesoEvaluacion($evaluacion ?? null));

    $data = $request->validate([
        'texto' => ['required', 'string', 'max:2000'],
        'id_compromiso' => ['required', 'integer', 'exists:compromiso,id_compromiso'],
        'confirmar' => ['nullable', 'boolean'],
    ]);

    $compromisoPertenece = DB::table('compromiso')
        ->where('id_compromiso', $data['id_compromiso'])
        ->where('id_evaluacion', $id)
        ->exists();

    abort_unless($compromisoPertenece, 422, 'El compromiso no pertenece a esta evaluación.');

    $observacion = guardarEvaluacionObservacion(
        $id,
        (int) $data['id_compromiso'],
        (int) $evaluacion->id_vinc_evaluador,
        $data['texto'],
        (bool) ($data['confirmar'] ?? false)
    );

    registrarEventoEvaluacion($id, 'OBSERVACION_REGISTRADA', [
        'id_compromiso' => (int) $data['id_compromiso'],
        'confirmada' => (bool) ($data['confirmar'] ?? false),
    ]);

    return response()->json(['success' => true, 'observacion' => $observacion]);
});

Route::post('/evaluaciones/{id}/evidencias', function (Request $request, int $id) {
    abort_unless(session('usuario_autenticado.rol_activo') === 'evaluado', 403);

    $evaluacion = DB::table('evaluacion')->where('id_evaluacion', $id)->first();
    abort_unless($evaluacion, 404);

    $auth = session('usuario_autenticado');
    $vinculacionRegistra = DB::table('vinculacion')
        ->where('id_vinculacion', $evaluacion->id_vinc_evaluado)
        ->where('id_funcionario', $auth['id_funcionario'] ?? null)
        ->where('activa', 1)
        ->first();

    abort_unless($vinculacionRegistra, 403);

    abort_if($evaluacion->es_traslado, 422, 'Esta evaluación quedó bloqueada por traslado y solo se puede consultar.');
    abort_if(evaluacionBloqueadaPorImpedimento($evaluacion->id_evaluacion), 422, 'Esta evaluación está bloqueada por un impedimento o recusación pendiente.');

    if (!$evaluacion->concertacion_firmada) {
        return response()->json(['message' => 'Debes esperar a que el evaluador y el evaluado firmen la concertación antes de registrar evidencias.'], 422);
    }

    if ($evaluacion->estado === 'CALIFICADA') {
        return response()->json(['message' => 'Esta evaluación ya fue calificada y calculada; no se pueden registrar más evidencias.'], 422);
    }

    if ((int) $evaluacion->fase_actual !== 3) {
        return response()->json(['message' => 'Ya confirmaste tus evidencias; no se pueden registrar más hasta que el evaluador solicite correcciones.'], 422);
    }

    $data = $request->validate([
        'componente' => ['nullable', 'in:B,C,D,F'],
        'id_compromiso' => ['required_if:componente,B', 'nullable', 'integer'],
        'descripcion' => ['required', 'string', 'max:500'],
        'url' => ['required', 'url', 'max:1000'],
    ], [
        'descripcion.required' => 'La descripción de la evidencia es obligatoria.',
    ]);

    $componente = $data['componente'] ?? 'B';

    $idCompromiso = null;
    if ($componente === 'B') {
        $compromiso = DB::table('compromiso')
            ->where('id_compromiso', $data['id_compromiso'])
            ->where('id_evaluacion', $id)
            ->first();

        abort_unless($compromiso, 422);
        $idCompromiso = $compromiso->id_compromiso;
    }

    $idEvidencia = DB::table('evidencia')->insertGetId([
        'id_evaluacion' => $id,
        'id_compromiso' => $idCompromiso,
        'componente' => $componente,
        'descripcion' => $data['descripcion'],
        'tipo_evidencia' => 'LINK',
        'url_o_ubicacion' => $data['url'],
        'fecha_inclusion' => date('Y-m-d H:i:s'),
        'id_vinc_registra' => $vinculacionRegistra->id_vinculacion,
        'estado_aprobacion' => 'PENDIENTE',
    ]);

    registrarEventoEvaluacion($id, 'EVIDENCIA_CARGADA', [
        'id_evidencia' => $idEvidencia,
        'componente' => $componente,
        'id_compromiso' => $idCompromiso,
    ]);

    return response()->json(['success' => true]);
})->name('evaluaciones.evidencias.store');

// --- POST: Confirmar entrega de evidencias (evaluado, fase 3 → fase 4) ---
Route::post('/evaluaciones/{id}/confirmar-evidencias', function (Request $request, int $id) {
    abort_unless(session('usuario_autenticado.rol_activo') === 'evaluado', 403);

    $evaluacion = DB::table('evaluacion')->where('id_evaluacion', $id)->first();
    abort_unless($evaluacion, 404);

    $auth = session('usuario_autenticado');
    $vinculacionEvaluado = DB::table('vinculacion')
        ->where('id_vinculacion', $evaluacion->id_vinc_evaluado)
        ->where('id_funcionario', $auth['id_funcionario'] ?? null)
        ->where('activa', 1)
        ->first();

    abort_unless($vinculacionEvaluado, 403);
    abort_if($evaluacion->es_traslado, 422, 'Esta evaluación quedó bloqueada por traslado.');
    abort_if(evaluacionBloqueadaPorImpedimento($evaluacion->id_evaluacion), 422, 'Esta evaluación está bloqueada por un impedimento o recusación pendiente.');

    if (!$evaluacion->concertacion_firmada) {
        return response()->json(['message' => 'La concertación debe estar firmada antes de confirmar evidencias.'], 422);
    }
    if ($evaluacion->estado === 'CALIFICADA') {
        return response()->json(['message' => 'Esta evaluación ya fue calificada.'], 422);
    }
    if ((int) $evaluacion->fase_actual !== 3) {
        return response()->json(['message' => 'Solo puedes confirmar evidencias cuando estás en la fase de subir evidencias.'], 422);
    }

    $compromisos = DB::table('compromiso')->where('id_evaluacion', $id)->pluck('id_compromiso');
    if ($compromisos->isEmpty()) {
        return response()->json(['message' => 'No hay compromisos registrados; no se puede confirmar.'], 422);
    }

    $sinEvidencias = [];
    foreach ($compromisos as $idC) {
        $tieneValida = DB::table('evidencia')
            ->where('id_evaluacion', $id)
            ->where('id_compromiso', $idC)
            ->whereIn('estado_aprobacion', ['PENDIENTE', 'APROBADA'])
            ->exists();
        if (!$tieneValida) {
            $sinEvidencias[] = $idC;
        }
    }

    if (count($sinEvidencias) > 0) {
        return response()->json([
            'message' => 'Todos los compromisos deben tener al menos una evidencia pendiente o aprobada. Faltan ' . count($sinEvidencias) . ' compromiso(s).',
        ], 422);
    }

    DB::table('evaluacion')->where('id_evaluacion', $id)->update([
        'fase_actual' => 4,
    ]);

    registrarEventoEvaluacion($id, 'EVIDENCIAS_CONFIRMADAS', ['fase' => ['antes' => 3, 'despues' => 4]]);

    return response()->json([
        'success' => true,
        'message' => 'Evidencias confirmadas. El evaluador ya puede iniciar la calificación.',
    ]);
})->name('evaluaciones.confirmar-evidencias');

Route::post('/evaluaciones/{id}/evidencias/{idEvidencia}/aprobar', function (Request $request, int $id, int $idEvidencia) {
    abort_unless(session('usuario_autenticado.rol_activo') === 'evaluador', 403);

    $evaluacion = DB::table('evaluacion')->where('id_evaluacion', $id)->first();
    abort_unless($evaluacion, 404);

    $auth = session('usuario_autenticado');
    $vinculacionEvaluador = DB::table('vinculacion')
        ->where('id_vinculacion', $evaluacion->id_vinc_evaluador)
        ->where('id_funcionario', $auth['id_funcionario'] ?? null)
        ->first();

    abort_unless($vinculacionEvaluador, 403);

    abort_if($evaluacion->es_traslado, 422, 'Esta evaluación quedó bloqueada por traslado y solo se puede consultar.');
    abort_if(evaluacionBloqueadaPorImpedimento($evaluacion->id_evaluacion), 422, 'Esta evaluación está bloqueada por un impedimento o recusación pendiente.');

    abort_if($evaluacion->estado === 'CALIFICADA', 422, 'Esta evaluación ya fue calificada y calculada; las evidencias quedaron congeladas y no se pueden modificar.');

    $evidencia = DB::table('evidencia')
        ->where('id_evidencia', $idEvidencia)
        ->where('id_evaluacion', $id)
        ->first();

    abort_unless($evidencia, 404);

    $data = $request->validate([
        'decision' => ['required', 'in:APROBADA,RECHAZADA'],
        'observacion' => ['nullable', 'string', 'max:1000'],
    ]);

    DB::table('evidencia')->where('id_evidencia', $idEvidencia)->update([
        'estado_aprobacion' => $data['decision'],
        'id_vinc_aprueba' => $vinculacionEvaluador->id_vinculacion,
        'fecha_aprobacion' => date('Y-m-d H:i:s'),
        'observacion_aprobacion' => $data['observacion'] ?? null,
    ]);

    // Al rechazar una evidencia, regresar la evaluación a fase 3 (Subir Evidencias)
    // para que el evaluado corrija y vuelva a confirmar.
    $nuevaFase = null;
    if ($data['decision'] === 'RECHAZADA' && (int) $evaluacion->fase_actual === 4) {
        DB::table('evaluacion')->where('id_evaluacion', $id)->update([
            'fase_actual' => 3,
        ]);
        $nuevaFase = 3;
    }

    registrarEventoEvaluacion($id, 'EVIDENCIA_REVISADA', array_filter([
        'id_evidencia' => $idEvidencia,
        'decision' => ['antes' => $evidencia->estado_aprobacion, 'despues' => $data['decision']],
        'fase' => $nuevaFase ? ['antes' => 4, 'despues' => 3] : null,
    ]));

    return response()->json([
        'success' => true,
        'message' => 'Evidencia ' . strtolower($data['decision']) . ' correctamente.',
        'fase_actual' => $nuevaFase,
    ]);
})->name('evaluaciones.evidencias.aprobar');

Route::post('/evaluaciones/{id}/compromisos', function (Request $request, int $id) {
    abort_unless(session('usuario_autenticado.rol_activo') === 'evaluador', 403);

    $evaluacion = DB::table('evaluacion')->where('id_evaluacion', $id)->first();
    abort_unless($evaluacion, 404);

    $authCompromiso = session('usuario_autenticado');
    $puedeEditarCompromiso = DB::table('vinculacion')
        ->where('id_vinculacion', $evaluacion->id_vinc_evaluador)
        ->where('id_funcionario', $authCompromiso['id_funcionario'] ?? null)
        ->exists();
    abort_unless($puedeEditarCompromiso, 403, mensajeSinAccesoEvaluacion($evaluacion ?? null));

    abort_if($evaluacion->es_traslado, 422, 'Esta evaluación quedó bloqueada por traslado y solo se puede consultar.');
    abort_if(evaluacionBloqueadaPorImpedimento($evaluacion->id_evaluacion), 422, 'Esta evaluación está bloqueada por un impedimento o recusación pendiente.');

    if ($evaluacion->concertacion_firmada) {
        return response()->json(['error' => 'La concertación ya está firmada y congelada.'], 422);
    }

    $periodo = DB::table('periodo')->where('id_periodo', $evaluacion->id_periodo)->first();
    if ($periodo && !empty($periodo->fecha_fin_concertacion) && date('Y-m-d') > $periodo->fecha_fin_concertacion
        && ! extratiempoVigente((int) $id, 'CONCERTACION')) {
        return response()->json(['error' => 'La fecha límite de concertación para este periodo ha finalizado (' . \Carbon\Carbon::parse($periodo->fecha_fin_concertacion)->format('d/m/Y') . '). Solicita a Talento Humano la habilitación de concertación extratiempo.'], 422);
    }

    $data = $request->validate([
        'descripcion' => ['required', 'string'],
        'porcentaje_peso' => ['required', 'numeric', 'min:1', 'max:100'],
        'metas' => ['required', 'array', 'min:1'],
        'metas.*' => ['required', 'string'],
    ]);

    $actualCount = DB::table('compromiso')->where('id_evaluacion', $id)->count();
    if ($actualCount >= 10) {
        return response()->json(['error' => 'No puedes agregar más de 10 compromisos.'], 422);
    }

    $targetWeight = getTargetCompromisosWeight($id);
    $actualSum = DB::table('compromiso')->where('id_evaluacion', $id)->sum('porcentaje_peso');
    if ($actualSum + $data['porcentaje_peso'] > $targetWeight + 0.01) {
        return response()->json(['error' => 'La suma de porcentajes excede el ' . $targetWeight . '%.'], 422);
    }

    $orden = $actualCount + 1;

    $compromisoId = DB::table('compromiso')->insertGetId([
        'id_evaluacion' => $id,
        'numero_orden' => $orden,
        'descripcion' => $data['descripcion'],
        'porcentaje_peso' => $data['porcentaje_peso'],
    ]);

    foreach ($data['metas'] as $meta) {
        DB::table('compromiso_meta')->insert([
            'id_compromiso' => $compromisoId,
            'meta' => $meta,
        ]);
    }

    registrarEventoEvaluacion($id, 'COMPROMISO_CREADO', [
        'id_compromiso' => $compromisoId,
        'numero_orden' => $orden,
        'porcentaje_peso' => (float) $data['porcentaje_peso'],
        'metas' => count($data['metas']),
    ]);

    return response()->json(['success' => true]);
});

Route::delete('/compromisos/{id}', function (int $id) {
    abort_unless(session('usuario_autenticado.rol_activo') === 'evaluador', 403);

    $compromiso = DB::table('compromiso')->where('id_compromiso', $id)->first();
    abort_unless($compromiso, 404);

    $evaluacion = DB::table('evaluacion')->where('id_evaluacion', $compromiso->id_evaluacion)->first();

    $authCompromiso = session('usuario_autenticado');
    $puedeEditarCompromiso = DB::table('vinculacion')
        ->where('id_vinculacion', $evaluacion->id_vinc_evaluador)
        ->where('id_funcionario', $authCompromiso['id_funcionario'] ?? null)
        ->exists();
    abort_unless($puedeEditarCompromiso, 403, mensajeSinAccesoEvaluacion($evaluacion ?? null));

    abort_if($evaluacion->es_traslado, 422, 'Esta evaluación quedó bloqueada por traslado y solo se puede consultar.');
    abort_if(evaluacionBloqueadaPorImpedimento($evaluacion->id_evaluacion), 422, 'Esta evaluación está bloqueada por un impedimento o recusación pendiente.');

    if ($evaluacion->concertacion_firmada) {
        return response()->json(['error' => 'La concertación ya está firmada y congelada.'], 422);
    }

    DB::table('compromiso_meta')->where('id_compromiso', $id)->delete();
    DB::table('compromiso')->where('id_compromiso', $id)->delete();

    $compromisos = DB::table('compromiso')
        ->where('id_evaluacion', $compromiso->id_evaluacion)
        ->orderBy('numero_orden')
        ->get();

    $i = 1;
    foreach ($compromisos as $c) {
        DB::table('compromiso')
            ->where('id_compromiso', $c->id_compromiso)
            ->update(['numero_orden' => $i++]);
    }

    registrarEventoEvaluacion((int) $compromiso->id_evaluacion, 'COMPROMISO_ELIMINADO', [
        'id_compromiso' => $id,
        'numero_orden' => (int) $compromiso->numero_orden,
        'porcentaje_peso' => (float) $compromiso->porcentaje_peso,
    ]);

    return response()->json(['success' => true]);
});

// --- PUT: Editar un compromiso (solo antes de firmar la concertación) ---
// Permite ajustar descripción, peso y metas de los compromisos heredados por
// reemplazo en un traslado (o de cualquier compromiso en concertación).
Route::put('/compromisos/{id}', function (Request $request, int $id) {
    abort_unless(session('usuario_autenticado.rol_activo') === 'evaluador', 403);

    $compromiso = DB::table('compromiso')->where('id_compromiso', $id)->first();
    abort_unless($compromiso, 404);

    $evaluacion = DB::table('evaluacion')->where('id_evaluacion', $compromiso->id_evaluacion)->first();

    $authCompromiso = session('usuario_autenticado');
    $puedeEditarCompromiso = DB::table('vinculacion')
        ->where('id_vinculacion', $evaluacion->id_vinc_evaluador)
        ->where('id_funcionario', $authCompromiso['id_funcionario'] ?? null)
        ->exists();
    abort_unless($puedeEditarCompromiso, 403, mensajeSinAccesoEvaluacion($evaluacion ?? null));

    abort_if($evaluacion->es_traslado, 422, 'Esta evaluación quedó bloqueada por traslado y solo se puede consultar.');
    abort_if(evaluacionBloqueadaPorImpedimento($evaluacion->id_evaluacion), 422, 'Esta evaluación está bloqueada por un impedimento o recusación pendiente.');

    if ($evaluacion->concertacion_firmada) {
        return response()->json(['error' => 'La concertación ya está firmada y congelada.'], 422);
    }

    $data = $request->validate([
        'descripcion' => ['required', 'string'],
        'porcentaje_peso' => ['required', 'numeric', 'min:1', 'max:100'],
        'metas' => ['required', 'array', 'min:1'],
        'metas.*' => ['required', 'string'],
    ]);

    $targetWeight = getTargetCompromisosWeight($compromiso->id_evaluacion);
    $sumaResto = DB::table('compromiso')
        ->where('id_evaluacion', $compromiso->id_evaluacion)
        ->where('id_compromiso', '!=', $id)
        ->sum('porcentaje_peso');

    if ($sumaResto + $data['porcentaje_peso'] > $targetWeight + 0.01) {
        return response()->json(['error' => 'La suma de porcentajes excede el ' . $targetWeight . '%.'], 422);
    }

    DB::table('compromiso')->where('id_compromiso', $id)->update([
        'descripcion' => $data['descripcion'],
        'porcentaje_peso' => $data['porcentaje_peso'],
    ] + (! empty($compromiso->es_copia) ? ['copia_ajustada' => 1] : []));

    DB::table('compromiso_meta')->where('id_compromiso', $id)->delete();
    foreach ($data['metas'] as $meta) {
        DB::table('compromiso_meta')->insert([
            'id_compromiso' => $id,
            'meta' => $meta,
        ]);
    }

    registrarEventoEvaluacion((int) $compromiso->id_evaluacion, 'COMPROMISO_EDITADO', [
        'es_copia' => ! empty($compromiso->es_copia),
        'id_compromiso' => $id,
        'porcentaje_peso' => ['antes' => (float) $compromiso->porcentaje_peso, 'despues' => (float) $data['porcentaje_peso']],
        'descripcion_modificada' => trim((string) $compromiso->descripcion) !== trim($data['descripcion']),
        'metas' => count($data['metas']),
    ]);

    return response()->json(['success' => true]);
});

// ============================================================
// SOLICITUD DE MODIFICACIÓN DE COMPROMISOS POR INCAPACIDAD (S10)
// ============================================================

// --- POST: Crear solicitud de modificación (evaluador o evaluado) ---
Route::post('/evaluaciones/{id}/compromisos/solicitar-modificacion', function (Request $request, int $id) {
    $auth = session('usuario_autenticado');
    abort_unless($auth, 403);

    $rolActivo = $auth['rol_activo'] ?? null;
    abort_unless(in_array($rolActivo, ['evaluador', 'evaluado'], true), 403);

    $evaluacion = DB::table('evaluacion')->where('id_evaluacion', $id)->first();
    abort_unless($evaluacion, 404);
    abort_if($evaluacion->es_traslado, 422, 'Esta evaluación quedó bloqueada por traslado.');
    abort_if(evaluacionBloqueadaPorImpedimento($evaluacion->id_evaluacion), 422, 'Esta evaluación está bloqueada por un impedimento o recusación pendiente.');
    abort_if($evaluacion->estado === 'CALIFICADA', 422, 'La evaluación ya fue calificada; no se pueden modificar compromisos.');
    abort_if(!$evaluacion->concertacion_firmada, 422, 'La concertación aún no está firmada; use la edición directa de compromisos.');

    // Verificar que el solicitante sea el evaluador o el evaluado
    $idVincSolicitante = null;
    if ($rolActivo === 'evaluador') {
        $vinc = DB::table('vinculacion')
            ->where('id_vinculacion', $evaluacion->id_vinc_evaluador)
            ->where('id_funcionario', $auth['id_funcionario'] ?? null)
            ->first();
        abort_unless($vinc, 403);
        $idVincSolicitante = $vinc->id_vinculacion;
    } else {
        $vinc = DB::table('vinculacion')
            ->where('id_vinculacion', $evaluacion->id_vinc_evaluado)
            ->where('id_funcionario', $auth['id_funcionario'] ?? null)
            ->first();
        abort_unless($vinc, 403);
        $idVincSolicitante = $vinc->id_vinculacion;
    }

    $data = $request->validate([
        'motivo' => ['required', 'string', 'max:2000'],
        'id_compromiso' => ['required', 'integer', 'exists:compromiso,id_compromiso'],
        'descripcion' => ['required', 'string'],
        'porcentaje_peso' => ['required', 'numeric', 'min:1', 'max:100'],
        'metas' => ['required', 'array', 'min:1'],
        'metas.*' => ['required', 'string'],
        'evidencia_url' => ['nullable', 'string', 'url', 'max:1000'],
    ]);

    // El compromiso debe pertenecer a esta evaluación
    $compromiso = DB::table('compromiso')->where('id_compromiso', $data['id_compromiso'])->first();
    abort_unless($compromiso && $compromiso->id_evaluacion === $id, 422, 'El compromiso no pertenece a esta evaluación.');

    // Validar presupuesto de pesos
    $targetWeight = getTargetCompromisosWeight($id);
    $sumaResto = DB::table('compromiso')
        ->where('id_evaluacion', $id)
        ->where('id_compromiso', '!=', $data['id_compromiso'])
        ->sum('porcentaje_peso');

    if ($sumaResto + $data['porcentaje_peso'] > $targetWeight + 0.01) {
        return response()->json(['error' => 'La suma de porcentajes excede el ' . $targetWeight . '%.'], 422);
    }

    // Evitar solicitudes duplicadas pendientes
    $pendiente = DB::table('solicitud_modificacion_compromiso')
        ->where('id_evaluacion', $id)
        ->where('estado', 'PENDIENTE')
        ->exists();

    abort_if($pendiente, 422, 'Ya existe una solicitud de modificación pendiente para esta evaluación.');

    $idSolicitud = DB::table('solicitud_modificacion_compromiso')->insertGetId([
        'id_evaluacion' => $id,
        'id_vinc_solicitante' => $idVincSolicitante,
        'motivo' => $data['motivo'],
        'evidencia_url' => $data['evidencia_url'] ?? null,
        'detalle_cambio' => json_encode([
            'id_compromiso' => $data['id_compromiso'],
            'descripcion' => $data['descripcion'],
            'porcentaje_peso' => $data['porcentaje_peso'],
            'metas' => $data['metas'],
        ]),
        'estado' => 'PENDIENTE',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    // Notificar al admin
    if (Schema::hasTable('notificacion')) {
        $evaluado = DB::table('vinculacion as v')
            ->join('funcionario as f', 'f.id_funcionario', '=', 'v.id_funcionario')
            ->where('v.id_vinculacion', $evaluacion->id_vinc_evaluado)
            ->select('f.nombres', 'f.apellidos')
            ->first();

        $nombre = $evaluado ? "{$evaluado->nombres} {$evaluado->apellidos}" : 'Funcionario';

        DB::table('notificacion')->insert([
            'tipo' => 'MODIFICACION_COMPROMISO',
            'titulo' => "Solicitud de modificación de compromisos",
            'mensaje' => "Se solicitó modificar compromisos por incapacidad para la evaluación de {$nombre}.",
            'seccion' => 'compromisos-modificacion',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    registrarEventoEvaluacion($id, 'MODIFICACION_SOLICITADA', [
        'id_solicitud' => $idSolicitud,
        'id_compromiso' => (int) $data['id_compromiso'],
        'porcentaje_peso' => ['antes' => (float) $compromiso->porcentaje_peso, 'despues' => (float) $data['porcentaje_peso']],
    ]);

    return response()->json(['success' => true, 'message' => 'Solicitud de modificación registrada.']);
});

// --- GET: Listar solicitudes de modificación (admin) ---
Route::get('/admin/compromisos/solicitudes', function () {
    abort_unless(session('usuario_autenticado.rol_activo') === 'admin', 403);

    if (!Schema::hasTable('solicitud_modificacion_compromiso')) {
        return response()->json(['solicitudes' => []]);
    }

    $solicitudes = DB::table('solicitud_modificacion_compromiso as sm')
        ->join('evaluacion as ev', 'ev.id_evaluacion', '=', 'sm.id_evaluacion')
        ->join('vinculacion as vd', 'vd.id_vinculacion', '=', 'ev.id_vinc_evaluado')
        ->join('funcionario as fd', 'fd.id_funcionario', '=', 'vd.id_funcionario')
        ->leftJoin('vinculacion as vs', 'vs.id_vinculacion', '=', 'sm.id_vinc_solicitante')
        ->leftJoin('funcionario as fs', 'fs.id_funcionario', '=', 'vs.id_funcionario')
        ->select(
            'sm.*',
            'fd.nombres as evaluado_nombres',
            'fd.apellidos as evaluado_apellidos',
            'fs.nombres as solicitante_nombres',
            'fs.apellidos as solicitante_apellidos'
        )
        ->orderByDesc('sm.created_at')
        ->get();

    foreach ($solicitudes as $s) {
        $s->detalle_cambio = json_decode($s->detalle_cambio, true);
        $compromiso = DB::table('compromiso')->where('id_compromiso', $s->detalle_cambio['id_compromiso'] ?? 0)->first();
        $s->compromiso_actual_desc = $compromiso->descripcion ?? '';
    }

    return response()->json(['solicitudes' => $solicitudes]);
});

// --- POST: Resolver solicitud de modificación (admin) ---
Route::post('/admin/compromisos/solicitudes/{id}/resolver', function (Request $request, int $id) {
    abort_unless(session('usuario_autenticado.rol_activo') === 'admin', 403);

    $solicitud = DB::table('solicitud_modificacion_compromiso')->where('id_solicitud', $id)->where('estado', 'PENDIENTE')->first();
    abort_unless($solicitud, 404, 'La solicitud no existe o ya fue resuelta.');

    $data = $request->validate([
        'estado' => ['required', 'in:APROBADO,RECHAZADO'],
        'respuesta' => ['required', 'string'],
    ]);

    DB::transaction(function () use ($id, $solicitud, $data) {
        // Actualizar solicitud
        DB::table('solicitud_modificacion_compromiso')->where('id_solicitud', $id)->update([
            'estado' => $data['estado'],
            'respuesta_admin' => $data['respuesta'],
            'id_usuario_admin' => session('usuario_autenticado.id_usuario'),
            'updated_at' => now(),
        ]);

        if ($data['estado'] === 'APROBADO') {
            $detalle = json_decode($solicitud->detalle_cambio, true);

            // Compromiso actual (antes de la modificación)
            $compromisoActual = DB::table('compromiso')->where('id_compromiso', $detalle['id_compromiso'])->first();

            if (!$compromisoActual) {
                throw new \Exception('El compromiso ya no existe.');
            }

            $metasAnteriores = DB::table('compromiso_meta')
                ->where('id_compromiso', $detalle['id_compromiso'])
                ->pluck('meta')
                ->toArray();

            // Aplicar la modificación
            DB::table('compromiso')->where('id_compromiso', $detalle['id_compromiso'])->update([
                'descripcion' => $detalle['descripcion'],
                'porcentaje_peso' => $detalle['porcentaje_peso'],
            ] + (! empty($compromisoActual->es_copia) ? ['copia_ajustada' => 1] : []));

            DB::table('compromiso_meta')->where('id_compromiso', $detalle['id_compromiso'])->delete();
            foreach ($detalle['metas'] as $meta) {
                DB::table('compromiso_meta')->insert([
                    'id_compromiso' => $detalle['id_compromiso'],
                    'meta' => $meta,
                ]);
            }

            // Bitácora (antes -> después)
            $nombreAdmin = session('usuario_autenticado.nombres') . ' ' . session('usuario_autenticado.apellidos');
            DB::table('bitacora_modificacion_compromiso')->insert([
                'id_evaluacion' => $solicitud->id_evaluacion,
                'id_compromiso' => $detalle['id_compromiso'],
                'motivo' => $solicitud->motivo,
                'detalle_anterior' => json_encode([
                    'descripcion' => $compromisoActual->descripcion,
                    'porcentaje_peso' => $compromisoActual->porcentaje_peso,
                    'metas' => $metasAnteriores,
                ]),
                'detalle_nuevo' => json_encode([
                    'descripcion' => $detalle['descripcion'],
                    'porcentaje_peso' => $detalle['porcentaje_peso'],
                    'metas' => $detalle['metas'],
                    'evidencia_url' => $solicitud->evidencia_url ?? null,
                ]),
                'creado_por' => trim($nombreAdmin),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // El detalle de textos queda en bitacora_modificacion_compromiso; aquí, los valores clave.
        $detalleSolicitud = json_decode($solicitud->detalle_cambio, true) ?: [];
        registrarEventoEvaluacion((int) $solicitud->id_evaluacion, 'MODIFICACION_RESUELTA', array_filter([
            'id_solicitud' => $id,
            'decision' => $data['estado'],
            'id_compromiso' => isset($detalleSolicitud['id_compromiso']) ? (int) $detalleSolicitud['id_compromiso'] : null,
            'porcentaje_peso' => $data['estado'] === 'APROBADO' && isset($compromisoActual)
                ? ['antes' => (float) $compromisoActual->porcentaje_peso, 'despues' => (float) $detalleSolicitud['porcentaje_peso']]
                : null,
        ], fn ($v) => $v !== null));
    });

    return response()->json(['success' => true, 'message' => 'Solicitud resuelta.']);
});

Route::post('/evaluaciones/{id}/firmar', function (Request $request, int $id) {
    abort_unless(session()->has('usuario_autenticado'), 403);

    $evaluacion = DB::table('evaluacion')->where('id_evaluacion', $id)->first();
    abort_unless($evaluacion, 404);
    abort_if($evaluacion->es_traslado, 422, 'Esta evaluación quedó bloqueada por traslado y solo se puede consultar.');
    abort_if(evaluacionBloqueadaPorImpedimento($evaluacion->id_evaluacion), 422, 'Esta evaluación está bloqueada por un impedimento o recusación pendiente.');

    if ($evaluacion->concertacion_firmada) {
        return back()->withErrors(['firma' => 'Esta concertación ya se encuentra firmada.']);
    }

    $rolActivo = session('usuario_autenticado.rol_activo');
    $auth = session('usuario_autenticado');

    // S6 — Firma de la concertación de compromisos (sin renuencia, que aplica a la notificación de la nota).
    $tipoFirma = null;
    $idVincFirmante = null;

    if ($rolActivo === 'evaluador') {
        $puedeEvaluador = DB::table('vinculacion')
            ->where('id_vinculacion', $evaluacion->id_vinc_evaluador)
            ->where('id_funcionario', $auth['id_funcionario'] ?? null)
            ->exists();

        abort_unless($puedeEvaluador, 403);

        $compromisos = DB::table('compromiso')->where('id_evaluacion', $id)->get();
        $count = $compromisos->count();
        $sum = $compromisos->sum('porcentaje_peso');
        $targetWeight = getTargetCompromisosWeight($id);

        if ($count < 7 || $count > 10) {
            return back()->withErrors(['firma' => 'Debe registrar entre 7 y 10 compromisos para poder firmar (actuales: ' . $count . ').']);
        }

        if (abs($sum - $targetWeight) > 0.01) {
            return back()->withErrors(['firma' => 'La suma de porcentajes de los compromisos debe ser exactamente ' . $targetWeight . '% (actual: ' . $sum . '%).']);
        }

        $tipoFirma = 'CONCERTACION_EVALUADOR';
        $idVincFirmante = (int) $evaluacion->id_vinc_evaluador;
    } elseif ($rolActivo === 'evaluado') {
        $puedeEvaluado = DB::table('vinculacion')
            ->where('id_vinculacion', $evaluacion->id_vinc_evaluado)
            ->where('id_funcionario', $auth['id_funcionario'] ?? null)
            ->exists();

        abort_unless($puedeEvaluado, 403);



        $tipoFirma = 'CONCERTACION_EVALUADO';
        $idVincFirmante = (int) $evaluacion->id_vinc_evaluado;
    } else {
        abort(403);
    }

    DB::table('firma')->updateOrInsert(
        ['id_evaluacion' => $id, 'tipo_firma' => $tipoFirma],
        [
            'id_vinc_firmante' => $idVincFirmante,
            'fecha_firma' => date('Y-m-d H:i:s'),
        ]
    );

    $firmasConcertacion = DB::table('firma')
        ->where('id_evaluacion', $id)
        ->whereIn('tipo_firma', ['CONCERTACION_EVALUADOR', 'CONCERTACION_EVALUADO'])
        ->count();

    if ($firmasConcertacion === 2) {
        DB::table('evaluacion')
            ->where('id_evaluacion', $id)
            ->update([
                'concertacion_firmada' => 1,
                'fase_actual' => 3
            ]);
    } else {
        if ($evaluacion->fase_actual === 1) {
            DB::table('evaluacion')
                ->where('id_evaluacion', $id)
                ->update(['fase_actual' => 2]);
        }
    }

    $faseNueva = (int) DB::table('evaluacion')->where('id_evaluacion', $id)->value('fase_actual');
    registrarEventoEvaluacion($id, 'FIRMA_CONCERTACION', array_filter([
        'tipo_firma' => $tipoFirma,
        'concertacion_completa' => $firmasConcertacion === 2,
        'fase' => $faseNueva !== (int) $evaluacion->fase_actual ? ['antes' => (int) $evaluacion->fase_actual, 'despues' => $faseNueva] : null,
    ], fn ($v) => $v !== null));

    return back()->with('success_firma', 'Firma registrada con éxito.');
})->name('evaluaciones.firmar');


if (!function_exists('notaSemestrePorTramos')) {
    /**
     * S14 - Nota del semestre de un funcionario con traslados en dos pasos:
     * promedio de la nota propia de cada tramo ponderado por sus días laborados.
     * Retorna null si el semestre no tiene tramos de traslado. Mientras algún
     * tramo siga sin nota o haya un traslado por confirmar, la nota es null.
     */
    function notaSemestrePorTramos(int $idVincEvaluado, int $anio, string $sistema, int $semestreNumero): ?array
    {
        static $soportado = null;
        $soportado ??= Schema::hasColumn('traslado', 'id_evaluacion_origen');

        if (! $soportado) {
            return null;
        }

        $evaluaciones = DB::table('evaluacion as ev')
            ->join('periodo as p', 'p.id_periodo', '=', 'ev.id_periodo')
            ->where('p.anio', $anio)
            ->where('p.sistema', $sistema)
            ->where('p.semestre', $semestreNumero)
            ->where('ev.id_vinc_evaluado', $idVincEvaluado)
            // La evaluación semestral pertenece al semestre de su periodo; el tipo (1 o 2)
            // no la excluye si se registró con el otro número.
            ->whereIn('ev.tipo_evaluacion', ['SEMESTRE_1', 'SEMESTRE_2', 'PARCIAL'])
            ->where('ev.es_traslado', 0)
            ->orderBy('ev.id_evaluacion')
            ->select('ev.id_evaluacion', 'ev.estado', 'ev.dias_laborados', 'p.fecha_inicio', DB::raw('COALESCE(ev.fecha_corte, p.fecha_fin) as fecha_fin'))
            ->get();

        if ($evaluaciones->isEmpty()) {
            return null;
        }

        $ids = $evaluaciones->pluck('id_evaluacion')->all();
        $traslados = DB::table('traslado')
            ->where('estado', '!=', 'CANCELADO')
            ->where(fn ($q) => $q->whereIn('id_evaluacion_origen', $ids)->orWhereIn('id_evaluacion_destino', $ids))
            ->pluck('estado');

        if ($traslados->isEmpty()) {
            return null;
        }

        $pendiente = $traslados->contains('PROGRAMADO')
            || $evaluaciones->contains(fn ($ev) => ! evaluacionTieneNota($ev));

        $sumaPonderada = 0.0;
        $totalDias = 0;
        $detalles = [];
        foreach ($evaluaciones as $ev) {
            $diasPeriodo = (new \DateTime($ev->fecha_inicio))->diff(new \DateTime($ev->fecha_fin))->days + 1;
            $dias = (int) ($ev->dias_laborados ?: $diasPeriodo);
            $nota = null;

            if (evaluacionTieneNota($ev)) {
                $nota = (float) (calcularNotaEvaluacion((int) $ev->id_evaluacion)['nota_final'] ?? 0);
                $sumaPonderada += $nota * $dias;
                $totalDias += $dias;
            }

            $detalles[] = [
                'id_evaluacion' => $ev->id_evaluacion,
                'dias_laborados' => $dias,
                'nota_final' => $nota,
            ];
        }

        return [
            'tipo' => $pendiente ? 'TRAMOS_PENDIENTES' : 'TRAMOS_PONDERADOS',
            'id_evaluacion' => $evaluaciones->last()->id_evaluacion,
            'nota' => ! $pendiente && $totalDias > 0 ? redondearEscala($sumaPonderada / $totalDias) : null,
            'dias_laborados' => $totalDias,
            'parciales' => $detalles,
        ];
    }
}

if (!function_exists('tramosEvaluadoPorPeriodo')) {
    /**
     * S14 (regla 9) - Para cada periodo en que el funcionario cambió de
     * evaluador por traslado o delegación larga: responsable, fechas, días,
     * nota y motivo de cada tramo, y la nota ponderada del semestre cuando
     * todos los tramos la tienen. Solo incluye periodos con tramos.
     */
    function tramosEvaluadoPorPeriodo(int $idFuncionario): array
    {
        if (! Schema::hasColumn('traslado', 'id_evaluacion_origen')) {
            return [];
        }

        $evaluaciones = DB::table('evaluacion as ev')
            ->join('vinculacion as ve', 've.id_vinculacion', '=', 'ev.id_vinc_evaluado')
            ->join('periodo as p', 'p.id_periodo', '=', 'ev.id_periodo')
            ->leftJoin('vinculacion as va', 'va.id_vinculacion', '=', 'ev.id_vinc_evaluador')
            ->leftJoin('funcionario as fa', 'fa.id_funcionario', '=', 'va.id_funcionario')
            ->where('ve.id_funcionario', $idFuncionario)
            ->where('ev.es_traslado', 0)
            ->orderBy('p.fecha_inicio')
            ->orderBy('ev.id_evaluacion')
            ->select(
                'ev.id_evaluacion', 'ev.id_vinc_evaluado', 'ev.estado', 'ev.calificacion_final', 'ev.dias_laborados',
                'p.id_periodo', 'p.anio', 'p.semestre', 'p.sistema', 'p.fecha_inicio', 'p.fecha_fin',
                'fa.nombres as evaluador_nombres', 'fa.apellidos as evaluador_apellidos'
            )
            ->get();

        $ids = $evaluaciones->pluck('id_evaluacion')->all();
        $traslados = $ids ? DB::table('traslado')
            ->where('estado', '!=', 'CANCELADO')
            ->where(fn ($q) => $q->whereIn('id_evaluacion_origen', $ids)->orWhereIn('id_evaluacion_destino', $ids))
            ->get(['id_evaluacion_origen', 'id_evaluacion_destino', 'fecha_traslado', 'estado', 'id_delegacion', 'tipo']) : collect();

        if ($traslados->isEmpty()) {
            return [];
        }

        $reasignadas = DB::table('impedimento_recusacion')
            ->whereIn('id_evaluacion', $ids)
            ->where('estado', 'APROBADO')
            ->pluck('id_evaluacion')
            ->map(fn ($id) => (int) $id)
            ->all();

        $periodos = [];
        foreach ($evaluaciones->groupBy('id_periodo') as $evs) {
            $idsPeriodo = $evs->pluck('id_evaluacion')->map(fn ($id) => (int) $id)->all();
            $enTramos = fn ($t) => in_array((int) $t->id_evaluacion_origen, $idsPeriodo, true) || in_array((int) $t->id_evaluacion_destino, $idsPeriodo, true);
            if (! $traslados->contains($enTramos)) {
                continue;
            }

            $p = $evs->first();
            $tramos = [];
            foreach ($evs as $ev) {
                $entrada = $traslados->first(fn ($t) => (int) $t->id_evaluacion_destino === (int) $ev->id_evaluacion);
                $salida = $traslados->first(fn ($t) => (int) $t->id_evaluacion_origen === (int) $ev->id_evaluacion);

                $tramos[] = [
                    'evaluador' => trim(($ev->evaluador_nombres ?? '') . ' ' . ($ev->evaluador_apellidos ?? '')),
                    'desde' => $entrada ? $entrada->fecha_traslado : $p->fecha_inicio,
                    'hasta' => $salida ? \Carbon\Carbon::parse($salida->fecha_traslado)->subDay()->toDateString() : $p->fecha_fin,
                    'dias' => $ev->dias_laborados,
                    'nota' => evaluacionTieneNota($ev) ? $ev->calificacion_final : null,
                    'motivo' => match (true) {
                        ! $entrada => 'Inicio del periodo',
                        ($entrada->tipo ?? 'CAMBIO') === 'REANUDACION' => 'Regreso de ausencia',
                        ! empty($entrada->id_delegacion) => 'Delegación',
                        default => 'Traslado',
                    },
                    'cambio_programado' => $salida && $salida->estado === 'PROGRAMADO',
                    'reasignada' => in_array((int) $ev->id_evaluacion, $reasignadas, true),
                ];
            }

            $semestre = notaSemestrePorTramos((int) $p->id_vinc_evaluado, (int) $p->anio, (string) $p->sistema, (int) $p->semestre);
            $periodos[] = [
                'titulo' => "{$p->sistema} {$p->anio}-" . ((int) $p->semestre === 1 ? 'A' : 'B'),
                'tramos' => $tramos,
                'nota_semestre' => $semestre['nota'] ?? null,
            ];
        }

        return $periodos;
    }
}

if (!function_exists('tramosDeEvaluaciones')) {
    /**
     * Tramo de cada evaluación cuyo semestre se partió por traslado o
     * delegación larga: número de tramo, total, fechas propias y días. Las
     * evaluaciones de semestres sin cambio de evaluador no aparecen.
     *
     * @param  int[]  $idsEvaluacion
     * @return array<int, array{numero:int,total:int,desde:string,hasta:string,dias:int}>
     */
    function tramosDeEvaluaciones(array $idsEvaluacion): array
    {
        if (empty($idsEvaluacion) || ! Schema::hasColumn('traslado', 'id_evaluacion_origen')) {
            return [];
        }

        $grupos = DB::table('evaluacion')
            ->whereIn('id_evaluacion', $idsEvaluacion)
            ->get(['id_vinc_evaluado', 'id_periodo'])
            ->unique(fn ($g) => $g->id_vinc_evaluado . '-' . $g->id_periodo);

        $resultado = [];
        foreach ($grupos as $grupo) {
            $evs = DB::table('evaluacion as ev')
                ->join('periodo as p', 'p.id_periodo', '=', 'ev.id_periodo')
                ->where('ev.id_vinc_evaluado', $grupo->id_vinc_evaluado)
                ->where('ev.id_periodo', $grupo->id_periodo)
                ->where('ev.es_traslado', 0)
                ->whereIn('ev.tipo_evaluacion', ['SEMESTRE_1', 'SEMESTRE_2', 'PARCIAL'])
                ->orderBy('ev.id_evaluacion')
                ->get(['ev.id_evaluacion', 'ev.dias_laborados', 'p.fecha_inicio', DB::raw('COALESCE(ev.fecha_corte, p.fecha_fin) as fecha_fin')]);

            $ids = $evs->pluck('id_evaluacion')->all();
            $traslados = DB::table('traslado')
                ->where('estado', '!=', 'CANCELADO')
                ->where(fn ($q) => $q->whereIn('id_evaluacion_origen', $ids)->orWhereIn('id_evaluacion_destino', $ids))
                ->get(['id_evaluacion_origen', 'id_evaluacion_destino', 'fecha_traslado', 'tipo']);

            // Una pausa (ausencia del titular) cierra el tramo sin abrir otro:
            // solo cuentan los cambios que parten el semestre.
            if ($traslados->isEmpty()) {
                continue;
            }

            $tramos = [];
            foreach ($evs as $ev) {
                $entrada = $traslados->first(fn ($t) => (int) $t->id_evaluacion_destino === (int) $ev->id_evaluacion);
                $salida = $traslados->first(fn ($t) => (int) $t->id_evaluacion_origen === (int) $ev->id_evaluacion);
                $desde = $entrada ? $entrada->fecha_traslado : $ev->fecha_inicio;
                $hasta = $salida ? \Carbon\Carbon::parse($salida->fecha_traslado)->subDay()->toDateString() : $ev->fecha_fin;

                $tramos[] = [
                    'id' => (int) $ev->id_evaluacion,
                    'desde' => \Carbon\Carbon::parse($desde)->toDateString(),
                    'hasta' => \Carbon\Carbon::parse($hasta)->toDateString(),
                    'dias' => (int) ($ev->dias_laborados ?: \Carbon\Carbon::parse($desde)->diffInDays(\Carbon\Carbon::parse($hasta)) + 1),
                ];
            }

            usort($tramos, fn ($a, $b) => [$a['desde'], $a['id']] <=> [$b['desde'], $b['id']]);
            foreach ($tramos as $i => $tramo) {
                $resultado[$tramo['id']] = [
                    'numero' => $i + 1,
                    'total' => count($tramos),
                    'desde' => $tramo['desde'],
                    'hasta' => $tramo['hasta'],
                    'dias' => $tramo['dias'],
                ];
            }
        }

        return $resultado;
    }
}

if (!function_exists('adjuntarTramosEvaluaciones')) {
    /** Agrega a cada evaluación de la lista su tramo (o null si el semestre no se partió). */
    function adjuntarTramosEvaluaciones($evaluaciones): void
    {
        $tramos = tramosDeEvaluaciones(collect($evaluaciones)->pluck('id_evaluacion')->map(fn ($i) => (int) $i)->all());
        foreach ($evaluaciones as $ev) {
            $ev->tramo = $tramos[(int) $ev->id_evaluacion] ?? null;
        }
    }
}

if (!function_exists('obtenerNotaSemestreConsolidada')) {
    /**
     * S8 - P-03: Consolidación proporcional de evaluaciones parciales y semestrales.
     * Retorna la nota consolidada de un semestre para un evaluado (año, sistema, semestre).
     * S14: sin mínimo de días. Con traslados en dos pasos se usa el promedio
     * ponderado por tramos; con parciales abiertas por TH, el promedio de sus
     * notas ponderado por días (una sola parcial ya es la nota del semestre).
     */
    function obtenerNotaSemestreConsolidada(int $idVincEvaluado, int $anio, string $sistema, int $semestreNumero): ?array
    {
        $porTramos = notaSemestrePorTramos($idVincEvaluado, $anio, $sistema, $semestreNumero);
        if ($porTramos !== null) {
            return $porTramos;
        }

        // 1. Buscar si hay una evaluación semestral ordinaria calificada (no anulada por traslado)
        $evalSem = DB::table('evaluacion as ev')
            ->join('periodo as p', 'p.id_periodo', '=', 'ev.id_periodo')
            ->where('p.anio', $anio)
            ->where('p.sistema', $sistema)
            ->where('p.semestre', $semestreNumero)
            ->where('ev.id_vinc_evaluado', $idVincEvaluado)
            ->whereIn('ev.tipo_evaluacion', ['SEMESTRE_1', 'SEMESTRE_2'])
            ->where('ev.estado', 'CALIFICADA')
            ->where('ev.es_traslado', 0)
            ->first();

        // 2. Evaluaciones parciales calificadas en este semestre. Sin mínimo de
        //    días: la nota del semestre es el promedio de la nota propia de cada
        //    tramo (no su prorrateo) ponderado por sus días; con una sola
        //    parcial, es su propia nota.
        $parciales = DB::table('evaluacion as ev')
            ->join('periodo as p', 'p.id_periodo', '=', 'ev.id_periodo')
            ->where('p.anio', $anio)
            ->where('p.sistema', $sistema)
            ->where('p.semestre', $semestreNumero)
            ->where('ev.id_vinc_evaluado', $idVincEvaluado)
            ->where('ev.tipo_evaluacion', 'PARCIAL')
            ->where('ev.estado', 'CALIFICADA')
            ->select('ev.id_evaluacion', 'p.fecha_inicio', DB::raw('COALESCE(ev.fecha_corte, p.fecha_fin) as fecha_fin'))
            ->get();

        if ($parciales->isNotEmpty()) {
            $sumaPonderada = 0.0;
            $totalDias = 0;
            $detallesParciales = [];
            foreach ($parciales as $p) {
                $calc = calcularNotaEvaluacion((int) $p->id_evaluacion);
                $dias = (int) ($calc['dias_laborados'] ?: (new \DateTime($p->fecha_inicio))->diff(new \DateTime($p->fecha_fin))->days + 1);
                $notaTramo = (float) ($calc['nota_final'] ?? 0);
                $sumaPonderada += $notaTramo * $dias;
                $totalDias += $dias;
                $detallesParciales[] = [
                    'id_evaluacion' => $p->id_evaluacion,
                    'dias_laborados' => $dias,
                    'nota_final' => $notaTramo,
                    'nota_prorrateada' => $calc['nota_prorrateo'] ?? null,
                ];
            }

            return [
                'tipo' => 'PARCIALES_PONDERADAS',
                'id_evaluacion' => $parciales->first()->id_evaluacion,
                'nota' => $totalDias > 0 ? redondearEscala($sumaPonderada / $totalDias) : null,
                'dias_laborados' => $totalDias,
                'parciales' => $detallesParciales,
            ];
        }

        if ($evalSem) {
            $calc = calcularNotaEvaluacion((int) $evalSem->id_evaluacion);
            return [
                'tipo' => 'SEMESTRAL',
                'id_evaluacion' => $evalSem->id_evaluacion,
                'nota' => $calc['nota_definitiva'] ?? null,
                'dias_laborados' => $calc['dias_laborados'] ?? null,
                'parciales' => [],
            ];
        }

        // Fallback por si la evaluación semestral fue marcada por traslado pero es la única calificada
        $evalSemFallback = DB::table('evaluacion as ev')
            ->join('periodo as p', 'p.id_periodo', '=', 'ev.id_periodo')
            ->where('p.anio', $anio)
            ->where('p.sistema', $sistema)
            ->where('p.semestre', $semestreNumero)
            ->where('ev.id_vinc_evaluado', $idVincEvaluado)
            ->whereIn('ev.tipo_evaluacion', ['SEMESTRE_1', 'SEMESTRE_2'])
            ->where('ev.estado', 'CALIFICADA')
            ->first();

        if ($evalSemFallback) {
            $calc = calcularNotaEvaluacion((int) $evalSemFallback->id_evaluacion);
            return [
                'tipo' => 'SEMESTRAL',
                'id_evaluacion' => $evalSemFallback->id_evaluacion,
                'nota' => $calc['nota_definitiva'] ?? null,
                'dias_laborados' => $calc['dias_laborados'] ?? null,
                'parciales' => [],
            ];
        }

        // Contingencia: nota final cargada desde Excel; solo cuenta si el flujo normal no la calificó.
        if (Schema::hasTable('nota_semestre_importada')) {
            $importada = DB::table('nota_semestre_importada')
                ->where(['id_vinculacion' => $idVincEvaluado, 'anio' => $anio, 'semestre' => $semestreNumero, 'sistema' => $sistema])
                ->first(['nota', 'fecha_calificacion', 'id_lote']);
            if ($importada) {
                return [
                    'tipo' => 'IMPORTADA',
                    'id_evaluacion' => null,
                    'nota' => (float) $importada->nota,
                    'dias_laborados' => null,
                    'parciales' => [],
                    'id_lote' => (int) $importada->id_lote,
                    'fecha_calificacion' => $importada->fecha_calificacion,
                ];
            }
        }

        return null;
    }
}

if (!function_exists('notaSemestreParaMatriz')) {
    /**
     * Nota de un semestre para la matriz de calificaciones de Talento Humano. Busca en
     * todas las vinculaciones de la persona (pudo cambiar de cargo o de sistema). Si el
     * semestre se partió por tramos y aún no están todos calificados, devuelve la nota
     * provisional de los tramos ya calificados (ponderada por días) para que las
     * calificaciones realizadas no desaparezcan de la matriz.
     *
     * @param  array<int, array{id:int, sistema:string}>  $vinculaciones
     * @return array{nota:float, provisional:bool, tramos_calificados:int, tramos_total:int, id_evaluacion:int|null}|null
     */
    function notaSemestreParaMatriz(array $vinculaciones, int $anio, int $semestre): ?array
    {
        $provisional = null;

        foreach ($vinculaciones as $vinc) {
            $r = obtenerNotaSemestreConsolidada((int) $vinc['id'], $anio, (string) $vinc['sistema'], $semestre);
            if (! $r) {
                continue;
            }

            if ($r['nota'] !== null) {
                return [
                    'nota' => (float) $r['nota'], 'provisional' => false,
                    'tramos_calificados' => count($r['parciales'] ?? []), 'tramos_total' => count($r['parciales'] ?? []),
                    'id_evaluacion' => $r['id_evaluacion'] ?? null,
                ];
            }

            $tramos = collect($r['parciales'] ?? []);
            $calificados = $tramos->filter(fn ($t) => $t['nota_final'] !== null && (float) $t['nota_final'] > 0);
            if ($calificados->isNotEmpty() && ! $provisional) {
                $dias = $calificados->sum(fn ($t) => max(1, (int) $t['dias_laborados']));
                $suma = $calificados->sum(fn ($t) => (float) $t['nota_final'] * max(1, (int) $t['dias_laborados']));
                $provisional = [
                    'nota' => redondearEscala($suma / $dias), 'provisional' => true,
                    'tramos_calificados' => $calificados->count(), 'tramos_total' => $tramos->count(),
                    'id_evaluacion' => $calificados->first()['id_evaluacion'] ?? ($r['id_evaluacion'] ?? null),
                ];
            }
        }

        return $provisional;
    }
}

if (!function_exists('informeAnualDisponible')) {
    /**
     * Indica si el informe anual está disponible para una evaluación.
     *
     * El consolidado anual es el promedio de los dos semestres, así que solo
     * tiene sentido una vez cerrado el segundo semestre: la opción anual nunca
     * se ofrece en el semestre 1, porque allí no existe todavía el promedio.
     *
     * Se exige que el semestre 2 tenga nota consolidada. La del semestre 1 es
     * opcional porque, cuando el funcionario ingresó en el semestre B, la nota
     * de ese semestre rige como definitiva anual (caso que el propio informe
     * explica al pie).
     */
    function informeAnualDisponible(int $idEvaluacion): bool
    {
        $evaluacion = DB::table('evaluacion as ev')
            ->join('periodo as p', 'p.id_periodo', '=', 'ev.id_periodo')
            ->where('ev.id_evaluacion', $idEvaluacion)
            ->select('ev.id_vinc_evaluado', 'p.anio', 'p.sistema', 'p.semestre')
            ->first();

        if (!$evaluacion || (int) $evaluacion->semestre !== 2) {
            return false;
        }

        $sem2 = obtenerNotaSemestreConsolidada((int)$evaluacion->id_vinc_evaluado, (int)$evaluacion->anio, (string)$evaluacion->sistema, 2);

        return $sem2 !== null && $sem2['nota'] !== null;
    }
}

if (!function_exists('puedeDescargarInforme')) {
    /**
     * Quién puede descargar los informes en PDF de una evaluación.
     *
     * Además del evaluado (que siempre puede ver los suyos), el evaluador a
     * cargo de esa evaluación puede consultar los informes de las personas que
     * evalúa, y el administrador puede consultar los de cualquiera.
     */
    function puedeDescargarInforme(int $idEvaluacion): bool
    {
        $auth = session('usuario_autenticado');
        if (!$auth || empty($auth['id_funcionario'])) {
            return false;
        }

        if (($auth['rol_activo'] ?? null) === 'admin') {
            return true;
        }

        $idFuncionario = (int) $auth['id_funcionario'];

        return DB::table('evaluacion as ev')
            ->join('vinculacion as ve', 've.id_vinculacion', '=', 'ev.id_vinc_evaluado')
            ->join('vinculacion as va', 'va.id_vinculacion', '=', 'ev.id_vinc_evaluador')
            ->where('ev.id_evaluacion', $idEvaluacion)
            ->where(function ($q) use ($idFuncionario) {
                $q->where('ve.id_funcionario', $idFuncionario)
                    ->orWhere('va.id_funcionario', $idFuncionario);
            })
            ->exists();
    }
}


if (!function_exists('puedeVerBitacora')) {
    /**
     * S14 - Quién consulta la bitácora de una evaluación: Talento Humano, el
     * evaluado, el evaluador actual y los evaluadores que la tuvieron a cargo
     * (el titular durante una delegación o quien actuó sobre ella).
     */
    function puedeVerBitacora(object $evaluacion): bool
    {
        $auth = session('usuario_autenticado');
        if (! $auth) {
            return false;
        }
        if (($auth['rol_activo'] ?? null) === 'admin' || puedeDescargarInforme((int) $evaluacion->id_evaluacion)) {
            return true;
        }

        $esTitularDelegado = ! empty($evaluacion->id_vinc_suplente) && DB::table('vinculacion')
            ->where('id_vinculacion', $evaluacion->id_vinc_suplente)
            ->where('id_funcionario', $auth['id_funcionario'] ?? 0)
            ->exists();

        return $esTitularDelegado || DB::table('evaluacion_evento')
            ->where('id_evaluacion', $evaluacion->id_evaluacion)
            ->where('id_usuario_actor', $auth['id_usuario'] ?? 0)
            ->exists();
    }
}

// --- GET: Bitácora de una evaluación (S14, regla 11) ---
Route::get('/evaluaciones/{id}/bitacora', function (int $id) {
    abort_unless(session()->has('usuario_autenticado'), 403);

    $evaluacion = DB::table('evaluacion')->where('id_evaluacion', $id)->first();
    abort_unless($evaluacion, 404);
    abort_unless(Schema::hasTable('evaluacion_evento') && puedeVerBitacora($evaluacion), 403);

    $eventos = DB::table('evaluacion_evento as e')
        ->leftJoin('funcionario as f', 'f.id_usuario', '=', 'e.id_usuario_actor')
        ->leftJoin('usuario as u', 'u.id_usuario', '=', 'e.id_usuario_actor')
        ->where('e.id_evaluacion', $id)
        ->orderBy('e.created_at')
        ->orderBy('e.id_evento')
        ->get([
            'e.id_evento', 'e.tipo_evento', 'e.rol_actor', 'e.estado_anterior', 'e.estado_nuevo', 'e.datos', 'e.created_at',
            DB::raw("TRIM(CONCAT(COALESCE(f.nombres, ''), ' ', COALESCE(f.apellidos, ''))) as actor_nombre"),
            'u.username as actor_usuario',
        ])
        ->map(function ($e) {
            $e->datos = $e->datos ? json_decode($e->datos, true) : null;

            // El origen de compromisos copiados (evaluación y funcionario
            // reemplazado) solo lo ve Talento Humano.
            if (is_array($e->datos) && session('usuario_autenticado.rol_activo') !== 'admin') {
                unset($e->datos['id_evaluacion_origen'], $e->datos['id_vinc_funcionario_origen']);
            }

            return $e;
        });

    // Nombres de las vinculaciones que aparecen en los datos (evaluadores, receptores).
    $idsVinc = $eventos->flatMap(fn ($e) => collect($e->datos ?? [])
        ->filter(fn ($v, $k) => str_starts_with((string) $k, 'id_vinc_') && is_numeric($v))
        ->values())
        ->map(fn ($v) => (int) $v)
        ->unique();

    return response()->json([
        'eventos' => $eventos,
        'vinculaciones' => $idsVinc->mapWithKeys(fn ($idVinc) => [$idVinc => nombreFuncionarioVinc($idVinc)]),
    ]);
})->name('evaluaciones.bitacora');

// --- GET: Vista previa del cálculo de nota (sin guardar) ---
Route::get('/evaluaciones/{id}/calculo', function (int $id) {
    abort_unless(session()->has('usuario_autenticado'), 403);

    $evaluacion = DB::table('evaluacion')->where('id_evaluacion', $id)->first();
    abort_unless($evaluacion, 404);

    $auth     = session('usuario_autenticado');
    $rolActivo = $auth['rol_activo'] ?? null;

    if ($rolActivo !== 'admin') {
        $puedeVer = DB::table('vinculacion')
            ->whereIn('id_vinculacion', [$evaluacion->id_vinc_evaluado, $evaluacion->id_vinc_evaluador])
            ->where('id_funcionario', $auth['id_funcionario'] ?? null)
            ->exists();
        abort_unless($puedeVer, 403, mensajeSinAccesoEvaluacion($evaluacion ?? null));
    }

    // El evaluado ve su nota cuando el evaluador la confirma, no el cálculo parcial.
    if ($rolActivo === 'evaluado' && $evaluacion->estado === 'EN_PROCESO') {
        abort(403, 'La nota se publica cuando el evaluador la confirma.');
    }

    $calculo = calcularNotaEvaluacion($id);
    $calculo['informe_anual_disponible'] = informeAnualDisponible($id);

    return response()->json($calculo);
})->name('evaluaciones.calculo');


// --- POST: Guardar calificación de compromisos (evaluador) ---
Route::post('/evaluaciones/{id}/calificar-compromisos', function (Request $request, int $id) {
    abort_unless(session('usuario_autenticado.rol_activo') === 'evaluador', 403);

    $evaluacion = DB::table('evaluacion')->where('id_evaluacion', $id)->first();
    abort_unless($evaluacion, 404);
    abort_unless($evaluacion->concertacion_firmada, 403, 'La concertación debe estar firmada antes de calificar.');
    abort_if($evaluacion->estado === 'CALIFICADA', 422, 'Esta evaluación ya fue calificada y calculada; las notas quedaron congeladas y no se pueden modificar.');
    abort_if((int) $evaluacion->fase_actual < 4, 422, 'No puedes calificar mientras la fase esté en ' . $evaluacion->fase_actual . '. El evaluado debe confirmar sus evidencias para habilitar la calificación.');

    $evidenciasPendientes = DB::table('evidencia')
        ->where('id_evaluacion', $id)
        ->where('estado_aprobacion', 'PENDIENTE')
        ->count();
    abort_if($evidenciasPendientes > 0, 422, 'Debes aprobar o rechazar todas las evidencias antes de guardar calificaciones. Quedan ' . $evidenciasPendientes . ' evidencia(s) por revisar.');

    $auth = session('usuario_autenticado');
    $puedeEditar = DB::table('vinculacion')
        ->where('id_vinculacion', $evaluacion->id_vinc_evaluador)
        ->where('id_funcionario', $auth['id_funcionario'] ?? null)
        ->exists();
    abort_unless($puedeEditar, 403, mensajeSinAccesoEvaluacion($evaluacion ?? null));
    abort_if($mensajePlazo = mensajePlazoCalificacionVencido($evaluacion), 422, $mensajePlazo);
    abort_if($evaluacion->es_traslado, 422, 'Esta evaluación quedó bloqueada por traslado y solo se puede consultar.');
    abort_if(evaluacionBloqueadaPorImpedimento($evaluacion->id_evaluacion), 422, 'Esta evaluación está bloqueada por un impedimento o recusación pendiente.');

    $data = $request->validate([
        'compromisos' => ['required', 'array'],
        'compromisos.*.id_compromiso'          => ['required', 'integer'],
        'compromisos.*.calificacion_sem1'      => ['nullable', 'numeric', 'min:1', 'max:5', 'decimal:0,1'],
        'compromisos.*.calificacion_sem2'      => ['nullable', 'numeric', 'min:1', 'max:5', 'decimal:0,1'],
        'compromisos.*.calificacion_definitiva'=> ['nullable', 'numeric', 'min:1', 'max:5', 'decimal:0,1'],
    ]);

    $cambiosNota = [];
    foreach ($data['compromisos'] as $item) {
        $comp = DB::table('compromiso')
            ->where('id_compromiso', $item['id_compromiso'])
            ->where('id_evaluacion', $id)
            ->first();

        if (!$comp) continue;

        $update = [];
        if (array_key_exists('calificacion_sem1', $item)) {
            $update['calificacion_sem1'] = $item['calificacion_sem1'];
        }
        if (array_key_exists('calificacion_sem2', $item)) {
            $update['calificacion_sem2'] = $item['calificacion_sem2'];
        }
        if (array_key_exists('calificacion_definitiva', $item)) {
            $update['calificacion_definitiva'] = $item['calificacion_definitiva'];
        }

        if (!empty($update)) {
            DB::table('compromiso')
                ->where('id_compromiso', $item['id_compromiso'])
                ->update($update);

            foreach ($update as $campo => $valor) {
                if ((string) $comp->{$campo} !== (string) $valor) {
                    $cambiosNota[] = ['id_compromiso' => (int) $comp->id_compromiso, 'campo' => $campo, 'antes' => $comp->{$campo}, 'despues' => $valor];
                }
            }
        }
    }

    if (!empty($cambiosNota)) {
        registrarEventoEvaluacion($id, 'CALIFICACION_COMPROMISOS', ['cambios' => $cambiosNota]);
    }

    return response()->json(['success' => true, 'message' => 'Calificaciones de compromisos guardadas.']);
})->name('evaluaciones.calificar-compromisos');


// --- POST: Guardar calificación de competencias (evaluador) ---
Route::post('/evaluaciones/{id}/calificar-competencias', function (Request $request, int $id) {
    abort_unless(session('usuario_autenticado.rol_activo') === 'evaluador', 403);

    $evaluacion = DB::table('evaluacion')->where('id_evaluacion', $id)->first();
    abort_unless($evaluacion, 404);
    abort_unless($evaluacion->concertacion_firmada, 403, 'La concertación debe estar firmada antes de calificar.');
    abort_if($evaluacion->estado === 'CALIFICADA', 422, 'Esta evaluación ya fue calificada y calculada; las notas quedaron congeladas y no se pueden modificar.');
    abort_if((int) $evaluacion->fase_actual < 4, 422, 'No puedes calificar mientras la fase esté en ' . $evaluacion->fase_actual . '. El evaluado debe confirmar sus evidencias para habilitar la calificación.');

    $evidenciasPendientes = DB::table('evidencia')
        ->where('id_evaluacion', $id)
        ->where('estado_aprobacion', 'PENDIENTE')
        ->count();
    abort_if($evidenciasPendientes > 0, 422, 'Debes aprobar o rechazar todas las evidencias antes de guardar calificaciones. Quedan ' . $evidenciasPendientes . ' evidencia(s) por revisar.');

    $auth = session('usuario_autenticado');
    $puedeEditar = DB::table('vinculacion')
        ->where('id_vinculacion', $evaluacion->id_vinc_evaluador)
        ->where('id_funcionario', $auth['id_funcionario'] ?? null)
        ->exists();
    abort_unless($puedeEditar, 403, mensajeSinAccesoEvaluacion($evaluacion ?? null));
    abort_if($mensajePlazo = mensajePlazoCalificacionVencido($evaluacion), 422, $mensajePlazo);
    abort_if($evaluacion->es_traslado, 422, 'Esta evaluación quedó bloqueada por traslado y solo se puede consultar.');
    abort_if(evaluacionBloqueadaPorImpedimento($evaluacion->id_evaluacion), 422, 'Esta evaluación está bloqueada por un impedimento o recusación pendiente.');

    $data = $request->validate([
        'competencias'   => ['required', 'array'],
        'competencias.*.id_competencia'         => ['required', 'integer', 'exists:competencia_catalogo,id_competencia'],
        'competencias.*.calificacion_definitiva'=> ['nullable', 'numeric', 'min:1', 'max:5', 'decimal:0,1'],
        'competencias.*.calificacion_sem1'      => ['nullable', 'numeric', 'min:1', 'max:5', 'decimal:0,1'],
        'competencias.*.calificacion_sem2'      => ['nullable', 'numeric', 'min:1', 'max:5', 'decimal:0,1'],
    ]);

    $cambiosNota = [];
    foreach ($data['competencias'] as $item) {
        $existing = DB::table('competencia_evaluada')
            ->where('id_evaluacion', $id)
            ->where('id_competencia', $item['id_competencia'])
            ->first();

        $fields = [];
        if (array_key_exists('calificacion_sem1', $item)) {
            $fields['calificacion_sem1'] = $item['calificacion_sem1'];
        }
        if (array_key_exists('calificacion_sem2', $item)) {
            $fields['calificacion_sem2'] = $item['calificacion_sem2'];
        }
        if (array_key_exists('calificacion_definitiva', $item)) {
            $fields['calificacion_definitiva'] = $item['calificacion_definitiva'];
        }

        if ($existing) {
            DB::table('competencia_evaluada')
                ->where('id_comp_eval', $existing->id_comp_eval)
                ->update($fields);
        } else {
            DB::table('competencia_evaluada')->insert(array_merge($fields, [
                'id_evaluacion'      => $id,
                'id_competencia'     => $item['id_competencia'],
            ]));
        }

        foreach ($fields as $campo => $valor) {
            $anterior = $existing->{$campo} ?? null;
            if ((string) $anterior !== (string) $valor) {
                $cambiosNota[] = ['id_competencia' => (int) $item['id_competencia'], 'campo' => $campo, 'antes' => $anterior, 'despues' => $valor];
            }
        }
    }

    if (!empty($cambiosNota)) {
        registrarEventoEvaluacion($id, 'CALIFICACION_COMPETENCIAS', ['cambios' => $cambiosNota]);
    }

    return response()->json(['success' => true, 'message' => 'Competencias guardadas.']);
})->name('evaluaciones.calificar-competencias');


// --- POST: Ejecutar motor de cálculo y guardar nota final (evaluador/admin) ---
Route::post('/evaluaciones/{id}/calcular-final', function (Request $request, int $id) {
    $rolActivo = session('usuario_autenticado.rol_activo');
    abort_unless(in_array($rolActivo, ['evaluador', 'admin']), 403);

    $evaluacion = DB::table('evaluacion')->where('id_evaluacion', $id)->first();
    abort_unless($evaluacion, 404);
    abort_if($evaluacion->es_traslado, 422, 'Esta evaluación quedó bloqueada por traslado y solo se puede consultar.');
    abort_if(evaluacionBloqueadaPorImpedimento($evaluacion->id_evaluacion), 422, 'Esta evaluación está bloqueada por un impedimento o recusación pendiente.');

    // Solo admin puede forzar el cálculo; evaluador solo puede calificar sus propias
    if ($rolActivo === 'evaluador') {
        $auth = session('usuario_autenticado');
        $puedeEditar = DB::table('vinculacion')
            ->where('id_vinculacion', $evaluacion->id_vinc_evaluador)
            ->where('id_funcionario', $auth['id_funcionario'] ?? null)
            ->exists();
        abort_unless($puedeEditar, 403, mensajeSinAccesoEvaluacion($evaluacion ?? null));
    }

    // Solo el admin puede forzar el cálculo pasando por encima de estas dos validaciones
    // (evaluación ya calificada, o calificaciones incompletas). El evaluador no puede.
    if ($rolActivo === 'evaluador') {
        abort_if($evaluacion->estado === 'CALIFICADA', 422, 'Esta evaluación ya fue calificada y calculada; no se puede volver a calcular.');
        abort_if($mensajePlazo = mensajePlazoCalificacionVencido($evaluacion), 422, $mensajePlazo);
    }

    if ($rolActivo === 'evaluador') {
        $evidenciasPendientes = DB::table('evidencia')
            ->where('id_evaluacion', $id)
            ->where('estado_aprobacion', 'PENDIENTE')
            ->count();
        abort_if($evidenciasPendientes > 0, 422, 'Debes aprobar o rechazar todas las evidencias antes de calcular la nota final. Quedan ' . $evidenciasPendientes . ' evidencia(s) por revisar.');
    }

    $calculo = calcularNotaEvaluacion($id);

    if (isset($calculo['error'])) {
        return response()->json(['error' => $calculo['error']], 422);
    }

    if ($rolActivo === 'evaluador' && !($calculo['calificacion_completa'] ?? false)) {
        return response()->json([
            'error' => mensajeFaltantesCalificacion($calculo['pendientes'] ?? []),
            'pendientes' => $calculo['pendientes'],
        ], 422);
    }

    // Guardar en la base de datos
    DB::table('evaluacion')->where('id_evaluacion', $id)->update([
        'nota_compromisos'    => $calculo['nota_compromisos_raw'],
        'nota_competencias'   => round(($calculo['nota_comp_comun_raw'] + $calculo['nota_comp_nivel_raw']) / 2, 4),
        'nota_ejes_misionales'=> $calculo['subtotal_ejes_total'] ?? 0,
        'calificacion_final'  => $calculo['nota_definitiva'],
        'calificacion_parcial'=> $calculo['nota_prorrateo'],
        'categoria_final'     => $calculo['categoria'],
        'estado'              => 'CALIFICADA',
        'fase_actual'         => 5,
    ]);

    registrarEventoEvaluacion($id, 'EVALUACION_CALIFICADA', [
        'nota_final' => $calculo['nota_final'],
        'nota_definitiva' => $calculo['nota_definitiva'],
        'categoria' => $calculo['categoria'],
        'dias_laborados' => $calculo['dias_laborados'],
        'fase' => ['antes' => (int) $evaluacion->fase_actual, 'despues' => 5],
    ], $evaluacion->estado, 'CALIFICADA');

    notificarVinculacion(
        (int) $evaluacion->id_vinc_evaluado,
        'NOTA_CALIFICADA',
        'Tu evaluación fue calificada',
        'Revisa y descarga el documento de calificación. Si consideras interponer un recurso debidamente sustentado, hazlo desde la pestaña Recursos dentro del plazo establecido.',
        'evaluaciones'
    );

    return response()->json([
        'success' => true,
        'calculo' => $calculo,
        'message' => 'Nota final calculada y guardada correctamente.',
    ]);
})->name('evaluaciones.calcular-final');


// --- GET: Listado de competencias calificadas de una evaluación ---
Route::get('/evaluaciones/{id}/competencias', function (int $id) {
    abort_unless(session()->has('usuario_autenticado'), 403);

    $evaluacion = DB::table('evaluacion')->where('id_evaluacion', $id)->first();
    abort_unless($evaluacion, 404);

    $auth = session('usuario_autenticado');
    $rolActivo = $auth['rol_activo'] ?? null;

    if ($rolActivo !== 'admin') {
        $puedeVer = DB::table('vinculacion')
            ->whereIn('id_vinculacion', [$evaluacion->id_vinc_evaluado, $evaluacion->id_vinc_evaluador])
            ->where('id_funcionario', $auth['id_funcionario'] ?? null)
            ->exists();
        abort_unless($puedeVer, 403, mensajeSinAccesoEvaluacion($evaluacion ?? null));
    }

    $competencias = DB::table('competencia_evaluada as ce')
        ->join('competencia_catalogo as cc', 'cc.id_competencia', '=', 'ce.id_competencia')
        ->where('ce.id_evaluacion', $id)
        ->orderBy('cc.tipo')
        ->orderBy('cc.orden')
        ->get([
            'ce.id_comp_eval',
            'ce.id_competencia',
            'cc.nombre as nombre_competencia',
            'cc.tipo',
            'ce.calificacion_sem1',
            'ce.calificacion_sem2',
            'ce.calificacion_definitiva',
        ]);

    return response()->json(['competencias' => $competencias]);
})->name('evaluaciones.competencias');


// --- GET: Catálogo de competencias por sistema y nivel jerárquico ---
Route::get('/catalogo/competencias', function (Request $request) {
    abort_unless(session()->has('usuario_autenticado'), 403);

    // La escala sale de la configuración institucional en PHP, no del JSON del
    // catálogo, para que exista una sola fuente de verdad.
    $escala = escalaCalificacionCatalogo();

    // Filtrar por sistema y nivel si se pasan como query params
    $sistema = strtoupper($request->query('sistema', ''));
    $nivel   = strtoupper($request->query('nivel', ''));

    if (! in_array($sistema, ['RENDIMIENTO_LABORAL', 'ACUERDO_GESTION'])) {
        return response()->json(['error' => 'Sistema inválido.'], 404);
    }

    $comun = DB::table('competencia_catalogo')
        ->where('sistema', $sistema)
        ->where('activo', 1)
        ->where('tipo', 'COMUN')
        ->orderBy('orden')
        ->get(['id_competencia', 'nombre', 'afirmacion']);

    if ($nivel) {
        $nivelRows = DB::table('competencia_catalogo')
            ->where('sistema', $sistema)
            ->where('activo', 1)
            ->where('tipo', 'NIVEL_JERARQUICO')
            ->where('nivel_jerarquico', $nivel)
            ->orderBy('orden')
            ->get(['id_competencia', 'nombre', 'afirmacion']);

        return response()->json([
            'sistema' => $sistema,
            'nivel'   => $nivel,
            'comun'   => $comun,
            'nivel_jerarquico' => $nivelRows,
            'escala'  => $escala,
        ]);
    }

    $nivelGrouped = DB::table('competencia_catalogo')
        ->where('sistema', $sistema)
        ->where('activo', 1)
        ->where('tipo', 'NIVEL_JERARQUICO')
        ->orderBy('nivel_jerarquico')
        ->orderBy('orden')
        ->get(['id_competencia', 'nivel_jerarquico', 'nombre', 'afirmacion'])
        ->groupBy('nivel_jerarquico');

    return response()->json([
        'sistema' => $sistema,
        'data'    => ['COMUN' => $comun, 'NIVEL_JERARQUICO' => $nivelGrouped],
        'escala'  => $escala,
    ]);
})->name('catalogo.competencias');


// --- POST: Calificar ejes misionales (evaluador AG con aplica_eje_misional) ---
Route::post('/evaluaciones/{id}/calificar-ejes', function (Request $request, int $id) {
    abort_unless(session('usuario_autenticado.rol_activo') === 'evaluador', 403);

    $evaluacion = DB::table('evaluacion')->where('id_evaluacion', $id)->first();
    abort_unless($evaluacion, 404);
    abort_unless($evaluacion->concertacion_firmada, 403, 'La concertación debe estar firmada antes de calificar ejes misionales.');
    abort_if($evaluacion->estado === 'CALIFICADA', 422, 'Esta evaluación ya fue calificada y calculada; las notas quedaron congeladas y no se pueden modificar.');
    abort_if((int) $evaluacion->fase_actual < 4, 422, 'No puedes calificar mientras la fase esté en ' . $evaluacion->fase_actual . '. El evaluado debe confirmar sus evidencias para habilitar la calificación.');

    $evidenciasPendientes = DB::table('evidencia')
        ->where('id_evaluacion', $id)
        ->where('estado_aprobacion', 'PENDIENTE')
        ->count();
    abort_if($evidenciasPendientes > 0, 422, 'Debes aprobar o rechazar todas las evidencias antes de guardar calificaciones. Quedan ' . $evidenciasPendientes . ' evidencia(s) por revisar.');

    $auth = session('usuario_autenticado');
    $puedeEditar = DB::table('vinculacion')
        ->where('id_vinculacion', $evaluacion->id_vinc_evaluador)
        ->where('id_funcionario', $auth['id_funcionario'] ?? null)
        ->exists();
    abort_unless($puedeEditar, 403, mensajeSinAccesoEvaluacion($evaluacion ?? null));
    abort_if($mensajePlazo = mensajePlazoCalificacionVencido($evaluacion), 422, $mensajePlazo);
    abort_if($evaluacion->es_traslado, 422, 'Esta evaluación quedó bloqueada por traslado y solo se puede consultar.');
    abort_if(evaluacionBloqueadaPorImpedimento($evaluacion->id_evaluacion), 422, 'Esta evaluación está bloqueada por un impedimento o recusación pendiente.');

    // Verificar que el evaluado tiene aplica_eje_misional = 1
    $vinculacionEvaluado = DB::table('vinculacion')
        ->where('id_vinculacion', $evaluacion->id_vinc_evaluado)
        ->first();
    abort_unless($vinculacionEvaluado && $vinculacionEvaluado->aplica_eje_misional, 403, 'Este evaluado no tiene ejes misionales habilitados.');

    $data = $request->validate([
        'ejes' => ['required', 'array'],
        'ejes.*.tipo_eje'    => ['required', 'in:DOCENCIA,INVESTIGACION,PROYECCION_SOCIAL'],
        'ejes.*.calificacion'=> ['required', 'numeric', 'min:1', 'max:5', 'decimal:0,1'],
        'ejes.*.observacion' => ['nullable', 'string', 'max:500'],
    ]);

    $ejesAntes = DB::table('eje_misional_calificacion')->where('id_evaluacion', $id)->pluck('calificacion', 'eje');
    $cambiosNota = [];
    foreach ($data['ejes'] as $eje) {
        if ((string) ($ejesAntes[$eje['tipo_eje']] ?? '') !== (string) $eje['calificacion']) {
            $cambiosNota[] = ['eje' => $eje['tipo_eje'], 'antes' => $ejesAntes[$eje['tipo_eje']] ?? null, 'despues' => $eje['calificacion']];
        }
        DB::table('eje_misional_calificacion')->updateOrInsert(
            ['id_evaluacion' => $id, 'eje' => $eje['tipo_eje']],
            [
                'calificacion' => $eje['calificacion'],
                'observaciones'=> $eje['observacion'] ?? null,
                'id_vinc_ingresador' => $evaluacion->id_vinc_evaluador,
                'id_usuario_ingresador' => $auth['id_usuario'] ?? null,
                'origen' => 'EVALUADOR',
            ]
        );
    }

    if ($cambiosNota) {
        registrarEventoEvaluacion($id, 'CALIFICACION_EJES', ['cambios' => $cambiosNota]);
    }

    return response()->json(['success' => true, 'message' => 'Ejes misionales calificados correctamente.']);
})->name('evaluaciones.calificar-ejes');


// ============================================================================
// S12 — NOTIFICACIÓN DE LA CALIFICACIÓN (firma de trazabilidad, sin renuencia)
// ============================================================================

/**
 * Registro de la firma de notificación de la calificación de una evaluación.
 * Devuelve la fila {id_firma, fecha_firma} o null si el evaluado aún no firma.
 */
if (!function_exists('getNotificacionCalificacion')) {
    function getNotificacionCalificacion(int $idEvaluacion) {
        return DB::table('firma')
            ->where('id_evaluacion', $idEvaluacion)
            ->where('tipo_firma', 'NOTIFICACION_EVALUADO')
            ->first();
    }
}

/**
 * Enlace donde el evaluado almacenó el PDF de la notificación ya firmada en
 * original y radicada en Talento Humano. Un único enlace por evaluación.
 * Devuelve la fila {url, descripcion, fecha_inclusion} o null si no cargó nada.
 */
if (!function_exists('getDocumentoNotificacion')) {
    function getDocumentoNotificacion(int $idEvaluacion, string $tipo = 'SEMESTRAL') {
        if (! Schema::hasTable('notificacion_documento')) {
            return null;
        }

        $query = DB::table('notificacion_documento')
            ->where('id_evaluacion', $idEvaluacion);

        if (Schema::hasColumn('notificacion_documento', 'tipo_documento')) {
            if ($tipo === 'SEMESTRAL') {
                $query->where(function ($q) {
                    $q->where('tipo_documento', 'SEMESTRAL')->orWhereNull('tipo_documento');
                });
            } else {
                $query->where('tipo_documento', $tipo);
            }
        }

        return $query->first();
    }
}

/**
 * ¿El evaluado ya firmó la notificación de la calificación? La firma es la
 * constancia de que fue notificado, esté o no de acuerdo con la nota. No hay
 * renuencia: si no está de acuerdo, radica un recurso de reposición o apelación.
 */
if (!function_exists('notificacionCalificacionFirmada')) {
    function notificacionCalificacionFirmada(int $idEvaluacion): bool {
        return getNotificacionCalificacion($idEvaluacion) !== null;
    }
}

/**
 * Mensaje de bloqueo común para recursos y plan de mejoramiento cuando falta la
 * firma de notificación de la calificación.
 */
if (!function_exists('mensajeNotificacionPendiente')) {
    function mensajeNotificacionPendiente(): string {
        return 'Primero debes firmar la notificación de la calificación para dejar constancia de que fuiste notificado.';
    }
}

// ============================================================================
// S6 — RECURSOS EN LÍNEA (Reposición / Apelación) y
//      PLAN DE MEJORAMIENTO CONDICIONADO
// ============================================================================

/**
 * Devuelve los recursos de una evaluación con nombres de receptor/solicitante.
 */
if (!function_exists('adjuntarEvidenciasRecursos')) {
    function adjuntarEvidenciasRecursos($recursos) {
        $ids = collect($recursos)
            ->pluck('id_recurso')
            ->map(fn ($i) => (int) $i)
            ->filter()
            ->all();

        $evidencias = $ids
            ? DB::table('recurso_evidencia')
                ->whereIn('id_recurso', $ids)
                ->orderBy('id_recurso_evidencia')
                ->get()
                ->groupBy('id_recurso')
            : collect();

        foreach ($recursos as $r) {
            $r->evidencias = $evidencias[(int) $r->id_recurso] ?? [];
        }

        return $recursos;
    }
}

if (!function_exists('getRecursosEvaluacion')) {
    function getRecursosEvaluacion(int $idEvaluacion) {
        return adjuntarEvidenciasRecursos(
            DB::table('recurso as r')
                ->leftJoin('vinculacion as vrec', 'vrec.id_vinculacion', '=', 'r.id_vinc_receptor')
                ->leftJoin('funcionario as frec', 'frec.id_funcionario', '=', 'vrec.id_funcionario')
                ->where('r.id_evaluacion', $idEvaluacion)
                ->select(
                    'r.*',
                    'frec.nombres as receptor_nombres',
                    'frec.apellidos as receptor_apellidos'
                )
                ->orderByDesc('r.id_recurso')
                ->get()
        );
    }
}

/**
 * Evaluación con el sistema del periodo (necesario para evaluar el plan de mejoramiento).
 */
if (!function_exists('getEvaluacionConSistema')) {
    function getEvaluacionConSistema(int $idEvaluacion) {
        return DB::table('evaluacion as ev')
            ->join('periodo as p', 'p.id_periodo', '=', 'ev.id_periodo')
            ->where('ev.id_evaluacion', $idEvaluacion)
            ->select('ev.*', 'p.sistema')
            ->first();
    }
}

if (!function_exists('mensajeSinAccesoEvaluacion')) {
/**
 * Explica por qué alguien ya no puede ver o editar una evaluación: si se la
 * reasignaron por un impedimento o recusación resuelta, o por un cambio de
 * evaluador, lo dice; si no, un mensaje general. Evita un 403 sin explicación.
 */
function mensajeSinAccesoEvaluacion($evaluacion = null): string {
    $general = 'No tienes acceso a esta evaluación.';
    if (! is_object($evaluacion) || ! Schema::hasTable('evaluacion_evento')) {
        return $general;
    }

    $idFuncionario = session('usuario_autenticado.id_funcionario');
    $misVinculaciones = $idFuncionario
        ? DB::table('vinculacion')->where('id_funcionario', $idFuncionario)->pluck('id_vinculacion')->map(fn ($v) => (string) $v)->all()
        : [];
    if (! $misVinculaciones) {
        return $general;
    }

    $marcas = implode(',', array_fill(0, count($misVinculaciones), '?'));
    $eventos = fn (string $tipo) => DB::table('evaluacion_evento')
        ->where('id_evaluacion', $evaluacion->id_evaluacion)
        ->where('tipo_evento', $tipo)
        ->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(datos, '$.id_vinc_evaluador_anterior')) IN ({$marcas})", $misVinculaciones)
        ->exists();

    if ($eventos('IMPEDIMENTO_RESUELTO')) {
        return 'Esta evaluación fue reasignada por Talento Humano a otro evaluador por un impedimento o recusación resuelta; ya no está a tu cargo.';
    }
    if ($eventos('CAMBIO_EVALUADOR')) {
        return 'Esta evaluación pasó a otro evaluador (traslado, delegación o ajuste de Talento Humano); ya no está a tu cargo.';
    }

    return $general;
}
}

/**
 * S6 — Plan de mejoramiento CONDICIONADO (1er semestre).
 *
 * El criterio NO usa umbrales numéricos: se toma de la escala institucional
 * vigente (1.0 a 5.0) a través de las bandas configuradas en
 * `escalaCalificacionConfig()`, usando la bandera `aplica_plan_mejoramiento`:
 *   1.0 a 3.4: No satisfactorio          → con plan de mejoramiento
 *   3.5 a 4.0: Susceptible a plan        → con plan de mejoramiento
 *   4.1 a 4.5: Bueno                     → sin plan de mejoramiento
 *   4.6 a 5.0: Sobresaliente             → sin plan de mejoramiento
 *
 * Antes se comparaba la nota contra el umbral numérico 80 que quedó de la
 * escala 0-100; con la escala 1.0-5.0 eso era cierto para toda nota y pedía
 * plan de mejoramiento incluso a evaluaciones Buenas y Sobresalientes.
 *
 * El bloqueo del flujo del evaluador aplica hasta concertar y firmar el plan.
 */
if (!function_exists('evaluacionRequierePlanMejoramiento')) {
    
function evaluacionBloqueadaPorImpedimento($id_evaluacion) {
    if (!\Illuminate\Support\Facades\Schema::hasTable('impedimento_recusacion')) return false;
    return \Illuminate\Support\Facades\DB::table('impedimento_recusacion')
        ->where('id_evaluacion', $id_evaluacion)
        ->where('estado', 'PENDIENTE')
        ->exists();
}

function evaluacionRequierePlanMejoramiento($evaluacion): bool {
        if (!$evaluacion) {
            return false;
        }

        $categoria = strtoupper(trim((string) ($evaluacion->categoria_final ?? '')));
        if ($categoria !== '') {
            // La categoría ya fue calculada con las bandas vigentes: es la fuente
            // de verdad y no se vuelve a reinterpretar por nota.
            if (nivelEscalaAplicaPlanMejoramiento($categoria)) {
                return true;
            }
            if (in_array($categoria, ['BUENO', 'SOBRESALIENTE'], true)) {
                return false;
            }
        }

        // Sin categoría calculada: se resuelve por nota con la misma escala.
        $notaDef = $evaluacion->calificacion_final ?? $evaluacion->calificacion_parcial ?? null;
        if ($notaDef !== null && (float) $notaDef > 0) {
            return notaEscalaAplicaPlanMejoramiento($notaDef);
        }

        if (isset($evaluacion->id_evaluacion)) {
            $planExiste = DB::table('plan_mejoramiento')
                ->where('id_evaluacion', $evaluacion->id_evaluacion)
                ->exists();
            if ($planExiste) {
                return true;
            }
        }

        return false;
    }
}

/**
 * S6 — Indica si el evaluado tiene un plan de mejoramiento pendiente de concertar
 * y firmar (RL y AG: NO_SATISFACTORIO o APROBADO_MEJORA, primer semestre) en una
 * evaluación ya calificada. Se usa para bloquear la creación de una nueva
 * evaluación hasta resolver el plan anterior.
 */
if (!function_exists('evaluadoTienePlanMejoramientoPendiente')) {
    function evaluadoTienePlanMejoramientoPendiente(int $idVincEvaluado, ?int $idPeriodo = null): bool {
        $query = DB::table('evaluacion as ev')
            ->join('periodo as p', 'p.id_periodo', '=', 'ev.id_periodo')
            ->leftJoin('plan_mejoramiento as pm', 'pm.id_evaluacion', '=', 'ev.id_evaluacion')
            ->where('ev.id_vinc_evaluado', $idVincEvaluado)
            ->where('ev.estado', 'CALIFICADA')
            ->where('ev.tipo_evaluacion', 'SEMESTRE_1')
            ->whereIn('p.sistema', ['RENDIMIENTO_LABORAL', 'ACUERDO_GESTION'])
            ->whereIn('ev.categoria_final', ['NO_SATISFACTORIO', 'APROBADO_MEJORA'])
            ->where(function ($q) {
                $q->whereNull('pm.id_plan')->orWhere('pm.estado', '!=', 'CONCERTADO');
            });

        if ($idPeriodo !== null) {
            $query->where('ev.id_periodo', '!=', $idPeriodo);
        }

        return $query->exists();
    }
}

/**
 * Receptor de una apelación: el superior jerárquico activo del evaluador del
 * tramo (vinculacion.id_vinc_jefe). Si no tiene, o ya no está activo (se
 * retiró, o el evaluador representa al Rector), la decide Talento Humano:
 * retorna null. Nunca recae en el mismo evaluador.
 */
if (!function_exists('resolverVinculacionReceptorApelacion')) {
    function resolverVinculacionReceptorApelacion(int $idEvaluacion): ?int {
        $evaluacion = DB::table('evaluacion')->where('id_evaluacion', $idEvaluacion)->first();
        if (! $evaluacion) {
            return null;
        }

        // S14 (regla 7): con el modelo de puestos activo, el receptor sale de la
        // plaza superior de la plaza del evaluador (delegación vigente u
        // ocupante). Plaza superior vacante o inexistente: Talento Humano.
        if (app(\App\Services\ModeloPuestos::class)->activo()) {
            $resolutor = app(\App\Services\ResolutorResponsable::class);
            $idPuesto = $evaluacion->id_puesto_evaluador ?: $resolutor->plazaDe((int) $evaluacion->id_vinc_evaluador);
            $idSuperior = $idPuesto ? DB::table('puesto')->where('id_puesto', $idPuesto)->value('id_puesto_superior') : null;
            $receptor = $idSuperior ? $resolutor->responsableDePlaza((int) $idSuperior)['id_vinc'] : null;

            return $receptor && $receptor !== (int) $evaluacion->id_vinc_evaluador ? $receptor : null;
        }

        $jefeEvaluador = DB::table('vinculacion as ve')
            ->join('vinculacion as vj', 'vj.id_vinculacion', '=', 've.id_vinc_jefe')
            ->where('ve.id_vinculacion', $evaluacion->id_vinc_evaluador)
            ->where('vj.activa', 1)
            ->where('vj.id_vinculacion', '!=', $evaluacion->id_vinc_evaluador)
            ->value('vj.id_vinculacion');

        return $jefeEvaluador ? (int) $jefeEvaluador : null;
    }
}


// --- GET: Recursos de una evaluación ---
Route::get('/evaluaciones/{id}/recursos', function (int $id) {
    abort_unless(session()->has('usuario_autenticado'), 403);

    $evaluacion = DB::table('evaluacion')->where('id_evaluacion', $id)->first();
    abort_unless($evaluacion, 404);

    $auth = session('usuario_autenticado');
    $rolActivo = $auth['rol_activo'] ?? null;

    if ($rolActivo !== 'admin') {
        $puedeVer = DB::table('vinculacion')
            ->whereIn('id_vinculacion', [$evaluacion->id_vinc_evaluado, $evaluacion->id_vinc_evaluador])
            ->where('id_funcionario', $auth['id_funcionario'] ?? null)
            ->exists();

        abort_unless($puedeVer, 403, mensajeSinAccesoEvaluacion($evaluacion ?? null));
    }

    $docNotificacion = getDocumentoNotificacion($id, 'SEMESTRAL');
    $tieneInformeAnual = function_exists('informeAnualDisponible') && informeAnualDisponible($id);
    $docNotificacionAnual = $tieneInformeAnual ? getDocumentoNotificacion($id, 'ANUAL') : null;

    return response()->json([
        'recursos' => getRecursosEvaluacion($id),
        'estado' => $evaluacion->estado,
        'categoria_final' => $evaluacion->categoria_final,
        'calificacion_final' => $evaluacion->calificacion_final,
        'traslado' => (bool) $evaluacion->es_traslado,
        'notificacion_firmada' => notificacionCalificacionFirmada($id),
        'tiene_informe_anual' => $tieneInformeAnual,
        'documento_notificacion' => $docNotificacion ? [
            'url' => $docNotificacion->url,
            'descripcion' => $docNotificacion->descripcion,
            'fecha_inclusion' => $docNotificacion->fecha_inclusion,
        ] : null,
        'documento_notificacion_anual' => $docNotificacionAnual ? [
            'url' => $docNotificacionAnual->url,
            'descripcion' => $docNotificacionAnual->descripcion,
            'fecha_inclusion' => $docNotificacionAnual->fecha_inclusion,
        ] : null,
    ]);
})->name('evaluaciones.recursos');


// --- POST: Firmar la notificación de la calificación (solo el evaluado) ---
// La firma es obligatoria y no admite renuencia: el evaluado firma esté o no
// de acuerdo con la nota, para dejar trazabilidad de que fue notificado. Si no
// está de acuerdo, el trámite es el recurso de reposición o apelación con sus
// soportes, que se habilita después de esta firma.
Route::post('/evaluaciones/{id}/firmar-notificacion', function (int $id) {
    abort_unless(session('usuario_autenticado.rol_activo') === 'evaluado', 403);

    $evaluacion = DB::table('evaluacion')->where('id_evaluacion', $id)->first();
    abort_unless($evaluacion, 404);
    abort_if($evaluacion->es_traslado, 422, 'Esta evaluación quedó bloqueada por traslado y solo se puede consultar.');
    abort_if(evaluacionBloqueadaPorImpedimento($evaluacion->id_evaluacion), 422, 'Esta evaluación está bloqueada por un impedimento o recusación pendiente.');
    abort_unless($evaluacion->estado === 'CALIFICADA', 422, 'La notificación de la calificación se firma cuando la evaluación ya fue calificada.');

    $auth = session('usuario_autenticado');
    $esEvaluado = DB::table('vinculacion')
        ->where('id_vinculacion', $evaluacion->id_vinc_evaluado)
        ->where('id_funcionario', $auth['id_funcionario'] ?? null)
        ->exists();

    abort_unless($esEvaluado, 403);

    $yaFirmada = DB::table('firma')->where('id_evaluacion', $id)->where('tipo_firma', 'NOTIFICACION_EVALUADO')->exists();

    DB::table('firma')->updateOrInsert(
        ['id_evaluacion' => $id, 'tipo_firma' => 'NOTIFICACION_EVALUADO'],
        [
            'id_vinc_firmante' => (int) $evaluacion->id_vinc_evaluado,
            'fecha_firma' => date('Y-m-d H:i:s'),
        ]
    );

    registrarEventoEvaluacion($id, 'NOTIFICACION_FIRMADA', ['nueva_firma' => ! $yaFirmada]);

    return response()->json([
        'success' => true,
        'message' => 'Notificación de la calificación firmada. Queda registrada tu constancia de que fuiste notificado.',
    ]);
})->name('evaluaciones.firmar-notificacion');


// --- POST: Registrar el enlace del PDF de la notificación firmado (evaluado) ---
// El trámite se completa fuera del sistema: el evaluado imprime el documento,
// lo firma en original y lo radica en la Oficina de Talento Humano. Este enlace
// deja ese PDF cargado en la plataforma, junto con quién lo guardó y cuándo.
// Solo puede hacerlo el evaluado, y solo una vez firmada la notificación.
Route::post('/evaluaciones/{id}/documento-notificacion', function (Request $request, int $id) {
    $rolActivo = session('usuario_autenticado.rol_activo');
    abort_unless(in_array($rolActivo, ['evaluado', 'admin']), 403);

    $evaluacion = DB::table('evaluacion')->where('id_evaluacion', $id)->first();
    abort_unless($evaluacion, 404);
    abort_if($evaluacion->es_traslado, 422, 'Esta evaluación quedó bloqueada por traslado y solo se puede consultar.');
    abort_if(evaluacionBloqueadaPorImpedimento($evaluacion->id_evaluacion), 422, 'Esta evaluación está bloqueada por un impedimento o recusación pendiente.');
    abort_unless($evaluacion->estado === 'CALIFICADA', 422, 'El enlace del documento firmado se registra cuando la evaluación ya fue calificada.');

    $auth = session('usuario_autenticado');
    $esAdmin = $rolActivo === 'admin';
    $esEvaluado = DB::table('vinculacion')
        ->where('id_vinculacion', $evaluacion->id_vinc_evaluado)
        ->where('id_funcionario', $auth['id_funcionario'] ?? null)
        ->exists();

    abort_unless($esEvaluado || $esAdmin, 403);
    abort_unless(notificacionCalificacionFirmada($id), 422, mensajeNotificacionPendiente());

    abort_unless(Schema::hasTable('notificacion_documento'), 500, 'Falta ejecutar la migración del documento de notificación.');

    $tipoDocumento = strtoupper(trim((string) $request->input('tipo_documento', 'SEMESTRAL')));
    if (!in_array($tipoDocumento, ['SEMESTRAL', 'ANUAL'], true)) {
        $tipoDocumento = 'SEMESTRAL';
    }

    if ($tipoDocumento === 'ANUAL') {
        abort_unless(
            function_exists('informeAnualDisponible') && informeAnualDisponible($id),
            422,
            'El documento anual solo está disponible cuando se ha consolidado la evaluación anual de ambos semestres.'
        );
    }

    $url = trim((string) $request->input('url', ''));

    // URL vacía: el evaluado decide quitar el enlace.
    if ($url === '') {
        DB::table('notificacion_documento')
            ->where('id_evaluacion', $id)
            ->where('tipo_documento', $tipoDocumento)
            ->delete();

        registrarEventoEvaluacion($id, 'DOCUMENTO_NOTIFICACION', ['tipo_documento' => $tipoDocumento, 'accion' => 'QUITADO']);

        return response()->json([
            'success' => true,
            'message' => $tipoDocumento === 'ANUAL'
                ? 'Enlace del documento anual firmado eliminado.'
                : 'Enlace del documento firmado eliminado.',
            'tipo_documento' => $tipoDocumento,
            'documento_notificacion' => null,
        ]);
    }

    abort_unless(strlen($url) <= 1000 && filter_var($url, FILTER_VALIDATE_URL) !== false, 422, 'Indica un enlace válido del documento firmado, por ejemplo https://... .');

    $esquema = strtolower((string) parse_url($url, PHP_URL_SCHEME));
    abort_unless(in_array($esquema, ['http', 'https'], true), 422, 'El enlace del documento firmado solo puede empezar por http:// o https://.');

    $descripcion = $request->input('descripcion');
    $descripcion = is_string($descripcion) ? mb_substr(trim($descripcion), 0, 200) : null;
    $descripcion = $descripcion === '' ? null : $descripcion;

    $ahora = date('Y-m-d H:i:s');
    $valores = [
        'url' => $url,
        'descripcion' => $descripcion,
        'id_vinc_registra' => (int) $evaluacion->id_vinc_evaluado,
        'fecha_actualizacion' => $ahora,
    ];

    $existe = DB::table('notificacion_documento')
        ->where('id_evaluacion', $id)
        ->where('tipo_documento', $tipoDocumento)
        ->exists();

    if ($existe) {
        DB::table('notificacion_documento')
            ->where('id_evaluacion', $id)
            ->where('tipo_documento', $tipoDocumento)
            ->update($valores);
    } else {
        DB::table('notificacion_documento')->insert($valores + [
            'id_evaluacion' => $id,
            'tipo_documento' => $tipoDocumento,
            'fecha_inclusion' => $ahora,
        ]);
    }

    $doc = getDocumentoNotificacion($id, $tipoDocumento);

    registrarEventoEvaluacion($id, 'DOCUMENTO_NOTIFICACION', ['tipo_documento' => $tipoDocumento, 'accion' => $existe ? 'ACTUALIZADO' : 'REGISTRADO']);

    return response()->json([
        'success' => true,
        'message' => $tipoDocumento === 'ANUAL'
            ? 'Enlace del documento anual firmado guardado. Ya queda registrado en la plataforma.'
            : 'Enlace del documento firmado guardado. Ya queda registrado en la plataforma.',
        'tipo_documento' => $tipoDocumento,
        'documento_notificacion' => $doc ? [
            'url' => $doc->url,
            'descripcion' => $doc->descripcion,
            'fecha_inclusion' => $doc->fecha_inclusion,
            'tipo_documento' => $doc->tipo_documento ?? $tipoDocumento,
        ] : null,
    ]);
})->name('evaluaciones.documento-notificacion');


// --- POST: Radicar un recurso (solo el evaluado, evaluación calificada) ---
Route::post('/evaluaciones/{id}/recursos', function (Request $request, int $id) {
    abort_unless(session('usuario_autenticado.rol_activo') === 'evaluado', 403);

    $evaluacion = DB::table('evaluacion')->where('id_evaluacion', $id)->first();
    abort_unless($evaluacion, 404);
    abort_if($evaluacion->es_traslado, 422, 'Esta evaluación quedó bloqueada por traslado y solo se puede consultar.');
    abort_if(evaluacionBloqueadaPorImpedimento($evaluacion->id_evaluacion), 422, 'Esta evaluación está bloqueada por un impedimento o recusación pendiente.');
    abort_unless($evaluacion->estado === 'CALIFICADA', 422, 'Solo puedes radicar un recurso cuando la evaluación haya sido calificada y calculada.');
    // La firma de la notificación es previa y obligatoria: es la constancia de
    // que el funcionario supo su nota antes de interponer el recurso.
    abort_unless(notificacionCalificacionFirmada($id), 422, mensajeNotificacionPendiente());

    $auth = session('usuario_autenticado');
    $vinculacionSolicitante = DB::table('vinculacion')
        ->where('id_vinculacion', $evaluacion->id_vinc_evaluado)
        ->where('id_funcionario', $auth['id_funcionario'] ?? null)
        ->where('activa', 1)
        ->first();

    abort_unless($vinculacionSolicitante, 403);

    $data = $request->validate([
        'tipo_recurso' => ['required', 'in:REPOSICION,APELACION'],
        'numero_folios' => ['required', 'integer', 'min:1'],
        'motivacion' => ['required', 'string', 'max:3000'],
        'evidencias' => ['required', 'array', 'min:1'],
        'evidencias.*.url' => ['required', 'url', 'max:1000'],
        'evidencias.*.descripcion' => ['nullable', 'string', 'max:200'],
    ], [
        'evidencias.required' => 'Es obligatorio incluir al menos un enlace (link) de evidencia para radicar el recurso.',
        'evidencias.min' => 'Es obligatorio incluir al menos un enlace (link) de evidencia para radicar el recurso.',
        'evidencias.*.url.required' => 'El enlace (link) de evidencia es obligatorio.',
        'evidencias.*.url.url' => 'Cada enlace de evidencia debe ser una URL válida (ej. https://...).',
    ]);

    $evidencias = array_values(array_filter($data['evidencias'] ?? [], function ($e) {
        return !empty(trim((string) ($e['url'] ?? '')));
    }));

    abort_if(count($evidencias) === 0, 422, 'Es obligatorio incluir al menos un enlace (link) de evidencia para radicar el recurso.');

    $yaExistePendiente = DB::table('recurso')
        ->where('id_evaluacion', $id)
        ->where('tipo_recurso', $data['tipo_recurso'])
        ->where('decision', 'PENDIENTE')
        ->exists();

    abort_if($yaExistePendiente, 422, 'Ya existe un recurso de ' . ($data['tipo_recurso'] === 'REPOSICION' ? 'reposición' : 'apelación') . ' pendiente por decidir para esta evaluación.');

    $idReceptor = $data['tipo_recurso'] === 'REPOSICION'
        ? (int) $evaluacion->id_vinc_evaluador
        : resolverVinculacionReceptorApelacion($id);

    $idRecurso = DB::table('recurso')->insertGetId([
        'id_evaluacion' => $id,
        'tipo_recurso' => $data['tipo_recurso'],
        'id_vinc_receptor' => $idReceptor,
        'numero_folios' => $data['numero_folios'],
        'fecha_recurso' => date('Y-m-d'),
        'decision' => 'PENDIENTE',
        'motivacion' => trim($data['motivacion']),
    ]);

    $prefijo = $data['tipo_recurso'] === 'REPOSICION' ? 'REP' : 'APL';
    DB::table('recurso')->where('id_recurso', $idRecurso)->update([
        'numero_radicado' => sprintf('%s-%s-%04d', $prefijo, date('Y'), $idRecurso),
    ]);

    foreach ($evidencias as $evidencia) {
        DB::table('recurso_evidencia')->insert([
            'id_recurso' => $idRecurso,
            'descripcion' => trim((string) ($evidencia['descripcion'] ?? '')) ?: null,
            'url' => trim($evidencia['url']),
        ]);
    }

    registrarEventoEvaluacion($id, 'RECURSO_RADICADO', [
        'id_recurso' => $idRecurso,
        'tipo_recurso' => $data['tipo_recurso'],
        'numero_radicado' => sprintf('%s-%s-%04d', $prefijo, date('Y'), $idRecurso),
        'id_vinc_receptor' => $idReceptor ? (int) $idReceptor : null,
        'receptor_talento_humano' => $idReceptor === null,
        'evidencias' => count($evidencias),
    ]);

    return response()->json([
        'success' => true,
        'message' => 'Recurso radicado correctamente (radicado ' . sprintf('%s-%s-%04d', $prefijo, date('Y'), $idRecurso) . ').',
        'recurso' => DB::table('recurso')->where('id_recurso', $idRecurso)->first(),
    ]);
})->name('evaluaciones.recursos.store');


// --- POST: Decidir un recurso (evaluador para reposición, TH/admin para apelación) ---
Route::post('/recursos/{id}/decision', function (Request $request, int $id) {
    abort_unless(session()->has('usuario_autenticado'), 403);

    $recurso = DB::table('recurso')->where('id_recurso', $id)->first();
    abort_unless($recurso, 404);
    abort_unless($recurso->decision === 'PENDIENTE', 422, 'Este recurso ya fue decidido.');

    $evaluacion = DB::table('evaluacion')->where('id_evaluacion', $recurso->id_evaluacion)->first();
    abort_unless($evaluacion, 404);
    abort_if($evaluacion->es_traslado, 422, 'Esta evaluación quedó bloqueada por traslado y solo se puede consultar.');
    abort_if(evaluacionBloqueadaPorImpedimento($evaluacion->id_evaluacion), 422, 'Esta evaluación está bloqueada por un impedimento o recusación pendiente.');

    $auth = session('usuario_autenticado');
    $rolActivo = $auth['rol_activo'] ?? null;

    $esAdmin = $rolActivo === 'admin';
    $esReceptor = $rolActivo === 'evaluador' && DB::table('vinculacion')
        ->where('id_vinculacion', $recurso->id_vinc_receptor)
        ->where('id_funcionario', $auth['id_funcionario'] ?? null)
        ->exists();

    abort_unless($esAdmin || $esReceptor, 403, 'No tienes permisos para decidir este recurso.');

    $data = $request->validate([
        'decision' => ['required', 'in:APROBADO,NEGADO'],
        'motivacion' => ['required', 'string', 'max:3000'],
        'url_oficio' => ['required', 'url', 'max:1000'],
        'soportes' => ['nullable', 'array', 'max:10'],
        'soportes.*.url' => ['required', 'url', 'max:1000'],
        'soportes.*.descripcion' => ['nullable', 'string', 'max:200'],
        'id_vinc_nuevo_evaluador' => ['nullable', 'integer', 'exists:vinculacion,id_vinculacion'],
    ], [
        'url_oficio.required' => 'Debes pegar el enlace (link) del oficio con la respuesta al recurso.',
        'url_oficio.url' => 'El enlace del oficio debe ser una URL válida (ej. https://...).',
        'soportes.*.url.required' => 'Cada soporte necesita su enlace (link).',
        'soportes.*.url.url' => 'Cada enlace de soporte debe ser una URL válida (ej. https://...).',
    ]);

    // Se conserva la motivación del solicitante y se anexa la de la decisión.
    $motivacionBase = trim((string) ($recurso->motivacion ?? ''));
    $motivacionDecision = trim($data['motivacion']);
    $motivacionFinal = $motivacionBase;
    $motivacionFinal .= ($motivacionFinal ? "\n\n" : '')
        . 'DECISIÓN (' . ($data['decision'] === 'APROBADO' ? 'Favorable' : 'Desfavorable')
        . ', ' . date('Y-m-d') . '): ' . $motivacionDecision;

    $estadoAntesRecurso = DB::table('evaluacion')->where('id_evaluacion', $recurso->id_evaluacion)->value('estado');

    DB::table('recurso')->where('id_recurso', $id)->update([
        'decision' => $data['decision'],
        'motivacion' => $motivacionFinal,
        'url_oficio' => trim($data['url_oficio']),
        'fecha_decision' => date('Y-m-d'),
    ]);

    foreach ($data['soportes'] ?? [] as $soporte) {
        DB::table('recurso_evidencia')->insert([
            'id_recurso' => $id,
            'descripcion' => trim((string) ($soporte['descripcion'] ?? '')) ?: null,
            'url' => trim($soporte['url']),
            'origen' => 'DECISION',
        ]);
    }

    if ($data['decision'] === 'APROBADO') {
        $updatePayload = [
            'estado' => 'EN_PROCESO',
            'fase_actual' => 4,
        ];
        if (!empty($data['id_vinc_nuevo_evaluador'])) {
            $updatePayload['id_vinc_evaluador'] = $data['id_vinc_nuevo_evaluador'];
        }
        DB::table('evaluacion')
            ->where('id_evaluacion', $recurso->id_evaluacion)
            ->update($updatePayload);
    }

    $evaluacionRecurso = DB::table('evaluacion')->where('id_evaluacion', $recurso->id_evaluacion)->first();
    registrarEventoEvaluacion((int) $recurso->id_evaluacion, 'RECURSO_DECIDIDO', array_filter([
        'id_recurso' => $id,
        'tipo_recurso' => $recurso->tipo_recurso,
        'decision' => $data['decision'],
        'soportes' => count($data['soportes'] ?? []),
        'id_vinc_evaluador_nuevo' => ! empty($data['id_vinc_nuevo_evaluador']) && $data['decision'] === 'APROBADO' ? (int) $data['id_vinc_nuevo_evaluador'] : null,
    ], fn ($v) => $v !== null), $estadoAntesRecurso, $evaluacionRecurso->estado);

    $mensaje = $data['decision'] === 'APROBADO'
        ? 'Decisión favorable registrada correctamente. La evaluación ha sido reabierta para su modificación y nuevo cálculo.'
        : 'Decisión registrada correctamente.';

    return response()->json([
        'success' => true,
        'message' => $mensaje,
        'recurso' => DB::table('recurso')->where('id_recurso', $id)->first(),
    ]);
})->name('recursos.decision');


// --- GET: Todos los recursos (vista Talento Humano / admin) ---
Route::get('/recursos', function () {
    abort_unless(session('usuario_autenticado.rol_activo') === 'admin', 403);

    $recursos = DB::table('recurso as r')
        ->join('evaluacion as ev', 'ev.id_evaluacion', '=', 'r.id_evaluacion')
        ->join('vinculacion as ve', 've.id_vinculacion', '=', 'ev.id_vinc_evaluado')
        ->join('funcionario as fe', 'fe.id_funcionario', '=', 've.id_funcionario')
        ->join('vinculacion as va', 'va.id_vinculacion', '=', 'ev.id_vinc_evaluador')
        ->join('funcionario as fa', 'fa.id_funcionario', '=', 'va.id_funcionario')
        ->leftJoin('vinculacion as vrec', 'vrec.id_vinculacion', '=', 'r.id_vinc_receptor')
        ->leftJoin('funcionario as frec', 'frec.id_funcionario', '=', 'vrec.id_funcionario')
        ->select(
            'r.*',
            'fe.nombres as evaluado_nombres',
            'fe.apellidos as evaluado_apellidos',
            'fa.nombres as evaluador_nombres',
            'fa.apellidos as evaluador_apellidos',
            'frec.nombres as receptor_nombres',
            'frec.apellidos as receptor_apellidos'
        )
        ->orderByDesc('r.id_recurso')
        ->get();

    return response()->json(['recursos' => adjuntarEvidenciasRecursos($recursos)]);
})->name('recursos.index');


// --- GET: Recursos por decidir asignados a mí (evaluador / superior jerárquico) ---
Route::get('/recursos/mios', function () {
    abort_unless(session('usuario_autenticado.rol_activo') === 'evaluador', 403);

    $auth = session('usuario_autenticado');

    $misVinculaciones = DB::table('vinculacion')
        ->where('id_funcionario', $auth['id_funcionario'] ?? null)
        ->where('activa', 1)
        ->pluck('id_vinculacion')
        ->all();

    $recursos = DB::table('recurso as r')
        ->join('evaluacion as ev', 'ev.id_evaluacion', '=', 'r.id_evaluacion')
        ->join('vinculacion as ve', 've.id_vinculacion', '=', 'ev.id_vinc_evaluado')
        ->join('funcionario as fe', 'fe.id_funcionario', '=', 've.id_funcionario')
        ->join('vinculacion as va', 'va.id_vinculacion', '=', 'ev.id_vinc_evaluador')
        ->join('funcionario as fa', 'fa.id_funcionario', '=', 'va.id_funcionario')
        ->leftJoin('vinculacion as vrec', 'vrec.id_vinculacion', '=', 'r.id_vinc_receptor')
        ->leftJoin('funcionario as frec', 'frec.id_funcionario', '=', 'vrec.id_funcionario')
        ->whereIn('r.id_vinc_receptor', $misVinculaciones)
        ->where('r.tipo_recurso', 'APELACION')
        ->where('r.decision', 'PENDIENTE')
        ->select(
            'r.*',
            've.id_vinculacion as evaluado_id_vinc',
            've.cargo as evaluado_cargo',
            'fe.nombres as evaluado_nombres',
            'fe.apellidos as evaluado_apellidos',
            'fa.nombres as evaluador_nombres',
            'fa.apellidos as evaluador_apellidos',
            'frec.nombres as receptor_nombres',
            'frec.apellidos as receptor_apellidos'
        )
        ->orderBy('r.fecha_recurso')
        ->orderByDesc('r.id_recurso')
        ->get();

    return response()->json(['recursos' => adjuntarEvidenciasRecursos($recursos)]);
})->name('recursos.mios');

// --- GET: Detalle de la evaluación (compromisos + evidencias) para el receptor de una apelación ---
// Permite al superior jerárquico que recibe la apelación ver lo concertado y las evidencias.
Route::get('/recursos/{id}/detalle-evaluacion', function (int $id) {
    abort_unless(session('usuario_autenticado.rol_activo') === 'evaluador', 403);

    $auth = session('usuario_autenticado');
    $recurso = DB::table('recurso')->where('id_recurso', $id)->where('tipo_recurso', 'APELACION')->first();
    abort_unless($recurso, 404);

    // Solo el receptor (superior jerárquico) puede ver el detalle
    $esReceptor = DB::table('vinculacion')
        ->where('id_vinculacion', $recurso->id_vinc_receptor)
        ->where('id_funcionario', $auth['id_funcionario'] ?? null)
        ->exists();
    abort_unless($esReceptor, 403);

    $compromisos = DB::table('compromiso')
        ->where('id_evaluacion', $recurso->id_evaluacion)
        ->orderBy('numero_orden')
        ->get();

    $evidenciasGrupo = DB::table('evidencia')
        ->where('id_evaluacion', $recurso->id_evaluacion)
        ->orderByDesc('fecha_inclusion')
        ->get()
        ->groupBy('id_compromiso');

    foreach ($compromisos as $c) {
        $c->metas = DB::table('compromiso_meta')
            ->where('id_compromiso', $c->id_compromiso)
            ->pluck('meta')
            ->toArray();
        $c->evidencias = $evidenciasGrupo[$c->id_compromiso] ?? [];
    }

    $evaluacion = DB::table('evaluacion')
        ->where('id_evaluacion', $recurso->id_evaluacion)
        ->select('id_evaluacion', 'estado', 'calificacion_final', 'categoria_final', 'concertacion_firmada')
        ->first();

    return response()->json([
        'compromisos' => $compromisos,
        'evaluacion' => $evaluacion,
    ]);
})->name('recursos.detalle-evaluacion');


// --- GET: Estado del plan de mejoramiento de una evaluación ---
Route::get('/evaluaciones/{id}/plan-mejoramiento', function (int $id) {
    abort_unless(session()->has('usuario_autenticado'), 403);

    $evaluacion = getEvaluacionConSistema($id);
    abort_unless($evaluacion, 404);

    $auth = session('usuario_autenticado');
    $rolActivo = $auth['rol_activo'] ?? null;

    if ($rolActivo !== 'admin') {
        $puedeVer = DB::table('vinculacion')
            ->whereIn('id_vinculacion', [$evaluacion->id_vinc_evaluado, $evaluacion->id_vinc_evaluador])
            ->where('id_funcionario', $auth['id_funcionario'] ?? null)
            ->exists();

        abort_unless($puedeVer, 403, mensajeSinAccesoEvaluacion($evaluacion ?? null));
    }

    $plan = DB::table('plan_mejoramiento')->where('id_evaluacion', $id)->first();
    $requiere = evaluacionRequierePlanMejoramiento($evaluacion);
    $habilitado = $requiere
        && (bool) $evaluacion->concertacion_firmada
        && $evaluacion->estado === 'CALIFICADA'
        && notificacionCalificacionFirmada($id);

    return response()->json([
        'plan' => $plan,
        'requiere_plan' => $requiere,
        'habilitado' => $habilitado,
        'concertado' => $plan ? ($plan->estado === 'CONCERTADO') : false,
        'congelado' => $plan ? ($plan->estado === 'CONCERTADO') : false,
        'bloqueado' => $requiere && (!$plan || $plan->estado !== 'CONCERTADO'),
        'sistema' => $evaluacion->sistema,
        'categoria' => $evaluacion->categoria_final,
    ]);
})->name('evaluaciones.plan-mejoramiento');


// --- POST: Crear / actualizar plan de mejoramiento (evaluador) ---
Route::post('/evaluaciones/{id}/plan-mejoramiento', function (Request $request, int $id) {
    abort_unless(session('usuario_autenticado.rol_activo') === 'evaluador', 403);

    $evaluacion = getEvaluacionConSistema($id);
    abort_unless($evaluacion, 404);
    abort_if($evaluacion->es_traslado, 422, 'Esta evaluación quedó bloqueada por traslado y solo se puede consultar.');
    abort_if(evaluacionBloqueadaPorImpedimento($evaluacion->id_evaluacion), 422, 'Esta evaluación está bloqueada por un impedimento o recusación pendiente.');
    abort_unless(evaluacionRequierePlanMejoramiento($evaluacion), 422, 'Esta evaluación no requiere plan de mejoramiento según la calificación obtenida.');
    abort_unless($evaluacion->concertacion_firmada, 422, 'El evaluado debe firmar la concertación antes de habilitar el plan de mejoramiento.');
    abort_unless($evaluacion->estado === 'CALIFICADA', 422, 'El plan de mejoramiento se habilita cuando la evaluación haya sido calificada.');
    abort_unless(notificacionCalificacionFirmada($id), 422, mensajeNotificacionPendiente());

    $auth = session('usuario_autenticado');
    $puedeEditar = DB::table('vinculacion')
        ->where('id_vinculacion', $evaluacion->id_vinc_evaluador)
        ->where('id_funcionario', $auth['id_funcionario'] ?? null)
        ->exists();

    abort_unless($puedeEditar, 403, mensajeSinAccesoEvaluacion($evaluacion ?? null));

    $data = $request->validate([
        'descripcion_temas' => ['required', 'string', 'max:5000'],
    ]);

    $plan = DB::table('plan_mejoramiento')->where('id_evaluacion', $id)->first();

    if ($plan) {
        abort_if($plan->estado === 'CONCERTADO', 422, 'El plan de mejoramiento está concertado y congelado; no se puede modificar.');
        abort_unless(!$plan->firmado_evaluador && $plan->estado === 'PENDIENTE', 422, 'El plan de mejoramiento ya fue firmado; no se puede modificar.');

        DB::table('plan_mejoramiento')->where('id_plan', $plan->id_plan)->update([
            'descripcion_temas' => trim($data['descripcion_temas']),
        ]);
        $idPlan = $plan->id_plan;
    } else {
        $idPlan = DB::table('plan_mejoramiento')->insertGetId([
            'id_evaluacion' => $id,
            'descripcion_temas' => trim($data['descripcion_temas']),
            'fecha_creacion' => date('Y-m-d H:i:s'),
        ]);
    }

    registrarEventoEvaluacion($id, 'PLAN_MEJORAMIENTO_GUARDADO', ['id_plan' => (int) $idPlan, 'accion' => $plan ? 'EDITADO' : 'CREADO']);

    return response()->json([
        'success' => true,
        'message' => 'Plan de mejoramiento guardado correctamente.',
        'plan' => DB::table('plan_mejoramiento')->where('id_plan', $idPlan)->first(),
    ]);
})->name('evaluaciones.plan-mejoramiento.store');


// --- POST: Firmar el plan de mejoramiento (evaluador / evaluado) ---
Route::post('/plan-mejoramiento/{id}/firmar', function (Request $request, int $id) {
    abort_unless(session()->has('usuario_autenticado'), 403);

    $plan = DB::table('plan_mejoramiento')->where('id_plan', $id)->first();
    abort_unless($plan, 404);
    abort_if($plan->estado === 'CONCERTADO', 422, 'El plan de mejoramiento está concertado y congelado; no se puede modificar ni firmar nuevamente.');

    $evaluacion = DB::table('evaluacion')->where('id_evaluacion', $plan->id_evaluacion)->first();
    abort_unless($evaluacion, 404);
    abort_if($evaluacion->es_traslado, 422, 'Esta evaluación quedó bloqueada por traslado y solo se puede consultar.');
    abort_if(evaluacionBloqueadaPorImpedimento($evaluacion->id_evaluacion), 422, 'Esta evaluación está bloqueada por un impedimento o recusación pendiente.');
    abort_unless($evaluacion->concertacion_firmada, 422, 'El evaluado debe firmar la concertación antes de firmar el plan de mejoramiento.');
    abort_unless($evaluacion->estado === 'CALIFICADA', 422, 'El plan de mejoramiento se habilita cuando la evaluación haya sido calificada.');
    abort_unless(notificacionCalificacionFirmada((int) $evaluacion->id_evaluacion), 422, mensajeNotificacionPendiente());

    $auth = session('usuario_autenticado');
    $rolActivo = $auth['rol_activo'] ?? null;
    $now = date('Y-m-d H:i:s');

    $update = [];

    if ($rolActivo === 'evaluador') {
        $puede = DB::table('vinculacion')
            ->where('id_vinculacion', $evaluacion->id_vinc_evaluador)
            ->where('id_funcionario', $auth['id_funcionario'] ?? null)
            ->exists();

        abort_unless($puede, 403);
        abort_unless(!$plan->firmado_evaluador, 422, 'El evaluador ya firmó este plan de mejoramiento.');

        $update = [
            'firmado_evaluador' => 1,
            'fecha_firma_evaluador' => $now,
        ];
    } elseif ($rolActivo === 'evaluado') {
        $puede = DB::table('vinculacion')
            ->where('id_vinculacion', $evaluacion->id_vinc_evaluado)
            ->where('id_funcionario', $auth['id_funcionario'] ?? null)
            ->exists();

        abort_unless($puede, 403);
        abort_unless(!$plan->firmado_evaluado, 422, 'El evaluado ya firmó este plan de mejoramiento.');
        abort_unless($plan->firmado_evaluador, 422, 'El evaluador debe firmar el plan de mejoramiento antes que el evaluado.');

        $update = [
            'firmado_evaluado' => 1,
            'fecha_firma_evaluado' => $now,
        ];
    } else {
        abort(403);
    }

    DB::table('plan_mejoramiento')->where('id_plan', $id)->update($update);

    $planActualizado = DB::table('plan_mejoramiento')->where('id_plan', $id)->first();

    if ($planActualizado->firmado_evaluador && $planActualizado->firmado_evaluado) {
        DB::table('plan_mejoramiento')->where('id_plan', $id)->update(['estado' => 'CONCERTADO']);
        $planActualizado = DB::table('plan_mejoramiento')->where('id_plan', $id)->first();
    }

    registrarEventoEvaluacion((int) $plan->id_evaluacion, 'PLAN_MEJORAMIENTO_FIRMADO', [
        'id_plan' => $id,
        'firmante' => $rolActivo,
        'estado_plan' => ['antes' => $plan->estado, 'despues' => $planActualizado->estado],
    ]);

    return response()->json([
        'success' => true,
        'message' => 'Firma del plan de mejoramiento registrada.',
        'plan' => $planActualizado,
    ]);
})->name('plan-mejoramiento.firmar');


// --- GET: Todos los planes de mejoramiento (vista Talento Humano / admin) ---
Route::get('/planes-mejoramiento', function () {
    abort_unless(session('usuario_autenticado.rol_activo') === 'admin', 403);

    $planes = DB::table('plan_mejoramiento as pm')
        ->join('evaluacion as ev', 'ev.id_evaluacion', '=', 'pm.id_evaluacion')
        ->join('periodo as p', 'p.id_periodo', '=', 'ev.id_periodo')
        ->join('vinculacion as ve', 've.id_vinculacion', '=', 'ev.id_vinc_evaluado')
        ->join('funcionario as fe', 'fe.id_funcionario', '=', 've.id_funcionario')
        ->join('vinculacion as va', 'va.id_vinculacion', '=', 'ev.id_vinc_evaluador')
        ->join('funcionario as fa', 'fa.id_funcionario', '=', 'va.id_funcionario')
        ->select(
            'pm.*',
            'p.sistema',
            'ev.categoria_final',
            'ev.calificacion_final',
            'fe.nombres as evaluado_nombres',
            'fe.apellidos as evaluado_apellidos',
            'fa.nombres as evaluador_nombres',
            'fa.apellidos as evaluador_apellidos'
        )
        ->orderByDesc('pm.id_plan')
        ->get();

    return response()->json(['planes' => $planes]);
})->name('planes-mejoramiento.index');


// ============================================================================
// S6 — INFORMES PDF INSTITUCIONALES (SEMESTRAL Y ANUAL)
// Plantillas base: "Informe evaluacion semestral SERAG ok.docx" y
// "Informe evaluacion anual SERAG.docx". Los valores en amarillo son dinámicos.
// Solo el evaluado puede descargar su propio informe.
// ============================================================================

if (!function_exists('textoDelegacionDeEvaluacion')) {
    /**
     * Trazabilidad para el informe: si quien calificó lo hizo por una delegación
     * de funciones, el texto con su resolución ("Delegado funciones de X, mediante
     * Resolución ..."). Null si calificó el evaluador en propiedad.
     */
    function textoDelegacionDeEvaluacion(int $idEvaluacion): ?string
    {
        $ev = DB::table('evaluacion as ev')->join('periodo as p', 'p.id_periodo', '=', 'ev.id_periodo')
            ->where('ev.id_evaluacion', $idEvaluacion)
            ->first(['ev.id_vinc_evaluado', 'ev.id_vinc_evaluador', 'ev.id_vinc_suplente', 'p.fecha_inicio', 'p.fecha_fin']);
        if (! $ev) {
            return null;
        }

        $candidatas = DB::table('delegacion')
            ->where('id_vinc_delegado', $ev->id_vinc_evaluador)
            ->whereIn('estado', ['ACTIVA', 'POR_FINALIZAR', 'FINALIZADA'])
            ->whereNotNull('acto_administrativo')
            ->whereDate('fecha_inicio', '<=', $ev->fecha_fin)
            ->where(fn ($q) => $q->whereNull('fecha_fin')->orWhereDate('fecha_fin', '>=', $ev->fecha_inicio))
            ->orderByDesc('id_delegacion')
            ->get();

        foreach ($candidatas as $d) {
            $detalle = $d->detalle_transferencia ? (json_decode($d->detalle_transferencia, true)['evaluados_transferidos'] ?? []) : [];
            $liga = ($ev->id_vinc_suplente && (int) $ev->id_vinc_suplente === (int) $d->id_vinc_delegante)
                || in_array((int) $ev->id_vinc_evaluado, array_map('intval', $detalle), true)
                || DB::table('traslado')->where('id_delegacion', $d->id_delegacion)->where('id_vinc_funcionario', $ev->id_vinc_evaluado)->exists();
            if (! $liga) {
                continue;
            }

            $cargo = $d->id_puesto
                ? DB::table('puesto as p')->join('cargo as c', 'c.id_cargo', '=', 'p.id_cargo')->where('p.id_puesto', $d->id_puesto)->value('c.nombre')
                : null;
            $cargo ??= $d->id_vinc_delegante ? DB::table('vinculacion')->where('id_vinculacion', $d->id_vinc_delegante)->value('cargo') : null;

            return 'Delegado funciones de ' . ($cargo ?: 'cargo no registrado') . ', mediante ' . trim($d->acto_administrativo);
        }

        return null;
    }
}

if (!function_exists('prepararInformeSemestral')) {
    function prepararInformeSemestral(int $idEvaluacion): array
    {
        $evaluacion = DB::table('evaluacion as ev')
            ->join('periodo as p', 'p.id_periodo', '=', 'ev.id_periodo')
            ->join('vinculacion as ve', 've.id_vinculacion', '=', 'ev.id_vinc_evaluado')
            ->join('funcionario as fe', 'fe.id_funcionario', '=', 've.id_funcionario')
            ->join('vinculacion as va', 'va.id_vinculacion', '=', 'ev.id_vinc_evaluador')
            ->join('funcionario as fa', 'fa.id_funcionario', '=', 'va.id_funcionario')
            ->where('ev.id_evaluacion', $idEvaluacion)
            ->select('ev.*', 'p.sistema', 'p.fecha_inicio', 'p.fecha_fin', 'p.id_periodo',
                've.cargo as evaluado_cargo', 've.area as evaluado_area', 've.nivel_jerarquico as evaluado_nivel',
                'fe.nombres as evaluado_nombres', 'fe.apellidos as evaluado_apellidos', 'fe.numero_doc as evaluado_doc',
                'va.cargo as evaluador_cargo', 'va.area as evaluador_area', 'va.nivel_jerarquico as evaluador_nivel',
                'va.codigo_cargo as evaluador_codigo', 'va.grado_cargo as evaluador_grado',
                'fa.nombres as evaluador_nombres', 'fa.apellidos as evaluador_apellidos')
            ->first();

        abort_unless($evaluacion, 404);

        $sistema = strtoupper(trim((string) $evaluacion->sistema));

        $evaluador = (object) [
            'nombres' => $evaluacion->evaluador_nombres,
            'apellidos' => $evaluacion->evaluador_apellidos,
            'cargo' => $evaluacion->evaluador_cargo,
            'area' => $evaluacion->evaluador_area,
            'nivel_jerarquico' => $evaluacion->evaluador_nivel,
            'codigo_cargo' => $evaluacion->evaluador_codigo,
            'grado_cargo' => $evaluacion->evaluador_grado,
        ];

        $evaluado = (object) [
            'nombres' => $evaluacion->evaluado_nombres,
            'apellidos' => $evaluacion->evaluado_apellidos,
            'cargo' => $evaluacion->evaluado_cargo,
            'area' => $evaluacion->evaluado_area,
            'nivel_jerarquico' => $evaluacion->evaluado_nivel,
            'numero_doc' => $evaluacion->evaluado_doc,
        ];

        $periodo = (object) [
            'id_periodo' => $evaluacion->id_periodo,
            'sistema' => $sistema,
            'fecha_inicio' => $evaluacion->fecha_inicio,
            // Retiro dentro del periodo: el informe llega hasta la fecha de corte.
            'fecha_fin' => $evaluacion->fecha_corte ?? $evaluacion->fecha_fin,
            'fecha_fin_periodo' => $evaluacion->fecha_fin,
            'fecha_corte' => $evaluacion->fecha_corte ?? null,
            'motivo_corte' => $evaluacion->motivo_corte ?? null,
        ];

        // Competencias uniendo el catálogo (nombre, afirmación y orden)
        $competencias = DB::table('competencia_evaluada as ce')
            ->join('competencia_catalogo as cc', 'cc.id_competencia', '=', 'ce.id_competencia')
            ->where('ce.id_evaluacion', $idEvaluacion)
            ->orderBy('cc.orden')
            ->get(['cc.nombre as nombre_competencia', 'cc.tipo', 'cc.afirmacion', 'ce.calificacion_definitiva']);

        $competenciasComunes = $competencias->filter(fn ($c) => $c->tipo === 'COMUN')->values();
        $competenciasNivel   = $competencias->filter(fn ($c) => $c->tipo === 'NIVEL_JERARQUICO')->values();

        // Compromisos con metas, observaciones y links de evidencias
        $compromisos = DB::table('compromiso')
            ->where('id_evaluacion', $idEvaluacion)
            ->orderBy('numero_orden')
            ->get(['id_compromiso', 'id_evaluacion', 'numero_orden', 'descripcion', 'porcentaje_peso', 'calificacion_definitiva']);

        $compromisos = $compromisos->map(function ($comp) {
            $comp->metas = DB::table('compromiso_meta')
                ->where('id_compromiso', $comp->id_compromiso)
                ->orderBy('meta')
                ->pluck('meta')
                ->all();

            $observacion = DB::table('compromiso_observacion')
                ->where('id_compromiso', $comp->id_compromiso)
                ->value('texto');
            $comp->observacion = $observacion;

            $comp->links = DB::table('evidencia')
                ->where('id_evaluacion', $comp->id_evaluacion ?? null)
                ->where('id_compromiso', $comp->id_compromiso)
                ->whereNotNull('url_o_ubicacion')
                ->pluck('url_o_ubicacion')
                ->all();

            return $comp;
        });

        // Plan de mejoramiento
        $plan = DB::table('plan_mejoramiento')->where('id_evaluacion', $idEvaluacion)->first();

        // Recursos
        $recursos = DB::table('recurso as r')
            ->leftJoin('vinculacion as vr', 'vr.id_vinculacion', '=', 'r.id_vinc_receptor')
            ->leftJoin('funcionario as fr', 'fr.id_funcionario', '=', 'vr.id_funcionario')
            ->where('r.id_evaluacion', $idEvaluacion)
            ->select('r.*', 'vr.cargo as cargo_receptor', 'fr.nombres as receptor_nombres', 'fr.apellidos as receptor_apellidos')
            ->orderBy('r.fecha_recurso')
            ->get()
            ->map(function ($rec) {
                $rec->evidencias = DB::table('recurso_evidencia')
                    ->where('id_recurso', $rec->id_recurso)
                    ->select('descripcion', 'url', 'origen')
                    ->get();
                return $rec;
            });

        $calculo = calcularNotaEvaluacion($idEvaluacion);
        $notificacion = getNotificacionCalificacion($idEvaluacion);
        $documentoFirmado = getDocumentoNotificacion($idEvaluacion);

        return [
            'tipo_nombre' => $evaluacion->tipo_evaluacion,
            'delegacion_texto' => textoDelegacionDeEvaluacion($idEvaluacion),
            'notificacion_firmada' => $notificacion !== null,
            'fecha_notificacion' => $notificacion->fecha_firma ?? null,
            'documento_notificacion' => $documentoFirmado?->url,
            'sistema' => $sistema,
            'periodo' => $periodo,
            'evaluador' => $evaluador,
            'evaluado' => $evaluado,
            'competencias_comunes' => $competenciasComunes,
            'competencias_nivel' => $competenciasNivel,
            'compromisos' => $compromisos,
            'calculo' => $calculo,
            'plan' => $plan,
            'requiere_plan' => (bool) ($calculo['requiere_plan_mejoramiento'] ?? false),
            'recursos' => $recursos,
            'capacitaciones' => '',
            'logo' => 'data:image/png;base64,' . base64_encode(file_get_contents(public_path('logo-color.png'))),
        ];
    }
}

if (!function_exists('prepararInformeAnual')) {
    function prepararInformeAnual(int $idEvaluacion): array
    {
        $evaluacion = DB::table('evaluacion as ev')
            ->join('periodo as p', 'p.id_periodo', '=', 'ev.id_periodo')
            ->join('vinculacion as ve', 've.id_vinculacion', '=', 'ev.id_vinc_evaluado')
            ->join('vinculacion as va', 'va.id_vinculacion', '=', 'ev.id_vinc_evaluador')
            ->join('funcionario as fa', 'fa.id_funcionario', '=', 'va.id_funcionario')
            ->where('ev.id_evaluacion', $idEvaluacion)
            ->select('ev.*', 'p.sistema', 'p.anio', 'p.fecha_inicio', 'p.fecha_fin', 'p.id_periodo',
                've.id_vinculacion as id_vinc_evaluado',
                'va.cargo as evaluador_cargo', 'va.area as evaluador_area', 'va.nivel_jerarquico as evaluador_nivel',
                'va.codigo_cargo as evaluador_codigo', 'va.grado_cargo as evaluador_grado',
                'fa.nombres as evaluador_nombres', 'fa.apellidos as evaluador_apellidos')
            ->first();

        abort_unless($evaluacion, 404);

        $sistema = strtoupper(trim((string) $evaluacion->sistema));

        $evaluadoInfo = DB::table('vinculacion as ve')
            ->join('funcionario as fe', 'fe.id_funcionario', '=', 've.id_funcionario')
            ->where('ve.id_vinculacion', $evaluacion->id_vinc_evaluado)
            ->select('fe.nombres', 'fe.apellidos', 've.cargo', 've.area', 've.nivel_jerarquico')
            ->first();

        $evaluador = (object) [
            'nombres' => $evaluacion->evaluador_nombres,
            'apellidos' => $evaluacion->evaluador_apellidos,
            'cargo' => $evaluacion->evaluador_cargo,
            'area' => $evaluacion->evaluador_area,
            'nivel_jerarquico' => $evaluacion->evaluador_nivel,
            'codigo_cargo' => $evaluacion->evaluador_codigo,
            'grado_cargo' => $evaluacion->evaluador_grado,
        ];

        $evaluado = (object) [
            'nombres' => $evaluadoInfo->nombres ?? '',
            'apellidos' => $evaluadoInfo->apellidos ?? '',
            'cargo' => $evaluadoInfo->cargo ?? '',
            'area' => $evaluadoInfo->area ?? '',
            'nivel_jerarquico' => $evaluadoInfo->nivel_jerarquico ?? '',
        ];

        $periodo = (object) [
            'id_periodo' => $evaluacion->id_periodo,
            'sistema' => $sistema,
            'fecha_inicio' => $evaluacion->fecha_inicio,
            'fecha_fin' => $evaluacion->fecha_fin,
            'fecha_fin_periodo' => $evaluacion->fecha_fin,
            'fecha_corte' => null,
            'motivo_corte' => null,
        ];

        // Obtener la calificación consolidada de ambos semestres (semestrales u horas parciales prorrateadas)
        $sem1Data = obtenerNotaSemestreConsolidada((int) $evaluacion->id_vinc_evaluado, (int) $evaluacion->anio, $sistema, 1);
        $sem2Data = obtenerNotaSemestreConsolidada((int) $evaluacion->id_vinc_evaluado, (int) $evaluacion->anio, $sistema, 2);

        $notaSemA = $sem1Data['nota'] ?? null;
        $notaSemB = $sem2Data['nota'] ?? null;

        // Retiro dentro del semestre B: el periodo del informe llega hasta la fecha de corte.
        $corte = DB::table('evaluacion')
            ->where('id_vinc_evaluado', $evaluacion->id_vinc_evaluado)
            ->where('id_periodo', $evaluacion->id_periodo)
            ->whereNotNull('fecha_corte')
            ->orderByDesc('fecha_corte')
            ->first(['fecha_corte', 'motivo_corte']);
        if ($corte) {
            $periodo->fecha_fin = $corte->fecha_corte;
            $periodo->fecha_corte = $corte->fecha_corte;
            $periodo->motivo_corte = $corte->motivo_corte;
        }

        // Consolidado anual en la escala institucional de 1.0 a 5.0 con un decimal.
        $notaAnual = null;
        if ($notaSemA !== null && $notaSemB !== null) {
            $notaAnual = redondearEscala(($notaSemA + $notaSemB) / 2);
        } elseif ($notaSemA === null && $notaSemB !== null) {
            $notaAnual = redondearEscala($notaSemB);
        }

        $categoria = $notaAnual !== null ? nivelEscalaCalificacion($notaAnual) : '';

        // Trazabilidad de la notificación: se consolida la de cada semestre,
        // de modo que el informe anual deje constancia de en cuál de los dos
        // semestres el funcionario firmó su nota.
        $notificaciones = [];
        foreach ([['A', $sem1Data], ['B', $sem2Data]] as [$sem, $data]) {
            $idEvalSem = $data['id_evaluacion'] ?? null;
            $firma = $idEvalSem ? getNotificacionCalificacion((int) $idEvalSem) : null;
            if ($firma) {
                $notificaciones[] = [
                    'semestre' => $sem,
                    'fecha_firma' => $firma->fecha_firma,
                    'documento' => getDocumentoNotificacion((int) $idEvalSem)?->url,
                ];
            }
        }

        return [
            'sistema' => $sistema,
            'delegaciones_texto' => collect([$idEvaluacion, $sem1Data['id_evaluacion'] ?? null, $sem2Data['id_evaluacion'] ?? null])
                ->filter()->unique()->map(fn ($id) => textoDelegacionDeEvaluacion((int) $id))->filter()->unique()->values()->all(),
            'notificaciones' => $notificaciones,
            'periodo' => $periodo,
            'evaluador' => $evaluador,
            'evaluado' => $evaluado,
            'importada_a' => ($sem1Data['tipo'] ?? null) === 'IMPORTADA',
            'importada_b' => ($sem2Data['tipo'] ?? null) === 'IMPORTADA',
            'tiene_semestre_a' => ($sem1Data !== null && $sem1Data['nota'] !== null),
            'tiene_semestre_b' => ($sem2Data !== null && $sem2Data['nota'] !== null),
            'id_evaluacion_semestre_a' => $sem1Data['id_evaluacion'] ?? null,
            'id_evaluacion_semestre_b' => $sem2Data['id_evaluacion'] ?? null,
            'nota_semestre_a' => $notaSemA,
            'nota_semestre_b' => $notaSemB,
            'nota_anual' => $notaAnual,
            'categoria' => $categoria,
            'capacitaciones' => '',
            'logo' => 'data:image/png;base64,' . base64_encode(file_get_contents(public_path('logo-color.png'))),
        ];
    }
}

if (!function_exists('descargarInformePdf')) {
    function descargarInformePdf(string $vista, array $info, string $filename, string $orientacion = 'portrait')
    {
        $generadoEn = now('America/Bogota');
        $html = view($vista, compact('info', 'generadoEn'))->render();

        $options = new \Dompdf\Options();
        $options->set('isRemoteEnabled', true);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('defaultFont', 'DejaVu Sans');

        $dompdf = new \Dompdf\Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', $orientacion);
        $dompdf->render();

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Cache-Control' => 'no-store',
        ]);
    }
}

// --- GET: Informe semestral en PDF (evaluado de la evaluación o su evaluador) ---
Route::get('/evaluaciones/{id}/informe', function (int $id) {
    abort_unless(session()->has('usuario_autenticado'), 403);

    $evaluacion = DB::table('evaluacion')->where('id_evaluacion', $id)->first();
    abort_unless($evaluacion, 404);

    abort_unless(puedeDescargarInforme($id), 403, 'No tienes permisos para descargar el informe de esta evaluación.');

    $info = prepararInformeSemestral($id);
    $nombre = 'Informe_Evaluacion_Semestral_' . $id . '.pdf';

    return descargarInformePdf('reportes.informe-semestral', $info, $nombre, 'landscape');
})->name('evaluaciones.informe');

// --- GET: Informe anual en PDF (solo en semestre 2; promedia ambos semestres) ---
Route::get('/evaluaciones/{id}/informe-anual', function (int $id) {
    abort_unless(session()->has('usuario_autenticado'), 403);

    $evaluacion = DB::table('evaluacion')->where('id_evaluacion', $id)->first();
    abort_unless($evaluacion, 404);

    abort_unless(puedeDescargarInforme($id), 403, 'No tienes permisos para descargar el informe de esta evaluación.');

    // El consolidado anual es el promedio de los dos semestres: en el semestre 1
    // no aplica, por eso la opción no se ofrece y aquí se bloquea la descarga.
    abort_unless(
        informeAnualDisponible($id),
        403,
        'El informe anual solo está disponible en el segundo semestre, cuando ya existe nota consolidada de ambos semestres.'
    );

    $info = prepararInformeAnual($id);
    $nombre = 'Informe_Evaluacion_Anual_' . $id . '.pdf';

    return descargarInformePdf('reportes.informe-anual', $info, $nombre, 'portrait');
})->name('evaluaciones.informe-anual');

// --- NOTIFICACIONES (Admin) ---
Route::get('/admin/notificaciones', function () {
    abort_unless(session('usuario_autenticado.rol_activo') === 'admin', 403);

    $notificaciones = notificacionesTalentoHumano()
        ->orderByDesc('created_at')
        ->limit(50)
        ->get();

    $noLeidas = notificacionesTalentoHumano()->where('leida', false)->count();

    return response()->json([
        'notificaciones' => $notificaciones,
        'no_leidas' => $noLeidas,
    ]);
})->name('admin.notificaciones');

Route::post('/admin/notificaciones/marcar-leidas', function () {
    abort_unless(session('usuario_autenticado.rol_activo') === 'admin', 403);

    notificacionesTalentoHumano()->where('leida', false)->update(['leida' => true]);

    return response()->json(['ok' => true]);
})->name('admin.notificaciones.marcar leidas');

// --- NOTIFICACIONES PERSONALES (S14: evaluado y evaluador) ---
Route::get('/mis-notificaciones', function () {
    $idUsuario = session('usuario_autenticado.id_usuario');
    abort_unless($idUsuario, 403);

    if (! Schema::hasColumn('notificacion', 'id_usuario_destino')) {
        return response()->json(['notificaciones' => [], 'no_leidas' => 0]);
    }

    return response()->json([
        'notificaciones' => DB::table('notificacion')->where('id_usuario_destino', $idUsuario)->orderByDesc('created_at')->limit(50)->get(),
        'no_leidas' => DB::table('notificacion')->where('id_usuario_destino', $idUsuario)->where('leida', false)->count(),
    ]);
})->name('notificaciones.personales');

Route::post('/mis-notificaciones/marcar-leidas', function () {
    $idUsuario = session('usuario_autenticado.id_usuario');
    abort_unless($idUsuario, 403);

    if (Schema::hasColumn('notificacion', 'id_usuario_destino')) {
        DB::table('notificacion')->where('id_usuario_destino', $idUsuario)->where('leida', false)->update(['leida' => true]);
    }

    return response()->json(['ok' => true]);
})->name('notificaciones.personales.marcar-leidas');

// ============================================================================
// CONFIGURACIÓN DEL SISTEMA / ENCUESTA DE CAPACITACIÓN
// ============================================================================
if (!function_exists('getConfiguracion')) {
    function getConfiguracion(string $clave, $default = null) {
        if (!Schema::hasTable('configuracion_sistema')) {
            return $default;
        }
        return DB::table('configuracion_sistema')->where('clave', $clave)->value('valor') ?? $default;
    }
}

if (!function_exists('setConfiguracion')) {
    function setConfiguracion(string $clave, ?string $valor, ?string $descripcion = null): void {
        if (!Schema::hasTable('configuracion_sistema')) {
            return;
        }
        DB::table('configuracion_sistema')->updateOrInsert(
            ['clave' => $clave],
            [
                'valor' => $valor,
                'descripcion' => $descripcion,
                'updated_at' => now(),
            ]
        );
    }
}

Route::post('/admin/configuracion/encuesta-capacitacion', function (Request $request) {
    abort_unless(session('usuario_autenticado.rol_activo') === 'admin', 403);

    $url = trim((string) $request->input('url', ''));
    $activa = $request->boolean('activa', true) ? '1' : '0';

    if ($url !== '') {
        abort_unless(
            strlen($url) <= 1000 && filter_var($url, FILTER_VALIDATE_URL) !== false,
            422,
            'Indica un enlace válido para la encuesta (por ejemplo https://forms.google.com/...).'
        );
        $esquema = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        abort_unless(
            in_array($esquema, ['http', 'https'], true),
            422,
            'El enlace de la encuesta debe empezar por http:// o https://.'
        );
    }

    setConfiguracion('encuesta_capacitacion_url', $url !== '' ? $url : null, 'Enlace a la encuesta externa de necesidades de capacitación');
    setConfiguracion('encuesta_capacitacion_activa', $activa, 'Indica si la encuesta de capacitación está habilitada para los evaluados');

    return response()->json([
        'success' => true,
        'message' => 'Configuración de la encuesta de capacitación guardada exitosamente.',
        'encuesta' => [
            'url' => $url !== '' ? $url : null,
            'activa' => $activa === '1',
        ],
    ]);
})->name('admin.configuracion.encuesta-capacitacion');

