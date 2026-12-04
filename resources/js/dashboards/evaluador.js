/**
 * Evaluador Dashboard JS Module
 */
import { escapeHtml, fetchJson, parseErrorMessage, showInlineMessage, navegarMenu, renderResultado, actualizarFaseLabel, getEscala, renderEnlacesRecurso, abrirModalDecisionRecurso, recordarSeleccion, seleccionRecordada, volvioDeUnaAccion, CLAVE_EVALUACION, avisar, confirmarAccion } from './common.js';

/**
 * Atributos min/max/step de los campos de nota, derivados de la escala
 * institucional publicada por el servidor (1.0 a 5.0 con sus decimales). Evita
 * dejar los topes de la escala escritos a mano en cada plantilla de entrada.
 */
function attrsEscala() {
    const e = getEscala();
    const min = e?.minimo ?? 1;
    const max = e?.maximo ?? 5;
    const dec = e?.decimales ?? 1;
    return `min="${min}" max="${max}" step="${e?.step ?? (dec === 1 ? '0.1' : '0.01')}"`;
}

let selectedEvaluacionId = null;
let selectedEstadoEvaluacion = null;
let selectedEvaluacionData = null;
let selectedEvaluacionEjes = {};
let selectedPlanData = null;
let compromisosActuales = [];
let compromisosColapsados = new Set();
let evidenciasPendientesCount = 0;

const EJE_LABELS = {
    DOCENCIA: 'Docencia',
    INVESTIGACION: 'Investigación',
    PROYECCION_SOCIAL: 'Proyección Social',
};

export function badgeDecisionRecurso(decision) {
    if (decision === 'PENDIENTE') return '<span class="text-[10px] font-bold uppercase rounded-full px-2.5 py-1 bg-amber-50 text-amber-700">Pendiente</span>';
    if (decision === 'APROBADO') return '<span class="text-[10px] font-bold uppercase rounded-full px-2.5 py-1 bg-emerald-50 text-emerald-700">Aprobado</span>';
    return '<span class="text-[10px] font-bold uppercase rounded-full px-2.5 py-1 bg-red-50 text-red-600">Negado</span>';
}

export function badgeEstadoAprobacion(estado) {
    const label = estado || 'PENDIENTE';
    const cls = label === 'APROBADA' ? 'bg-[#EAF2EF] text-[#00594E]' : (label === 'RECHAZADA' ? 'bg-red-50 text-red-600' : 'bg-amber-50 text-amber-700');
    return `<span class="inline-block mt-1 text-[9px] font-bold uppercase px-2 py-0.5 rounded-full ${cls}">${label}</span>`;
}

export function calcularObjetivoCompromisos(ev, ejes = {}) {
    const ponderacionesConfig = window.APP_CONFIG?.ponderacionesConfig || {};
    const sistema = String(ev?.sistema || '').trim().toUpperCase();
    const config = ponderacionesConfig[sistema] || ponderacionesConfig.RENDIMIENTO_LABORAL || {};
    let objetivo = parseFloat(config.peso_compromisos ?? 80);

    if (sistema === 'ACUERDO_GESTION' && ev?.aplica_eje_misional) {
        if (!ejes?.investigacion) objetivo += parseFloat(config.peso_investigacion ?? 0);
        if (!ejes?.proyeccion_social) objetivo += parseFloat(config.peso_proyeccion_social ?? 0);
    } else if (sistema === 'ACUERDO_GESTION' && !ev?.aplica_eje_misional) {
        objetivo += parseFloat(config.peso_docencia ?? 0) + parseFloat(config.peso_investigacion ?? 0) + parseFloat(config.peso_proyeccion_social ?? 0);
    }

    return Math.max(0, objetivo);
}

export function actualizarPeriodoSeleccionado(persona) {
    if (!persona) return;
    const periodosDisponibles = window.APP_CONFIG?.periodosDisponibles || [];
    const sistema = String(persona.sistema_evaluacion || '').trim().toUpperCase();
    const cicloSelect = document.getElementById('apertura-ciclo-select');
    const tipo = cicloSelect ? cicloSelect.value : 'SEMESTRE_1';

    let semestreTarget = 1;
    if (tipo === 'SEMESTRE_2') semestreTarget = 2;

    let periodo = null;
    if (tipo === 'SEMESTRE_1' || tipo === 'SEMESTRE_2') {
        periodo = periodosDisponibles.find(p => p.estado === 'ABIERTO' && String(p.sistema || '').trim().toUpperCase() === sistema && Number(p.semestre) === semestreTarget);
    } else {
        periodo = periodosDisponibles.find(p => p.estado === 'ABIERTO' && String(p.sistema || '').trim().toUpperCase() === sistema);
    }

    const aperturaIdPeriodo = document.getElementById('apertura-id-periodo');
    const aperturaPeriodo = document.getElementById('apertura-periodo');
    const aperturaVigencia = document.getElementById('apertura-vigencia');
    const aperturaCiclo = document.getElementById('apertura-ciclo');
    const aperturaAviso = document.getElementById('apertura-aviso-periodo');

    if (periodo) {
        if (aperturaIdPeriodo) aperturaIdPeriodo.value = periodo.id_periodo;
        if (aperturaPeriodo) aperturaPeriodo.innerText = `${periodo.sistema} (${periodo.anio}-${Number(periodo.semestre) === 1 ? 'A' : 'B'})`;
        if (aperturaVigencia) aperturaVigencia.innerText = `${periodo.fecha_inicio || '-'} a ${periodo.fecha_fin || '-'}`;
        if (aperturaCiclo && cicloSelect) aperturaCiclo.innerText = cicloSelect.options[cicloSelect.selectedIndex].text;
        if (aperturaAviso) aperturaAviso.innerText = 'El periodo se asigna automáticamente según el tipo de acuerdo y ciclo.';
    } else {
        if (aperturaIdPeriodo) aperturaIdPeriodo.value = '';
        if (aperturaPeriodo) aperturaPeriodo.innerText = 'No hay periodo abierto para este sistema y ciclo';
        if (aperturaVigencia) aperturaVigencia.innerText = '-';
        if (aperturaCiclo && cicloSelect) aperturaCiclo.innerText = cicloSelect.options[cicloSelect.selectedIndex].text;
        if (aperturaAviso) aperturaAviso.innerText = 'No hay un periodo abierto activo para este ciclo. Pide al administrador que abra el periodo.';
    }
}

export function cambiarCicloEvaluador() {
    const cicloSelect = document.getElementById('apertura-ciclo-select');
    const tipo = cicloSelect ? cicloSelect.value : 'SEMESTRE_1';
    const bloqueDias = document.getElementById('apertura-dias-laborados');
    const inputDias = document.getElementById('apertura-dias-laborados-input');
    const resumenDias = document.getElementById('apertura-dias-resumen');
    const esParcial = tipo === 'PARCIAL';

    if (bloqueDias) bloqueDias.classList.toggle('hidden', !esParcial);

    if (inputDias) {
        inputDias.value = esParcial && selectedEvaluacionData
            ? (selectedEvaluacionData.dias_periodo_parcial || '')
            : '';
    }

    if (resumenDias) {
        const dias = esParcial ? (selectedEvaluacionData?.dias_periodo_parcial ?? null) : null;
        resumenDias.innerText = dias ? `${dias} días` : (esParcial ? 'Por definir' : 'Opcional');
    }

    actualizarPeriodoSeleccionado(selectedEvaluacionData);
}

export function seleccionarPersonaEvaluador(card, persona) {
    selectedEvaluacionData = persona;
    const nombreCompleto = `${persona.nombres || ''} ${persona.apellidos || ''}`.trim();
    const sistema = String(persona.sistema_evaluacion || '').trim().toUpperCase();

    const setText = (id, value) => {
        const node = document.getElementById(id);
        if (node) node.innerText = value;
    };
    const panel = document.getElementById('panel-apertura-evaluacion');
    if (panel) panel.classList.remove('hidden');
    setText('empleado-avatar', ((persona.nombres?.[0] || '') + (persona.apellidos?.[0] || '')).toUpperCase() || '--');
    setText('empleado-nombre', nombreCompleto || 'Selecciona una persona');
    setText('empleado-cargo', `${persona.cargo || 'Sin cargo'} - ${persona.area || 'Sin área'}`);
    setText('empleado-documento', persona.numero_doc || persona.codigo_cargo || '-');
    setText('empleado-area', persona.area || '-');
    setText('empleado-cargo-vinc', persona.cargo || '-');
    setText('empleado-vinculacion', persona.tipo_vinculacion || '-');
    setText('empleado-nivel', persona.nivel_jerarquico || '-');
    setText('empleado-sistema', persona.sistema_evaluacion || '-');
    setText('empleado-ingreso', persona.fecha_ingreso || '-');
    setText('empleado-estado', persona.es_evaluador ? 'Evaluador' : 'Activo');
    setText('apertura-nombre', nombreCompleto || 'Selecciona una persona');
    setText('apertura-detalle', `Tipo de acuerdo: ${persona.sistema_evaluacion || '-'}`);
    setText('apertura-sistema', sistema === 'RENDIMIENTO_LABORAL' ? 'RL' : (sistema === 'ACUERDO_GESTION' ? 'AG' : (persona.sistema_evaluacion || '-')));

    const aperturaIdVinc = document.getElementById('apertura-id-vinc');
    const cicloSelect = document.getElementById('apertura-ciclo-select');
    const aperturaEjes = document.getElementById('apertura-ejes-misionales');
    const aperturaEjeInv = document.getElementById('apertura-eje-investigacion');
    const aperturaEjeProy = document.getElementById('apertura-eje-proyeccion');

    if (aperturaIdVinc) aperturaIdVinc.value = persona.id_vinculacion || '';
    if (cicloSelect) cicloSelect.value = 'SEMESTRE_1';
    if (cicloSelect) {
        const opcionParcial = cicloSelect.querySelector('option[value="PARCIAL"]');
        if (persona.tiene_periodo_parcial && !opcionParcial) {
            const nuevaOpcionParcial = document.createElement('option');
            nuevaOpcionParcial.value = 'PARCIAL';
            nuevaOpcionParcial.textContent = 'Parcial';
            cicloSelect.appendChild(nuevaOpcionParcial);
        } else if (!persona.tiene_periodo_parcial && opcionParcial) {
            opcionParcial.remove();
        }
    }
    if (aperturaEjeInv) aperturaEjeInv.checked = false;
    if (aperturaEjeProy) aperturaEjeProy.checked = false;
    if (aperturaEjes) {
        aperturaEjes.classList.toggle('hidden', !(sistema === 'ACUERDO_GESTION' && !!persona.aplica_eje_misional));
    }

    actualizarPeriodoSeleccionado(selectedEvaluacionData);
    cambiarCicloEvaluador();
    document.querySelectorAll('.evaluado-card').forEach(el => el.classList.remove('ring-[#00594E]', 'ring-2'));
    if (card) card.classList.add('ring-2', 'ring-[#00594E]');
}

export function cambiarTabEvaluador(tab) {
    const tabs = ['compromisos', 'competencias', 'ejes', 'recursos'];
    tabs.forEach(t => {
        const panel = document.getElementById(`tab-evaluador-${t}`);
        if (panel) panel.classList.toggle('hidden', t !== tab);
        const btn = document.getElementById(`tabbtn-evaluador-${t}`);
        if (btn) btn.classList.toggle('active', t === tab);
    });
    if (tab === 'competencias' && selectedEvaluacionData) cargarCompetenciasEvaluador(selectedEvaluacionData);
    if (tab === 'ejes' && selectedEvaluacionData) cargarEjesEvaluador(selectedEvaluacionData);
    if (tab === 'recursos' && selectedEvaluacionData) cargarPlanMejoramientoEvaluador(selectedEvaluacionData);
}

