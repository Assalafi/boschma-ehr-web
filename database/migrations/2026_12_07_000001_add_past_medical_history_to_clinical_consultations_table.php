<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clinical_consultations', function (Blueprint $table) {
            if (!Schema::hasColumn('clinical_consultations', 'past_medical_history')) {
                $table->text('past_medical_history')->nullable()->after('presenting_complaints');
            }
        });
    }

    public function down(): void
    {
        Schema::table('clinical_consultations', function (Blueprint $table) {
            if (Schema::hasColumn('clinical_consultations', 'past_medical_history')) {
                $table->dropColumn('past_medical_history');
            }
        });
    }
};

