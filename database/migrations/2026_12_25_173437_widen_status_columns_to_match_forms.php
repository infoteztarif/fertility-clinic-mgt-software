<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The forms offer values the original enums rejected (Quarantined, Testicular Biopsy), and a transfer
     * awaiting its blood test had no "Pending" value so it was stored as Negative. Allowed values are now
     * enforced by request validation.
     */
    public function up(): void
    {
        Schema::table('cryobank_storages', function (Blueprint $table) {
            $table->string('specimen_type')->change();
            $table->string('status')->default('Stored')->change();
        });

        Schema::table('cycle_outcomes', function (Blueprint $table) {
            $table->string('result_status')->default('Pending')->change();
        });
    }

    /**
     * Not reversed: narrowing back to the enums would fail on, or lose, values stored since.
     */
    public function down(): void
    {
        //
    }
};
