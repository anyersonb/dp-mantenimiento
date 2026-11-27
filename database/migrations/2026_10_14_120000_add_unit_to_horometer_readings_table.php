<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cada lectura guarda la unidad en que SE TOMÓ. Sin esto, tras cambiar el
     * medidor de una máquina (horas -> millas) el historial rotulaba las
     * lecturas viejas con la unidad ACTUAL de la máquina ("11,283 mi" para un
     * 11,283 que eran horas).
     *
     * Backfill seguro: NOT NULL default 'hours'. Hasta este cambio el sistema
     * solo medía horas, así que TODA fila existente es de horas; no se adivina
     * nada a partir de la unidad actual de la máquina. Las lecturas nuevas se
     * sellan con la unidad de su máquina en HorometerReadingObserver::creating(),
     * el único punto por el que pasan todos los caminos de escritura.
     */
    public function up(): void
    {
        Schema::table('horometer_readings', function (Blueprint $table) {
            $table->enum('unit', ['hours', 'miles'])->default('hours')->after('hours');
        });
    }

    public function down(): void
    {
        Schema::table('horometer_readings', function (Blueprint $table) {
            $table->dropColumn('unit');
        });
    }
};
