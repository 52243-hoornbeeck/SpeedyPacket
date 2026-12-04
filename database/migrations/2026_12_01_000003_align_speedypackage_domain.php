<?php

use App\Enums\PakketStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['users', 'shipments', 'shipment_events', 'shipment_statuses', 'regions', 'billing_export_items'] as $tabel) {
            if (! Schema::hasTable($tabel)) {
                throw new RuntimeException('Installeer eerst stap 1 en stap 3 van SpeedyPackage.');
            }
        }

        // Interne bestaande sleutels en vreemde sleutels blijven intact; de
        // UUID's zijn extra, stabiele identiteiten uit het domeinmodel.
        foreach ([
            ['users', 'gebruiker_id', 'id'],
            ['shipments', 'pakket_id', 'id'],
            ['shipment_events', 'wijziging_id', 'id'],
            ['regions', 'laan_id', 'code'],
            ['billing_export_items', 'factuur_id', 'shipment_id'],
        ] as [$tabel, $kolom, $sleutel]) {
            $this->voegUuidToe($tabel, $kolom, $sleutel);
        }

        if (! Schema::hasColumn('billing_export_items', 'confirmed_at')) {
            Schema::table('billing_export_items', fn (Blueprint $table) => $table->dateTime('confirmed_at')->nullable());
        }

        if (! Schema::hasTable('distributiecentra')) {
            Schema::create('distributiecentra', function (Blueprint $table): void {
                $this->uuidKolom($table->char('centrum_id', 36))->primary();
                $table->string('naam', 120);
                $table->string('locatie', 160)->nullable();
                $table->string('type', 32);
                $table->string('region_code', 2)->nullable()->unique();
            });
        }
        foreach (['distributiecentrum_id', 'provinciaal_centrum_id'] as $kolom) {
            if (! Schema::hasColumn('regions', $kolom)) {
                if (DB::getDriverName() === 'sqlite') {
                    // Voeg de nullable verwijzing rechtstreeks toe; bestaande
                    // SQLite-indexen hoeven zo niet te worden herbouwd.
                    DB::statement('ALTER TABLE regions ADD COLUMN '.$kolom.' TEXT NULL REFERENCES distributiecentra(centrum_id)');
                } else {
                    Schema::table('regions', function (Blueprint $table) use ($kolom): void {
                        $this->uuidKolom($table->char($kolom, 36))->nullable();
                        $table->foreign($kolom)->references('centrum_id')->on('distributiecentra')->restrictOnDelete();
                    });
                }
            }
        }

        if (! Schema::hasTable('notificaties')) {
            Schema::create('notificaties', function (Blueprint $table): void {
                $this->uuidKolom($table->char('notificatie_id', 36))->primary();
                $this->uuidKolom($table->char('pakket_id', 36));
                $table->foreign('pakket_id')->references('pakket_id')->on('shipments')->restrictOnDelete();
                $table->string('onderwerp', 160);
                $table->dateTime('verzonden_op');
                $table->unique(['pakket_id', 'onderwerp', 'verzonden_op'], 'notificaties_pakket_mail_unique');
            });
        }

        DB::transaction(function (): void {
            // Alle bestaande statuscodes en statuswijzigingen blijven behouden.
            $catalogus = PakketStatus::catalogus();
            $bezet = DB::table('shipment_statuses')->whereNotIn('code', array_keys($catalogus))->pluck('step_no')->all();
            foreach ($catalogus as $code => [$nummer, $label]) {
                if (in_array($nummer, $bezet, false)) {
                    throw new RuntimeException('Een bestaande eigen status gebruikt een gereserveerd volgnummer: '.$nummer);
                }
            }
            // De bestaande nummers zijn al correct uit stap 3. Voeg alleen
            // nieuwe codes toe en synchroniseer labels zonder oude rijen te wissen.
            foreach ($catalogus as $code => [$nummer, $label]) {
                $huidig = DB::table('shipment_statuses')->where('code', $code)->first();
                if ($huidig && (int) $huidig->step_no !== $nummer) {
                    throw new RuntimeException('Onverwacht statusnummer voor '.$code.'. Controleer eerst de bestaande stap 3-migratie.');
                }
                DB::table('shipment_statuses')->updateOrInsert(['code' => $code], ['step_no' => $nummer, 'label' => $label]);
            }

            // Dit zijn logische werkplekken, geen verzonnen fysieke adressen.
            $centraal = 'd83db229-0c99-4ed1-8c3d-53ffa1b24f41';
            if (! DB::table('distributiecentra')->where('centrum_id', $centraal)->exists()) {
                DB::table('distributiecentra')->insert([
                    'centrum_id' => $centraal, 'naam' => 'Centraal distributiecentrum',
                    'locatie' => null, 'type' => 'centraal', 'region_code' => null,
                ]);
            }
            foreach (DB::table('regions')->get() as $regio) {
                $provinciaal = DB::table('distributiecentra')->where('region_code', $regio->code)->value('centrum_id');
                if (! $provinciaal) {
                    $provinciaal = (string) Str::uuid();
                    DB::table('distributiecentra')->insert([
                        'centrum_id' => $provinciaal, 'naam' => 'Provinciaal verzamelpunt '.$regio->name,
                        'locatie' => null, 'type' => 'provinciaal', 'region_code' => $regio->code,
                    ]);
                }
                DB::table('regions')->where('code', $regio->code)->update([
                    'distributiecentrum_id' => $regio->distributiecentrum_id ?? $centraal,
                    'provinciaal_centrum_id' => $regio->provinciaal_centrum_id ?? $provinciaal,
                ]);
            }
            // Alleen een werkelijk eerder opgeslagen verzendtijd is bewijs
            // van een bestaande Track & Trace-notificatie.
            DB::table('shipments')->whereNotNull('tracking_mail_sent_at')->orderBy('id')->chunkById(200, function ($pakketten): void {
                foreach ($pakketten as $pakket) {
                    $criteria = [
                        'pakket_id' => $pakket->pakket_id,
                        'onderwerp' => 'SpeedyPackage - je pakket volgen',
                        'verzonden_op' => $pakket->tracking_mail_sent_at,
                    ];
                    if (! DB::table('notificaties')->where($criteria)->exists()) {
                        DB::table('notificaties')->insert($criteria + ['notificatie_id' => (string) Str::uuid()]);
                    }
                }
            });
        });
    }

    private function voegUuidToe(string $tabel, string $kolom, string $sleutel): void
    {
        if (! Schema::hasColumn($tabel, $kolom)) {
            Schema::table($tabel, fn (Blueprint $table) => $this->uuidKolom($table->char($kolom, 36))->nullable()->unique());
        }

        DB::table($tabel)->whereNull($kolom)->orderBy($sleutel)->chunkById(200, function ($rijen) use ($tabel, $kolom, $sleutel): void {
            foreach ($rijen as $rij) {
                DB::table($tabel)->where($sleutel, $rij->{$sleutel})->whereNull($kolom)
                    ->update([$kolom => (string) Str::uuid()]);
            }
        }, $sleutel);
    }

    public function down(): void
    {
        throw new RuntimeException('Deze uitbreiding behoudt de pakketgeschiedenis. Gebruik zo nodig de vooraf gemaakte databaseback-up.');
    }

    private function uuidKolom(\Illuminate\Database\Schema\ColumnDefinition $kolom): \Illuminate\Database\Schema\ColumnDefinition
    {
        // SQLite gebruikt zijn eigen BINARY-collatie; MariaDB gebruikt
        // expliciet dezelfde tekenset voor verwijzende UUID-kolommen.
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $kolom->charset('ascii')->collation('ascii_bin');
        }

        return $kolom;
    }
};
