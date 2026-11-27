<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Facturas subidas por el mecanico desde la app de campo (/field/invoice).
 * Cabecera + archivos hijos. Los archivos viven en el disco local privado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('machine_id')->constrained()->cascadeOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('invoice_date');
            $table->string('vendor', 150)->nullable();
            $table->decimal('total', 10, 2)->nullable();
            $table->text('note')->nullable();
            $table->enum('status', ['pending', 'processed', 'discarded'])->default('pending');
            $table->foreignId('work_order_id')->nullable()->constrained('work_orders')->nullOnDelete();
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('processed_at')->nullable();
            $table->text('discard_reason')->nullable();
            $table->timestamps();

            $table->index('status');
            $table->index('invoice_date');
        });

        Schema::create('invoice_submission_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_submission_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->string('original_name')->nullable();
            $table->string('mime', 100)->nullable();
            $table->unsignedInteger('size')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_submission_files');
        Schema::dropIfExists('invoice_submissions');
    }
};
