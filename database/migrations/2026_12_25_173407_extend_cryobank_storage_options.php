<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Allow the options that the cryobank forms already offer.
     */
    public function up(): void
    {
        Schema::table('cryobank_storages', function (Blueprint $table) {
            $table->enum('specimen_type', ['Blastocyst Embryos', 'Cleavage Embryos', 'MII Oocytes', 'Semen Vials', 'Testicular Biopsy (TESA / TESE)'])->change();
            $table->enum('status', ['Stored', 'Thawed', 'Disposed', 'Transferred', 'Quarantined'])->default('Stored')->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('cryobank_storages', function (Blueprint $table) {
            $table->enum('specimen_type', ['Blastocyst Embryos', 'Cleavage Embryos', 'MII Oocytes', 'Semen Vials'])->change();
            $table->enum('status', ['Stored', 'Thawed', 'Disposed', 'Transferred'])->default('Stored')->change();
        });
    }
};