// Evaluación abierta antes de la recarga; se lee ahora para que la apertura automática de la primera no la pise.
const evaluacionRecordada = volvioDeUnaAccion() ? seleccionRecordada(CLAVE_EVALUACION) : null;

export function abrirConcertacionEvaluador(card, ev) {
    pendientesCalificacion = null;
    selectedEvaluacionId = ev.id_evaluacion;
    recordarSeleccion(CLAVE_EVALUACION, ev.id_evaluacion);
    selectedEstadoEvaluacion = ev.estado;
    selectedEvaluacionData = ev;
    selectedEvaluacionEjes = {};
    compromisosColapsados = new Set();
    evidenciasPendientesCount = 0;

    const panel = document.getElementById('panel-concertacion-evaluador');
    const empty = document.getElementById('panel-concertacion-evaluador-empty');
    if (empty) empty.classList.add('hidden');
    if (panel) panel.classList.remove('hidden');

    const setText = (id, value) => {
        const node = document.getElementById(id);
        if (node) node.innerText = value;
    };
    setText('concertacion-nombre', `${ev.evaluado_nombres || ''} ${ev.evaluado_apellidos || ''}`.trim());
    setText('concertacion-detalle', `${ev.evaluado_cargo || '-'} - ${ev.evaluado_area || '-'}`);
    setText('concertacion-sistema', ev.sistema === 'RENDIMIENTO_LABORAL' ? 'RL' : (ev.sistema === 'ACUERDO_GESTION' ? 'AG' : ev.sistema));

    const resultado = document.getElementById('resultado-calculo-evaluador');
    if (resultado) {
        if (ev.estado === 'CALIFICADA' || Number(ev.fase_actual || 3) >= 4) {
            resultado.classList.remove('hidden');
            previsualizarCalculoEvaluador();
        } else {
            resultado.classList.add('hidden');
            resultado.innerHTML = '';
        }
    }

    const formFirmar = document.getElementById('form-firmar-evaluacion');
    if (formFirmar) formFirmar.action = `/evaluaciones/${ev.id_evaluacion}/firmar`;

    // El impedimento procede desde la concertación hasta antes de calificar
    // (incluye seguimiento y evidencias). Calificada, la vía son los recursos.
    const btnImpedimento = document.getElementById('btn-impedimento-evaluador');
    const modalImpedimento = document.getElementById('modal-impedimento');
    const puedeDeclararImpedimento = ev.estado === 'EN_PROCESO'
        && Number(ev.fase_actual || 1) < 5
        && !(ev.es_traslado || ev.bloqueado_por_impedimento);
    if (btnImpedimento) btnImpedimento.classList.toggle('hidden', !puedeDeclararImpedimento);
    if (!puedeDeclararImpedimento && modalImpedimento) modalImpedimento.classList.add('hidden');

    // Solicitud de modificación de compromisos por incapacidad (S10):
    // solo visible cuando la concertación ya está firmada y no está calificada.
    const seccionSolMod = document.getElementById('seccion-solicitar-modificacion-evaluador');
    const modalSolMod = document.getElementById('modal-solicitud-modificacion');
    const puedeSolicitarMod = !!ev.concertacion_firmada && ev.estado !== 'CALIFICADA' && !(ev.es_traslado || ev.bloqueado_por_impedimento);
    if (seccionSolMod) seccionSolMod.classList.toggle('hidden', !puedeSolicitarMod);
    if (!puedeSolicitarMod && modalSolMod) modalSolMod.classList.add('hidden');

    // Evaluación creada por error: se puede eliminar mientras la concertación
    // no esté firmada. El servidor vuelve a validar todas las condiciones.
    const seccionEliminar = document.getElementById('seccion-eliminar-evaluacion');
    const modalEliminar = document.getElementById('modal-eliminar-evaluacion');
    const puedeEliminar = ev.estado === 'EN_PROCESO'
        && !ev.concertacion_firmada
        && Number(ev.fase_actual || 1) < 3
        && !ev.es_traslado
        && ev.estado_impedimento == null;
    if (seccionEliminar) seccionEliminar.classList.toggle('hidden', !puedeEliminar);
    if (modalEliminar) modalEliminar.classList.add('hidden');

    const avisoTraslado = document.getElementById('aviso-traslado-evaluador');
    if (avisoTraslado) avisoTraslado.classList.toggle('hidden', !(ev.es_traslado || ev.bloqueado_por_impedimento));

    const avisoDelegacion = document.getElementById('aviso-delegacion-evaluador');
    if (avisoDelegacion) {
        const titular = ev.id_vinc_suplente ? `${ev.suplente_nombres || ''} ${ev.suplente_apellidos || ''}`.trim() : '';
        const label = document.getElementById('delegacion-titular-nombre');
        if (label) label.textContent = titular;
        avisoDelegacion.classList.toggle('hidden', !ev.id_vinc_suplente);
    }
    

    // Remueve mensaje de desacuerdo anterior si existe
    const oldDesacuerdo = document.getElementById('aviso-desacuerdo-evaluador');
    if (oldDesacuerdo) oldDesacuerdo.remove();
    
    // Banner Impedimento
    const oldImpedimento = document.getElementById('aviso-impedimento-evaluador');
    if (oldImpedimento) oldImpedimento.remove();
    // Solo una solicitud PENDIENTE bloquea: al aprobarla la evaluación ya queda reasignada.
    const impedimentoBloquea = ev.estado_impedimento === 'PENDIENTE';
    ev.bloqueado_por_impedimento = impedimentoBloquea;

    if (impedimentoBloquea && avisoTraslado) {
        const texto = 'Impedimento / Recusación en revisión por Talento Humano.';
        avisoTraslado.insertAdjacentHTML('beforebegin', `
            <div id="aviso-impedimento-evaluador" class="mt-4 flex items-start gap-2 rounded-2xl border border-amber-200 bg-amber-50 p-3 text-xs font-semibold text-amber-700">
                <span class="material-symbols-outlined text-base shrink-0">front_hand</span>
                <div>
                    <p class="font-bold uppercase tracking-wider text-[10px] text-amber-500 mb-0.5">Evaluación bloqueada</p>
                    <p class="whitespace-pre-wrap">${texto} No puedes modificar esta evaluación.</p>
                </div>
            </div>
        `);
    }

    // Cambio de evaluador programado (traslado o delegación): Talento Humano lo
    // confirma cuando este tramo tenga nota.
    const oldTrasladoProgramado = document.getElementById('aviso-traslado-programado');
    if (oldTrasladoProgramado) oldTrasladoProgramado.remove();
    if (ev.traslado_programado_fecha && ev.estado === 'EN_PROCESO' && avisoTraslado) {
        const diasTramo = ev.traslado_programado_dias ? ` (${escapeHtml(String(ev.traslado_programado_dias))} días)` : '';
        avisoTraslado.insertAdjacentHTML('beforebegin', `
            <div id="aviso-traslado-programado" class="mt-4 flex items-start gap-2 rounded-2xl border border-sky-200 bg-sky-50 p-3 text-xs font-semibold text-sky-800">
                <span class="material-symbols-outlined text-base shrink-0">swap_horiz</span>
                <div>
                    <p class="font-bold uppercase tracking-wider text-[10px] text-sky-600 mb-0.5">Cambio de evaluador programado · ${escapeHtml(ev.traslado_programado_fecha)}</p>
                    <p>Por un traslado o una delegación, este funcionario cambiará de evaluador. Concierta y califica esta evaluación por el tramo laborado${diasTramo} para que Talento Humano pueda confirmar el cambio.</p>
                </div>
            </div>
        `);
    }

    if (ev.desacuerdo_evaluado && avisoTraslado) {

        avisoTraslado.insertAdjacentHTML('beforebegin', `
            <div id="aviso-desacuerdo-evaluador" class="mt-4 flex items-start gap-2 rounded-2xl border border-red-200 bg-red-50 p-3 text-xs font-semibold text-red-700">
                <span class="material-symbols-outlined text-base shrink-0">gavel</span>
                <div>
                    <p class="font-bold uppercase tracking-wider text-[10px] text-red-500 mb-0.5">El evaluado reportó un desacuerdo</p>
                    <p class="whitespace-pre-wrap">${escapeHtml(ev.desacuerdo_evaluado)}</p>
                </div>
            </div>
        `);
    }

    const formNuevoComp = document.getElementById('compromiso-formulario-evaluador-contenedor');
    if (formNuevoComp) formNuevoComp.classList.toggle('hidden', !!(ev.es_traslado || ev.bloqueado_por_impedimento) || !!ev.concertacion_firmada);

    const tabBtnEjes = document.getElementById('tabbtn-evaluador-ejes');
    const vistaEjes = document.getElementById('ejes-misionales-vista-evaluador');
    if (tabBtnEjes) tabBtnEjes.classList.add('hidden');
    if (vistaEjes) vistaEjes.classList.add('hidden');

    cambiarTabEvaluador('compromisos');

    fetchJson(`/evaluaciones/${ev.id_evaluacion}/ejes`)
        .then(res => res.json())
        .then(ejes => {
            selectedEvaluacionEjes = ejes || {};
            const aplica = ev.sistema === 'ACUERDO_GESTION' && !!ev.aplica_eje_misional;
            if (aplica && vistaEjes) {
                vistaEjes.classList.remove('hidden');
                document.getElementById('eje-vista-investigacion')?.classList.toggle('hidden', !ejes.investigacion);
                document.getElementById('eje-vista-proyeccion')?.classList.toggle('hidden', !ejes.proyeccion_social);
                document.getElementById('eje-vista-ninguno')?.classList.toggle('hidden', !!(ejes.investigacion || ejes.proyeccion_social));
            }
            if (aplica && tabBtnEjes) tabBtnEjes.classList.remove('hidden');
            cargarCompromisosEvaluador(ev, ejes);
        })
        .catch(() => cargarCompromisosEvaluador(ev, {}));

    cargarRecursosEvaluador(ev);
    cargarPlanMejoramientoEvaluador(ev);

    document.querySelectorAll('.evaluacion-evaluador-card').forEach(el => el.classList.remove('ring-2', 'ring-[#00594E]'));
    if (card) card.classList.add('ring-2', 'ring-[#00594E]');
}

export function recargarSoloEvidenciasEvaluador() {
    if (!selectedEvaluacionId || !selectedEvaluacionData) return;

    fetchJson(`/evaluaciones/${selectedEvaluacionId}/compromisos`)
        .then(res => res.json())
        .then(payload => {
            const evidencias = payload.evidencias || [];
            evidenciasPendientesCount = evidencias.filter(e => e.estado_aprobacion === 'PENDIENTE').length;
            const grupos = evidencias.reduce((g, e) => {
                const k = String(e.id_compromiso || '');
                if (!g[k]) g[k] = [];
                g[k].push(e);
                return g;
            }, {});

            const ev = selectedEvaluacionData;
            const bloqueada = !ev.concertacion_firmada || ev.estado === 'CALIFICADA' || !!(ev.es_traslado || ev.bloqueado_por_impedimento) || Number(ev.fase_actual || 3) < 4;
            Object.keys(grupos).forEach(compromisoId => {
                const contenedor = document.getElementById(`evidencias-list-evaluador-${compromisoId}`);
                if (contenedor) {
                    contenedor.innerHTML = renderEvidenciasEvaluadorAccion(grupos[compromisoId], bloqueada);
                }
            });
            sincronizarBloqueosCalificacionEvaluador();
        })
        .catch(() => {});
}

