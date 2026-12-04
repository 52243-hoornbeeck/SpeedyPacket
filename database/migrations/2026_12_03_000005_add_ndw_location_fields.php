<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('wegafsluitingen', 'record_key')) {
            Schema::table('wegafsluitingen', fn (Blueprint $table) => $table->char('record_key', 64)->nullable());
        }
        if (! Schema::hasColumn('wegafsluitingen', 'location_text')) {
            Schema::table('wegafsluitingen', fn (Blueprint $table) => $table->text('location_text')->nullable());
        }
        if (! Schema::hasColumn('wegafsluitingen', 'road_source')) {
            Schema::table('wegafsluitingen', fn (Blueprint $table) => $table->string('road_source', 24)->nullable());
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Gebruik de vooraf gemaakte back-up; verwijder geen ingelezen locatiegegevens.');
    }
};
