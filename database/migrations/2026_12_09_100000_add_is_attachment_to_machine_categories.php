<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Pedido de Darwin (2026-12-09): los accesorios (attachments) van al final de
 * las listas de máquinas. La marca vive en la CATEGORÍA, no en la máquina:
 * así el cliente decide desde el panel qué categorías cuentan como accesorio.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('machine_categories', function (Blueprint $table) {
            $table->boolean('is_attachment')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('machine_categories', function (Blueprint $table) {
            $table->dropColumn('is_attachment');
        });
    }
};