export function renderEvidenciasEvaluadorAccion(evidencias = [], bloqueada = false) {
    if (!evidencias.length) {
        return '<div class="text-[11px] text-slate-400">Sin evidencias registradas para este compromiso.</div>';
    }

    return evidencias.map(evidencia => {
        const estado = evidencia.estado_aprobacion || 'PENDIENTE';
        const acciones = (estado === 'PENDIENTE' && !bloqueada) ? `
            <div class="flex gap-1.5 shrink-0">
                <button type="button" onclick="aprobarEvidencia(${evidencia.id_evidencia}, 'APROBADA')" class="text-[10px] font-bold px-2 py-1 rounded-lg bg-[#EAF2EF] text-[#00594E] hover:brightness-95">Aprobar</button>
                <button type="button" onclick="aprobarEvidencia(${evidencia.id_evidencia}, 'RECHAZADA')" class="text-[10px] font-bold px-2 py-1 rounded-lg bg-red-50 text-red-600 hover:brightness-95">Rechazar</button>
            </div>` : '';
        return `
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 rounded-lg border border-slate-100 bg-slate-50 px-3 py-2">
                <div class="min-w-0">
                    <p class="text-[11px] font-bold text-slate-700 truncate">${escapeHtml(evidencia.descripcion || 'Evidencia registrada')}</p>
                    <p class="text-[10px] text-slate-400">${escapeHtml(evidencia.fecha_inclusion || '')}</p>
                    ${badgeEstadoAprobacion(estado)}
                    ${estado === 'RECHAZADA' && evidencia.observacion_aprobacion ? `<p class="text-[10px] text-red-600 mt-1">${escapeHtml(evidencia.observacion_aprobacion)}</p>` : ''}
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <a class="inline-flex items-center gap-1 text-[11px] font-bold text-[#00594E] hover:underline" href="${escapeHtml(evidencia.url_o_ubicacion || '#')}" target="_blank" rel="noopener noreferrer">
                        <span class="material-symbols-outlined text-sm">open_in_new</span><span>Abrir</span>
                    </a>
                    ${acciones}
                </div>
            </div>`;
    }).join('');
}

export async function aprobarEvidencia(idEvidencia, decision) {
    if (!selectedEvaluacionId) return;

    let observacion = '';
    if (decision === 'RECHAZADA') {
        const motivo = prompt('Motivo del rechazo:');
        if (motivo === null) return;
        if (!motivo.trim()) { avisar('Debes indicar un motivo para rechazar la evidencia.'); return; }
        observacion = motivo.trim();
        if (!await confirmarAccion('¿Confirmas rechazar esta evidencia? Esta decisión quedará registrada.')) return;
    } else {
        if (!await confirmarAccion('¿Confirmas aprobar esta evidencia? Esta decisión quedará registrada.')) return;
    }

    fetchJson(`/evaluaciones/${selectedEvaluacionId}/evidencias/${idEvidencia}/aprobar`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ decision, observacion }),
    })
        .then(async res => {
            const payload = await res.json().catch(() => ({}));
            if (!res.ok) { avisar(payload.message || 'No se pudo registrar la decisión.'); return; }
            if (payload.fase_actual && selectedEvaluacionData) {
                selectedEvaluacionData = { ...selectedEvaluacionData, fase_actual: payload.fase_actual };
                actualizarFaseLabel(selectedEvaluacionId, payload.fase_actual, 'evaluador');
                if (payload.fase_actual === 3) {
                    ocultarBotonesCalificacion();
                }
                recargarSoloEvidenciasEvaluador();
                mostrarAvisoSinEvidenciasConfirmadas();
            } else {
                recargarSoloEvidenciasEvaluador();
            }
        })
        .catch(() => {});
}

export function renderObservacionEvaluador(compromiso, observacion = null, bloqueadaPorCierre = false, bloqueadaPorNotaFinal = false) {
    const id = compromiso.id_compromiso;
    const texto = observacion?.texto || '';
    const confirmada = !!observacion?.confirmada;
    const bloqueada = confirmada || bloqueadaPorCierre || bloqueadaPorNotaFinal;
    const estado = confirmada
        ? `Confirmada${observacion?.fecha_confirmacion ? ` el ${escapeHtml(observacion.fecha_confirmacion)}` : ''}`
        : (bloqueadaPorCierre ? 'Disponible tras firmar la concertación' : (bloqueadaPorNotaFinal ? 'Congelada tras la nota final' : (texto ? 'Borrador guardado' : 'Sin observación')));
    const botones = confirmada
        ? '<span class="text-[10px] font-bold uppercase text-[#00594E]">No modificable</span>'
        : `
            <button type="button" onclick="confirmarObservacionCompromiso(${id})" class="bg-[#00594E] text-white px-4 py-2 rounded-xl text-xs font-bold hover:brightness-110 transition disabled:opacity-50" ${bloqueada ? 'disabled' : ''}>Confirmar</button>
        `;

    return `
        <div class="mt-4 pt-3 border-t border-slate-100 space-y-2">
            <div class="flex items-center justify-between gap-3">
                <div class="flex items-center gap-1.5 text-[11px] font-bold uppercase text-slate-500">
                    <span class="material-symbols-outlined text-sm">note_alt</span>
                    Observación de este compromiso
                </div>
                <span class="text-[10px] font-bold rounded-full px-2.5 py-1 ${confirmada ? 'bg-[#EAF2EF] text-[#00594E]' : 'bg-slate-100 text-slate-500'}">${estado}</span>
            </div>
            <textarea id="observacion-compromiso-${id}" maxlength="2000" rows="3" class="w-full text-xs rounded-xl border border-slate-200 p-2.5 bg-white outline-none focus:border-[#00594E] disabled:bg-slate-50 disabled:text-slate-500" placeholder="Escribe la justificación de la nota para este compromiso..." ${bloqueada ? 'disabled' : ''}>${escapeHtml(texto)}</textarea>
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                <span id="observacion-mensaje-${id}" class="hidden text-xs font-semibold"></span>
                <div class="flex gap-2 justify-end">${botones}</div>
            </div>
        </div>
    `;
}

export function recargarSoloObservacionEvaluador(idCompromiso, observacion) {
    const contenedor = document.getElementById(`observacion-form-evaluador-${idCompromiso}`);
    if (!contenedor || !selectedEvaluacionData) return;

    const ev = selectedEvaluacionData;
    const compromiso = { id_compromiso: idCompromiso };
    contenedor.innerHTML = renderObservacionEvaluador(compromiso, observacion, !ev.concertacion_firmada);
}

export async function confirmarObservacionCompromiso(idCompromiso) {
    if (!selectedEvaluacionId) return;
    const msg = document.getElementById(`observacion-mensaje-${idCompromiso}`);
    const texto = (document.getElementById(`observacion-compromiso-${idCompromiso}`)?.value || '').trim();
    if (!texto) {
        if (msg) {
            msg.classList.remove('hidden');
            msg.className = 'text-xs font-semibold text-red-600';
            msg.innerText = 'Debes escribir una observación antes de confirmarla.';
        }
        return;
    }
    if (!await confirmarAccion('¿Confirmas esta observación? Una vez confirmada no podrás modificarla.')) return;

    fetchJson(`/evaluaciones/${selectedEvaluacionId}/observaciones`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ id_compromiso: idCompromiso, texto, confirmar: true }),
    })
        .then(async res => {
            const payload = await res.json().catch(() => ({}));
            if (!res.ok) throw new Error(parseErrorMessage(payload, 'No se pudo guardar la observación.'));
            recargarSoloObservacionEvaluador(idCompromiso, payload.observacion || null);
        })
        .catch(error => {
            if (msg) {
                msg.classList.remove('hidden');
                msg.className = 'text-xs font-semibold text-red-600';
                msg.innerText = error.message;
            }
        });
}

