<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Bestaande zendingen blijven bestaan en hebben geen verzonnen verificatiebron.
        if (! Schema::hasColumn('shipments', 'region_resolution')) {
            Schema::table('shipments', fn (Blueprint $table) => $table->string('region_resolution', 16)->nullable());
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Bewaar de vastgelegde provinciecontrole; gebruik de vooraf gemaakte databaseback-up voor herstel.');
    }
};
