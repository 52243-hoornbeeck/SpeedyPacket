<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Nullable velden: bij oudere pakketten wordt geen keuze achteraf verzonnen.
        foreach (['is_letterbox', 'signature_required'] as $kolom) {
            if (! Schema::hasColumn('shipments', $kolom)) {
                Schema::table('shipments', fn (Blueprint $table) => $table->boolean($kolom)->nullable());
            }
        }
        if (! Schema::hasColumn('shipments', 'demo_key')) {
            Schema::table('shipments', fn (Blueprint $table) => $table->string('demo_key', 64)->nullable()->unique());
        }
        if (! Schema::hasColumn('shipment_events', 'delivery_location_kind')) {
            Schema::table('shipment_events', fn (Blueprint $table) => $table->string('delivery_location_kind', 24)->nullable());
        }
        if (! Schema::hasColumn('shipment_events', 'signature_png')) {
            Schema::table('shipment_events', fn (Blueprint $table) => $table->longText('signature_png')->nullable());
        }

        if (! Schema::hasTable('wegafsluiting_imports')) {
            Schema::create('wegafsluiting_imports', function (Blueprint $table): void {
                $table->id();
                $table->string('source', 24)->index();
                $table->dateTime('published_at')->nullable();
                $table->dateTime('imported_at');
                $table->unsignedInteger('record_count');
                $table->unsignedInteger('unknown_road_count')->default(0);
            });
        }
        if (! Schema::hasTable('wegafsluitingen')) {
            Schema::create('wegafsluitingen', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('import_id')->nullable()->constrained('wegafsluiting_imports')->restrictOnDelete();
                $table->string('source', 24);
                $table->char('source_key', 64);
                $table->string('region_code', 2)->nullable();
                $table->string('road_name', 120)->nullable();
                $table->string('road_key', 120)->nullable();
                $table->string('location_label', 240);
                $table->text('description');
                $table->dateTime('starts_at')->nullable();
                $table->dateTime('ends_at')->nullable();
                $table->boolean('is_current')->default(true);
                $table->unique(['source', 'source_key'], 'wegafsluitingen_bron_uniek');
                $table->index(['source', 'is_current', 'road_key'], 'wegafsluitingen_route_index');
            });
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Deze uitbreiding bevat mogelijk afleverbewijs. Gebruik de vooraf gemaakte back-up.');
    }
};