export function cargarCompromisosEvaluador(ev, ejes = {}) {
    const contenedor = document.getElementById('compromisos-lista-contenedor');
    const sumaPesoNode = document.getElementById('compromisos-suma-peso-evaluador');
    const contadorNode = document.getElementById('compromisos-contador-evaluador');
    if (!contenedor) return;

    fetchJson(`/evaluaciones/${ev.id_evaluacion}/compromisos`)
        .then(res => res.json())
        .then(payload => {
            if (payload.estado_evaluacion) {
                ev.estado = payload.estado_evaluacion;
                if (selectedEvaluacionData && selectedEvaluacionData.id_evaluacion === ev.id_evaluacion) {
                    selectedEvaluacionData.estado = payload.estado_evaluacion;
                }
            }
            const compromisos = payload.compromisos || [];
            const evidencias = payload.evidencias || [];
            const observaciones = payload.observaciones || [];
            evidenciasPendientesCount = evidencias.filter(e => e.estado_aprobacion === 'PENDIENTE').length;
            const objetivo = calcularObjetivoCompromisos(ev, ejes);
            compromisosActuales = compromisos;

            const gruposEvidencias = evidencias.reduce((g, e) => {
                const k = String(e.id_compromiso || '');
                if (!g[k]) g[k] = [];
                g[k].push(e);
                return g;
            }, {});
            const gruposObservaciones = observaciones.reduce((g, o) => {
                const k = String(o.id_compromiso || '');
                if (k) g[k] = o;
                return g;
            }, {});

            const total = compromisos.length;
            const sumaPeso = compromisos.reduce((acc, item) => acc + parseFloat(item.porcentaje_peso || 0), 0);
            if (sumaPesoNode) sumaPesoNode.innerText = `${sumaPeso.toFixed(1)}% / ${objetivo.toFixed(1)}%`;
            if (contadorNode) contadorNode.innerText = `${total} compromisos (mín 7, máx 10)`;

            const cumpleConcertacion = total >= 7 && total <= 10 && Math.abs(sumaPeso - objetivo) < 0.01;
            const btnFirmar = document.getElementById('btn-firmar-evaluador');
            if (btnFirmar) {
                const yaFirmado = !!ev.evaluador_firmado;
                btnFirmar.disabled = !cumpleConcertacion || yaFirmado || !!(ev.es_traslado || ev.bloqueado_por_impedimento);
                btnFirmar.classList.toggle('bg-[#00594E]', !yaFirmado);
                btnFirmar.classList.toggle('bg-emerald-600', yaFirmado);
                btnFirmar.classList.toggle('cursor-not-allowed', yaFirmado);
                btnFirmar.innerText = yaFirmado ? 'Firmado' : 'Firmar concertación';
            }

            const puedeCalificar = ev.concertacion_firmada && ev.estado !== 'CALIFICADA' && !(ev.es_traslado || ev.bloqueado_por_impedimento) && Number(ev.fase_actual || 3) >= 4 && evidenciasPendientesCount === 0;
            const bloqueCalificacion = document.getElementById('compromisos-calificacion-bloque');
            if (bloqueCalificacion) bloqueCalificacion.classList.toggle('hidden', !puedeCalificar);
            sincronizarBloqueosCalificacionEvaluador();

            if (!compromisos.length) {
                contenedor.innerHTML = '<div class="py-8 text-center text-slate-500 text-xs">No hay compromisos registrados aún.</div>';
                return;
            }

            contenedor.innerHTML = compromisos.map((c, idx) => {
                const calificacionControl = ev.concertacion_firmada
                    ? (ev.estado !== 'CALIFICADA'
                        ? `<div class="flex flex-col items-end gap-1">
                            <label class="text-[10px] font-bold uppercase text-slate-500">Calificación (${getEscala()?.minimo ?? 1}-${getEscala()?.maximo ?? 5})</label>
                            <input type="number" ${attrsEscala()} class="compromiso-calificacion-input w-20 text-xs rounded-lg border border-slate-200 p-1.5 bg-white outline-none focus:border-[#00594E]" data-id="${c.id_compromiso}" value="${c.calificacion_definitiva ?? ''}" onblur="clampCalificacion(this)" />
                        </div>`
                        : `<div class="flex flex-col items-end gap-1">
                            <label class="text-[10px] font-bold uppercase text-slate-500">Calificación</label>
                            <span class="text-xs font-black rounded-xl px-2.5 py-1 bg-[#EAF2EF] text-[#00594E]">${c.calificacion_definitiva ?? '-'}</span>
                        </div>`)
                    : '';
                return `
                <div class="compromiso-fila rounded-2xl border border-slate-200 bg-white p-4 space-y-3 shadow-sm transition hover:border-[#00594E]/40">
                    <div class="flex items-center justify-between gap-3 cursor-pointer select-none" onclick="toggleCompromisoColapsadoEvaluador(${c.id_compromiso})">
                        <div class="min-w-0 flex items-center gap-2">
                            <span id="icon-chevron-evaluador-${c.id_compromiso}" class="material-symbols-outlined text-[#00594E] text-base transition-transform duration-200">expand_more</span>
                            <div>
                                <span class="text-[10px] font-black uppercase text-[#00594E] tracking-wide">Compromiso #${idx + 1}</span>
                                ${c.es_copia ? `<span class="ml-1 whitespace-nowrap rounded-full bg-sky-50 px-2 py-0.5 text-[9px] font-bold uppercase text-sky-700" title="Copiado como borrador de los compromisos de un tramo anterior">Copiado de un tramo anterior${c.copia_ajustada ? ' (ajustado)' : ''}</span>` : ''}
                                <p class="text-xs font-semibold text-slate-800 mt-0.5">${escapeHtml(c.descripcion)}</p>
                            </div>
                        </div>
                        <div class="flex items-center gap-2 shrink-0" onclick="event.stopPropagation()">
                            ${calificacionControl}
                            <span class="text-xs font-black rounded-xl px-2.5 py-1 bg-[#EAF2EF] text-[#00594E]">${c.porcentaje_peso}%</span>
                            ${!ev.concertacion_firmada && !(ev.es_traslado || ev.bloqueado_por_impedimento) ? `
                            <button type="button" onclick="editarCompromisoEvaluador(${c.id_compromiso})" class="text-[#00594E] hover:text-[#00443b] p-1" title="Editar compromiso">
                                <span class="material-symbols-outlined text-base">edit</span>
                            </button>
                            <button type="button" onclick="eliminarCompromisoEvaluador(${c.id_compromiso})" class="text-red-400 hover:text-red-600 p-1" title="Eliminar compromiso">
                                <span class="material-symbols-outlined text-base">delete</span>
                            </button>` : ''}
                        </div>
                    </div>
                    <div id="detalle-comp-evaluador-${c.id_compromiso}" class="space-y-3 pt-2 border-t border-slate-100">
                        <p class="text-[11px] text-slate-500"><span class="font-bold">Metas:</span> ${(c.metas || []).map(m => escapeHtml(m)).join(', ') || '-'}</p>
                        <div id="editar-compromiso-contenedor-${c.id_compromiso}" class="hidden"></div>
                        <div class="pt-2 border-t border-slate-100">
                            <p class="text-[10px] font-bold uppercase text-slate-400 mb-1">Evidencias Registradas</p>
                            <div id="evidencias-list-evaluador-${c.id_compromiso}" class="space-y-2">
                                ${renderEvidenciasEvaluadorAccion(gruposEvidencias[String(c.id_compromiso)] || [], !ev.concertacion_firmada || ev.estado === 'CALIFICADA' || !!(ev.es_traslado || ev.bloqueado_por_impedimento) || Number(ev.fase_actual || 3) < 4)}
                            </div>
                        </div>
                        <div id="observacion-form-evaluador-${c.id_compromiso}" class="space-y-3">
                                    ${renderObservacionEvaluador(c, gruposObservaciones[String(c.id_compromiso)], !ev.concertacion_firmada, ev.estado === 'CALIFICADA' || !!(ev.es_traslado || ev.bloqueado_por_impedimento) || Number(ev.fase_actual || 3) >= 5)}
                                </div>
                    </div>
                </div>
            `;
            }).join('');

            // Los compromisos se presentan comprimidos por defecto.
            compromisosColapsados = new Set(compromisos.map(c => Number(c.id_compromiso)));

            // Reaplicar el estado de minimizado conservado en memoria
            compromisosColapsados.forEach(id => {
                const detalle = document.getElementById(`detalle-comp-evaluador-${id}`);
                const icono = document.getElementById(`icon-chevron-evaluador-${id}`);
                if (detalle) detalle.classList.add('hidden');
                if (icono) icono.classList.add('rotate-180');
            });
        })
        .catch(() => {
            contenedor.innerHTML = '<div class="py-8 text-center text-red-500 text-xs">Error al cargar compromisos.</div>';
        });
}

export function toggleCompromisoColapsadoEvaluador(id) {
    const detalle = document.getElementById(`detalle-comp-evaluador-${id}`);
    const icono = document.getElementById(`icon-chevron-evaluador-${id}`);
    if (!detalle) {
        compromisosColapsados.add(id);
        return;
    }
    detalle.classList.toggle('hidden');
    if (icono) icono.classList.toggle('rotate-180');
    if (detalle.classList.contains('hidden')) {
        compromisosColapsados.add(id);
    } else {
        compromisosColapsados.delete(id);
    }
}

export function agregarCompromisoEvaluador(e) {
    e.preventDefault();
    if (!selectedEvaluacionId) return;
    const desc = document.getElementById('comp-descripcion-evaluador')?.value;
    const peso = parseFloat(document.getElementById('comp-peso-evaluador')?.value || '0');
    const metas = document.getElementById('comp-metas-evaluador')?.value;

    fetchJson(`/evaluaciones/${selectedEvaluacionId}/compromisos`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ descripcion: desc, porcentaje_peso: peso, metas: (metas || '').split(',').map(m => m.trim()).filter(Boolean) }),
    })
        .then(async res => {
            const data = await res.json().catch(() => ({}));
            if (data.error) {
                avisar(data.error);
            } else {
                document.getElementById('form-nuevo-compromiso-evaluador')?.reset();
                if (selectedEvaluacionData) cargarCompromisosEvaluador(selectedEvaluacionData, selectedEvaluacionEjes);
            }
        });
}

export async function eliminarCompromisoEvaluador(id) {
    if (!await confirmarAccion('¿Deseas eliminar este compromiso?')) return;
    fetchJson(`/compromisos/${id}`, { method: 'DELETE' })
        .then(res => res.json())
        .then(data => {
            if (data.error) {
                avisar(data.error);
            } else if (selectedEvaluacionData) {
                cargarCompromisosEvaluador(selectedEvaluacionData, selectedEvaluacionEjes);
            }
        });
}

export function editarCompromisoEvaluador(id) {
    const compromiso = compromisosActuales.find(c => c.id_compromiso == id);
    if (!compromiso) return;
    const contenedor = document.getElementById(`editar-compromiso-contenedor-${id}`);
    if (!contenedor) return;

    const metasTexto = (compromiso.metas || []).join(', ');
    contenedor.innerHTML = `
        <div class="rounded-2xl border border-[#B5A160]/40 bg-[#B5A160]/5 p-4 space-y-3">
            <h4 class="text-[10px] font-black uppercase text-[#8a7b3c] tracking-wide">Editar compromiso</h4>
            <div>
                <label class="block text-[10px] font-bold text-slate-500 uppercase mb-0.5">Descripción del Compromiso</label>
                <textarea id="edit-comp-descripcion-${id}" class="w-full text-xs rounded-xl border border-slate-200 p-2.5 bg-white outline-none focus:border-[#00594E]" rows="2" required>${escapeHtml(compromiso.descripcion)}</textarea>
            </div>
            <div class="grid grid-cols-3 gap-2 items-end">
                <div class="col-span-1">
                    <label class="block text-[10px] font-bold text-slate-500 uppercase mb-0.5">Peso (1% - 15%)</label>
                    <input type="number" id="edit-comp-peso-${id}" min="1" max="15" step="0.1" value="${escapeHtml(String(compromiso.porcentaje_peso ?? ''))}" class="w-full text-xs rounded-xl border border-slate-200 p-2.5 bg-white outline-none focus:border-[#00594E]" required />
                </div>
                <div class="col-span-2">
                    <label class="block text-[10px] font-bold text-slate-500 uppercase mb-0.5">Metas de Contribución</label>
                    <input type="text" id="edit-comp-metas-${id}" value="${escapeHtml(metasTexto)}" class="w-full text-xs rounded-xl border border-slate-200 p-2.5 bg-white outline-none focus:border-[#00594E]" placeholder="Separadas por comas (ej: PDI, Manual)" required />
                </div>
            </div>
            <div class="flex gap-2">
                <button type="button" onclick="guardarEdicionCompromisoEvaluador(${id})" class="flex-1 bg-[#00594E] text-white py-2 rounded-xl text-xs font-bold hover:brightness-110 transition">Guardar cambios</button>
                <button type="button" onclick="cancelarEdicionCompromisoEvaluador(${id})" class="bg-white border border-slate-200 text-slate-600 px-4 py-2 rounded-xl text-xs font-bold hover:border-[#00594E] transition">Cancelar</button>
            </div>
        </div>`;
    contenedor.classList.remove('hidden');
}

export function cancelarEdicionCompromisoEvaluador(id) {
    const contenedor = document.getElementById(`editar-compromiso-contenedor-${id}`);
    if (contenedor) contenedor.classList.add('hidden');
}

export function guardarEdicionCompromisoEvaluador(id) {
    const descripcion = document.getElementById(`edit-comp-descripcion-${id}`)?.value?.trim();
    const peso = parseFloat(document.getElementById(`edit-comp-peso-${id}`)?.value || '0');
    const metas = (document.getElementById(`edit-comp-metas-${id}`)?.value || '').split(',').map(m => m.trim()).filter(Boolean);

    if (!descripcion || !peso || !metas.length) {
        avisar('Completa la descripción, el peso y al menos una meta.');
        return;
    }

    fetchJson(`/compromisos/${id}`, {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ descripcion, porcentaje_peso: peso, metas }),
    })
        .then(async res => {
            const data = await res.json().catch(() => ({}));
            if (!res.ok) throw new Error(parseErrorMessage(data, 'No se pudo guardar el compromiso.'));
            if (selectedEvaluacionData) cargarCompromisosEvaluador(selectedEvaluacionData, selectedEvaluacionEjes);
        })
        .catch(error => avisar(error.message, 'error'));
}

export function mostrarModalSolicitudModificacion() {
    const modal = document.getElementById('modal-solicitud-modificacion');
    const select = document.getElementById('solmod-compromiso');
    if (!modal) return;

    if (select) {
        const opciones = compromisosActuales.map(c =>
            `<option value="${c.id_compromiso}">#${c.numero_orden} - ${escapeHtml(c.descripcion).slice(0, 60)} (${c.porcentaje_peso}%)</option>`
        ).join('');
        select.innerHTML = opciones || '<option value="">Sin compromisos</option>';
    }

    const primero = compromisosActuales[0];
    if (primero) {
        document.getElementById('solmod-descripcion').value = primero.descripcion || '';
        document.getElementById('solmod-peso').value = primero.porcentaje_peso ?? '';
        document.getElementById('solmod-metas').value = (primero.metas || []).join(', ');
    }

    document.getElementById('solmod-motivo').value = '';
    if (document.getElementById('solmod-evidencia')) document.getElementById('solmod-evidencia').value = '';
    modal.classList.remove('hidden');
}

