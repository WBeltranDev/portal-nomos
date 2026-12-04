<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Retiro del servicio dentro del periodo (renuncia, por ejemplo): la evaluación
 * se cierra en la fecha de retiro. El informe muestra el periodo evaluado hasta
 * esa fecha y los días posteriores no reducen la nota.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('evaluacion', 'fecha_corte')) {
            Schema::table('evaluacion', function (Blueprint $table) {
                $table->date('fecha_corte')->nullable()->after('dias_laborados');
                $table->string('motivo_corte', 500)->nullable()->after('fecha_corte');
                $table->timestamp('fecha_corte_registrada_el')->nullable()->after('motivo_corte');
                $table->string('fecha_corte_registrada_por', 255)->nullable()->after('fecha_corte_registrada_el');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('evaluacion', 'fecha_corte')) {
            Schema::table('evaluacion', fn (Blueprint $table) => $table->dropColumn([
                'fecha_corte', 'motivo_corte', 'fecha_corte_registrada_el', 'fecha_corte_registrada_por',
            ]));
        }
    }
};
