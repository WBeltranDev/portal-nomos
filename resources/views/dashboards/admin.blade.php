@extends('layouts.app')

@section('content')
@include('partials.dashboard-styles')

<div class="panel-shell">
    @include('partials.header')

    <div class="flex min-h-0 overflow-hidden">
        @include('partials.sidebar')

        <main class="flex-1 min-w-0 p-4 sm:p-6 lg:p-8 overflow-y-auto">
            @include('partials.alerts')

            <!-- SECTION: USUARIOS (Admin Only) -->
            <section id="section-usuarios" class="section-content space-y-6">
                <div class="panel-card rounded-3xl p-6">
                    <div class="flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
                        <div>
                            <p class="text-xs font-bold uppercase tracking-[0.22em] text-[#00594E]">Usuarios</p>
                            <h1 class="text-2xl sm:text-3xl font-black text-slate-900">Usuarios de la plataforma</h1>
                            <p class="text-sm text-slate-500 mt-1">Datos de acceso, contraseñas y roles institucionales.</p>
                        </div>
                        <div class="text-sm text-slate-500">Total: <span class="font-bold text-slate-900">{{ $usuarios->count() }}</span></div>
                    </div>
                    <div class="mt-4">
                        <input id="buscador-usuarios" oninput="filtrarUsuarios()" class="w-full rounded-2xl border border-slate-200 bg-white px-4 py-3 text-sm shadow-sm outline-none focus:border-[#00594E] focus:ring-2 focus:ring-[#00594E]/10" type="text" placeholder="Buscar por documento o nombre">
                    </div>
                    <div class="mt-6 grid gap-4 lg:grid-cols-2 xl:grid-cols-3">
                        @foreach ($usuarios as $u)
                            <article class="usuario-card rounded-2xl border border-slate-200 bg-white p-4 shadow-sm" data-nombre="{{ strtolower(($u->nombres ?? 'Usuario') . ' ' . ($u->apellidos ?? 'Admin')) }}" data-cedula="{{ strtolower($u->documento_identidad ?? '') }}" data-usuario="{{ $u->id_funcionario ? '' : strtolower($u->correo_institucional ?? '') }}">
                                <div class="flex items-start justify-between gap-4">
                                    <div class="min-w-0">
                                        <h3 class="font-bold text-slate-900 break-words">{{ $u->nombres ?? 'Usuario' }} {{ $u->apellidos ?? 'Admin' }}</h3>
                                        @if($u->id_funcionario)
                                            <p class="text-sm text-slate-500">C.C. {{ $u->documento_identidad }}</p>
                                        @else
                                            <p class="text-sm text-slate-500 break-all">Usuario: {{ $u->correo_institucional }}</p>
                                        @endif
                                    </div>
                                    <span class="shrink-0 whitespace-nowrap text-[10px] font-bold uppercase rounded-full px-2.5 py-1 bg-[#EAF2EF] text-[#00594E]">{{ $u->rol }}</span>
                                </div>
                                <div class="mt-4 grid grid-cols-2 gap-2 text-xs">
                                    <div class="rounded-xl bg-slate-50 p-3"><p class="text-slate-400 uppercase font-bold text-[10px]">ID</p><p class="font-semibold text-slate-800">#{{ $u->id_usuario }}</p></div>
                                    <div class="rounded-xl bg-slate-50 p-3"><p class="text-slate-400 uppercase font-bold text-[10px]">Documento</p><p class="font-semibold text-slate-800">{{ $u->documento_identidad ?? '-' }}</p></div>
                                </div>
                                <div class="mt-4 flex gap-2">
                                    <form method="POST" action="{{ route('usuarios.reset-password', $u->id_usuario) }}" class="flex-1">
                                        @csrf
                                        <button class="w-full rounded-xl bg-slate-900 text-white py-2 text-xs font-bold hover:bg-slate-800 transition" type="submit">Generar contraseña temporal</button>
                                    </form>
                                    @if($u->documento_identidad)
                                    <button type="button" onclick="navigator.clipboard.writeText('{{ $u->documento_identidad }}').then(() => window.avisar('Contraseña inicial (Cédula: {{ $u->documento_identidad }}) copiada al portapapeles', 'exito'))" class="px-3 py-2 bg-[#EAF2EF] hover:bg-[#d5e7e1] text-[#00594E] rounded-xl text-xs font-bold transition flex items-center gap-1" title="Copiar contraseña inicial (cédula)">
                                        <span class="material-symbols-outlined text-sm">content_copy</span>
                                    </button>
                                    @endif
                                </div>
                            </article>
                        @endforeach
                    </div>
                </div>
            </section>

            <!-- SECTION: EMPLEADOS / FUNCIONARIOS (Admin Only) -->
            <section id="section-empleados" class="section-content hidden space-y-6">
                <div class="grid gap-6 lg:grid-cols-[1.3fr_0.7fr]">
                    <div class="panel-card rounded-3xl p-6">
                        <div class="flex justify-between items-center mb-6">
                            <div>
                                <p class="text-xs font-bold uppercase tracking-[0.22em] text-[#00594E]">Maestro</p>
                                <h2 class="text-2xl sm:text-3xl font-black text-slate-900">Funcionarios</h2>
                            </div>
                        </div>

                        <input id="buscador-empleados" oninput="filtrarEmpleados()" class="w-full rounded-2xl border border-slate-200 bg-white px-4 py-3 text-sm shadow-sm outline-none focus:border-[#00594E] focus:ring-2 focus:ring-[#00594E]/10" type="text" placeholder="Buscar por documento o nombre">

                        <div class="mt-4 grid gap-4 md:grid-cols-2">
                            @foreach ($empleados as $e)
                                <article
                                    class="empleado-card rounded-2xl border border-slate-200 bg-white p-4 shadow-sm cursor-pointer transition hover:border-[#00594E]"
                                    data-nombre="{{ strtolower($e->nombres . ' ' . $e->apellidos) }}"
                                    data-cedula="{{ strtolower($e->documento_identidad) }}"
                                    data-cargo="{{ e($e->nombre_cargo ?? 'Sin cargo') }}"
                                    data-area="{{ e($e->nombre_area ?? 'Sin Área') }}"
                                    data-estado="{{ $e->activo ? ($e->es_vacante ? 'Vacante' : 'Activo') : 'Inactivo' }}"
                                    onclick="seleccionarEmpleado(this, @js($e))">
                                    <div class="flex items-center justify-between gap-4">
                                        <div>
                                            <h3 class="text-base font-black text-slate-900 leading-snug">{{ $e->nombres }} {{ $e->apellidos }}</h3>
                                            <p class="text-xs text-slate-500">{{ $e->nombre_cargo ?? 'Sin cargo' }}</p>
                                        </div>
                                        <span class="w-8 h-8 rounded-full flex items-center justify-center {{ $e->es_vacante ? 'bg-amber-600' : ($e->activo ? 'bg-[#00594E]' : 'bg-slate-400') }} text-white text-xs font-bold">{{ inicialesNombre($e->nombres, $e->apellidos) }}</span>
                                    </div>
                                    <div class="mt-3 space-y-1 text-xs text-slate-600">
                                        <p><span class="font-bold">Doc:</span> {{ $e->documento_identidad }}</p>
                                        <p><span class="font-bold">Área:</span> {{ $e->nombre_area ?? 'Sin Área' }}</p>
                                        @if($e->es_vacante)
                                        <span class="inline-block px-2 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-800">Puesto Vacante</span>
                                        @endif
                                    </div>
                                </article>
                            @endforeach
                        </div>
                    </div>

                    <aside class="space-y-6">
                        <!-- Ficha de Empleado -->
                        <div class="panel-card rounded-3xl p-6">
                            <p class="text-xs font-bold uppercase tracking-[0.22em] text-[#00594E] mb-4">Detalle del funcionario</p>
                            <div class="flex items-start gap-3 pb-4 border-b border-slate-100">
                                <div id="empleado-avatar" class="w-14 h-14 rounded-2xl bg-[#00594E] flex items-center justify-center text-white text-lg font-black shadow-md">--</div>
                                <div class="min-w-0">
                                    <h3 id="empleado-nombre" class="text-lg font-black text-slate-900 leading-tight">Selecciona uno</h3>
                                    <p id="empleado-cargo" class="text-xs text-slate-500 mt-0.5">Verás sus datos ampliados</p>
                                </div>
                            </div>
                            <div class="mt-4 space-y-2 text-xs">
                                                                <div class="flex justify-between py-2 border-b border-slate-50"><span class="text-slate-500">Documento</span><span id="empleado-documento" class="text-slate-800 font-medium">-</span></div>
                                <div class="flex justify-between py-2 border-b border-slate-50"><span class="text-slate-500">Área</span><span id="empleado-area" class="text-slate-800 font-medium">-</span></div>
                                <div class="flex justify-between py-2"><span class="text-slate-500">Estado</span><span id="empleado-estado" class="text-slate-800 font-medium">-</span></div>
                            </div>
                            <div class="mt-4 pt-4 border-t border-slate-100 space-y-2 hidden" id="bloque-acciones-empleado">
                                <form method="POST" id="form-inhabilitar-empleado">
                                    @csrf
                                    <button type="submit" class="w-full bg-red-600 hover:bg-red-700 text-white rounded-xl py-2 text-xs font-bold transition">Inhabilitar Funcionario</button>
                                </form>
                                <form method="POST" id="form-habilitar-empleado" class="hidden">
                                    @csrf
                                    <input type="hidden" name="id_vinculacion" id="habilitar-id-vinculacion" value="">
                                    <button type="submit" class="w-full bg-[#00594E] hover:brightness-110 text-white rounded-xl py-2 text-xs font-bold transition">Reactivar Funcionario</button>
                                    <p class="mt-1 text-[10px] text-slate-500">Recupera esta vinculación con su evaluador, su jefe y su plaza.</p>
                                </form>
                                <form method="POST" id="form-vacancia-empleado">
                                    @csrf
                                    <input type="hidden" name="es_vacante" id="vacancia-valor" value="1">
                                    <button type="submit" id="btn-toggle-vacancia" class="w-full bg-amber-600 hover:bg-amber-700 text-white rounded-xl py-2 text-xs font-bold transition">Declarar Vacante en este Cargo</button>
                                </form>
                            </div>
                        </div>

                        <!-- Crear Usuario / Cargo Manualmente con Desplegables -->
                        <div class="panel-card rounded-3xl p-6">
                            <h3 class="text-lg font-bold text-slate-800 mb-1">Registrar Nuevo Funcionario</h3>
                            <p class="text-xs text-slate-500 mb-4">Selecciona el cargo y dependencia desde el catálogo institucional.</p>
                            <form id="form-registrar-funcionario" method="POST" action="{{ route('admin.usuarios.store') }}" class="space-y-3">
                                @csrf
                                <div class="grid grid-cols-2 gap-2">
                                    <div>
                                        <label class="block text-[10px] font-bold text-slate-600 uppercase">Nombres</label>
                                        <input type="text" name="nombres" class="w-full text-xs rounded-xl border border-slate-200 p-2 bg-white" required>
                                    </div>
                                    <div>
                                        <label class="block text-[10px] font-bold text-slate-600 uppercase">Apellidos</label>
                                        <input type="text" name="apellidos" class="w-full text-xs rounded-xl border border-slate-200 p-2 bg-white" required>
                                    </div>
                                </div>
                                <div class="grid grid-cols-2 gap-2">
                                    <div>
                                        <label class="block text-[10px] font-bold text-slate-600 uppercase">Tipo Doc.</label>
                                        <select name="tipo_documento" class="w-full text-xs rounded-xl border border-slate-200 p-2 bg-white">
                                            <option value="CEDULA_CIUDADANIA">CC</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-[10px] font-bold text-slate-600 uppercase">Número</label>
                                        <input type="text" name="numero_doc" class="w-full text-xs rounded-xl border border-slate-200 p-2 bg-white" required>
                                    </div>
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Cargo Institucional</label>
                                    <input type="hidden" name="vacante_id" id="hidden-vacante-id" value="">
                                    <select name="cargo" id="cargo-select" class="w-full text-xs rounded-xl border border-slate-200 p-2 bg-white" required onchange="manejarSeleccionCargo()">
                                        <option value="">-- Seleccionar Cargo --</option>
                                        @if($vacantes->count() > 0)
                                            <optgroup label="📌 Vacantes Disponibles">
                                                @foreach($vacantes as $v)
                                                    <option value="{{ $v->cargo }}" data-vacante="{{ $v->id_vinculacion }}" data-area="{{ $v->area }}">{{ $v->cargo }} (Vacante en {{ $v->area }})</option>
                                                @endforeach
                                            </optgroup>
                                        @endif
                                        <optgroup label="🏢 Catálogo de Cargos (Nuevo Puesto)">
                                            @foreach($cargosCatalogo as $cg)
                                                @if($cg->activo ?? true)
                                                    <option value="{{ $cg->nombre }}" data-vacante="">{{ $cg->nombre }} ({{ $cg->nivel_jerarquico ?? 'PROFESIONAL' }})</option>
                                                @endif
                                            @endforeach
                                        </optgroup>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Área / Dependencia</label>
                                    <select name="area" class="w-full text-xs rounded-xl border border-slate-200 p-2 bg-white" required>
                                        <option value="">-- Seleccionar Dependencia --</option>
                                        @foreach($dependenciasCatalogo as $dp)
                                            @if($dp->activa ?? true)
                                                <option value="{{ $dp->nombre }}">{{ $dp->nombre }}</option>
                                            @endif
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-600 uppercase">Rol en el Sistema</label>
                                    <select name="rol" class="w-full text-xs rounded-xl border border-slate-200 p-2 bg-white">
                                        <option value="EVALUADO">Evaluado (Solo recibe)</option>
                                        <option value="EVALUADOR">Evaluador (Califica a otros)</option>
                                        <option value="ADMINISTRADOR">Talento Humano (Admin)</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-600 uppercase">Sistema de Evaluación</label>
                                    <select name="sistema_evaluacion" class="w-full text-xs rounded-xl border border-slate-200 p-2 bg-white">
                                        <option value="">-- Seleccionar Sistema --</option>
                                        <option value="RENDIMIENTO_LABORAL">RL - Rendimiento Laboral</option>
                                        <option value="ACUERDO_GESTION">AG - Acuerdo de Gestión</option>
                                    </select>
                                </div>
                                <div class="flex items-center gap-3 rounded-xl border border-[#B5A160]/40 bg-[#B5A160]/5 p-3">
                                    <input type="checkbox" name="aplica_eje_misional" id="aplica_eje_misional_cb" value="1" class="h-4 w-4 accent-[#B5A160]">
                                    <div>
                                        <label for="aplica_eje_misional_cb" class="block text-[10px] font-bold text-slate-700 uppercase">Aplica Eje Misional</label>
                                        <span class="text-[10px] text-slate-500">Activa la evaluación por ejes misionales (Acuerdo de Gestión).</span>
                                    </div>
                                </div>
                                <button type="submit" class="w-full bg-[#B5A160] text-white rounded-xl py-2.5 text-xs font-bold hover:brightness-110 transition shadow-md">Guardar Funcionario</button>
                            </form>
                        </div>

                        <!-- Asignación de evaluados a evaluador -->
                        <div class="panel-card rounded-3xl p-6">
                            <h3 class="text-lg font-bold text-slate-800 mb-2">Asignar personas a evaluar</h3>
                            <p class="text-xs text-slate-500 mb-4">Selecciona primero el evaluador y, posteriormente, las personas que deberá evaluar.</p>
                            <form method="POST" action="{{ route('admin.asignaciones.store') }}" class="space-y-3">
                                @csrf
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Evaluador (Vinculación)</label>
                                    <input type="search" id="buscar-evaluador-asignacion" oninput="filtrarOpcionesAsignacion('buscar-evaluador-asignacion', 'select-evaluador-asignacion')" class="mb-2 w-full text-xs rounded-xl border border-slate-200 p-2.5 bg-white outline-none focus:border-[#00594E]" placeholder="Buscar evaluador por nombre o cargo" />
                                    <select name="id_vinc_evaluador" id="select-evaluador-asignacion" onchange="autoMarcarSubalternos()" class="w-full text-xs rounded-xl border border-slate-200 p-2.5 bg-white" required>
                                        <option value="">Selecciona un evaluador</option>
                                        @foreach($empleados as $e)
                                            @if($e->id_vinculacion && $e->activo)
                                                <option value="{{ $e->id_vinculacion }}">{{ $e->nombres }} {{ $e->apellidos }} - {{ $e->nombre_cargo }}</option>
                                            @endif
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <div class="flex items-center justify-between mb-1">
                                        <label class="block text-[10px] font-bold text-slate-600 uppercase">Personas a evaluar</label>
                                        <span id="contador-asignacion" class="text-[10px] font-bold rounded-full px-2.5 py-1 bg-[#EAF2EF] text-[#00594E]">0 seleccionadas</span>
                                    </div>
                                    <input type="search" id="buscar-evaluado-asignacion" oninput="filtrarCheckboxAsignacion()" class="mb-1.5 w-full text-xs rounded-xl border border-slate-200 p-2 bg-white outline-none focus:border-[#00594E]" placeholder="Buscar persona por nombre o cargo" />
                                    <div id="lista-evaluados-asignacion" class="h-32 max-w-xs w-full overflow-y-auto rounded-xl border border-slate-200 divide-y divide-slate-100 bg-white">
                                        @foreach($empleados as $e)
                                            @if($e->id_vinculacion && $e->activo)
                                                <label class="checkbox-evaluado flex items-center gap-2.5 px-3 py-1.5 text-xs text-slate-700 hover:bg-slate-50 cursor-pointer" hidden data-buscar="{{ strtolower($e->nombres . ' ' . $e->apellidos . ' ' . ($e->nombre_cargo ?? '')) }}" data-jefe="{{ $e->id_vinc_jefe ?? '' }}">
                                                    <input type="checkbox" name="id_vinc_evaluado[]" value="{{ $e->id_vinculacion }}" onchange="contarAsignados()" class="shrink-0 rounded border-slate-300 text-[#00594E] focus:ring-[#00594E]" />
                                                    <span class="min-w-0">
                                                        <span class="block font-semibold leading-tight">{{ $e->nombres }} {{ $e->apellidos }}</span>
                                                        <span class="block text-slate-400 text-[10px] truncate">{{ $e->nombre_cargo }}</span>
                                                    </span>
                                                </label>
                                            @endif
                                        @endforeach
                                    </div>
                                </div>
                                <button type="submit" class="w-full bg-[#B5A160] text-white rounded-xl py-2.5 text-xs font-bold hover:brightness-110 transition shadow-md shadow-[#B5A160]/20">Asignar evaluador</button>
                            </form>
                        </div>
                    </aside>
                </div>
            </section>

            <!-- SECTION: CARGOS Y DEPENDENCIAS (Admin Only - S9) -->
            <section id="section-cargos-dependencias" class="section-content hidden space-y-6">
                <div class="grid gap-6 lg:grid-cols-2">
                    <!-- Catálogo de Cargos -->
                    <div class="panel-card rounded-3xl p-6 space-y-4">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-xs font-bold uppercase tracking-[0.22em] text-[#00594E]">Catálogo Maestro</p>
                                <h2 class="text-2xl font-black text-slate-900">Cargos</h2>
                            </div>
                        </div>

                        <!-- Formulario Crear Cargo -->
                        <form method="POST" action="{{ route('admin.cargos.store') }}" class="rounded-2xl border border-slate-200 bg-slate-50 p-4 space-y-3">
                            @csrf
                            <h4 class="text-xs font-bold text-slate-700 uppercase">Crear Nuevo Cargo</h4>
                            <div class="grid gap-2 sm:grid-cols-2">
                                <div class="sm:col-span-2">
                                    <label class="block text-[10px] font-bold text-slate-600 uppercase">Nombre del Cargo</label>
                                    <input type="text" name="nombre" class="w-full text-xs rounded-xl border border-slate-200 p-2 bg-white" placeholder="Ej: Profesional Especializado" required>
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-600 uppercase">Nivel Jerárquico</label>
                                    <select name="nivel_jerarquico" class="w-full text-xs rounded-xl border border-slate-200 p-2 bg-white" required>
                                        <option value="PROFESIONAL">Profesional</option>
                                        <option value="DIRECTIVO">Directivo</option>
                                        <option value="ASESOR">Asesor</option>
                                        <option value="TECNICO">Técnico</option>
                                        <option value="ASISTENCIAL">Asistencial</option>
                                        <option value="DOCENTE">Docente</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-600 uppercase">Código / Grado</label>
                                    <div class="flex gap-1">
                                        <input type="number" name="codigo_cargo" class="w-1/2 text-xs rounded-xl border border-slate-200 p-2 bg-white" placeholder="Cód: 219">
                                        <input type="number" name="grado_cargo" class="w-1/2 text-xs rounded-xl border border-slate-200 p-2 bg-white" placeholder="Grd: 01">
                                    </div>
                                </div>
                            </div>
                            <button type="submit" class="w-full bg-[#00594E] text-white rounded-xl py-2 text-xs font-bold hover:brightness-110 transition">Guardar Cargo</button>
                        </form>

                        <!-- Tabla de Cargos -->
                        <div class="overflow-x-auto max-h-96">
                            <table class="w-full text-left text-xs">
                                <thead class="bg-[#EAF2EF] text-[#00594E] font-bold uppercase text-[10px] rounded-xl sticky top-0">
                                    <tr>
                                        <th class="p-3">Cargo</th>
                                        <th class="p-3">Código</th>
                                        <th class="p-3">Grado</th>
                                        <th class="p-3">Nivel</th>
                                        <th class="p-3 text-center">Estado</th>
                                        <th class="p-3 text-right">Acción</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    @foreach($cargosCatalogo as $cg)
                                    <tr class="hover:bg-slate-50">
                                        <td class="p-3 font-semibold text-slate-800">{{ $cg->nombre }}</td>
                                        <td class="p-3 text-slate-500">{{ $cg->codigo_cargo ?? '-' }}</td>
                                        <td class="p-3 text-slate-500">{{ $cg->grado_cargo ?? '-' }}</td>
                                        <td class="p-3 text-slate-500">{{ $cg->nivel_jerarquico ?? 'PROFESIONAL' }}</td>
                                        <td class="p-3 text-center">
                                            <span class="inline-block px-2 py-0.5 rounded text-[10px] font-bold {{ ($cg->activo ?? true) ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-600' }}">
                                                {{ ($cg->activo ?? true) ? 'Activo' : 'Inactivo' }}
                                            </span>
                                        </td>
                                        <td class="p-3 text-right">
                                            @if(isset($cg->id_cargo))
                                            <form method="POST" action="{{ route('admin.cargos.toggle', $cg->id_cargo) }}" class="inline">
                                                @csrf
                                                <button type="submit" class="text-[10px] font-bold px-2 py-1 rounded {{ ($cg->activo ?? true) ? 'bg-red-50 text-red-600 hover:bg-red-100' : 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100' }}">
                                                    {{ ($cg->activo ?? true) ? 'Inhabilitar' : 'Habilitar' }}
                                                </button>
                                            </form>
                                            @endif
                                        </td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Catálogo de Dependencias / Áreas -->
                    <div class="panel-card rounded-3xl p-6 space-y-4">
                        <div class="flex items-center justify-between">
                            <div>
                                <p class="text-xs font-bold uppercase tracking-[0.22em] text-[#00594E]">Catálogo Maestro</p>
                                <h2 class="text-2xl font-black text-slate-900">Dependencias / Áreas</h2>
                            </div>
                        </div>

                        <!-- Formulario Crear Dependencia -->
                        <form method="POST" action="{{ route('admin.dependencias.store') }}" class="rounded-2xl border border-slate-200 bg-slate-50 p-4 space-y-3">
                            @csrf
                            <h4 class="text-xs font-bold text-slate-700 uppercase">Crear Nueva Dependencia</h4>
                            <div>
                                <label class="block text-[10px] font-bold text-slate-600 uppercase">Nombre del Área / Dependencia</label>
                                <input type="text" name="nombre" class="w-full text-xs rounded-xl border border-slate-200 p-2 bg-white" placeholder="Ej: Dirección de Planeación" required>
                            </div>
                            <button type="submit" class="w-full bg-[#00594E] text-white rounded-xl py-2 text-xs font-bold hover:brightness-110 transition">Guardar Dependencia</button>
                        </form>

                        <!-- Tabla de Dependencias -->
                        <div class="overflow-x-auto max-h-96">
                            <table class="w-full text-left text-xs">
                                <thead class="bg-[#EAF2EF] text-[#00594E] font-bold uppercase text-[10px] rounded-xl sticky top-0">
                                    <tr>
                                        <th class="p-3">Dependencia / Área</th>
                                        <th class="p-3 text-center">Estado</th>
                                        <th class="p-3 text-right">Acción</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    @foreach($dependenciasCatalogo as $dp)
                                    <tr class="hover:bg-slate-50">
                                        <td class="p-3 font-semibold text-slate-800">{{ $dp->nombre }}</td>
                                        <td class="p-3 text-center">
                                            <span class="inline-block px-2 py-0.5 rounded text-[10px] font-bold {{ ($dp->activa ?? true) ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-600' }}">
                                                {{ ($dp->activa ?? true) ? 'Activa' : 'Inactiva' }}
                                            </span>
                                        </td>
                                        <td class="p-3 text-right">
                                            @if(isset($dp->id_dependencia))
                                            <form method="POST" action="{{ route('admin.dependencias.toggle', $dp->id_dependencia) }}" class="inline">
                                                @csrf
                                                <button type="submit" class="text-[10px] font-bold px-2 py-1 rounded {{ ($dp->activa ?? true) ? 'bg-red-50 text-red-600 hover:bg-red-100' : 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100' }}">
                                                    {{ ($dp->activa ?? true) ? 'Inhabilitar' : 'Habilitar' }}
                                                </button>
                                            </form>
                                            @endif
                                        </td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </section>

            <!-- SECTION: JERARQUÍA / JEFES SUPERIORES (S10) -->
            <!-- SECTION: CATÁLOGO DE PLAZAS (S14, modelo de puestos fases A-B) -->
            <section id="section-plazas" class="section-content hidden space-y-6">
                {{-- Carga de la planta oficial de TH (S14): ensayo, aplicación, pendientes y documento oficial --}}
                <div class="panel-card rounded-3xl p-6">
                    <div class="flex flex-col gap-3 xl:flex-row xl:items-start xl:justify-between">
                        <div class="min-w-0 xl:flex-1">
                            <p class="text-xs font-bold uppercase tracking-[0.22em] text-[#00594E]">Planta oficial</p>
                            <h2 class="text-xl font-black text-slate-900">Carga de la planta de cargos y vacantes</h2>
                            <p class="text-sm text-slate-500 mt-1">Para revisar la planta actual, descárgala, corrígela y vuelve a subirla. 1) Sube el Excel de la planta y revisa el ensayo (no se guarda nada). 2) Aplica la carga: actualiza los datos de cargo de los funcionarios, crea las plazas y las vacantes. 3) Resuelve los pendientes. 4) Valida las plazas y descarga el catálogo oficial.</p>
                        </div>
                        <div class="flex flex-wrap gap-2 xl:max-w-md xl:shrink-0 xl:justify-end">
                            <a href="/admin/plazas/planta-revision" title="Planta actual en el formato de la carga, para que Talento Humano la revise, la corrija y la vuelva a subir" class="rounded-xl bg-[#00594E] px-3 py-2 text-xs font-bold text-white hover:bg-[#00473E] transition">Descargar planta para revisión (Excel)</a>
                            <a href="/admin/plazas/documento-oficial?formato=pdf" class="rounded-xl border border-[#00594E] px-3 py-2 text-xs font-bold text-[#00594E] hover:bg-[#EAF2EF] transition">Catálogo oficial (PDF)</a>
                            <a href="/admin/plazas/documento-oficial?formato=xlsx" class="rounded-xl border border-[#00594E] px-3 py-2 text-xs font-bold text-[#00594E] hover:bg-[#EAF2EF] transition">Catálogo oficial (Excel)</a>
                        </div>
                    </div>
                    <div class="mt-4 flex flex-col gap-2 sm:flex-row sm:items-center">
                        <input id="planta-archivo" type="file" accept=".xlsx" class="flex-1 rounded-xl border border-slate-200 bg-white p-2 text-xs">
                        <button type="button" onclick="analizarPlanta()" class="rounded-xl bg-[#00594E] px-4 py-2.5 text-xs font-bold text-white hover:brightness-110 transition">Revisar (ensayo)</button>
                    </div>
                    <div id="planta-ensayo" class="mt-4 hidden space-y-3 text-[11px]"></div>
                    <div class="mt-5">
                        <p class="text-xs font-bold text-slate-700">Pendientes de la carga</p>
                        <p id="planta-ultima-carga" class="text-[11px] text-slate-500"></p>
                        <div id="planta-pendientes" class="mt-2 grid grid-cols-1 gap-2 text-[11px]"></div>
                    </div>
                </div>

                {{-- Interruptor del modelo de puestos (plan, fase G) --}}
                <div class="panel-card rounded-3xl p-6">
                    <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                        <div class="min-w-0 lg:flex-1">
                            <p class="text-xs font-bold uppercase tracking-[0.22em] text-[#00594E]">Modo del modelo de puestos</p>
                            <p class="text-sm text-slate-500 mt-1"><b>Apagado:</b> todo funciona por persona, como hoy. <b>Observación:</b> además calcula el responsable por plaza y solo registra diferencias. <b>Activo:</b> las plazas mandan.</p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 lg:shrink-0">
                            <span id="modelo-puestos-modo" class="whitespace-nowrap rounded-full bg-slate-100 px-3 py-1 text-[11px] font-bold uppercase text-slate-700">—</span>
                            <select id="modelo-puestos-selector" class="rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs">
                                <option value="APAGADO">Apagado</option>
                                <option value="OBSERVACION">Observación</option>
                                <option value="ACTIVO">Activo</option>
                            </select>
                            <button type="button" onclick="cambiarModoPuestos()" class="rounded-xl bg-[#00594E] px-4 py-2 text-xs font-bold text-white hover:brightness-110 transition">Cambiar</button>
                        </div>
                    </div>
                    <div id="modelo-puestos-requisitos" class="mt-3 grid gap-2 sm:grid-cols-2 text-[11px]"></div>
                    <div class="mt-4 flex flex-wrap items-center justify-between gap-2">
                        <p class="text-xs font-bold text-slate-700">Diferencias de la observación <span class="font-normal text-slate-500">(evaluaciones y asignaciones contra la jerarquía de plazas; se compara cada día a las 2:00 a. m.)</span></p>
                        <button type="button" onclick="compararModeloPuestos()" class="rounded-xl border border-[#00594E] px-3 py-1.5 text-xs font-bold text-[#00594E] hover:bg-[#EAF2EF] transition">Comparar ahora</button>
                    </div>
                    <div id="modelo-puestos-diferencias" class="mt-2 grid gap-2 text-[11px]"></div>
                    <div class="mt-4">
                        <p class="text-xs font-bold text-slate-700">Relevos por decidir <span class="font-normal text-slate-500">(evaluaciones en calificación cuya plaza cambió de ocupante)</span></p>
                        <div id="modelo-puestos-relevos" class="mt-2 grid gap-2 text-[11px]"></div>
                    </div>
                    <div id="modelo-puestos-historial" class="mt-3 text-[11px] text-slate-500"></div>
                </div>

                <div class="panel-card rounded-3xl p-6">
                    <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
                        <div class="min-w-0 lg:flex-1">
                            <p class="text-xs font-bold uppercase tracking-[0.22em] text-[#00594E]">Modelo de puestos</p>
                            <h1 class="text-2xl sm:text-3xl font-black text-slate-900">Catálogo de plazas</h1>
                            <p class="text-sm text-slate-500 mt-1">Una plaza por puesto concreto (dependencia, cargo, grado y consecutivo) con su ocupante vigente. Genera el borrador desde las vinculaciones activas y valídalo; las plazas que comparten dependencia, cargo y grado se confirman una por una.</p>
                        </div>
                        <div class="flex flex-wrap gap-2 lg:shrink-0">
                            <button type="button" onclick="generarBorradorPlazas()" class="rounded-xl border border-[#00594E] px-4 py-2.5 text-xs font-bold text-[#00594E] hover:bg-[#EAF2EF] transition">Generar borrador</button>
                            <button type="button" onclick="validarPlazasMasivo()" class="rounded-xl bg-[#00594E] px-4 py-2.5 text-xs font-bold text-white hover:brightness-110 transition">Validar plazas únicas</button>
                        </div>
                    </div>
                    <div id="plazas-resumen" class="mt-4 flex flex-wrap gap-2 text-[11px] font-bold"></div>
                    <div class="mt-4 flex flex-col gap-2 sm:flex-row">
                        <input id="plazas-buscar" oninput="renderPlazasAdmin()" type="search" placeholder="Buscar por código, dependencia, cargo u ocupante" class="flex-1 rounded-2xl border border-slate-200 bg-white px-4 py-2.5 text-sm outline-none focus:border-[#00594E]">
                        <select id="plazas-filtro" onchange="renderPlazasAdmin()" class="rounded-2xl border border-slate-200 bg-white px-3 py-2.5 text-sm">
                            <option value="">Todas</option>
                            <option value="revisar">Por revisar</option>
                            <option value="BORRADOR">Borrador</option>
                            <option value="VALIDADA">Validadas</option>
                        </select>
                    </div>
                    <div id="plazas-lista" class="mt-4 grid gap-3">
                        <div class="py-10 text-center text-slate-500 text-xs">Cargando plazas...</div>
                    </div>
                </div>
            </section>

            <section id="section-jerarquia" class="section-content hidden space-y-6">
                <div class="panel-card rounded-3xl p-6">
                    <div class="mb-5 flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
                        <div>
                            <p class="text-xs font-bold uppercase tracking-[0.22em] text-[#00594E]">Superior Jerárquico</p>
                            <h2 class="text-2xl font-black text-slate-900">Jefaturas</h2>
                            <p class="text-xs text-slate-500 mt-1">Define el jefe superior de cada vinculación. Cuando un evaluado apela (segunda instancia), la apelación llega al jefe del cargo del evaluador, quien pasa a evaluarlo.</p>
                        </div>
                        <span id="contador-jefaturas-visibles" class="text-xs font-bold bg-[#EAF2EF] text-[#00594E] px-3.5 py-1.5 rounded-full shrink-0 self-start sm:self-end">
                            {{ $vinculacionesJerarquia->where('activa', 1)->count() }} activos
                        </span>
                    </div>

                    <!-- Barra de filtros -->
                    <div class="flex flex-col md:flex-row gap-3 items-stretch md:items-center mb-4">
                        <div class="relative flex-1">
                            <span class="material-symbols-outlined absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-base">search</span>
                            <input id="buscador-jefaturas" oninput="filtrarJefaturas()" class="w-full rounded-2xl border border-slate-200 bg-white pl-10 pr-4 py-2.5 text-xs shadow-sm outline-none focus:border-[#00594E] focus:ring-2 focus:ring-[#00594E]/10" type="text" placeholder="Buscar por funcionario, cargo o área...">
                        </div>

                        <!-- Filtro de estado: Activos (por defecto) / Inactivos / Todos -->
                        <div class="flex items-center gap-1 shrink-0 bg-slate-100 p-1 rounded-2xl text-xs font-semibold">
                            <button type="button" onclick="cambiarFiltroEstadoJefaturas('activo', this)" class="filtro-jefatura-estado px-3 py-1.5 rounded-xl transition bg-white text-[#00594E] shadow-sm font-bold" data-filtro="activo">
                                Activos
                            </button>
                            <button type="button" onclick="cambiarFiltroEstadoJefaturas('inactivo', this)" class="filtro-jefatura-estado px-3 py-1.5 rounded-xl transition text-slate-600 hover:text-slate-900" data-filtro="inactivo">
                                Inactivos
                            </button>
                            <button type="button" onclick="cambiarFiltroEstadoJefaturas('todos', this)" class="filtro-jefatura-estado px-3 py-1.5 rounded-xl transition text-slate-600 hover:text-slate-900" data-filtro="todos">
                                Todos
                            </button>
                        </div>

                        <!-- Filtro de asignación de jefe -->
                        <select id="filtro-jefaturas-asignacion" onchange="filtrarJefaturas()" class="rounded-2xl border border-slate-200 bg-white px-3 py-2.5 text-xs text-slate-700 shadow-sm outline-none focus:border-[#00594E]">
                            <option value="todos">Cualquier asignación</option>
                            <option value="sin_jefe">Sin jefe asignado</option>
                            <option value="con_jefe">Con jefe asignado</option>
                        </select>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-[#EAF2EF] text-[#00594E] font-bold uppercase text-[10px] rounded-xl sticky top-0">
                                <tr>
                                    <th class="p-3">Funcionario</th>
                                    <th class="p-3">Cargo</th>
                                    <th class="p-3">Área</th>
                                    <th class="p-3 text-center">Nivel</th>
                                    <th class="p-3 text-center">Estado</th>
                                    <th class="p-3">Jefe superior</th>
                                    <th class="p-3 text-right">Acción</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @php $contadorActivosRender = 0; @endphp
                                @foreach($vinculacionesJerarquia as $vj)
                                @php
                                    $esInicialVisible = $vj->activa && $contadorActivosRender < 15;
                                    if ($vj->activa) { $contadorActivosRender++; }
                                @endphp
                                <tr class="jefatura-fila hover:bg-slate-50 @if(!$esInicialVisible) hidden @endif"
                                    data-nombre="{{ strtolower($vj->nombres . ' ' . $vj->apellidos) }}"
                                    data-cargo="{{ strtolower($vj->cargo ?? '') }}"
                                    data-area="{{ strtolower($vj->area ?? '') }}"
                                    data-estado="{{ $vj->activa ? 'activo' : 'inactivo' }}"
                                    data-tiene-jefe="{{ !empty($vj->id_vinc_jefe) ? '1' : '0' }}">
                                    <td class="p-3 font-semibold text-slate-800">{{ $vj->nombres }} {{ $vj->apellidos }}</td>
                                    <td class="p-3 text-slate-500">
                                        {{ $vj->cargo ?? '-' }}
                                        @if($vj->es_vacante)<span class="ml-1 px-1.5 py-0.5 rounded text-[9px] font-bold bg-amber-100 text-amber-800">VACANTE</span>@endif
                                    </td>
                                    <td class="p-3 text-slate-500">{{ $vj->area ?? '-' }}</td>
                                    <td class="p-3 text-center text-slate-500">{{ $vj->nivel_jerarquico ?? '-' }}</td>
                                    <td class="p-3 text-center">
                                        <span class="inline-block px-2 py-0.5 rounded text-[10px] font-bold {{ $vj->activa ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-600' }}">
                                            {{ $vj->activa ? ($vj->es_vacante ? 'Vacante' : 'Activo') : 'Inactivo' }}
                                        </span>
                                        @if(!$vj->es_evaluador)<span class="ml-1 inline-block px-2 py-0.5 rounded text-[10px] font-bold bg-slate-100 text-slate-500">Evaluado</span>@endif
                                    </td>
                                    <td class="p-3">
                                        <select id="jefe-superior-{{ $vj->id_vinculacion }}" class="w-full max-w-[240px] text-xs rounded-xl border border-slate-200 p-2 bg-white outline-none focus:border-[#00594E]">
                                            <option value="">— Sin jefe —</option>
                                            @foreach($jefesDisponibles as $jd)
                                            <option value="{{ $jd->id_vinculacion }}"
                                                @if((int) $vj->id_vinc_jefe === (int) $jd->id_vinculacion) selected @endif
                                                @if((int) $jd->id_vinculacion === (int) $vj->id_vinculacion) disabled @endif>
                                                {{ $jd->nombres }} {{ $jd->apellidos }} — {{ $jd->cargo ?? 'Sin cargo' }}
                                            </option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td class="p-3 text-right">
                                        <button type="button" onclick="guardarJefeSuperior({{ $vj->id_vinculacion }})" class="bg-[#00594E] text-white px-3 py-2 rounded-xl text-[10px] font-bold hover:brightness-110 transition">Guardar</button>
                                    </td>
                                </tr>
                                @endforeach
                                <tr id="sin-resultados-jefaturas" class="hidden">
                                    <td colspan="7" class="p-8 text-center text-slate-400 text-xs">
                                        No se encontraron vinculaciones con los filtros seleccionados.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Paginación de Jefaturas -->
                    <div id="paginacion-jefaturas-contenedor" class="mt-4 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs text-slate-500 pt-3 border-t border-slate-100">
                        <div id="info-paginacion-jefaturas" class="font-medium text-slate-600">
                            Mostrando 1 - {{ min(15, $vinculacionesJerarquia->where('activa', 1)->count()) }} de {{ $vinculacionesJerarquia->where('activa', 1)->count() }}
                        </div>
                        <div class="flex items-center gap-2">
                            <button type="button" id="btn-jefaturas-anterior" onclick="cambiarPaginaJefaturas(-1)" class="px-3 py-1.5 rounded-xl border border-slate-200 bg-white font-bold text-slate-700 hover:bg-slate-50 disabled:opacity-40 disabled:cursor-not-allowed transition flex items-center gap-1 shadow-sm" disabled>
                                <span class="material-symbols-outlined text-sm">chevron_left</span>
                                Anterior
                            </button>
                            <span id="texto-pagina-jefaturas" class="px-3 py-1 font-bold text-slate-800 bg-slate-100 rounded-xl">
                                1 / {{ max(1, (int) ceil($vinculacionesJerarquia->where('activa', 1)->count() / 15)) }}
                            </span>
                            <button type="button" id="btn-jefaturas-siguiente" onclick="cambiarPaginaJefaturas(1)" class="px-3 py-1.5 rounded-xl border border-slate-200 bg-white font-bold text-slate-700 hover:bg-slate-50 disabled:opacity-40 disabled:cursor-not-allowed transition flex items-center gap-1 shadow-sm" @if($vinculacionesJerarquia->where('activa', 1)->count() <= 15) disabled @endif>
                                Siguiente
                                <span class="material-symbols-outlined text-sm">chevron_right</span>
                            </button>
                        </div>
                    </div>
                </div>
            </section>

            <!-- SECTION: PARCIALES Y NO CALIFICADOS (Admin Only - S9) -->
            <section id="section-no-calificados" class="section-content hidden space-y-6">
                <!-- Evaluaciones Parciales -->
                <div class="panel-card rounded-3xl p-6">
                    <div class="flex items-center justify-between gap-4 mb-4">
                        <div>
                            <p class="text-xs font-bold uppercase tracking-[0.22em] text-[#00594E]">Monitoreo</p>
                            <h2 class="text-2xl font-black text-slate-900">Periodos y Evaluaciones Parciales</h2>
                            <p class="text-xs text-slate-500 mt-1">Listado de tramos parciales abiertos y cerrados para funcionarios.</p>
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            <span class="text-xs font-bold bg-[#EAF2EF] text-[#00594E] px-3 py-1 rounded-full">Total: {{ $periodosParciales->count() }}</span>
                            <button type="button" onclick="document.getElementById('form-periodo-parcial').classList.toggle('hidden')" class="inline-flex items-center gap-1.5 bg-[#00594E] text-white px-3 py-2 rounded-xl text-xs font-bold hover:brightness-110 transition">
                                <span class="material-symbols-outlined text-base">add</span>
                                Abrir periodo parcial
                            </button>
                        </div>
                    </div>
                    <form id="form-periodo-parcial" method="POST" action="{{ route('admin.periodos-parciales.store') }}" class="{{ $errors->has('periodo_parcial') ? '' : 'hidden' }} mb-5 rounded-2xl border border-emerald-100 bg-[#EAF2EF]/45 p-4">
                        @csrf
                        <div class="flex items-start gap-2 mb-4 text-xs text-[#00594E]">
                            <span class="material-symbols-outlined text-base shrink-0">info</span>
                            <p>Habilita una evaluación parcial para un funcionario. El tramo debe pertenecer al periodo seleccionado; no hay duración mínima: su nota pondera por los días del tramo.</p>
                        </div>
                        @error('periodo_parcial')
                            <p class="mb-3 rounded-lg bg-red-50 p-2 text-xs font-semibold text-red-700">{{ $message }}</p>
                        @enderror
                        <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
                            <div>
                                <label for="periodo-parcial-periodo" class="mb-1 block text-[10px] font-bold uppercase text-slate-500">Periodo base</label>
                                <select id="periodo-parcial-periodo" name="id_periodo" required onchange="actualizarFormularioPeriodoParcial()" class="w-full rounded-xl border border-slate-200 bg-white p-2.5 text-xs outline-none focus:border-[#00594E]">
                                    <option value="">Selecciona un periodo abierto</option>
                                    @foreach($periodos->where('estado', 'ABIERTO') as $periodo)
                                        <option value="{{ $periodo->id_periodo }}" data-sistema="{{ $periodo->sistema }}" data-inicio="{{ $periodo->fecha_inicio }}" data-fin="{{ $periodo->fecha_fin }}">{{ $periodo->sistema === 'RENDIMIENTO_LABORAL' ? 'RL' : 'AG' }} · {{ $periodo->anio }}-{{ (int) $periodo->semestre === 1 ? 'A' : 'B' }} ({{ $periodo->fecha_inicio }} a {{ $periodo->fecha_fin }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="periodo-parcial-funcionario" class="mb-1 block text-[10px] font-bold uppercase text-slate-500">Funcionario</label>
                                <select id="periodo-parcial-funcionario" name="id_vinc_funcionario" required disabled class="w-full rounded-xl border border-slate-200 bg-white p-2.5 text-xs outline-none focus:border-[#00594E] disabled:bg-slate-100">
                                    <option value="">Primero selecciona un periodo</option>
                                    @foreach($funcionariosParaPeriodoParcial as $funcionario)
                                        <option value="{{ $funcionario->id_vinculacion }}" data-sistema="{{ $funcionario->sistema_evaluacion }}" hidden>{{ $funcionario->nombres }} {{ $funcionario->apellidos }} · {{ $funcionario->cargo }} · {{ $funcionario->area }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label for="periodo-parcial-inicio" class="mb-1 block text-[10px] font-bold uppercase text-slate-500">Fecha de inicio</label>
                                <input id="periodo-parcial-inicio" type="date" name="fecha_inicio" required disabled class="w-full rounded-xl border border-slate-200 bg-white p-2.5 text-xs outline-none focus:border-[#00594E] disabled:bg-slate-100">
                            </div>
                            <div>
                                <label for="periodo-parcial-fin" class="mb-1 block text-[10px] font-bold uppercase text-slate-500">Fecha de fin</label>
                                <input id="periodo-parcial-fin" type="date" name="fecha_fin" required disabled class="w-full rounded-xl border border-slate-200 bg-white p-2.5 text-xs outline-none focus:border-[#00594E] disabled:bg-slate-100">
                            </div>
                        </div>
                        <div class="mt-3 flex flex-col gap-3 sm:flex-row sm:items-end">
                            <div class="flex-1">
                                <label for="periodo-parcial-referencia" class="mb-1 block text-[10px] font-bold uppercase text-slate-500">Referencia o motivo</label>
                                <input id="periodo-parcial-referencia" type="text" name="referencia" maxlength="200" placeholder="Ej.: ingreso posterior, traslado o licencia" class="w-full rounded-xl border border-slate-200 bg-white p-2.5 text-xs outline-none focus:border-[#00594E]">
                            </div>
                            <button type="submit" class="bg-[#00594E] px-4 py-2.5 text-xs font-bold text-white rounded-xl hover:brightness-110 transition">Crear periodo parcial</button>
                        </div>
                    </form>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-[#EAF2EF] text-[#00594E] font-bold uppercase text-[10px]">
                                <tr>
                                    <th class="p-3">Funcionario</th>
                                    <th class="p-3">Cargo / Área</th>
                                    <th class="p-3">Rango de Fechas</th>
                                    <th class="p-3">Referencia</th>
                                    <th class="p-3 text-center">Estado</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @forelse($periodosParciales as $pp)
                                <tr class="hover:bg-slate-50">
                                    <td class="p-3 font-semibold text-slate-900">{{ $pp->funcionario_nombres }} {{ $pp->funcionario_apellidos }}</td>
                                    <td class="p-3 text-slate-500">{{ $pp->funcionario_cargo }} ({{ $pp->funcionario_area }})</td>
                                    <td class="p-3 text-slate-600">{{ $pp->fecha_inicio }} al {{ $pp->fecha_fin }}</td>
                                    <td class="p-3 text-slate-500">{{ $pp->referencia ?: 'Sin referencia' }}</td>
                                    <td class="p-3 text-center">
                                        <span class="inline-block px-2.5 py-1 rounded-full text-[10px] font-bold {{ $pp->estado === 'ABIERTO' ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">
                                            {{ $pp->estado }}
                                        </span>
                                    </td>
                                </tr>
                                @empty
                                <tr><td colspan="5" class="p-6 text-center text-slate-400">No hay periodos parciales registrados.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Lista de Personas No Calificadas / Sin Concertación -->
                <div class="panel-card rounded-3xl p-6">
                    <div class="flex items-center justify-between mb-4">
                        <div>
                            <p class="text-xs font-bold uppercase tracking-[0.22em] text-red-600">Alerta de Seguimiento</p>
                            <h2 class="text-2xl font-black text-slate-900">Funcionarios Sin Concertación / No Calificados</h2>
                            <p class="text-xs text-slate-500 mt-1">Funcionarios con vinculación activa que no registran concertación ni evaluación en el periodo actual.</p>
                        </div>
                        <span class="text-xs font-bold bg-red-50 text-red-700 px-3 py-1 rounded-full">Total: {{ $funcionariosNoCalificados->count() }}</span>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-red-50 text-red-800 font-bold uppercase text-[10px]">
                                <tr>
                                    <th class="p-3">Funcionario</th>
                                    <th class="p-3">Documento</th>
                                    <th class="p-3">Cargo</th>
                                    <th class="p-3">Dependencia</th>
                                    <th class="p-3">Sistema</th>
                                    <th class="p-3 text-center">Estado</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @forelse($funcionariosNoCalificados as $fnc)
                                <tr class="hover:bg-slate-50">
                                    <td class="p-3 font-semibold text-slate-900">{{ $fnc->nombres }} {{ $fnc->apellidos }}</td>
                                    <td class="p-3 text-slate-500">{{ $fnc->numero_doc }}</td>
                                    <td class="p-3 text-slate-600">{{ $fnc->cargo }}</td>
                                    <td class="p-3 text-slate-600">{{ $fnc->area }}</td>
                                    <td class="p-3 text-slate-500">{{ $fnc->sistema_evaluacion }}</td>
                                    <td class="p-3 text-center">
                                        <span class="inline-block px-2.5 py-1 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700">
                                            Sin Concertación
                                        </span>
                                    </td>
                                </tr>
                                @empty
                                <tr><td colspan="6" class="p-6 text-center text-emerald-600 font-medium">Todos los funcionarios activos cuentan con concertación o evaluación en curso.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

            <!-- SECTION: PERIODOS (Admin Only) -->
            <section id="section-periodos" class="section-content hidden space-y-6">
                <div class="grid gap-6 2xl:grid-cols-[minmax(0,1fr)_22rem]">
                    <div class="panel-card rounded-3xl p-6">
                        <h2 class="text-2xl font-black text-slate-900 mb-6">Periodos de Evaluación</h2>
                        <div class="overflow-x-auto">
                            <table class="w-full text-sm text-left text-slate-500">
                                <thead class="text-xs uppercase bg-[#EAF2EF] text-[#00594E] font-bold rounded-xl">
                                    <tr>
                                        <th class="px-4 py-3">Sistema</th>
                                        <th class="px-4 py-3">Año</th>
                                        <th class="px-4 py-3">Período</th>
                                        <th class="px-4 py-3">Inicio</th>
                                        <th class="px-4 py-3">Fin</th>
                                        <th class="px-4 py-3">Cierre concertación</th>
                                        <th class="px-4 py-3">Cierre calificación</th>
                                        <th class="px-4 py-3">Descripción</th>
                                        <th class="px-4 py-3">Estado</th>
                                        <th class="px-4 py-3 text-right">Acción</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($periodos as $p)
                                        <tr class="border-b border-slate-100 hover:bg-slate-50">
                                            <td class="px-4 py-3 font-semibold text-slate-800">{{ $p->sistema }}</td>
                                            <td class="px-4 py-3">{{ $p->anio }}</td>
                                            <td class="px-4 py-3">{{ $p->anio }}-{{ (int) $p->semestre === 1 ? 'A' : 'B' }}</td>
                                            <td class="px-4 py-3 text-xs">{{ $p->fecha_inicio }}</td>
                                            <td class="px-4 py-3 text-xs">{{ $p->fecha_fin }}</td>
                                            @foreach (['fecha_fin_concertacion', 'fecha_fin_calificacion'] as $campoCierre)
                                                @php $cierre = $p->{$campoCierre} ?? null; @endphp
                                                <td class="px-4 py-3 text-xs {{ $cierre && $cierre < now()->toDateString() ? 'text-red-600 font-semibold' : '' }}" title="{{ $cierre && $cierre < now()->toDateString() ? 'Plazo vencido' : '' }}">{{ $cierre ?: 'Sin límite' }}</td>
                                            @endforeach
                                            <td class="px-4 py-3 text-xs text-slate-500">{{ $p->descripcion ?? 'Semestre regular' }}</td>
                                            <td class="px-4 py-3">
                                                <span class="text-[10px] font-bold uppercase rounded-full px-2.5 py-1 {{ $p->estado === 'ABIERTO' ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500' }}">{{ $p->estado }}</span>
                                            </td>
                                            <td class="px-4 py-3">
                                                <div class="flex justify-end items-center gap-3 whitespace-nowrap">
                                                    <button type="button" onclick="window.abrirModalPeriodo(@js($p))" class="text-xs font-bold text-[#00594E] hover:underline">Editar</button>
                                                    <button type="button" data-id="{{ $p->id_periodo }}" onclick="window.verAuditoriaPeriodo(this)" class="text-xs font-bold text-slate-600 hover:underline">Auditoría</button>
                                                    <form method="POST" action="{{ route('admin.periodos.toggle', $p->id_periodo) }}">
                                                    @csrf
                                                    <button class="text-xs font-bold {{ $p->estado === 'ABIERTO' ? 'text-red-600' : 'text-emerald-700' }} hover:underline" type="submit">{{ $p->estado === 'ABIERTO' ? 'Cerrar' : 'Abrir' }}</button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <aside class="space-y-6">
                        <div id="panel-auditoria-periodo" class="panel-card rounded-3xl p-6 hidden">
                            <div class="flex items-start justify-between gap-3 mb-4">
                                <div>
                                    <p class="text-xs font-bold uppercase tracking-[0.22em] text-[#00594E]">Trazabilidad</p>
                                    <h3 id="auditoria-periodo-titulo" class="text-lg font-black text-slate-800">Auditoría del período</h3>
                                </div>
                                <button type="button" onclick="document.getElementById('panel-auditoria-periodo').classList.add('hidden')" aria-label="Cerrar auditoría" class="w-8 h-8 flex items-center justify-center rounded-full bg-slate-100 text-slate-500 hover:bg-slate-200 transition">
                                    <span class="material-symbols-outlined text-sm">close</span>
                                </button>
                            </div>
                            <div id="auditoria-periodo-lista" class="space-y-3 max-h-96 overflow-y-auto"></div>
                        </div>

                        <div class="panel-card rounded-3xl p-6">
                            <h3 class="text-lg font-bold text-slate-800 mb-2">Crear Periodo</h3>
                            <p class="text-xs text-slate-500 mb-4">Abre un nuevo periodo semestral de evaluación.</p>
                            <form method="POST" action="{{ route('admin.periodos.store') }}" class="space-y-3">
                                @csrf
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-600 uppercase">Sistema</label>
                                    <select name="sistema" class="w-full text-xs rounded-xl border border-slate-200 p-2 bg-white">
                                        <option value="RENDIMIENTO_LABORAL">Rendimiento Laboral</option>
                                        <option value="ACUERDO_GESTION">Acuerdo de Gestión</option>
                                    </select>
                                </div>
                                <div class="grid grid-cols-2 gap-2">
                                    <div>
                                        <label class="block text-[10px] font-bold text-slate-600 uppercase">Año</label>
                                        <input type="number" name="anio" value="{{ date('Y') }}" class="w-full text-xs rounded-xl border border-slate-200 p-2 bg-white" required>
                                    </div>
                                    <div>
                                        <label class="block text-[10px] font-bold text-slate-600 uppercase">Semestre</label>
                                        <select name="semestre" class="w-full text-xs rounded-xl border border-slate-200 p-2 bg-white">
                                            <option value="1">Semestre 1</option>
                                            <option value="2">Semestre 2</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="grid grid-cols-2 gap-2">
                                    <div>
                                        <label class="block text-[10px] font-bold text-slate-600 uppercase">Fecha Inicio</label>
                                        <input type="date" name="fecha_inicio" class="w-full text-xs rounded-xl border border-slate-200 p-2 bg-white" required>
                                    </div>
                                    <div>
                                        <label class="block text-[10px] font-bold text-slate-600 uppercase">Fecha Fin</label>
                                        <input type="date" name="fecha_fin" class="w-full text-xs rounded-xl border border-slate-200 p-2 bg-white" required>
                                    </div>
                                </div>
                                <div class="grid grid-cols-2 gap-2">
                                    <div>
                                        <label class="block text-[10px] font-bold text-slate-600 uppercase text-red-600">Cierre Concertación</label>
                                        <input type="date" name="fecha_fin_concertacion" class="w-full text-xs rounded-xl border border-slate-200 p-2 bg-white focus:border-red-500 outline-none" required>
                                    </div>
                                    <div>
                                        <label class="block text-[10px] font-bold text-slate-600 uppercase text-red-600">Cierre Calificación (Opcional)</label>
                                        <input type="date" name="fecha_fin_calificacion" class="w-full text-xs rounded-xl border border-slate-200 p-2 bg-white focus:border-red-500 outline-none">
                                    </div>
                                </div>
                                <p class="text-[9px] text-slate-400 -mt-1">La concertación inicia con el periodo. Pasado cada cierre, concertar o calificar exige extratiempo autorizado por Talento Humano.</p>
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-600 uppercase">Descripción (Opcional)</label>
                                    <input type="text" name="descripcion" maxlength="200" placeholder="Ej: Primer semestre 2026 ordinario" class="w-full text-xs rounded-xl border border-slate-200 p-2 bg-white">
                                </div>
                                <button type="submit" class="w-full bg-[#00594E] text-white rounded-xl py-2 text-xs font-bold hover:brightness-110 transition">Guardar Periodo</button>
                            </form>
                        </div>
                    </aside>
                </div>
            </section>

            <!-- SECTION: PONDERACIONES (Admin Only) -->
            <section id="section-ponderaciones" class="section-content hidden space-y-6">
                <div class="panel-card rounded-3xl p-6">
                    <h2 class="text-2xl font-black text-slate-900 mb-6">Ponderaciones del Sistema</h2>
                    <div class="grid gap-6 md:grid-cols-2">
                        @foreach ($ponderaciones as $pond)
                        @php
                            $tieneEjeMisional = $pond->sistema === 'ACUERDO_GESTION';
                            $totalPonderacion = (float) $pond->peso_compromisos + (float) $pond->peso_competencias + (float) $pond->peso_docencia + (float) $pond->peso_investigacion + (float) $pond->peso_proyeccion_social;
                        @endphp
                        <div class="rounded-2xl border border-slate-200 p-5 bg-white space-y-4">
                            <div class="flex items-center justify-between">
                                <h3 class="font-bold text-slate-800">{{ $pond->sistema === 'RENDIMIENTO_LABORAL' ? 'Rendimiento Laboral' : 'Acuerdos de Gestión' }}</h3>
                                <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-[#EAF2EF] text-[#00594E]">{{ $pond->sistema }}</span>
                            </div>
                            <div class="space-y-3 text-xs">
                                <div class="flex justify-between items-center"><span class="font-bold text-slate-500 uppercase">Total</span><span class="text-base font-black {{ abs($totalPonderacion - 100) < 0.01 ? 'text-[#00594E]' : 'text-red-600' }}">{{ number_format($totalPonderacion, 1) }}%</span></div>
                                <div><div class="flex justify-between py-1"><span class="text-slate-500">Compromisos</span><span class="font-bold text-slate-800">{{ $pond->peso_compromisos }}%</span></div><div class="h-2 rounded-full bg-slate-200 overflow-hidden"><div class="h-full bg-[#00594E]" style="width: {{ min(100, max(0, (float) $pond->peso_compromisos)) }}%"></div></div></div>
                                <div><div class="flex justify-between py-1"><span class="text-slate-500">Competencias</span><span class="font-bold text-slate-800">{{ $pond->peso_competencias }}%</span></div><div class="h-2 rounded-full bg-slate-200 overflow-hidden"><div class="h-full bg-[#B5A160]" style="width: {{ min(100, max(0, (float) $pond->peso_competencias)) }}%"></div></div></div>
                                @if ($tieneEjeMisional)
                                <div><div class="flex justify-between py-1"><span class="text-slate-500">Docencia</span><span class="font-bold text-slate-800">{{ $pond->peso_docencia }}%</span></div><div class="h-2 rounded-full bg-slate-200 overflow-hidden"><div class="h-full bg-slate-700" style="width: {{ min(100, max(0, (float) $pond->peso_docencia)) }}%"></div></div></div>
                                <div><div class="flex justify-between py-1"><span class="text-slate-500">Investigación</span><span class="font-bold text-slate-800">{{ $pond->peso_investigacion }}%</span></div><div class="h-2 rounded-full bg-slate-200 overflow-hidden"><div class="h-full bg-slate-500" style="width: {{ min(100, max(0, (float) $pond->peso_investigacion)) }}%"></div></div></div>
                                <div><div class="flex justify-between py-1"><span class="text-slate-500">Proyección social</span><span class="font-bold text-slate-800">{{ $pond->peso_proyeccion_social }}%</span></div><div class="h-2 rounded-full bg-slate-200 overflow-hidden"><div class="h-full bg-slate-400" style="width: {{ min(100, max(0, (float) $pond->peso_proyeccion_social)) }}%"></div></div></div>
                                @endif
                            </div>
                            <form method="POST" action="{{ route('admin.ponderaciones.update', $pond->sistema) }}" class="space-y-3">
                                @csrf
                                <div class="space-y-2">
                                    <div>
                                        <label class="block text-[10px] font-bold text-slate-600 uppercase">Compromisos (%)</label>
                                        <input type="number" step="0.1" name="peso_compromisos" value="{{ $pond->peso_compromisos }}" class="w-full text-xs rounded-lg border border-slate-200 p-2" required>
                                    </div>
                                    <div>
                                        <label class="block text-[10px] font-bold text-slate-600 uppercase">Competencias (%)</label>
                                        <input type="number" step="0.1" name="peso_competencias" value="{{ $pond->peso_competencias }}" class="w-full text-xs rounded-lg border border-slate-200 p-2" required>
                                    </div>
                                    @if ($pond->sistema === 'ACUERDO_GESTION')
                                    <div>
                                        <label class="block text-[10px] font-bold text-slate-600 uppercase">Docencia (%)</label>
                                        <input type="number" step="0.1" name="peso_docencia" value="{{ $pond->peso_docencia }}" class="w-full text-xs rounded-lg border border-slate-200 p-2">
                                    </div>
                                    <div>
                                        <label class="block text-[10px] font-bold text-slate-600 uppercase">Investigación (%)</label>
                                        <input type="number" step="0.1" name="peso_investigacion" value="{{ $pond->peso_investigacion }}" class="w-full text-xs rounded-lg border border-slate-200 p-2">
                                    </div>
                                    <div>
                                        <label class="block text-[10px] font-bold text-slate-600 uppercase">Proyección Social (%)</label>
                                        <input type="number" step="0.1" name="peso_proyeccion_social" value="{{ $pond->peso_proyeccion_social }}" class="w-full text-xs rounded-lg border border-slate-200 p-2">
                                    </div>
                                    @endif
                                </div>
                                <button type="submit" class="w-full bg-[#B5A160] text-white rounded-lg py-2 text-xs font-bold hover:brightness-110 transition">Guardar ponderación</button>
                            </form>
                        </div>
                        @endforeach
                    </div>
                </div>
            </section>

            <!-- SECTION: RECURSOS Y PLANES (Admin / Talento Humano) -->
            <section id="section-recursos-admin" class="section-content hidden space-y-6">
                <div class="panel-card rounded-3xl p-6">
                    <div class="flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between mb-6">
                        <div>
                            <h2 class="text-2xl sm:text-3xl font-black text-slate-900">Recursos de reposición y apelación</h2>
                            <p class="text-sm text-slate-500 mt-1">Radicados de los evaluados, decisiones y asignación de superior jerárquico.</p>
                        </div>
                        <span id="recursos-admin-contador" class="text-[10px] font-bold uppercase rounded-full px-3 py-1.5 bg-[#EAF2EF] text-[#00594E]">Cargando...</span>
                    </div>
                    <div id="recursos-admin-lista" class="grid gap-4 lg:grid-cols-2">
                        <div class="py-10 text-center text-slate-500 text-xs">Cargando recursos...</div>
                    </div>
                </div>

                <div class="panel-card rounded-3xl p-6">
                    <div class="flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between mb-6">
                        <div>
                            <p class="text-xs font-bold uppercase tracking-[0.22em] text-[#00594E]">Planes de mejoramiento</p>
                            <h2 class="text-2xl sm:text-3xl font-black text-slate-900">Planes condicionados a la calificación</h2>
                            <p class="text-sm text-slate-500 mt-1">Solo habilitados cuando la nota fue firmada y aceptada por el evaluado.</p>
                        </div>
                    </div>
                    <div id="planes-admin-lista" class="grid gap-4 lg:grid-cols-2">
                        <div class="py-10 text-center text-slate-500 text-xs">Cargando planes...</div>
                    </div>
                </div>
            </section>

            <!-- SECTION: IMPEDIMENTOS Y RECUSACIONES (Admin Only - S9) -->
            <section id="section-impedimentos-admin" class="section-content hidden space-y-6">
                <div class="panel-card rounded-3xl p-6">
                    <div class="flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between mb-6">
                        <div>
                            <p class="text-xs font-bold uppercase tracking-[0.22em] text-[#00594E]">Gestión de Talento Humano</p>
                            <h2 class="text-2xl sm:text-3xl font-black text-slate-900">Impedimentos y Recusaciones</h2>
                            <p class="text-sm text-slate-500 mt-1">Revisión de solicitudes, dictamen de la oficina y reasignación directa de evaluador.</p>
                        </div>
                    </div>
                    <div id="impedimentos-admin-lista" class="grid gap-4 lg:grid-cols-2">
                        <div class="py-10 text-center text-slate-500 text-xs">Cargando solicitudes...</div>
                    </div>
                </div>
            </section>

            <!-- SECTION: SOLICITUDES DE MODIFICACIÓN DE COMPROMISOS (Admin Only - S10) -->
            <section id="section-modificaciones-compromisos" class="section-content hidden space-y-6">
                <div class="panel-card rounded-3xl p-6">
                    <div class="flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between mb-6">
                        <div>
                            <p class="text-xs font-bold uppercase tracking-[0.22em] text-[#00594E]">Gestión de Talento Humano</p>
                            <h2 class="text-2xl sm:text-3xl font-black text-slate-900">Solicitudes de Modificación de Compromisos</h2>
                            <p class="text-sm text-slate-500 mt-1">Aprobación o rechazo de modificaciones a compromisos por incapacidad u otras justificaciones.</p>
                        </div>
                    </div>
                    <div id="solicitudes-modificacion-lista" class="grid gap-4 lg:grid-cols-2">
                        <div class="py-10 text-center text-slate-500 text-xs">Cargando solicitudes...</div>
                    </div>
                </div>
            </section>

            <!-- SECTION: TRASLADOS (Admin Only) -->
            <section id="section-traslados" class="section-content hidden space-y-6">
                <div class="grid gap-6 lg:grid-cols-[1.1fr_0.9fr] items-start">
                    <div class="space-y-6">
                    <div class="panel-card rounded-3xl p-6">
                        <div class="flex items-center gap-2 mb-1">
                            <span class="material-symbols-outlined text-[#00594E]">swap_horiz</span>
                            <h2 class="text-2xl sm:text-3xl font-black text-slate-900">Traslados de Funcionarios</h2>
                        </div>
                        <p class="text-sm text-slate-500 mb-4">Programa el traslado a otra dependencia. El evaluador actual debe calificar el tramo laborado; con esa nota confirmas el traslado y se abre una nueva evaluación para concertar con el nuevo evaluador.</p>
                        <form method="POST" action="{{ route('admin.traslados.store') }}" class="space-y-3">
                            @csrf
                            <div>
                                <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Funcionario a trasladar (Vinculación)</label>
                                <input type="search" id="buscar-funcionario-traslado" oninput="filtrarOpcionesAsignacion('buscar-funcionario-traslado', 'select-funcionario-traslado')" class="mb-2 w-full text-xs rounded-xl border border-slate-200 p-2.5 bg-white outline-none focus:border-[#00594E]" placeholder="Buscar funcionario por nombre o cargo" />
                                <select name="id_vinc_funcionario" id="select-funcionario-traslado" onchange="mostrarEvaluadorActualTraslado(); mostrarAreaAntiguaTraslado(); cargarPlazasDestinoTraslado();" class="w-full text-xs rounded-xl border border-slate-200 p-2.5 bg-white" required>
                                    <option value="">Selecciona un funcionario</option>
                                    @foreach($empleados as $e)
                                        @if($e->id_vinculacion && $e->activo)
                                            <option value="{{ $e->id_vinculacion }}" data-area="{{ $e->nombre_area }}">{{ $e->nombres }} {{ $e->apellidos }} - {{ $e->nombre_cargo }}</option>
                                        @endif
                                    @endforeach
                                </select>
                            </div>
                            <div id="evaluador-origen-box" class="hidden rounded-xl bg-[#EAF2EF] p-3">
                                <p class="text-[10px] font-bold uppercase tracking-[0.18em] text-[#00594E]">Evaluador actual</p>
                                <p id="evaluador-origen-texto" class="text-sm font-semibold text-slate-800 mt-0.5">-</p>
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Nuevo evaluador (Vinculación)</label>
                                <input type="search" id="buscar-evaluador-traslado" oninput="filtrarOpcionesAsignacion('buscar-evaluador-traslado', 'select-evaluador-traslado')" class="mb-2 w-full text-xs rounded-xl border border-slate-200 p-2.5 bg-white outline-none focus:border-[#00594E]" placeholder="Buscar evaluador por nombre o cargo" />
                                <select name="id_vinc_evaluador_nuevo" id="select-evaluador-traslado" class="w-full text-xs rounded-xl border border-slate-200 p-2.5 bg-white" required>
                                    <option value="">Selecciona un evaluador</option>
                                    @foreach($empleados as $e)
                                        @if($e->id_vinculacion && $e->activo)
                                            <option value="{{ $e->id_vinculacion }}">{{ $e->nombres }} {{ $e->apellidos }} - {{ $e->nombre_cargo }}</option>
                                        @endif
                                    @endforeach
                                </select>
                            </div>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Fecha efectiva del traslado</label>
                                    <input type="date" name="fecha_traslado" min="{{ date('Y-m-d') }}" value="{{ date('Y-m-d') }}" class="w-full text-xs rounded-xl border border-slate-200 p-2.5 bg-white outline-none focus:border-[#00594E]" required />
                                    <p class="text-[9px] text-slate-400 mt-0.5">Solo fecha actual o futura.</p>
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Área Antigua (Origen)</label>
                                    <input type="text" id="area-origen-traslado" readonly class="w-full text-xs rounded-xl border border-slate-200 p-2.5 bg-slate-50 text-slate-500 cursor-not-allowed" placeholder="Se llena automáticamente al elegir funcionario" />
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Nueva Área (Destino)</label>
                                    <select name="area_nuevo" id="area-nuevo-traslado" onchange="cargarPlazasDestinoTraslado()" class="w-full text-xs rounded-xl border border-slate-200 p-2.5 bg-white">
                                        <option value="">Conservar área actual o seleccionar nueva</option>
                                        @foreach($dependenciasCatalogo as $dp)
                                            <option value="{{ $dp->nombre }}">{{ $dp->nombre }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="mt-3">
                                <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Nuevo Cargo (Opcional - si cambia de puesto)</label>
                                <select name="cargo_nuevo" id="cargo-nuevo-traslado" onchange="cargarPlazasDestinoTraslado()" class="w-full text-xs rounded-xl border border-slate-200 p-2.5 bg-white">
                                    <option value="">Conservar cargo actual o seleccionar nuevo</option>
                                    @foreach($cargosCatalogo as $cg)
                                        <option value="{{ $cg->nombre }}">{{ $cg->nombre }}</option>
                                    @endforeach
                                </select>
                            </div>
                            {{-- S14 (fase F): solo aparece si el funcionario ya ocupa una plaza del catálogo --}}
                            <div id="plaza-destino-traslado-box" class="hidden">
                                <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Plaza destino</label>
                                <select name="id_puesto_destino" id="plaza-destino-traslado" class="w-full text-xs rounded-xl border border-slate-200 p-2.5 bg-white"></select>
                                <p id="plaza-destino-traslado-ayuda" class="text-[9px] text-slate-400 mt-0.5"></p>
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Motivo del traslado</label>
                                <input type="text" name="motivo" maxlength="500" class="w-full text-xs rounded-xl border border-slate-200 p-2.5 bg-white outline-none focus:border-[#00594E]" placeholder="Ej: Reorganización administrativa, necesidad del servicio" />
                            </div>
                            <button type="submit" class="w-full bg-[#B5A160] text-white rounded-xl py-2.5 text-xs font-bold hover:brightness-110 transition shadow-md shadow-[#B5A160]/20">Programar traslado</button>
                        </form>
                    </div>

                    <!-- Traslados en bloque (rotación) -->
                    <div class="panel-card rounded-3xl p-6 space-y-4">
                        <div class="flex items-center gap-2">
                            <span class="material-symbols-outlined text-[#00594E]">sync_alt</span>
                            <h2 class="text-xl sm:text-2xl font-black text-slate-900">Traslados en bloque (rotación)</h2>
                        </div>
                        <p class="text-sm text-slate-500">Para rotar a muchas personas a la vez: descarga el formato, escribe la plaza destino de cada una, súbelo y revisa. Cada persona queda con su traslado y su historial; el lote se confirma cuando <b>todos</b> los tramos de origen estén calificados.</p>

                        <div class="grid gap-4">
                            <div class="rounded-2xl border border-slate-100 bg-slate-50/50 p-4 space-y-3">
                                <p class="text-xs font-black uppercase text-slate-500">1. Descargar el formato</p>
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Cargo a rotar (precarga a las personas)</label>
                                    <select id="lote-cargo" data-buscable="Buscar cargo…" class="w-full text-xs rounded-xl border border-slate-200 p-2.5 bg-white">
                                        <option value="">Formato en blanco</option>
                                        @foreach($cargosCatalogo as $cg)
                                            @if($cg->activo ?? true)
                                                <option value="{{ $cg->nombre }}">{{ $cg->nombre }}</option>
                                            @endif
                                        @endforeach
                                    </select>
                                </div>
                                <button type="button" onclick="descargarFormatoLote()" class="inline-flex items-center gap-2 rounded-xl bg-[#00594E] px-4 py-2 text-xs font-bold text-white hover:brightness-110 transition">
                                    <span class="material-symbols-outlined text-sm">download</span> Descargar formato (Excel)
                                </button>
                            </div>

                            <div class="rounded-2xl border border-slate-100 bg-slate-50/50 p-4 space-y-3">
                                <p class="text-xs font-black uppercase text-slate-500">2. Subir el formato diligenciado</p>
                                <input type="file" id="lote-archivo" accept=".xlsx" class="block w-full text-xs text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-[#EAF2EF] file:px-3 file:py-2 file:text-xs file:font-bold file:text-[#00594E]" />
                                <div class="grid gap-2 sm:grid-cols-2">
                                    <div>
                                        <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Fecha del traslado (las filas con fecha propia la conservan)</label>
                                        <input type="date" id="lote-fecha" onchange="if (document.getElementById('lote-archivo')?.files?.length && document.getElementById('lote-revision') && !document.getElementById('lote-revision').classList.contains('hidden')) revisarLote()" class="w-full text-xs rounded-xl border border-slate-200 p-2.5 bg-white outline-none focus:border-[#00594E]" />
                                    </div>
                                    <div>
                                        <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Descripción</label>
                                        <input type="text" id="lote-descripcion" maxlength="300" placeholder="Ej: Rotación anual de asistentes 2026" class="w-full text-xs rounded-xl border border-slate-200 p-2.5 bg-white outline-none focus:border-[#00594E]" />
                                    </div>
                                </div>
                                <button type="button" id="btn-revisar-lote" onclick="revisarLote()" class="inline-flex items-center gap-2 rounded-xl border border-[#00594E]/40 bg-white px-4 py-2 text-xs font-bold text-[#00594E] hover:bg-[#EAF2EF] transition">
                                    <span class="material-symbols-outlined text-sm">fact_check</span> Revisar archivo
                                </button>
                            </div>
                        </div>

                        <div id="lote-revision" class="hidden space-y-3"></div>

                        <div>
                            <h3 class="text-sm font-black text-slate-800 mb-2">Lotes registrados</h3>
                            <div id="lotes-admin-lista" class="grid gap-3 max-h-[60vh] overflow-y-auto pr-1 content-start">
                                <div class="py-6 text-center text-slate-500 text-xs">Cargando lotes...</div>
                            </div>
                        </div>
                    </div>
                    </div>

                    <div class="panel-card rounded-3xl p-6 lg:sticky lg:top-4">
                        <div class="flex items-end justify-between gap-4 mb-4">
                            <div>
                                <h3 class="text-lg font-bold text-slate-800">Histórico de traslados</h3>
                                <p class="text-xs text-slate-500 mt-1">Traslados programados, confirmados y cancelados.</p>
                            </div>
                            <span id="traslados-admin-contador" class="text-[10px] font-bold uppercase rounded-full px-3 py-1.5 bg-[#EAF2EF] text-[#00594E]">Cargando...</span>
                        </div>
                        <div id="traslados-admin-lista" class="grid gap-3 max-h-[72vh] overflow-y-auto pr-1 content-start">
                            <div class="py-10 text-center text-slate-500 text-xs">Cargando traslados...</div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- SECTION: DELEGACIONES (Admin Only) -->
            <section id="section-delegaciones" class="section-content hidden space-y-6">
                <div class="grid gap-6 lg:grid-cols-[1.1fr_0.9fr] items-start">
                    <div class="panel-card rounded-3xl p-6">
                        <div class="flex items-center gap-2 mb-1">
                            <span class="material-symbols-outlined text-[#00594E]">supervisor_account</span>
                            <h2 class="text-2xl sm:text-3xl font-black text-slate-900">Delegaciones de Funciones</h2>
                        </div>
                        <p class="text-sm text-slate-500 mb-4">Cede temporalmente el rol de evaluador a profesionales universitarios, especializados o docentes sin alterar la titularidad.</p>

                        <form method="POST" action="{{ route('admin.delegaciones.store') }}" class="space-y-3">
                            @csrf
                            @if($plazasDelegables->isNotEmpty())
                            <div>
                                <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Cargo que delega (titular)</label>
                                <select name="id_puesto_delegante" data-buscable="Buscar cargo, dependencia o persona…" class="w-full text-xs rounded-xl border border-slate-200 p-2.5 bg-white" required>
                                    <option value="">Selecciona el cargo que delega</option>
                                    @foreach($plazasDelegables as $pz)
                                        <option value="{{ $pz->id_puesto }}">{{ $pz->cargo }} - {{ $pz->dependencia }} ({{ $pz->codigo_plaza }}) · {{ ($pz->nunca_ocupado ?? false) ? 'VACANTE, nunca ocupado' : ((($pz->vacante ?? false) ? 'VACANTE, último ocupante: ' : 'Ocupa: ') . $pz->nombres . ' ' . $pz->apellidos) }}</option>
                                    @endforeach
                                </select>
                                <p class="text-[9px] text-slate-400 mt-0.5">La delegación es del cargo: si cambia quien lo ocupa, la delegación sigue al cargo. En un cargo vacante no hay tramo que calificar: las personas a cargo pasan directamente al delegado.</p>
                            </div>
                            @else
                            <div>
                                <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Evaluador titular (Delegante)</label>
                                <select name="id_vinc_delegante" data-buscable="Buscar evaluador titular…" class="w-full text-xs rounded-xl border border-slate-200 p-2.5 bg-white" required>
                                    <option value="">Selecciona el evaluador titular</option>
                                    @foreach($evaluadoresDelegacion as $ed)
                                        <option value="{{ $ed->id_vinculacion }}">{{ $ed->nombres }} {{ $ed->apellidos }} - {{ $ed->cargo }} ({{ $ed->area }})</option>
                                    @endforeach
                                </select>
                            </div>
                            @endif
                            <div>
                                <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Funcionario que asume la delegación (Delegado)</label>
                                <select name="id_vinc_delegado" data-buscable="Buscar funcionario delegado…" class="w-full text-xs rounded-xl border border-slate-200 p-2.5 bg-white" required>
                                    <option value="">Selecciona el funcionario delegado</option>
                                    @foreach($delegadosDisponibles as $dd)
                                        <option value="{{ $dd->id_vinculacion }}">{{ $dd->nombres }} {{ $dd->apellidos }} - {{ $dd->cargo }} ({{ $dd->area }} - {{ $dd->nivel_jerarquico ?? 'PROFESIONAL' }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Fecha inicio (vigencia)</label>
                                    <input type="date" name="fecha_inicio" class="w-full text-xs rounded-xl border border-slate-200 p-2.5 bg-white outline-none focus:border-[#00594E]" required />
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Fecha fin (opcional)</label>
                                    <input type="date" name="fecha_fin" class="w-full text-xs rounded-xl border border-slate-200 p-2.5 bg-white outline-none focus:border-[#00594E]" />
                                    <p class="text-[9px] text-slate-400 mt-0.5">Vacío = vigencia abierta</p>
                                </div>
                            </div>
                            <div class="rounded-xl border border-amber-100 bg-amber-50/60 p-3 space-y-3">
                                <p class="text-[11px] text-amber-800">El delegado asume las personas a cargo del titular. <b>Más de 30 días o vigencia abierta:</b> el titular debe calificar el tramo de cada una antes de confirmar el inicio. Con 30 días o menos, el delegado atiende las mismas evaluaciones sin tramos.</p>
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">¿El delegado cambia de evaluador?</label>
                                    <div class="grid gap-2 sm:grid-cols-2">
                                        <label class="flex items-start gap-2 rounded-xl border border-slate-200 bg-white p-2.5 cursor-pointer">
                                            <input type="radio" name="delegado_cambia_evaluador" value="0" checked class="mt-0.5" onchange="alternarCambiaEvaluadorDelegacion(this.form)" />
                                            <span class="text-[11px] text-slate-700"><b>No (regla general):</b> conserva su evaluador y no se le pide calificar nada; no es un traslado.</span>
                                        </label>
                                        <label class="flex items-start gap-2 rounded-xl border border-slate-200 bg-white p-2.5 cursor-pointer">
                                            <input type="radio" name="delegado_cambia_evaluador" value="1" class="mt-0.5" onchange="alternarCambiaEvaluadorDelegacion(this.form)" />
                                            <span class="text-[11px] text-slate-700"><b>Sí (excepcional):</b> pasa a otro evaluador y su evaluador actual debe calificar su tramo.</span>
                                        </label>
                                    </div>
                                </div>
                                <div id="bloque-delegacion-superior" class="hidden">
                                    <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Superior que evaluará al delegado</label>
                                    <select name="id_vinc_superior_delegado" data-buscable="Buscar superior…" class="w-full text-xs rounded-xl border border-slate-200 p-2.5 bg-white">
                                        <option value="">Selecciona el nuevo superior del delegado</option>
                                        @foreach($evaluadoresDelegacion as $ed)
                                            <option value="{{ $ed->id_vinculacion }}">{{ $ed->nombres }} {{ $ed->apellidos }} - {{ $ed->cargo }} ({{ $ed->area }})</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Área / Dependencia Delegada</label>
                                <select name="area" data-buscable="Buscar dependencia…" class="w-full text-xs rounded-xl border border-slate-200 p-2.5 bg-white">
                                    <option value="">Selecciona dependencia para trazabilidad</option>
                                    @foreach($dependenciasCatalogo as $dp)
                                        <option value="{{ $dp->nombre }}">{{ $dp->nombre }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Resolución que motiva la delegación (obligatoria)</label>
                                <input type="text" name="acto_administrativo" maxlength="500" required class="w-full text-xs rounded-xl border border-slate-200 p-2.5 bg-white outline-none focus:border-[#00594E]" placeholder="Ej. Resolución Rectoral No. 0450 de fecha 15 de octubre de 2026" />
                                <p class="text-[9px] text-slate-400 mt-0.5">Se imprime en los informes de calificación así: «Delegado funciones de [cargo], mediante [resolución]».</p>
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Motivo</label>
                                <input type="text" name="motivo" maxlength="500" class="w-full text-xs rounded-xl border border-slate-200 p-2.5 bg-white outline-none focus:border-[#00594E]" placeholder="Ej. Vacaciones, comisión de servicios, licencia" />
                            </div>

                            <button type="submit" class="w-full bg-[#B5A160] text-white rounded-xl py-2.5 text-xs font-bold hover:brightness-110 transition shadow-md shadow-[#B5A160]/20">Registrar delegación</button>
                        </form>
                    </div>

                    <div class="panel-card rounded-3xl p-6 lg:sticky lg:top-4">
                        <div class="flex items-end justify-between gap-4 mb-4">
                            <div>
                                <h3 class="text-lg font-bold text-slate-800">Histórico de delegaciones</h3>
                                <p class="text-xs text-slate-500 mt-1">Delegaciones programadas, activas, por finalizar y cerradas.</p>
                            </div>
                            <span id="delegaciones-admin-contador" class="text-[10px] font-bold uppercase rounded-full px-3 py-1.5 bg-[#EAF2EF] text-[#00594E]">Cargando...</span>
                        </div>
                        <div id="delegaciones-admin-lista" class="grid gap-3 max-h-[72vh] overflow-y-auto pr-1 content-start">
                            <div class="py-10 text-center text-slate-500 text-xs">Cargando delegaciones...</div>
                        </div>
                    </div>
                </div>
            </section>
            <!-- SECTION: NOTAS POR CONTINGENCIA (carga masiva de notas finales desde Excel) -->
            <section id="section-notas-importadas" class="section-content hidden space-y-6">
                <div class="panel-card rounded-3xl p-6">
                    <div class="flex items-center gap-2 mb-1">
                        <span class="material-symbols-outlined text-[#00594E]">upload_file</span>
                        <h2 class="text-2xl sm:text-3xl font-black text-slate-900">Notas por contingencia</h2>
                    </div>
                    <p class="text-sm text-slate-500 mb-4">Carga masiva de la <b>nota final</b> de un semestre desde Excel (los soportes reposan en físico). La nota entra a la matriz y al consolidado anual junto con la del otro semestre. Si la persona ya tiene el semestre calificado en la plataforma, prevalece esa nota.</p>

                    <div class="grid gap-3 sm:grid-cols-[120px_200px_1fr_auto] items-end">
                        <div>
                            <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Año</label>
                            <input type="number" id="notas-anio" value="{{ now()->year }}" min="2000" max="2100" class="w-full text-xs rounded-xl border border-slate-200 p-2.5 bg-white" />
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Semestre</label>
                            <select id="notas-semestre" class="w-full text-xs rounded-xl border border-slate-200 p-2.5 bg-white">
                                <option value="1" selected>A (primer semestre)</option>
                                <option value="2">B (segundo semestre)</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Descripción del lote (opcional)</label>
                            <input type="text" id="notas-descripcion" maxlength="300" class="w-full text-xs rounded-xl border border-slate-200 p-2.5 bg-white" placeholder="Ej. Notas 2026-A, contingencia" />
                        </div>
                        <button type="button" onclick="descargarFormatoNotas()" class="rounded-xl border border-[#00594E] px-4 py-2.5 text-xs font-bold text-[#00594E] hover:bg-[#EAF2EF] transition">Descargar formato</button>
                    </div>

                    <div class="mt-4 grid gap-3 sm:grid-cols-[1fr_auto] items-end">
                        <div>
                            <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Archivo Excel diligenciado (.xlsx)</label>
                            <input type="file" id="notas-archivo" accept=".xlsx" class="w-full text-xs rounded-xl border border-slate-200 p-2 bg-white" />
                        </div>
                        <button type="button" id="btn-revisar-notas" onclick="revisarNotas()" class="rounded-xl bg-[#B5A160] px-4 py-2.5 text-xs font-bold text-white hover:brightness-110 transition">Revisar archivo</button>
                    </div>
                    <div id="notas-revision" class="hidden mt-4 space-y-3"></div>
                </div>

                <div class="panel-card rounded-3xl p-6">
                    <h3 class="text-lg font-bold text-slate-800 mb-1">Lotes cargados</h3>
                    <p class="text-xs text-slate-500 mb-3">Revertir un lote quita sus notas del consolidado.</p>
                    <div id="notas-lotes" class="grid gap-2 max-h-[50vh] overflow-y-auto pr-1 content-start">
                        <div class="py-6 text-center text-slate-500 text-xs">Cargando lotes...</div>
                    </div>
                </div>
            </section>
            <!-- SECTION: EXTRATIEMPO (Admin Only - S9) -->
            <section id="section-extratiempo" class="section-content hidden space-y-6">
                <div class="grid gap-6 lg:grid-cols-[1.2fr_0.8fr]">
                    <!-- Formulario de Extratiempo -->
                    <div class="panel-card rounded-3xl p-6">
                        <div class="flex items-center gap-2 mb-1">
                            <span class="material-symbols-outlined text-[#00594E]">history_toggle_off</span>
                            <h2 class="text-2xl sm:text-3xl font-black text-slate-900">Extratiempo</h2>
                        </div>
                        <p class="text-sm text-slate-500 mb-6">Autoriza tiempo adicional justificado para concertar o para calificar aquellas evaluaciones que no lo lograron en los plazos establecidos.</p>

                        <form method="POST" action="" id="form-extratiempo" class="space-y-4">
                            @csrf
                            <div>
                                <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Evaluación / Funcionario a habilitar</label>
                                <select name="id_evaluacion" id="select-evaluacion-extratiempo" onchange="document.getElementById('form-extratiempo').action = '/admin/evaluaciones/' + this.value + '/extratiempo'" class="w-full text-xs rounded-xl border border-slate-200 p-2.5 bg-white outline-none focus:border-[#00594E]" required>
                                    <option value="">Selecciona la evaluación del funcionario</option>
                                    @foreach($evaluacionesExtratiempo as $ee)
                                        <option value="{{ $ee->id_evaluacion }}">
                                            {{ $ee->nombres }} {{ $ee->apellidos }} ({{ $ee->cargo }}) - {{ $ee->sistema }} {{ $ee->anio }}-{{ (int) $ee->semestre === 1 ? 'A' : 'B' }} [{{ $ee->estado }}]
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Tipo de extratiempo</label>
                                <select name="tipo" class="w-full text-xs rounded-xl border border-slate-200 p-2.5 bg-white outline-none focus:border-[#00594E]" required>
                                    <option value="CONCERTACION">Concertación de compromisos</option>
                                    <option value="CALIFICACION">Calificación</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Justificación / Observación Oficial</label>
                                <textarea name="justificacion" rows="3" class="w-full text-xs rounded-xl border border-slate-200 p-2.5 bg-white outline-none focus:border-[#00594E]" placeholder="Ej. Permiso sindical certificado, incapacidad médica radicada, etc." required></textarea>
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Nueva Fecha Límite</label>
                                <input type="date" name="fecha_limite" class="w-full text-xs rounded-xl border border-slate-200 p-2.5 bg-white outline-none focus:border-[#00594E]" required>
                            </div>
                            <button type="submit" class="w-full bg-[#B5A160] hover:brightness-110 text-white rounded-xl py-2.5 text-xs font-bold transition shadow-md shadow-[#B5A160]/20 flex items-center justify-center gap-2">
                                <span class="material-symbols-outlined text-sm">lock_open</span> Autorizar Extratiempo
                            </button>
                        </form>
                    </div>

                    <!-- Panel lateral info -->
                    <div class="panel-card rounded-3xl p-6 bg-slate-50 border border-slate-100 flex flex-col justify-center">
                        <div class="text-center space-y-3">
                            <div class="w-16 h-16 bg-white rounded-full flex items-center justify-center shadow-sm mx-auto text-[#00594E]">
                                <span class="material-symbols-outlined text-3xl">info</span>
                            </div>
                            <h3 class="text-base font-black text-slate-800">Sobre el Extratiempo</h3>
                            <p class="text-xs text-slate-500">Al aprobar un extratiempo, el sistema registrará la observación y reabrirá la concertación o la calificación (según el tipo) para el evaluador y evaluado seleccionado, independientemente del cierre del periodo.</p>
                        </div>
                    </div>
                </div>

                <div class="panel-card rounded-3xl p-6 lg:col-span-2">
                    <h3 id="section-extratiempo-historial" class="text-lg font-bold text-slate-800 mb-4 flex items-center gap-2">
                        <span class="material-symbols-outlined text-base">history</span>
                        Historial de Autorizaciones de Extratiempo
                    </h3>
                    <div class="space-y-3">
                        @forelse($historialExtratiempo as $hx)
                            <div class="rounded-2xl border border-slate-100 bg-white p-4 space-y-2 relative">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <p class="text-xs font-black text-slate-800">{{ $hx->nombres }} {{ $hx->apellidos }}</p>
                                        <p class="text-[10px] text-slate-400">Cargo: {{ $hx->cargo }} · <span class="font-bold text-[#00594E]">{{ ($hx->tipo ?? 'CONCERTACION') === 'CALIFICACION' ? 'Calificación' : 'Concertación' }}</span></p>
                                    </div>
                                    <span class="text-[10px] font-bold uppercase rounded-full px-2.5 py-1 {{ $hx->activo ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500' }}">{{ $hx->activo ? 'Vigente' : 'Inactivo/Cerrado' }}</span>
                                </div>
                                <p class="text-[11px] text-slate-600"><span class="font-bold text-slate-700">Justificación:</span> {{ $hx->justificacion }}</p>
                                <div class="flex flex-wrap items-center justify-between gap-4 text-[10px] text-slate-500 border-t border-slate-100 pt-2 mt-2">
                                    <p><span class="font-bold text-slate-600">Límite concedido:</span> {{ \Carbon\Carbon::parse($hx->fecha_limite)->format('d/m/Y') }}</p>
                                    <p><span class="font-bold text-slate-600">Autorizado por:</span> {{ $hx->autorizado_por }} el {{ \Carbon\Carbon::parse($hx->created_at)->format('d/m/Y') }}</p>
                                </div>
                            </div>
                        @empty
                            <div class="py-8 text-center text-slate-500 text-xs rounded-xl border border-dashed border-slate-200">No hay registros de extratiempo concedidos.</div>
                        @endforelse
                    </div>
                </div>
            </section>

            <!-- SECTION: RETIROS - fecha de corte de la evaluación (Admin Only) -->
            <section id="section-retiros" class="section-content hidden space-y-6">
                <div class="grid gap-6 lg:grid-cols-[1.2fr_0.8fr]">
                    <div class="panel-card rounded-3xl p-6">
                        <div class="flex items-center gap-2 mb-1">
                            <span class="material-symbols-outlined text-[#00594E]">event_busy</span>
                            <h2 class="text-2xl sm:text-3xl font-black text-slate-900">Retiros (fecha de corte)</h2>
                        </div>
                        <p class="text-sm text-slate-500 mb-6">Cuando un funcionario se retira antes de que termine el periodo (por ejemplo, por renuncia), registra aquí la fecha de retiro. La evaluación y su informe en PDF quedan hasta esa fecha.</p>

                        <form method="POST" action="" id="form-fecha-corte" class="space-y-4">
                            @csrf
                            <div>
                                <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Evaluación del funcionario</label>
                                <select id="select-evaluacion-corte" onchange="document.getElementById('form-fecha-corte').action = this.value ? '/admin/evaluaciones/' + this.value + '/fecha-corte' : ''; const o = this.selectedOptions[0]; const f = document.getElementById('input-fecha-corte'); f.min = o?.dataset.inicio || ''; f.max = o?.dataset.maximo || '';" class="w-full text-xs rounded-xl border border-slate-200 p-2.5 bg-white outline-none focus:border-[#00594E]" required>
                                    <option value="">Selecciona la evaluación del funcionario</option>
                                    @foreach($evaluacionesCorte as $ec)
                                        <option value="{{ $ec->id_evaluacion }}" data-inicio="{{ \Carbon\Carbon::parse($ec->fecha_inicio)->toDateString() }}" data-maximo="{{ \Carbon\Carbon::parse($ec->fecha_fin)->subDay()->toDateString() }}">
                                            {{ $ec->apellidos }} {{ $ec->nombres }} ({{ $ec->cargo }}) - {{ $ec->sistema }} {{ $ec->anio }}-{{ (int) $ec->semestre === 1 ? 'A' : 'B' }} [{{ $ec->estado }}]{{ $ec->fecha_corte ? ' · corte ' . \Carbon\Carbon::parse($ec->fecha_corte)->format('d/m/Y') : '' }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Fecha de retiro (último día evaluado)</label>
                                <input type="date" name="fecha_corte" id="input-fecha-corte" class="w-full text-xs rounded-xl border border-slate-200 p-2.5 bg-white outline-none focus:border-[#00594E]" required>
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Motivo y soporte</label>
                                <textarea name="motivo_corte" rows="3" maxlength="500" class="w-full text-xs rounded-xl border border-slate-200 p-2.5 bg-white outline-none focus:border-[#00594E]" placeholder="Ej. Renuncia aceptada mediante Resolución 123 del 10/12/2026" required></textarea>
                            </div>
                            <button type="submit" class="w-full bg-[#00594E] hover:brightness-110 text-white rounded-xl py-2.5 text-xs font-bold transition shadow-md flex items-center justify-center gap-2">
                                <span class="material-symbols-outlined text-sm">event_busy</span> Registrar fecha de corte
                            </button>
                        </form>
                    </div>

                    <div class="panel-card rounded-3xl p-6 bg-slate-50 border border-slate-100 flex flex-col justify-center">
                        <div class="text-center space-y-3">
                            <div class="w-16 h-16 bg-white rounded-full flex items-center justify-center shadow-sm mx-auto text-[#00594E]">
                                <span class="material-symbols-outlined text-3xl">info</span>
                            </div>
                            <h3 class="text-base font-black text-slate-800">Sobre la fecha de corte</h3>
                            <p class="text-xs text-slate-500">El informe mostrará «Periodo evaluado: inicio al día del retiro» y la constancia del retiro. Los días posteriores al retiro no reducen la nota. Si el funcionario tuvo traslados, el corte se registra en su evaluación vigente.</p>
                        </div>
                    </div>
                </div>

                <div class="panel-card rounded-3xl p-6">
                    <h3 class="text-lg font-bold text-slate-800 mb-4 flex items-center gap-2">
                        <span class="material-symbols-outlined text-base">history</span>
                        Evaluaciones con fecha de corte
                    </h3>
                    <div class="space-y-3">
                        @forelse($evaluacionesCorte->whereNotNull('fecha_corte') as $ec)
                            <div class="rounded-2xl border border-slate-100 bg-white p-4 space-y-2">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <p class="text-xs font-black text-slate-800">{{ $ec->apellidos }} {{ $ec->nombres }}</p>
                                        <p class="text-[10px] text-slate-400">{{ $ec->cargo }} · {{ $ec->sistema }} {{ $ec->anio }}-{{ (int) $ec->semestre === 1 ? 'A' : 'B' }} · {{ $ec->estado }}</p>
                                    </div>
                                    <span class="text-[10px] font-bold rounded-full px-2.5 py-1 bg-amber-50 text-amber-700">Evaluado hasta {{ \Carbon\Carbon::parse($ec->fecha_corte)->format('d/m/Y') }}</span>
                                </div>
                                <p class="text-[11px] text-slate-600"><span class="font-bold text-slate-700">Motivo:</span> {{ $ec->motivo_corte }}</p>
                                <div class="flex flex-wrap items-center justify-between gap-4 text-[10px] text-slate-500 border-t border-slate-100 pt-2">
                                    <p>Registrado por {{ $ec->fecha_corte_registrada_por ?? 'Talento Humano' }}{{ $ec->fecha_corte_registrada_el ? ' el ' . \Carbon\Carbon::parse($ec->fecha_corte_registrada_el)->format('d/m/Y') : '' }}</p>
                                    <form method="POST" action="/admin/evaluaciones/{{ $ec->id_evaluacion }}/fecha-corte" onsubmit="return confirm('¿Quitar la fecha de corte? La evaluación volverá a cubrir todo el periodo.');">
                                        @csrf
                                        <button type="submit" class="text-[10px] font-bold text-rose-600 hover:underline">Quitar fecha de corte</button>
                                    </form>
                                </div>
                            </div>
                        @empty
                            <div class="py-8 text-center text-slate-500 text-xs rounded-xl border border-dashed border-slate-200">Ninguna evaluación tiene fecha de corte.</div>
                        @endforelse
                    </div>
                </div>
            </section>

            <!-- SECTION: EVALUACIONES - Visor General (Admin Only) -->
            <section id="section-evaluaciones" class="section-content hidden space-y-6">
                <div class="panel-card rounded-3xl p-6">
                    <div class="flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
                        <div>
                            <p class="text-xs font-bold uppercase tracking-[0.22em] text-[#00594E]">Monitoreo Global</p>
                            <h1 class="text-2xl sm:text-3xl font-black text-slate-900">Evaluaciones</h1>
                            <p class="text-sm text-slate-500 mt-1">Todas las evaluaciones del sistema, su fase, estado, evaluador y evaluado.</p>
                        </div>
                        <div class="text-sm text-slate-500">Total: <span class="font-bold text-slate-900">{{ $evaluacionesAdmin->count() }}</span></div>
                    </div>

                    <!-- Filtros -->
                    <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                        <input id="evaladmin-buscar" oninput="filtrarEvaluacionesAdmin()" class="rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-xs shadow-sm outline-none focus:border-[#00594E] focus:ring-2 focus:ring-[#00594E]/10" type="text" placeholder="Buscar evaluado, evaluador o ID">
                        <select id="evaladmin-periodo" onchange="filtrarEvaluacionesAdmin()" class="rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-xs outline-none focus:border-[#00594E]">
                            <option value="">Todos los periodos</option>
                            @foreach($periodos->sortByDesc('id_periodo') as $p)
                                <option value="{{ $p->anio }}-{{ $p->semestre }}">{{ $p->sistema === 'RENDIMIENTO_LABORAL' ? 'RL' : 'AG' }} · {{ $p->anio }}-{{ (int) $p->semestre === 1 ? 'A' : 'B' }}</option>
                            @endforeach
                        </select>
                        <select id="evaladmin-fase" onchange="filtrarEvaluacionesAdmin()" class="rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-xs outline-none focus:border-[#00594E]">
                            <option value="">Todas las fases</option>
                            <option value="1">1 - Concertación Pendiente</option>
                            <option value="2">2 - Concertación Parcial</option>
                            <option value="3">3 - Subir Evidencias</option>
                            <option value="4">4 - Calificación</option>
                            <option value="5">5 - Nota Final</option>
                        </select>
                        <select id="evaladmin-estado" onchange="filtrarEvaluacionesAdmin()" class="rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-xs outline-none focus:border-[#00594E]">
                            <option value="">Todos los estados</option>
                            <option value="EN_PROCESO">En proceso</option>
                            <option value="CALIFICADA">Calificada</option>
                        </select>
                        <select id="evaladmin-sistema" onchange="filtrarEvaluacionesAdmin()" class="rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-xs outline-none focus:border-[#00594E]">
                            <option value="">Todos los sistemas</option>
                            <option value="RENDIMIENTO_LABORAL">RL - Rendimiento Laboral</option>
                            <option value="ACUERDO_GESTION">AG - Acuerdo de Gestión</option>
                        </select>
                    </div>

                    <!-- Tabla -->
                    <div class="mt-4 overflow-x-auto rounded-2xl border border-slate-100">
                        <table id="tabla-evaluaciones-admin" class="w-full text-left text-xs">
                            <thead class="bg-[#EAF2EF] text-[#00594E] font-bold uppercase text-[10px]">
                                <tr>
                                    <th class="p-3">#</th>
                                    <th class="p-3">Evaluado</th>
                                    <th class="p-3">Cargo / Dependencia</th>
                                    <th class="p-3">Evaluador</th>
                                    <th class="p-3">Periodo</th>
                                    <th class="p-3 text-center">Sistema</th>
                                    <th class="p-3">Tipo</th>
                                    <th class="p-3">Fase</th>
                                    <th class="p-3 text-center">Estado</th>
                                    <th class="p-3 text-center">Calificación</th>
                                </tr>
                            </thead>
                            <tbody id="evaladmin-tbody" class="divide-y divide-slate-100">
                                @forelse($evaluacionesAdmin as $ev)
                                    @php
                                        $nombreFase = match((int) $ev->fase_actual) {
                                            1 => 'Concertación Pendiente',
                                            2 => 'Concertación Parcial',
                                            3 => 'Subir Evidencias',
                                            4 => 'Calificación',
                                            5 => 'Nota Final',
                                            default => 'Fase ' . $ev->fase_actual,
                                        };
                                        $colorFase = match((int) $ev->fase_actual) {
                                            1 => 'bg-amber-50 text-amber-700',
                                            2 => 'bg-blue-50 text-blue-700',
                                            3 => 'bg-violet-50 text-violet-700',
                                            4 => 'bg-orange-50 text-orange-700',
                                            5 => 'bg-emerald-50 text-emerald-700',
                                            default => 'bg-slate-100 text-slate-600',
                                        };
                                        $colorEstado = $ev->estado === 'CALIFICADA' ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700';
                                    @endphp
                                    <tr class="hover:bg-slate-50 transition evaladmin-row"
                                        data-buscar="{{ strtolower($ev->evaluado_nombres . ' ' . $ev->evaluado_apellidos . ' ' . $ev->evaluador_nombres . ' ' . $ev->evaluador_apellidos . ' ' . $ev->id_evaluacion) }}"
                                        data-periodo="{{ $ev->anio }}-{{ $ev->semestre }}"
                                        data-fase="{{ $ev->fase_actual }}"
                                        data-estado="{{ $ev->estado }}"
                                        data-sistema="{{ $ev->sistema }}">
                                        <td class="p-3 font-semibold text-slate-500">
                                            <span class="whitespace-nowrap">#{{ $ev->id_evaluacion }}</span>
                                            <button type="button" onclick="verBitacora({{ $ev->id_evaluacion }})" class="ml-1 align-middle text-slate-400 hover:text-[#00594E]" title="Ver la bitácora de esta evaluación">
                                                <span class="material-symbols-outlined text-[16px]">history</span>
                                            </button>
                                        </td>
                                        <td class="p-3 font-semibold text-slate-900">{{ $ev->evaluado_nombres }} {{ $ev->evaluado_apellidos }}</td>
                                        <td class="p-3 text-slate-500">{{ $ev->evaluado_cargo }} · {{ $ev->evaluado_area }}</td>
                                        <td class="p-3 text-slate-600">{{ $ev->evaluador_nombres }} {{ $ev->evaluador_apellidos }}</td>
                                        <td class="p-3 text-slate-600">{{ $ev->anio }}-{{ (int) $ev->semestre === 1 ? 'A' : 'B' }}</td>
                                        <td class="p-3 text-center">
                                            <span class="inline-block px-2 py-0.5 rounded-full text-[10px] font-bold bg-[#EAF2EF] text-[#00594E]">{{ $ev->sistema === 'RENDIMIENTO_LABORAL' ? 'RL' : 'AG' }}</span>
                                        </td>
                                        <td class="p-3 text-slate-500">
                                            {{ $ev->tramo ? 'Parcial ' . $ev->tramo['numero'] . ' de ' . $ev->tramo['total'] : $ev->tipo_nombre }}
                                            @if($ev->tramo)
                                                <span class="block text-[10px] text-slate-400 whitespace-nowrap">{{ \Carbon\Carbon::parse($ev->tramo['desde'])->format('d/m/Y') }} al {{ \Carbon\Carbon::parse($ev->tramo['hasta'])->format('d/m/Y') }} · {{ $ev->tramo['dias'] }} d</span>
                                            @endif
                                        </td>
                                        <td class="p-3">
                                            <span class="inline-block px-2 py-0.5 rounded-full text-[10px] font-bold {{ $colorFase }}">Fase {{ $ev->fase_actual }}: {{ $nombreFase }}</span>
                                        </td>
                                        <td class="p-3 text-center">
                                            <span class="inline-block px-2.5 py-1 rounded-full text-[10px] font-bold {{ $colorEstado }}">{{ $ev->estado === 'CALIFICADA' ? 'Calificada' : 'En proceso' }}</span>
                                        </td>
                                        <td class="p-3 text-center font-bold text-slate-800">{{ $ev->calificacion_final ?? '-' }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="10" class="p-8 text-center text-slate-400">No hay evaluaciones registradas.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div id="evaladmin-vacio" class="hidden mt-6 py-8 text-center text-slate-400 text-xs rounded-xl border border-dashed border-slate-200">
                        No se encontraron evaluaciones con los filtros seleccionados.
                    </div>
                </div>
            </section>
            <!-- SECTION: MATRIZ DE CALIFICACIONES (Admin Only) -->
            <section id="section-matriz" class="section-content hidden space-y-6">
                <div class="panel-card rounded-3xl p-6">
                    <div class="flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
                        <div>
                            <p class="text-xs font-bold uppercase tracking-[0.22em] text-[#00594E]">Reportes</p>
                            <h1 class="text-2xl sm:text-3xl font-black text-slate-900">Matriz de Calificaciones</h1>
                            <p class="text-sm text-slate-500 mt-1">Consolidado general de calificaciones semestrales y anuales.</p>
                        </div>
                    </div>
                    
                    <div class="mt-4 flex flex-col gap-2 sm:flex-row">
                        <select id="filtro-anio-matriz" onchange="cambiarAnioMatriz()" class="rounded-2xl border border-slate-200 bg-white px-4 py-3 text-sm font-semibold text-slate-700 shadow-sm outline-none focus:border-[#00594E] focus:ring-2 focus:ring-[#00594E]/10 sm:w-40" aria-label="Año">
                            @foreach($aniosMatriz as $anioOpcion)
                                <option value="{{ $anioOpcion }}" @selected($anioOpcion === $anioMatriz)>{{ $anioOpcion }}</option>
                            @endforeach
                        </select>
                        <input id="buscador-matriz" oninput="filtrarMatriz()" class="flex-1 w-full rounded-2xl border border-slate-200 bg-white px-4 py-3 text-sm shadow-sm outline-none focus:border-[#00594E] focus:ring-2 focus:ring-[#00594E]/10" type="text" placeholder="Buscar por nombre, documento o dependencia">
                        <button onclick="exportarMatrizCSV()" class="flex items-center justify-center gap-2 rounded-2xl bg-[#00594E] px-4 py-3 text-sm font-bold text-white shadow-sm hover:bg-[#004a41] transition shrink-0">
                            <span class="material-symbols-outlined text-base">download</span>
                            <span class="hidden sm:inline">Exportar a Excel</span>
                        </button>
                    </div>

                    <div class="mt-6 overflow-x-auto rounded-2xl border border-slate-200">
                        <table class="w-full text-left text-sm" id="tabla-matriz">
                            <thead class="bg-slate-50 text-slate-500">
                                <tr>
                                    <th class="px-4 py-3 font-semibold uppercase tracking-wider text-[10px]">Funcionario</th>
                                    <th class="px-4 py-3 font-semibold uppercase tracking-wider text-[10px]">Dependencia</th>
                                    <th class="px-4 py-3 font-semibold uppercase tracking-wider text-[10px] text-center">Tipo</th>
                                    <th class="px-4 py-3 font-semibold uppercase tracking-wider text-[10px] text-center">Nota Sem. 1</th>
                                    <th class="px-4 py-3 font-semibold uppercase tracking-wider text-[10px] text-center">Nota Sem. 2</th>
                                    <th class="px-4 py-3 font-semibold uppercase tracking-wider text-[10px] text-center">Nota Anual</th>
                                    <th class="px-4 py-3 font-semibold uppercase tracking-wider text-[10px] text-center" data-csv-header-docs="1">Documentos Firmados</th>
                                </tr>
                            </thead>
                            <tbody id="matriz-tbody" class="divide-y divide-slate-100 bg-white">
                                @include('partials.matriz-filas', ['filas' => $matrizCalificaciones])
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

            <!-- SECTION: ENCUESTA DE CAPACITACIÓN (Admin Only) -->
            <section id="section-encuesta" class="section-content hidden space-y-6">
                <div class="panel-card rounded-3xl p-6">
                    <div class="flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
                        <div>
                            <p class="text-xs font-bold uppercase tracking-[0.22em] text-[#00594E]">Configuración</p>
                            <h1 class="text-2xl sm:text-3xl font-black text-slate-900">Encuesta de Capacitación</h1>
                            <p class="text-sm text-slate-500 mt-1">Configura el hipervínculo para la detección de necesidades de capacitación de los funcionarios.</p>
                        </div>
                    </div>

                    <div class="mt-6 max-w-2xl rounded-2xl border border-slate-200 bg-white p-6 shadow-sm space-y-5">
                        <div class="flex items-start gap-4">
                            <div class="w-12 h-12 rounded-2xl bg-[#EAF2EF] text-[#00594E] flex items-center justify-center shrink-0">
                                <span class="material-symbols-outlined text-2xl">quiz</span>
                            </div>
                            <div class="space-y-1">
                                <h3 class="text-base font-bold text-slate-900">Enlace de la Encuesta (Google Forms, Microsoft Forms u otro)</h3>
                                <p class="text-xs text-slate-500 leading-relaxed">
                                    Una vez que el evaluado suba sus evidencias y termine ese proceso, se le habilitará automáticamente una cajita con este hipervínculo para participar en la encuesta institucional de capacitaciones. Puedes actualizar este enlace en cualquier momento.
                                </p>
                            </div>
                        </div>

                        <form id="form-config-encuesta" onsubmit="guardarConfigEncuesta(event)" class="space-y-4 pt-2">
                            <div>
                                <label for="input-encuesta-url" class="block text-xs font-bold text-slate-700 uppercase mb-1.5">
                                    Enlace / URL del Formulario
                                </label>
                                <div class="relative">
                                    <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                                        <span class="material-symbols-outlined text-lg">link</span>
                                    </span>
                                    <input 
                                        type="url" 
                                        id="input-encuesta-url" 
                                        name="url" 
                                        value="{{ $encuestaCapacitacion['url'] ?? '' }}" 
                                        placeholder="https://docs.google.com/forms/d/e/.../viewform" 
                                        class="w-full text-xs rounded-xl border border-slate-200 pl-10 pr-4 py-3 bg-slate-50/50 outline-none focus:border-[#00594E] focus:bg-white focus:ring-2 focus:ring-[#00594E]/10 transition"
                                    />
                                </div>
                                <p class="text-[11px] text-slate-400 mt-1">Si dejas el campo vacío, la tarjeta no se mostrará a los evaluados.</p>
                            </div>

                            <div class="flex items-center gap-3 pt-1">
                                <input 
                                    type="checkbox" 
                                    id="input-encuesta-activa" 
                                    name="activa" 
                                    value="1" 
                                    {{ !empty($encuestaCapacitacion['activa']) ? 'checked' : '' }} 
                                    class="w-4 h-4 text-[#00594E] rounded border-slate-300 focus:ring-[#00594E]"
                                />
                                <label for="input-encuesta-activa" class="text-xs font-semibold text-slate-700 cursor-pointer">
                                    Habilitar la encuesta para los evaluados
                                </label>
                            </div>

                            <div id="mensaje-config-encuesta" class="hidden text-xs font-semibold p-3 rounded-xl"></div>

                            <div class="flex flex-wrap items-center gap-3 pt-2">
                                <button type="submit" id="btn-guardar-config-encuesta" class="inline-flex items-center gap-2 bg-[#00594E] hover:bg-[#004a41] text-white px-5 py-2.5 rounded-xl text-xs font-bold transition shadow-sm">
                                    <span class="material-symbols-outlined text-sm">save</span>
                                    <span>Guardar configuración</span>
                                </button>
                                
                                <a 
                                    id="btn-probar-encuesta" 
                                    href="{{ $encuestaCapacitacion['url'] ?? '#' }}" 
                                    target="_blank" 
                                    rel="noopener noreferrer" 
                                    class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl text-xs font-bold text-slate-600 bg-slate-100 hover:bg-slate-200 transition {{ empty($encuestaCapacitacion['url']) ? 'hidden' : '' }}"
                                >
                                    <span class="material-symbols-outlined text-sm">open_in_new</span>
                                    <span>Probar enlace</span>
                                </a>
                            </div>
                        </form>
                    </div>
                </div>
            </section>
        </main>
    </div>
</div>

@include('partials.periodo-modal')
@include('partials.delegacion-modal')
@include('partials.password-modal')
@include('partials.temp-password-toast')

<script>
    window.APP_CONFIG = {
        activeRole: @js($rolActivo),
        csrfToken: @js(csrf_token()),
        periodosDisponibles: @js($periodos->map(fn ($p) => [
            'id_periodo' => $p->id_periodo,
            'sistema' => $p->sistema,
            'anio' => $p->anio,
            'semestre' => $p->semestre,
            'estado' => $p->estado,
            'fecha_inicio' => $p->fecha_inicio,
            'fecha_fin' => $p->fecha_fin,
        ])->values()),
        ponderacionesConfig: @js($ponderacionesConfig ?? []),
        escalaCalificacion: @js($escalaCalificacion ?? []),
        impedimentos: @js($impedimentos ?? []),
        evaluadores: @js($empleados->filter(fn($e) => $e->activo)->map(fn($e) => [
            'id_vinculacion' => $e->id_vinculacion,
            'nombre_completo' => $e->nombres . ' ' . $e->apellidos,
            'cargo' => $e->nombre_cargo
        ])->values()),
    };
</script>

    <script>
        function filtrarEvaluacionesAdmin() {
            const buscar = (document.getElementById('evaladmin-buscar')?.value || '').toLowerCase().trim();
            const periodo = document.getElementById('evaladmin-periodo')?.value || '';
            const fase = document.getElementById('evaladmin-fase')?.value || '';
            const estado = document.getElementById('evaladmin-estado')?.value || '';
            const sistema = document.getElementById('evaladmin-sistema')?.value || '';

            const rows = document.querySelectorAll('.evaladmin-row');
            let visibles = 0;

            rows.forEach(row => {
                const okBuscar = !buscar || row.dataset.buscar.includes(buscar);
                const okPeriodo = !periodo || row.dataset.periodo === periodo;
                const okFase = !fase || row.dataset.fase === fase;
                const okEstado = !estado || row.dataset.estado === estado;
                const okSistema = !sistema || row.dataset.sistema === sistema;

                const visible = okBuscar && okPeriodo && okFase && okEstado && okSistema;
                row.style.display = visible ? '' : 'none';
                if (visible) visibles++;
            });

            const vacio = document.getElementById('evaladmin-vacio');
            if (vacio) vacio.classList.toggle('hidden', visibles > 0);
        }

        async function cambiarAnioMatriz() {
            const select = document.getElementById('filtro-anio-matriz');
            const tbody = document.getElementById('matriz-tbody');
            if (!select || !tbody) return;
            tbody.classList.add('opacity-50');
            try {
                const res = await fetch(@json(route('admin.matriz.filas')) + '?anio=' + encodeURIComponent(select.value), {
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html' },
                });
                if (!res.ok) throw new Error('HTTP ' + res.status);
                tbody.innerHTML = await res.text();
                filtrarMatriz();
            } catch (e) {
                window.avisar('No se pudo cargar la matriz del año ' + select.value + '.', 'error');
            } finally {
                tbody.classList.remove('opacity-50');
            }
        }

        function filtrarMatriz() {
            const buscar = (document.getElementById('buscador-matriz')?.value || '').toLowerCase();
            const rows = document.querySelectorAll('.matriz-row');
            
            rows.forEach(row => {
                const searchData = row.dataset.search || '';
                const match = !buscar || searchData.includes(buscar);
                row.style.display = match ? '' : 'none';
            });
        }
    </script>
    <script>
        function manejarSeleccionCargo() {
            const sel = document.getElementById("cargo-select");
            const opt = sel.options[sel.selectedIndex];
            const hiddenVacante = document.getElementById("hidden-vacante-id");
            const areaSelect = document.querySelector("select[name=\"area\"]");

            if (opt && opt.dataset.vacante) {
                hiddenVacante.value = opt.dataset.vacante;
                areaSelect.value = opt.dataset.area;
                areaSelect.classList.add('bg-amber-50', 'border-amber-200');
            } else {
                hiddenVacante.value = "";
                areaSelect.classList.remove('bg-amber-50', 'border-amber-200');
            }
        }

        function mostrarAreaAntiguaTraslado() {
            const select = document.getElementById("select-funcionario-traslado");
            const input = document.getElementById("area-origen-traslado");
            if (!select || !input) return;
            const opt = select.options[select.selectedIndex];
            if (opt && opt.value) {
                input.value = opt.dataset.area || "Sin área";
            } else {
                input.value = "";
            }
        }

        function exportarMatrizCSV() {
            const table = document.getElementById("tabla-matriz");
            if (!table) return;

            let csv = [];
            // Todas las celdas van entre comillas dobles y con las comillas internas duplicadas: los nombres con
            // comas o comillas no parten la fila al abrir el archivo en Excel.
            const esc = valor => '"' + String(valor ?? '').replace(/"/g, '""') + '"';
            const rows = table.querySelectorAll("tr");
            
            for (let i = 0; i < rows.length; i++) {
                // Ignore hidden rows so the user only exports what they searched for
                if (window.getComputedStyle(rows[i]).display === 'none') continue;
                
                let row = [];
                const cols = rows[i].querySelectorAll("td, th");
                for (let j = 0; j < cols.length; j++) {
                    if (cols[j].hasAttribute('data-csv-header-docs')) {
                        row.push(esc('Doc. Semestre 1'));
                        row.push(esc('Doc. Semestre 2'));
                        row.push(esc('Doc. Anual'));
                    } else if (cols[j].hasAttribute('data-csv-sem1')) {
                        row.push(esc(cols[j].getAttribute('data-csv-sem1') || '-'));
                        row.push(esc(cols[j].getAttribute('data-csv-sem2') || '-'));
                        row.push(esc(cols[j].getAttribute('data-csv-anual') || '-'));
                    } else {
                        row.push(esc(cols[j].innerText.replace(/(\r\n|\n|\r)/gm, " | ").trim()));
                    }
                }
                // Use semicolon for Excel in Latin America / Spain
                csv.push(row.join(";"));
            }
            
            // UTF-8 BOM helps Excel recognize special characters like accents
            const csvContent = "\uFEFF" + csv.join("\n");
            const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
            const url = URL.createObjectURL(blob);
            
            const a = document.createElement("a");
            a.href = url;
            const dateStr = window.fechaLocalISO();
            a.download = "Matriz_Calificaciones_" + (document.getElementById('filtro-anio-matriz')?.value || '') + "_" + dateStr + ".csv";
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            window.avisar('Matriz descargada con ' + (csv.length - 1) + ' registros.', 'exito');
        }

        function guardarConfigEncuesta(e) {
            e.preventDefault();
            const urlInput = document.getElementById('input-encuesta-url');
            const activaInput = document.getElementById('input-encuesta-activa');
            const mensaje = document.getElementById('mensaje-config-encuesta');
            const btnGuardar = document.getElementById('btn-guardar-config-encuesta');
            const btnProbar = document.getElementById('btn-probar-encuesta');

            const url = (urlInput?.value || '').trim();
            const activa = !!activaInput?.checked;

            if (btnGuardar) btnGuardar.disabled = true;
            if (mensaje) {
                mensaje.className = 'text-xs font-semibold p-3 rounded-xl bg-slate-100 text-slate-600';
                mensaje.innerText = 'Guardando configuración...';
                mensaje.classList.remove('hidden');
            }

            fetch('/admin/configuracion/encuesta-capacitacion', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': window.APP_CONFIG?.csrfToken || document.querySelector('meta[name="csrf-token"]')?.content
                },
                body: JSON.stringify({ url, activa })
            })
            .then(async res => {
                const data = await res.json().catch(() => ({}));
                if (!res.ok) throw new Error(data.message || 'Error al guardar la configuración');
                if (mensaje) {
                    mensaje.className = 'text-xs font-semibold p-3 rounded-xl bg-emerald-50 text-emerald-800 border border-emerald-200';
                    mensaje.innerText = data.message || 'Configuración guardada exitosamente.';
                }
                if (btnProbar) {
                    if (url) {
                        btnProbar.href = url;
                        btnProbar.classList.remove('hidden');
                    } else {
                        btnProbar.classList.add('hidden');
                    }
                }
            })
            .catch(err => {
                if (mensaje) {
                    mensaje.className = 'text-xs font-semibold p-3 rounded-xl bg-red-50 text-red-800 border border-red-200';
                    mensaje.innerText = err.message;
                }
            })
            .finally(() => {
                if (btnGuardar) btnGuardar.disabled = false;
            });
        }
        window.guardarConfigEncuesta = guardarConfigEncuesta;
    </script>
@vite('resources/js/dashboards/admin.js')
@endsection