export function cambiarCompromisoSeleccionado() {
    const select = document.getElementById('solmod-compromiso');
    const comp = compromisosActuales.find(c => String(c.id_compromiso) === select?.value);
    if (!comp) return;
    document.getElementById('solmod-descripcion').value = comp.descripcion || '';
    document.getElementById('solmod-peso').value = comp.porcentaje_peso ?? '';
    document.getElementById('solmod-metas').value = (comp.metas || []).join(', ');
}

export async function enviarSolicitudModificacion(e) {
    e.preventDefault();
    if (!selectedEvaluacionId) return;

    const motivo = document.getElementById('solmod-motivo')?.value?.trim();
    const idCompromiso = document.getElementById('solmod-compromiso')?.value;
    const descripcion = document.getElementById('solmod-descripcion')?.value?.trim();
    const peso = parseFloat(document.getElementById('solmod-peso')?.value || '0');
    const metasRaw = document.getElementById('solmod-metas')?.value;
    const evidenciaUrl = document.getElementById('solmod-evidencia')?.value?.trim() || null;

    if (!motivo || !idCompromiso || !descripcion || !peso || !metasRaw) {
        avisar('Debe diligenciar todos los campos.');
        return;
    }

    const metas = metasRaw.split(',').map(m => m.trim()).filter(Boolean);
    if (!metas.length) {
        avisar('Debe registrar al menos una meta.');
        return;
    }

    if (!await confirmarAccion('¿Enviar la solicitud de modificación a Talento Humano?')) return;

    fetchJson(`/evaluaciones/${selectedEvaluacionId}/compromisos/solicitar-modificacion`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ motivo, id_compromiso: idCompromiso, descripcion, porcentaje_peso: peso, metas, evidencia_url: evidenciaUrl }),
    })
    .then(async res => {
        const data = await res.json().catch(() => ({}));
        if (!res.ok) throw new Error(parseErrorMessage(data, 'No se pudo registrar la solicitud.'));
        avisar('Solicitud de modificación enviada a Talento Humano.');
        document.getElementById('modal-solicitud-modificacion')?.classList.add('hidden');
    })
    .catch(error => avisar(error.message, 'error'));
}

export function renderTarjetaRecurso(r, contexto) {
    const tipo = r.tipo_recurso === 'REPOSICION' ? 'Reposición' : 'Apelación';
    let acciones = '';
    if (contexto === 'evaluador' && r.decision === 'PENDIENTE') {
        acciones = `
            <div class="mt-3 grid grid-cols-2 gap-2">
                <select id="decision-${r.id_recurso}" class="w-full text-xs rounded-xl border border-slate-200 p-2 bg-white outline-none focus:border-[#00594E]">
                    <option value="APROBADO">Aprobado</option>
                    <option value="NEGADO">Negado</option>
                </select>
                <button onclick="decidirRecurso(${r.id_recurso}, ${r.tipo_recurso === 'APELACION'}, ${r.id_vinc_receptor ?? 'null'})" class="bg-[#00594E] text-white px-3 py-2 rounded-xl text-xs font-bold hover:brightness-110 transition" type="button">Decidir</button>
            </div>`;
    }
    const evidencias = renderEnlacesRecurso(r);

    const puedeVerDetalle = contexto === 'evaluador' && r.tipo_recurso === 'APELACION' && r.decision === 'PENDIENTE';
    const detalleConcertacion = puedeVerDetalle ? `
        <div class="pt-2 border-t border-slate-100">
            <button type="button" onclick="verDetalleEvaluacionRecurso(${r.id_recurso})" class="w-full flex items-center justify-center gap-2 border border-dashed border-[#00594E]/40 hover:border-[#00594E] text-[#00594E] hover:bg-[#EAF2EF] px-3 py-2 rounded-xl text-[11px] font-bold transition" type="button">
                <span id="icon-detalle-rec-${r.id_recurso}" class="material-symbols-outlined text-base">expand_more</span>
                Ver compromisos y evidencias de la concertación
            </button>
            <div id="detalle-rec-${r.id_recurso}" class="hidden mt-2 space-y-3"></div>
        </div>` : '';

    return `
        <div class="rounded-2xl border border-slate-100 bg-white p-4 space-y-2">
            <div class="flex items-center justify-between gap-3">
                <div class="flex items-center gap-2 min-w-0">
                    <span class="material-symbols-outlined text-base text-[#00594E]">gavel</span>
                    <div class="min-w-0">
                        <p class="text-xs font-black text-slate-800 truncate">${escapeHtml(r.numero_radicado || 'Sin radicado')} · ${tipo}</p>
                        <p class="text-[10px] text-slate-400">Radicado ${escapeHtml(r.fecha_recurso || '')} · ${r.numero_folios || 0} folios</p>
                    </div>
                </div>
                ${badgeDecisionRecurso(r.decision)}
            </div>
            ${r.evaluado_nombres ? `<p class="text-[10px] font-bold text-slate-500 uppercase">Evaluado: ${escapeHtml(r.evaluado_nombres)} ${escapeHtml(r.evaluado_apellidos || '')}</p>` : ''}
            <p class="text-xs text-slate-600 whitespace-pre-wrap">${escapeHtml(r.motivacion || '')}</p>
            ${evidencias}
            ${detalleConcertacion}
            ${acciones}
        </div>`;
}

export function verDetalleEvaluacionRecurso(id) {
    const contenedor = document.getElementById(`detalle-rec-${id}`);
    const icon = document.getElementById(`icon-detalle-rec-${id}`);
    if (!contenedor) return;

    const abierto = !contenedor.classList.contains('hidden');
    contenedor.classList.toggle('hidden');
    if (icon) icon.classList.toggle('rotate-180');
    if (!abierto && !contenedor.dataset.cargado) {
        fetchJson(`/recursos/${id}/detalle-evaluacion`)
            .then(res => res.json())
            .then(data => {
                contenedor.dataset.cargado = '1';
                contenedor.innerHTML = renderDetalleConcertacion(data);
            })
            .catch(() => {
                contenedor.innerHTML = '<div class="py-3 text-center text-xs text-red-500">Error al cargar el detalle de la evaluación.</div>';
            });
    }
}

function renderDetalleConcertacion(data) {
    const compromisos = data.compromisos || [];
    if (!compromisos.length) {
        return '<div class="py-3 text-xs text-slate-400 text-center">No hay compromisos registrados para esta evaluación.</div>';
    }
    return `
        <div class="rounded-xl border border-slate-100 bg-slate-50 p-3 space-y-3">
            <p class="text-[10px] font-bold uppercase text-slate-500 tracking-wide">Compromisos concertados</p>
            ${compromisos.map((c, idx) => `
                <div class="rounded-xl bg-white border border-slate-100 p-3 space-y-1">
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-[11px] font-black text-[#00594E] uppercase">Compromiso #${idx + 1}</p>
                        <span class="text-[10px] font-black rounded-lg px-2 py-0.5 bg-[#EAF2EF] text-[#00594E]">${c.porcentaje_peso}%</span>
                    </div>
                    <p class="text-xs text-slate-700">${escapeHtml(c.descripcion)}</p>
                    <p class="text-[11px] text-slate-500">${escapeHtml((c.metas || []).join(', '))}</p>
                    ${(c.evidencias && c.evidencias.length) ? `
                        <div class="pt-1.5 border-t border-slate-100 space-y-1">
                            <p class="text-[10px] font-bold uppercase text-slate-400">Evidencias de cumplimiento</p>
                            ${c.evidencias.map(ev => `
                                <a href="${escapeHtml(ev.url_o_ubicacion)}" target="_blank" rel="noopener noreferrer" class="flex items-center gap-1.5 text-[11px] text-[#00594E] hover:underline min-w-0">
                                    <span class="material-symbols-outlined text-sm shrink-0">open_in_new</span>
                                    <span class="truncate">${escapeHtml(ev.descripcion || ev.url_o_ubicacion)}</span>
                                </a>`).join('')}
                        </div>` : '<p class="text-[11px] text-slate-400">Sin evidencias de cumplimiento.</p>'}
                </div>
            `).join('')}
            ${data.evaluacion
                ? `<div class="pt-2 border-t border-slate-100 flex flex-wrap gap-x-4 gap-y-1 text-[11px] text-slate-500">
                    <span><b>Estado:</b> ${escapeHtml(data.evaluacion.estado || '-')}</span>
                    <span><b>Concertación firmada:</b> ${data.evaluacion.concertacion_firmada ? 'Sí' : 'No'}</span>
                    <span><b>Calificación:</b> ${data.evaluacion.calificacion_final ?? '-'}</span>
                    <span><b>Categoría:</b> ${escapeHtml(data.evaluacion.categoria_final || '-')}</span>
                </div>` : ''}
        </div>`;
}

export function cargarRecursosEvaluador(ev) {
    const bloque = document.getElementById('bloque-recursos-evaluador');
    if (!bloque || !ev) return;
    fetchJson(`/evaluaciones/${ev.id_evaluacion}/recursos`)
        .then(res => res.json())
        .then(payload => {
            const recursos = (payload.recursos || []).filter(r => r.tipo_recurso === 'REPOSICION');
            const contador = document.getElementById('recursos-contador-evaluador');
            if (contador) contador.innerText = String(recursos.length);
            const lista = document.getElementById('recursos-lista-evaluador');
            if (lista) {
                if (!recursos.length) {
                    lista.innerHTML = '<div class="rounded-xl border border-dashed border-slate-200 bg-white p-4 text-xs text-slate-500 text-center">No hay recursos de reposición radicados contra esta evaluación.</div>';
                } else {
                    lista.innerHTML = recursos.map(r => renderTarjetaRecurso(r, 'evaluador')).join('');
                }
            }
            bloque.classList.remove('hidden');
        })
        .catch(() => {});
}

export function cargarRecursosMiosEvaluador() {
    const bloque = document.getElementById('bloque-recursos-mios-evaluador');
    if (!bloque) return;
    fetchJson('/recursos/mios')
        .then(res => res.json())
        .then(payload => {
            const recursos = payload.recursos || [];
            const contador = document.getElementById('recursos-mios-contador');
            if (contador) contador.innerText = String(recursos.length);
            const lista = document.getElementById('recursos-mios-lista');
            if (lista) {
                if (!recursos.length) {
                    lista.innerHTML = '<div class="rounded-xl border border-dashed border-slate-200 bg-white p-4 text-xs text-slate-500 text-center">No tienes apelaciones pendientes por decidir.</div>';
                } else {
                    lista.innerHTML = recursos.map(r => renderTarjetaRecurso(r, 'evaluador')).join('');
                }
            }
            bloque.classList.toggle('hidden', !recursos.length);
        })
        .catch(() => {});
}

export function enviarDecisionRecurso(id, decision, datos, id_vinc_nuevo_evaluador = null) {
    fetchJson(`/recursos/${id}/decision`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            decision,
            ...datos,
            ...(id_vinc_nuevo_evaluador ? { id_vinc_nuevo_evaluador } : {}),
        }),
    })
        .then(async res => {
            const payload = await res.json().catch(() => ({}));
            if (!res.ok) throw new Error(parseErrorMessage(payload, 'No se pudo registrar la decisión.'));
            avisar(payload.message || 'Decisión registrada.');
            if (id_vinc_nuevo_evaluador) {
                setTimeout(() => window.location.reload(), 1200);
                return;
            }
            if (selectedEvaluacionData) {
                if (decision === 'APROBADO') {
                    selectedEvaluacionData.estado = 'EN_PROCESO';
                    selectedEvaluacionData.fase_actual = 4;
                    actualizarFaseLabel(selectedEvaluacionId, 4, 'evaluador');
                    abrirConcertacionEvaluador(null, selectedEvaluacionData);
                } else {
                    cargarRecursosEvaluador(selectedEvaluacionData);
                }
            }
            cargarRecursosMiosEvaluador();
        })
        .catch(error => avisar(error.message, 'error'));
}

