<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A null result means the pregnancy test is still pending.
     */
    public function up(): void
    {
        Schema::table('cycle_outcomes', function (Blueprint $table) {
            $table->enum('result_status', ['Positive', 'Negative', 'Biochemical Pregnancy', 'Clinical Miscarriage'])->nullable()->default(null)->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('cycle_outcomes')->whereNull('result_status')->update(['result_status' => 'Negative']);

        Schema::table('cycle_outcomes', function (Blueprint $table) {
            $table->enum('result_status', ['Positive', 'Negative', 'Biochemical Pregnancy', 'Clinical Miscarriage'])->default('Negative')->change();
        });
    }
};
