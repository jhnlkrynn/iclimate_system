<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('yield_predictions') || Schema::hasColumn('yield_predictions', 'reasons')) {
            return;
        }

        Schema::table('yield_predictions', function (Blueprint $table) {
            $table->json('reasons')->nullable()->after('model_input');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('yield_predictions') || ! Schema::hasColumn('yield_predictions', 'reasons')) {
            return;
        }

        Schema::table('yield_predictions', function (Blueprint $table) {
            $table->dropColumn('reasons');
        });
    }
};