export function decidirRecurso(id, esApelacion = false, idVincReceptor = null) {
    const decision = document.getElementById(`decision-${id}`)?.value;
    const idVincNuevoEvaluador = esApelacion && decision === 'APROBADO' ? idVincReceptor : null;
    abrirModalDecisionRecurso({
        decision,
        onConfirmar: datos => enviarDecisionRecurso(id, decision, datos, idVincNuevoEvaluador),
    });
}

export function renderFirmasPlan(plan) {
    if (!plan) return '<span class="text-[10px] text-slate-400">El plan aún no ha sido creado.</span>';
    const row = (label, firmado, fecha) => `
        <div class="rounded-xl border border-slate-100 bg-white p-3">
            <p class="text-[10px] font-bold text-slate-500 uppercase">${label}</p>
            <p class="text-xs font-bold mt-1 ${firmado ? 'text-emerald-700' : 'text-amber-700'}">${firmado ? 'Firmado' : 'Sin firmar'}${fecha ? ` · ${escapeHtml(fecha)}` : ''}</p>
        </div>`;
    return row('Evaluador', !!plan.firmado_evaluador, plan.fecha_firma_evaluador)
        + row('Evaluado', !!plan.firmado_evaluado, plan.fecha_firma_evaluado);
}

export function cargarPlanMejoramientoEvaluador(ev) {
    const bloque = document.getElementById('bloque-plan-mejoramiento-evaluador');
    if (!bloque || !ev) return Promise.resolve();
    return fetchJson(`/evaluaciones/${ev.id_evaluacion}/plan-mejoramiento`)
        .then(res => res.json())
        .then(payload => {
            const habilitado = !!payload.habilitado;
            bloque.classList.toggle('hidden', !habilitado);
            if (!habilitado) return payload;
            const plan = payload.plan;
            selectedPlanData = plan;
            const congelado = !!(plan && plan.estado === 'CONCERTADO');
            const estado = document.getElementById('plan-estado-evaluador');
            if (estado) {
                estado.classList.remove('hidden');
                estado.innerText = plan && plan.firmado_evaluador && plan.firmado_evaluado ? 'CONCERTADO' : (plan ? (plan.estado || 'PENDIENTE') : 'PENDIENTE');
            }
            const textarea = document.getElementById('plan-temas-evaluador');
            if (textarea) {
                textarea.value = plan ? (plan.descripcion_temas || '') : '';
                textarea.readOnly = congelado;
                textarea.classList.toggle('bg-slate-100', congelado);
                textarea.classList.toggle('cursor-not-allowed', congelado);
            }
            const btnGuardar = document.getElementById('btn-guardar-plan-evaluador');
            if (btnGuardar) {
                btnGuardar.disabled = congelado;
                btnGuardar.classList.toggle('hidden', congelado);
            }
            const btnFirmar = document.getElementById('btn-firmar-plan-evaluador');
            if (btnFirmar) {
                btnFirmar.classList.toggle('hidden', congelado || !(plan && !plan.firmado_evaluador));
            }
            const firmas = document.getElementById('plan-firmas-evaluador');
            if (firmas) firmas.innerHTML = renderFirmasPlan(plan);
            return payload;
        })
        .catch(() => {});
}

export function guardarPlanMejoramiento(e) {
    e.preventDefault();
    if (!selectedEvaluacionId) return;
    const mensaje = document.getElementById('plan-mensaje-evaluador');
    const temas = (document.getElementById('plan-temas-evaluador')?.value || '').trim();
    if (!temas) {
        if (mensaje) { mensaje.classList.remove('hidden'); mensaje.className = 'text-xs font-semibold text-red-600'; mensaje.innerText = 'Describe los temas del plan de mejoramiento.'; }
        return;
    }
    fetchJson(`/evaluaciones/${selectedEvaluacionId}/plan-mejoramiento`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ descripcion_temas: temas }),
    })
        .then(async res => {
            const payload = await res.json().catch(() => ({}));
            if (!res.ok) throw new Error(parseErrorMessage(payload, 'No se pudo guardar el plan.'));
            if (mensaje) { mensaje.classList.remove('hidden'); mensaje.className = 'text-xs font-semibold text-[#00594E]'; mensaje.innerText = payload.message || 'Plan guardado. Ya puedes firmarlo.'; }
            if (selectedEvaluacionData) cargarPlanMejoramientoEvaluador(selectedEvaluacionData);
        })
        .catch(error => {
            if (mensaje) { mensaje.classList.remove('hidden'); mensaje.className = 'text-xs font-semibold text-red-600'; mensaje.innerText = error.message; }
        });
}

export function firmarPlanMejoramiento(rol) {
    if (!selectedEvaluacionId) return;
    fetchJson(`/evaluaciones/${selectedEvaluacionId}/plan-mejoramiento`)
        .then(res => res.json())
        .then(async payload => {
            const plan = payload.plan;
            if (!plan || !plan.id_plan) {
                avisar('Primero se debe guardar el plan de mejoramiento antes de firmarlo.');
                return;
            }
            if (!await confirmarAccion('¿Confirmas firmar el plan de mejoramiento?')) return;
            fetchJson(`/plan-mejoramiento/${plan.id_plan}/firmar`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: '{}',
            })
                .then(async res => {
                    const pData = await res.json().catch(() => ({}));
                    if (!res.ok) throw new Error(parseErrorMessage(pData, 'No se pudo firmar el plan.'));
                    avisar(pData.message || 'Firma registrada con éxito.');
                    if (selectedEvaluacionData) cargarPlanMejoramientoEvaluador(selectedEvaluacionData);
                })
                .catch(error => avisar(error.message, 'error'));
        })
        .catch(() => avisar('Ocurrió un error al obtener la información del plan.'));
}

// El formulario se envía solo después de confirmar: se frena el envío y se reenvía al aceptar.
export function firmarConcertacion(e, rol) {
    const form = e.target;
    if (form.dataset.confirmado === '1') {
        delete form.dataset.confirmado;
        return true;
    }
    e.preventDefault();
    confirmarAccion('¿Confirmas firmar la concertación? Una vez que ambas partes firmen, los compromisos y sus porcentajes quedarán bloqueados.').then(aceptado => {
        if (!aceptado) return;
        form.dataset.confirmado = '1';
        form.requestSubmit ? form.requestSubmit() : form.submit();
    });
    return false;
}

export function guardarCalificacionesCompromisos() {
    if (!selectedEvaluacionId) return;
    const inputs = Array.from(document.querySelectorAll('.compromiso-calificacion-input'));
    const compromisos = inputs.map(inp => ({
        id_compromiso: parseInt(inp.dataset.id, 10),
        calificacion_definitiva: inp.value === '' ? null : parseFloat(inp.value),
    })).filter(i => i.calificacion_definitiva !== null);
    if (!compromisos.length) {
        showInlineMessage('compromisos-calificacion-mensaje-evaluador', 'Ingresa al menos una calificación.', true);
        return;
    }
    fetchJson(`/evaluaciones/${selectedEvaluacionId}/calificar-compromisos`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ compromisos }),
    })
        .then(async res => {
            const data = await res.json().catch(() => ({}));
            if (!res.ok) throw new Error(parseErrorMessage(data, 'No se pudieron guardar las calificaciones de compromisos.'));
            showInlineMessage('compromisos-calificacion-mensaje-evaluador', data.message || 'Calificaciones de compromisos guardadas.');
            previsualizarCalculoEvaluador();
        })
        .catch(error => showInlineMessage('compromisos-calificacion-mensaje-evaluador', error.message, true));
}

export function cargarCompetenciasEvaluador(ev) {
    const contenedor = document.getElementById('competencias-lista-evaluador');
    if (!contenedor || !ev) return;
    const sistema = String(ev.sistema || '').trim().toUpperCase();
    const nivel = ev.evaluado_nivel_jerarquico || '';
    contenedor.innerHTML = '<div class="text-xs text-slate-400">Cargando competencias...</div>';

    Promise.all([
        fetchJson(`/catalogo/competencias?sistema=${encodeURIComponent(sistema)}&nivel=${encodeURIComponent(nivel)}`).then(res => res.json()),
        fetchJson(`/evaluaciones/${ev.id_evaluacion}/competencias`).then(res => res.json()),
    ])
        .then(([catalogo, existentes]) => {
            if (catalogo.error) {
                contenedor.innerHTML = `<div class="text-xs text-red-500">${escapeHtml(catalogo.error)}</div>`;
                return;
            }
            const guardadas = (existentes.competencias || []).reduce((acc, c) => {
                acc[c.id_competencia] = c;
                return acc;
            }, {});
            const bloqueado = !ev.concertacion_firmada || ev.estado === 'CALIFICADA' || !!(ev.es_traslado || ev.bloqueado_por_impedimento) || Number(ev.fase_actual || 3) < 4 || evidenciasPendientesCount > 0;
            const bloqueadoMsg = document.getElementById('competencias-bloqueado-evaluador');
            if (bloqueadoMsg) {
                bloqueadoMsg.classList.toggle('hidden', !bloqueado);
                bloqueadoMsg.innerText = ev.estado === 'CALIFICADA'
                    ? 'Esta evaluación ya fue calificada y calculada; las notas quedaron congeladas.'
                    : ((!ev.concertacion_firmada)
                        ? 'La concertación debe estar firmada por ambas partes antes de calificar competencias.'
                        : (evidenciasPendientesCount > 0
                            ? 'Debes aprobar o rechazar todas las evidencias antes de calificar. Quedan ' + evidenciasPendientesCount + ' evidencia(s) por revisar.'
                            : 'El evaluado aún no ha confirmado sus evidencias; la calificación se habilitará cuando las confirme.'));
            }
            const btn = document.getElementById('btn-guardar-competencias-evaluador');
            if (btn) btn.classList.toggle('hidden', bloqueado);
            const btnConfirmarCompetencias = document.getElementById('btn-confirmar-nota-competencias');
            if (btnConfirmarCompetencias) btnConfirmarCompetencias.classList.toggle('hidden', bloqueado);

            const renderGrupo = (rows) => rows.map(c => {
                const existente = guardadas[c.id_competencia] || {};
                const valor = existente.calificacion_definitiva ?? '';
                return `
                    <div data-competencia="${escapeHtml(c.nombre)}" class="rounded-xl border border-slate-100 bg-slate-50/50 p-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <div class="min-w-0">
                            <p class="text-xs font-bold text-slate-800">${escapeHtml(c.nombre)}</p>
                            ${c.afirmacion ? `<p class="text-[10px] text-slate-400 mt-0.5">${escapeHtml(c.afirmacion)}</p>` : ''}
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            <label class="text-[10px] font-bold text-slate-500 uppercase">Nota (1.0-5.0)</label>
                            <input type="number" ${attrsEscala()} class="competencia-calificacion-input w-24 text-xs rounded-lg border border-slate-200 p-1.5 disabled:bg-slate-100 disabled:text-slate-500" data-id="${c.id_competencia}" value="${valor}" onblur="clampCalificacion(this)" ${bloqueado ? 'disabled' : ''} />
                        </div>
                    </div>`;
            }).join('');

            let html = '';
            const comunes = catalogo.comun || [];
            const nivelRows = catalogo.nivel_jerarquico || [];
            if (comunes.length) {
                html += `<p class="text-[10px] font-bold uppercase text-slate-500">Competencias comunes</p>` + renderGrupo(comunes);
            }
            if (nivelRows.length) {
                html += `<p class="text-[10px] font-bold uppercase text-slate-500 mt-3">Competencias del nivel jerárquico</p>` + renderGrupo(nivelRows);
            }
            contenedor.innerHTML = html || '<div class="text-xs text-slate-400">No hay competencias en el catálogo para este sistema y nivel.</div>';
        })
        .catch(() => {
            contenedor.innerHTML = '<div class="text-xs text-red-500">Error al cargar competencias.</div>';
        });
}

