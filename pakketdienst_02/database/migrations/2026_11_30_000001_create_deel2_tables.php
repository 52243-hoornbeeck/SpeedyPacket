<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function ensureIsolatedDatabase(): void
    {
        $connection = DB::connection();
        $database = $connection->getDatabaseName();
        if ($connection->getDriverName() !== 'sqlite'
            || !(($database === ':memory:' && app()->environment('testing'))
                || ($database !== ':memory:' && realpath($database) !== false
                    && realpath($database) === realpath(database_path('deel2.sqlite'))))) {
            throw new RuntimeException('Gebruik uitsluitend de SQLite-database van deeloplevering 2/5.');
        }
    }

    public function up(): void
    {
        $this->ensureIsolatedDatabase();

        Schema::create('regions', function (Blueprint $table): void {
            $table->string('code', 2)->primary();
            $table->string('name', 60);
            $table->string('sorting_bin', 20);
        });
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->string('email', 254)->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('account_role', 24)->default('klant');
            $table->boolean('is_active')->default(true);
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });
        Schema::create('password_reset_tokens', function (Blueprint $table): void {
            $table->string('email', 254)->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
        Schema::create('shipment_statuses', function (Blueprint $table): void {
            $table->string('code', 40)->primary();
            $table->unsignedSmallInteger('step_no')->unique();
            $table->string('label', 100);
        });
        Schema::create('shipments', function (Blueprint $table): void {
            $table->id();
            $table->string('tracking_code', 16)->unique();
            $table->foreignId('sender_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('recipient_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('recipient_region_code', 2);
            $table->foreign('recipient_region_code')->references('code')->on('regions')->restrictOnDelete();
            $table->string('region_resolution', 20);
            foreach (['sender', 'recipient'] as $party) {
                $table->string($party.'_name', 120);
                $table->string($party.'_street', 150);
                $table->unsignedInteger($party.'_house_number');
                $table->string($party.'_addition', 20)->default('');
                $table->string($party.'_postcode', 6);
                $table->string($party.'_city', 100);
            }
            $table->string('recipient_email', 254)->index();
            $table->unsignedInteger('weight_grams');
            $table->decimal('length_cm', 7, 2);
            $table->decimal('width_cm', 7, 2);
            $table->decimal('height_cm', 7, 2);
            $table->string('package_type', 32);
            $table->timestamp('tracking_mail_sent_at')->nullable();
            $table->timestamps();
        });
        Schema::create('shipment_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shipment_id')->constrained('shipments')->cascadeOnDelete();
            $table->string('status_code', 40);
            $table->foreign('status_code')->references('code')->on('shipment_statuses')->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('entry_method', 24);
            $table->string('location_label', 120);
            $table->text('details')->nullable();
            $table->timestamp('occurred_at', 6);
            $table->unique(['shipment_id', 'status_code']);
        });

        DB::table('regions')->insert([
            ['code' => 'DR', 'name' => 'Drenthe', 'sorting_bin' => 'A-01'],
            ['code' => 'FL', 'name' => 'Flevoland', 'sorting_bin' => 'A-02'],
            ['code' => 'FR', 'name' => 'Fryslân', 'sorting_bin' => 'A-03'],
            ['code' => 'GE', 'name' => 'Gelderland', 'sorting_bin' => 'A-04'],
            ['code' => 'GR', 'name' => 'Groningen', 'sorting_bin' => 'B-01'],
            ['code' => 'LI', 'name' => 'Limburg', 'sorting_bin' => 'B-02'],
            ['code' => 'NB', 'name' => 'Noord-Brabant', 'sorting_bin' => 'B-03'],
            ['code' => 'NH', 'name' => 'Noord-Holland', 'sorting_bin' => 'B-04'],
            ['code' => 'OV', 'name' => 'Overijssel', 'sorting_bin' => 'C-01'],
            ['code' => 'UT', 'name' => 'Utrecht', 'sorting_bin' => 'C-02'],
            ['code' => 'ZE', 'name' => 'Zeeland', 'sorting_bin' => 'C-03'],
            ['code' => 'ZH', 'name' => 'Zuid-Holland', 'sorting_bin' => 'C-04'],
        ]);
        DB::table('shipment_statuses')->insert([
            'code' => 'aangemeld', 'step_no' => 1, 'label' => 'Pakket aangemeld',
        ]);
    }

    public function down(): void
    {
        $this->ensureIsolatedDatabase();
        Schema::dropIfExists('shipment_events');
        Schema::dropIfExists('shipments');
        Schema::dropIfExists('shipment_statuses');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
        Schema::dropIfExists('regions');
    }
};
