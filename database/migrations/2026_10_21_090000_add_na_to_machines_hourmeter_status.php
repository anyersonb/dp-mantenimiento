<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->setEnum(['ok', 'broken', 'no_info', 'replaced', 'na']);
    }

    public function down(): void
    {
        // 'na' cannot exist in the old enum: fold it into 'no_info' first.
        DB::table('machines')->where('hourmeter_status', 'na')->update(['hourmeter_status' => 'no_info']);

        $this->setEnum(['ok', 'broken', 'no_info', 'replaced']);
    }

    /**
     * @param  array<int, string>  $values
     */
    private function setEnum(array $values): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            // Raw MODIFY: keeps NOT NULL DEFAULT 'ok' exactly as the original column.
            $list = "'".implode("','", $values)."'";
            DB::statement("ALTER TABLE machines MODIFY hourmeter_status ENUM({$list}) NOT NULL DEFAULT 'ok'");

            return;
        }

        // SQLite (test suite) enforces the enum as a CHECK constraint: rebuild it.
        Schema::table('machines', function (Blueprint $table) use ($values) {
            $table->enum('hourmeter_status', $values)->default('ok')->change();
        });
    }
};