export function guardarCalificacionesCompetencias() {
    if (!selectedEvaluacionId) return;
    const inputs = Array.from(document.querySelectorAll('.competencia-calificacion-input'));
    const competencias = inputs.map(inp => ({
        id_competencia: parseInt(inp.dataset.id, 10),
        calificacion_definitiva: inp.value === '' ? null : parseFloat(inp.value),
    })).filter(i => i.calificacion_definitiva !== null);
    if (!competencias.length) {
        showInlineMessage('competencias-mensaje-evaluador', 'Ingresa al menos una calificación.', true);
        return;
    }
    fetchJson(`/evaluaciones/${selectedEvaluacionId}/calificar-competencias`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ competencias }),
    })
        .then(async res => {
            const data = await res.json().catch(() => ({}));
            if (!res.ok) throw new Error(parseErrorMessage(data, 'No se pudieron guardar las competencias.'));
            showInlineMessage('competencias-mensaje-evaluador', data.message || 'Competencias guardadas.');
            previsualizarCalculoEvaluador();
        })
        .catch(error => showInlineMessage('competencias-mensaje-evaluador', error.message, true));
}

export function cargarEjesEvaluador(ev) {
    const contenedor = document.getElementById('ejes-lista-evaluador');
    if (!contenedor || !ev) return;
    if (ev.sistema !== 'ACUERDO_GESTION' || !ev.aplica_eje_misional) {
        contenedor.innerHTML = '';
        return;
    }
    const etiquetas = {
        DOCENCIA: 'Docencia (eje base)',
        INVESTIGACION: 'Horas de Investigación',
        PROYECCION_SOCIAL: 'Proyección Social',
    };
    fetchJson(`/evaluaciones/${ev.id_evaluacion}/calculo`)
        .then(res => res.json())
        .then(calculo => {
            const ejesActivos = calculo.ejes_activos || [];
            const notas = calculo.notas_ejes_raw || {};
            const pesos = (calculo.pesos && calculo.pesos.ejes) || {};
            const bloqueado = !ev.concertacion_firmada || ev.estado === 'CALIFICADA' || !!(ev.es_traslado || ev.bloqueado_por_impedimento) || Number(ev.fase_actual || 3) < 4 || evidenciasPendientesCount > 0;
            const bloqueadoMsg = document.getElementById('ejes-bloqueado-evaluador');
            if (bloqueadoMsg) {
                bloqueadoMsg.classList.toggle('hidden', !bloqueado);
                bloqueadoMsg.innerText = ev.estado === 'CALIFICADA'
                    ? 'Esta evaluación ya fue calificada y calculada; las notas quedaron congeladas.'
                    : ((!ev.concertacion_firmada)
                        ? 'La concertación debe estar firmada por ambas partes antes de calificar ejes misionales.'
                        : (evidenciasPendientesCount > 0
                            ? 'Debes aprobar o rechazar todas las evidencias antes de calificar. Quedan ' + evidenciasPendientesCount + ' evidencia(s) por revisar.'
                            : 'El evaluado aún no ha confirmado sus evidencias; la calificación se habilitará cuando las confirme.'));
            }
            const btn = document.getElementById('btn-guardar-ejes-evaluador');
            if (btn) btn.classList.toggle('hidden', bloqueado);
            const btnConfirmarEjes = document.getElementById('btn-confirmar-nota-ejes');
            if (btnConfirmarEjes) btnConfirmarEjes.classList.toggle('hidden', bloqueado);

            if (!ejesActivos.length) {
                contenedor.innerHTML = '<div class="text-xs text-slate-400">Esta evaluación no tiene ejes misionales activos.</div>';
                return;
            }
            contenedor.innerHTML = ejesActivos.map(eje => {
                const nota = notas[eje];
                const valor = nota === undefined ? '' : nota;
                return `
                    <div data-eje-fila="${eje}" class="rounded-xl border border-slate-100 bg-slate-50/50 p-3 space-y-2">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                            <div>
                                <p class="text-xs font-bold text-slate-800">${etiquetas[eje] || eje}</p>
                                <p class="text-[10px] text-slate-400">Peso ${pesos[eje] ?? '-'}%</p>
                            </div>
                            <div class="flex items-center gap-2 shrink-0">
                                <label class="text-[10px] font-bold text-slate-500 uppercase">Nota (1.0-5.0)</label>
                                <input type="number" ${attrsEscala()} class="eje-calificacion-input w-24 text-xs rounded-lg border border-slate-200 p-1.5 disabled:bg-slate-100 disabled:text-slate-500" data-eje="${eje}" value="${valor}" onblur="clampCalificacion(this)" ${bloqueado ? 'disabled' : ''} />
                            </div>
                        </div>
                        <textarea class="eje-calificacion-observacion w-full text-xs rounded-lg border border-slate-200 p-2 disabled:bg-slate-100 disabled:text-slate-500" rows="2" data-eje="${eje}" placeholder="Observaciones (opcional)" ${bloqueado ? 'disabled' : ''}></textarea>
                    </div>`;
            }).join('');
        })
        .catch(() => {
            contenedor.innerHTML = '<div class="text-xs text-red-500">Error al cargar ejes misionales.</div>';
        });
}

export function guardarCalificacionesEjes() {
    if (!selectedEvaluacionId) return;
    const inputs = Array.from(document.querySelectorAll('.eje-calificacion-input'));
    const ejes = inputs.map(inp => ({
        tipo_eje: inp.dataset.eje,
        calificacion: parseFloat(inp.value),
        observacion: document.querySelector(`.eje-calificacion-observacion[data-eje="${inp.dataset.eje}"]`)?.value?.trim() || '',
    })).filter(i => !isNaN(i.calificacion));
    if (!ejes.length) {
        showInlineMessage('ejes-mensaje-evaluador', 'Ingresa al menos una calificación.', true);
        return;
    }
    fetchJson(`/evaluaciones/${selectedEvaluacionId}/calificar-ejes`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ ejes }),
    })
        .then(async res => {
            const data = await res.json().catch(() => ({}));
            if (!res.ok) throw new Error(parseErrorMessage(data, 'No se pudieron guardar los ejes misionales.'));
            showInlineMessage('ejes-mensaje-evaluador', data.message || 'Ejes misionales calificados.');
            previsualizarCalculoEvaluador();
        })
        .catch(error => showInlineMessage('ejes-mensaje-evaluador', error.message, true));
}

export function previsualizarCalculoEvaluador() {
    if (!selectedEvaluacionId) return;
    fetchJson(`/evaluaciones/${selectedEvaluacionId}/calculo`)
        .then(res => res.json())
        .then(calculo => {
            const resultado = document.getElementById('resultado-calculo-evaluador');
            if (resultado) {
                resultado.classList.remove('hidden');
                renderResultado(calculo, 'resultado-calculo-evaluador', 'evaluador');
            }
        })
        .catch(() => {});
}

function mensajeCalificacionActivo() {
    if (document.getElementById('competencias-mensaje-evaluador')?.classList.contains('hidden') === false &&
        document.getElementById('tab-evaluador-competencias')?.classList.contains('hidden') === false) {
        return 'competencias-mensaje-evaluador';
    }
    if (document.getElementById('ejes-mensaje-evaluador')?.classList.contains('hidden') === false &&
        document.getElementById('tab-evaluador-ejes')?.classList.contains('hidden') === false) {
        return 'ejes-mensaje-evaluador';
    }
    return 'compromisos-calificacion-mensaje-evaluador';
}

function sincronizarBloqueosCalificacionEvaluador() {
    const ev = selectedEvaluacionData;
    if (!ev) return;
    const pendientes = evidenciasPendientesCount > 0;
    const bloqueoBase = !ev.concertacion_firmada || ev.estado === 'CALIFICADA' || !!(ev.es_traslado || ev.bloqueado_por_impedimento) || Number(ev.fase_actual || 3) < 4;

    const puedeCalificarCompromisos = !bloqueoBase && !pendientes;
    const puedeCalificarResto = !bloqueoBase && !pendientes;

    const bloque = document.getElementById('compromisos-calificacion-bloque');
    if (bloque) bloque.classList.toggle('hidden', !puedeCalificarCompromisos);

    document.getElementById('btn-guardar-competencias-evaluador')?.classList.toggle('hidden', !puedeCalificarResto);
    document.getElementById('btn-confirmar-nota-competencias')?.classList.toggle('hidden', !puedeCalificarResto);
    document.getElementById('btn-guardar-ejes-evaluador')?.classList.toggle('hidden', !puedeCalificarResto);
    document.getElementById('btn-confirmar-nota-ejes')?.classList.toggle('hidden', !puedeCalificarResto);

    const msgCompetencias = document.getElementById('competencias-bloqueado-evaluador');
    if (msgCompetencias) {
        const mostrarMsgCompetencias = bloqueoBase || pendientes;
        msgCompetencias.classList.toggle('hidden', !mostrarMsgCompetencias);
        if (mostrarMsgCompetencias) {
            msgCompetencias.innerText = ev.estado === 'CALIFICADA'
                ? 'Esta evaluación ya fue calificada y calculada; las notas quedaron congeladas.'
                : ((!ev.concertacion_firmada)
                    ? 'La concertación debe estar firmada por ambas partes antes de calificar competencias.'
                    : (pendientes
                        ? 'Debes aprobar o rechazar todas las evidencias antes de calificar. Quedan ' + evidenciasPendientesCount + ' evidencia(s) por revisar.'
                        : 'El evaluado aún no ha confirmado sus evidencias; la calificación se habilitará cuando las confirme.'));
        }
    }

    const msgEjes = document.getElementById('ejes-bloqueado-evaluador');
    if (msgEjes) {
        const mostrarMsgEjes = bloqueoBase || pendientes;
        msgEjes.classList.toggle('hidden', !mostrarMsgEjes);
        if (mostrarMsgEjes) {
            msgEjes.innerText = ev.estado === 'CALIFICADA'
                ? 'Esta evaluación ya fue calificada y calculada; las notas quedaron congeladas.'
                : ((!ev.concertacion_firmada)
                    ? 'La concertación debe estar firmada por ambas partes antes de calificar ejes misionales.'
                    : (pendientes
                        ? 'Debes aprobar o rechazar todas las evidencias antes de calificar. Quedan ' + evidenciasPendientesCount + ' evidencia(s) por revisar.'
                        : 'El evaluado aún no ha confirmado sus evidencias; la calificación se habilitará cuando las confirme.'));
        }
    }
}

