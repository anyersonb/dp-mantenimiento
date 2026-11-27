<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pedido del cliente (2026-10): "poder usar tanto horómetro como millas".
     *
     * Decisión del dueño: UNA unidad por máquina. `meter_unit` dice en qué se
     * mide ESA máquina; todas las columnas `*_hours` (current_hours,
     * last_service_hours, service_interval_hours, remaining_hours, anclas,
     * hours_adjustment) y `horometer_readings.hours` guardan "unidades del
     * medidor de la máquina" y NO se renombran: renombrar ~10 columnas y los
     * ~40 puntos que las leen es churn con riesgo y cero valor funcional.
     *
     * `alert_threshold` es el aviso anticipado de servicio, por máquina. NULL
     * significa "el default de la unidad": 100 para horas (el valor que estaba
     * cableado en `Machine::ALERT_THRESHOLD`). Para millas NO hay default: lo
     * exige el formulario y `Machine::alertThreshold()` devuelve null (sin
     * aviso) en vez de inventar un número.
     *
     * Ninguna máquina existente cambia: todas arrancan en 'hours' con umbral
     * NULL, o sea exactamente el comportamiento de antes. Ningún dato real se
     * marca como millas desde acá; eso lo configura el cliente.
     */
    public function up(): void
    {
        Schema::table('machines', function (Blueprint $table) {
            $table->enum('meter_unit', ['hours', 'miles'])->default('hours')->after('service_interval_hours');
            $table->unsignedInteger('alert_threshold')->nullable()->after('meter_unit');
        });
    }

    public function down(): void
    {
        Schema::table('machines', function (Blueprint $table) {
            $table->dropColumn(['meter_unit', 'alert_threshold']);
        });
    }
};