function ocultarBotonesCalificacion() {
    const bloque = document.getElementById('compromisos-calificacion-bloque');
    if (bloque) bloque.classList.add('hidden');
    document.getElementById('btn-guardar-competencias-evaluador')?.classList.add('hidden');
    document.getElementById('btn-confirmar-nota-competencias')?.classList.add('hidden');
    document.getElementById('btn-guardar-ejes-evaluador')?.classList.add('hidden');
    document.getElementById('btn-confirmar-nota-ejes')?.classList.add('hidden');
}

function mostrarAvisoSinEvidenciasConfirmadas() {
    avisar('La evidencia fue rechazada. La evaluación volvió a la fase de subir evidencias: el evaluado debe corregirla y volver a confirmar la entrega para habilitar la calificación.');
}

// --- Lo que falta por calificar: se resalta en rojo, con insignias en las pestañas ---
let pendientesCalificacion = null;
let observadorPendientes = null;
const ROJO_FILA = ['border-red-400', 'bg-red-50', 'ring-1', 'ring-red-300'];
const ROJO_CAMPO = ['border-red-500', 'ring-2', 'ring-red-200'];

function marcarPendiente(fila, campo) {
    fila?.classList.add(...ROJO_FILA);
    fila?.setAttribute('data-pendiente', '1');
    campo?.classList.add(...ROJO_CAMPO);
    campo?.setAttribute('data-pendiente', '1');
}

function limpiarPendiente(elemento) {
    const fila = elemento.closest('[data-competencia], [data-eje-fila], .compromiso-fila');
    elemento.classList.remove(...ROJO_CAMPO);
    elemento.removeAttribute('data-pendiente');
    if (fila) {
        fila.classList.remove(...ROJO_FILA);
        fila.removeAttribute('data-pendiente');
    }
}

function ponerInsignia(tab, cantidad) {
    const boton = document.getElementById(`tabbtn-evaluador-${tab}`);
    if (!boton) return;
    boton.querySelector('.badge-pendiente')?.remove();
    if (cantidad > 0) {
        const insignia = document.createElement('span');
        insignia.className = 'badge-pendiente ml-1.5 inline-flex min-w-[18px] items-center justify-center rounded-full bg-red-600 px-1.5 text-[10px] font-bold text-white';
        insignia.title = `${cantidad} por calificar`;
        insignia.textContent = String(cantidad);
        boton.appendChild(insignia);
    }
}

/** Aplica (o limpia) el resaltado según el último reporte de pendientes del servidor. */
function aplicarPendientes() {
    document.querySelectorAll('[data-pendiente="1"]').forEach(el => {
        el.classList.remove(...ROJO_FILA, ...ROJO_CAMPO);
        el.removeAttribute('data-pendiente');
    });
    const p = pendientesCalificacion;
    if (!p) {
        ['compromisos', 'competencias', 'ejes'].forEach(t => ponerInsignia(t, 0));
        return;
    }

    if (p.compromisos_sin_calificar) {
        document.querySelectorAll('.compromiso-calificacion-input').forEach(input => {
            if (input.value === '') marcarPendiente(input.closest('.compromiso-fila') || input.parentElement?.parentElement, input);
        });
    }
    const nombres = new Set([...(p.competencias_comunes_faltantes || []), ...(p.competencias_nivel_faltantes || [])]);
    document.querySelectorAll('[data-competencia]').forEach(fila => {
        if (nombres.has(fila.dataset.competencia)) marcarPendiente(fila, fila.querySelector('.competencia-calificacion-input'));
    });
    (p.ejes_faltantes || []).forEach(eje => {
        const fila = document.querySelector(`[data-eje-fila="${eje}"]`);
        marcarPendiente(fila, fila?.querySelector('.eje-calificacion-input'));
    });

    ponerInsignia('compromisos', p.compromisos_sin_calificar || 0);
    ponerInsignia('competencias', nombres.size);
    ponerInsignia('ejes', (p.ejes_faltantes || []).length);
}

function mostrarPendientes(pendientes) {
    pendientesCalificacion = pendientes;
    aplicarPendientes();

    // Las pestañas se dibujan al abrirlas: se reaplica el resaltado cada vez que cambian.
    const panel = document.getElementById('panel-concertacion-evaluador');
    if (panel && !observadorPendientes) {
        observadorPendientes = new MutationObserver(() => { if (pendientesCalificacion) aplicarPendientes(); });
        observadorPendientes.observe(panel, { childList: true, subtree: true });
        // Al corregir un campo, se le quita el rojo y se actualiza la cuenta de su pestaña.
        panel.addEventListener('input', evento => {
            if (evento.target?.getAttribute?.('data-pendiente') !== '1') return;
            limpiarPendiente(evento.target);
            const pestana = evento.target.closest('[id^="tab-evaluador-"]')?.id.replace('tab-evaluador-', '');
            if (pestana) ponerInsignia(pestana, document.querySelectorAll(`#tab-evaluador-${pestana} input[data-pendiente="1"]`).length);
        });
    }

    // Lleva al evaluador a la primera pestaña con algo pendiente.
    const nivel = [...(pendientes.competencias_comunes_faltantes || []), ...(pendientes.competencias_nivel_faltantes || [])].length;
    const destino = pendientes.compromisos_sin_calificar ? 'compromisos' : (nivel ? 'competencias' : ((pendientes.ejes_faltantes || []).length ? 'ejes' : null));
    if (destino) cambiarTabEvaluador(destino);
}

export async function calcularNotaFinal() {
    if (!selectedEvaluacionId) return;
    if (!await confirmarAccion('¿Confirmas calcular la nota final? La evaluación quedará calificada y las notas se congelarán.')) return;
    const msgId = mensajeCalificacionActivo();
    fetchJson(`/evaluaciones/${selectedEvaluacionId}/calcular-final`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: '{}',
    })
        .then(async res => {
            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                if (data.pendientes) mostrarPendientes(data.pendientes);
                throw new Error(parseErrorMessage(data, 'No se pudo calcular la nota final.'));
            }
            pendientesCalificacion = null;
            aplicarPendientes();
            showInlineMessage(msgId, `${data.message || 'Nota final calculada.'} Se notificó al evaluado para que revise y descargue el documento de calificación; podrá radicar un recurso debidamente sustentado cuando corresponda.`);
            if (selectedEvaluacionData) {
                selectedEvaluacionData = { ...selectedEvaluacionData, estado: 'CALIFICADA', fase_actual: 5 };
                actualizarFaseLabel(selectedEvaluacionId, 5, 'evaluador');
            }
            ocultarBotonesCalificacion();
            const resultado = document.getElementById('resultado-calculo-evaluador');
            if (resultado && data.calculo) {
                resultado.classList.remove('hidden');
                renderResultado(data.calculo, 'resultado-calculo-evaluador', 'evaluador');
            }
        })
        .catch(error => showInlineMessage(msgId, error.message, true));
}

export function mostrarModalImpedimento() {
    const modal = document.getElementById('modal-impedimento');
    const form = document.getElementById('form-impedimento-accion');
    if (modal && form) {
        modal.classList.toggle('hidden');
        form.action = `/evaluacion/${selectedEvaluacionId}/impedimento`;
    }
}


export function mostrarModalEliminarEvaluacion() {
    const modal = document.getElementById('modal-eliminar-evaluacion');
    const form = document.getElementById('form-eliminar-evaluacion');
    if (!modal || !form || !selectedEvaluacionId) return;
    form.action = `/evaluaciones/${selectedEvaluacionId}/eliminar`;
    const nombre = document.getElementById('eliminar-evaluacion-nombre');
    if (nombre && selectedEvaluacionData) {
        nombre.textContent = `${selectedEvaluacionData.evaluado_nombres || ''} ${selectedEvaluacionData.evaluado_apellidos || ''}`.trim();
    }
    modal.classList.toggle('hidden');
}

export function seleccionarEvaluacionPorId(idEvaluacion, targetTab = 'recursos') {
    const sec = document.getElementById('section-evaluaciones-evaluador');
    if (sec && sec.classList.contains('hidden')) {
        navegarMenu(null, 'evaluaciones-evaluador');
    }

    const card = document.querySelector(`.evaluacion-evaluador-card[data-id-evaluacion="${idEvaluacion}"]`);
    if (card) {
        card.click();
        if (targetTab) {
            cambiarTabEvaluador(targetTab);
        }
        const panel = document.getElementById('panel-concertacion-evaluador');
        if (panel) {
            panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }

        if (targetTab === 'recursos' && selectedEvaluacionData) {
            cargarPlanMejoramientoEvaluador(selectedEvaluacionData).then(() => {
                const planBlock = document.getElementById('bloque-plan-mejoramiento-evaluador');
                if (planBlock && !planBlock.classList.contains('hidden')) {
                    planBlock.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
            });
        }
    }
}

// Global window exposure
window.seleccionarEvaluacionPorId = seleccionarEvaluacionPorId;
window.mostrarModalEliminarEvaluacion = mostrarModalEliminarEvaluacion;
window.seleccionarPersonaEvaluador = seleccionarPersonaEvaluador;
window.abrirConcertacionEvaluador = abrirConcertacionEvaluador;
window.cambiarTabEvaluador = cambiarTabEvaluador;
window.agregarCompromisoEvaluador = agregarCompromisoEvaluador;
window.eliminarCompromisoEvaluador = eliminarCompromisoEvaluador;
window.editarCompromisoEvaluador = editarCompromisoEvaluador;
window.cancelarEdicionCompromisoEvaluador = cancelarEdicionCompromisoEvaluador;
window.guardarEdicionCompromisoEvaluador = guardarEdicionCompromisoEvaluador;
window.toggleCompromisoColapsadoEvaluador = toggleCompromisoColapsadoEvaluador;
window.aprobarEvidencia = aprobarEvidencia;
window.confirmarObservacionCompromiso = confirmarObservacionCompromiso;
window.decidirRecurso = decidirRecurso;
window.verDetalleEvaluacionRecurso = verDetalleEvaluacionRecurso;
window.guardarPlanMejoramiento = guardarPlanMejoramiento;
window.firmarPlanMejoramiento = firmarPlanMejoramiento;
window.firmarConcertacion = firmarConcertacion;
window.guardarCalificacionesCompromisos = guardarCalificacionesCompromisos;
window.guardarCalificacionesCompetencias = guardarCalificacionesCompetencias;
window.guardarCalificacionesEjes = guardarCalificacionesEjes;
window.calcularNotaFinal = calcularNotaFinal;
window.previsualizarCalculoEvaluador = previsualizarCalculoEvaluador;
window.mostrarModalImpedimento = mostrarModalImpedimento;
window.cambiarCicloEvaluador = cambiarCicloEvaluador;
window.mostrarModalSolicitudModificacion = mostrarModalSolicitudModificacion;
window.cambiarCompromisoSeleccionado = cambiarCompromisoSeleccionado;
window.enviarSolicitudModificacion = enviarSolicitudModificacion;
window.addEventListener('DOMContentLoaded', () => {
    navegarMenu(null, 'evaluaciones-evaluador');
    cargarRecursosMiosEvaluador();
    const firstEvaluacion = document.querySelector('.evaluacion-evaluador-card');
    if (firstEvaluacion) firstEvaluacion.click();
    // Tras firmar, calificar o recargar, vuelve a la evaluación en la que se estaba trabajando.
    if (evaluacionRecordada) {
        setTimeout(() => document.querySelector(`.evaluacion-evaluador-card[data-id-evaluacion="${evaluacionRecordada}"]`)?.click(), 0);
    }
});
