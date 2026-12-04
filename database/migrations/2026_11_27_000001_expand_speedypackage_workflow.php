<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Stap 1 blijft leidend. Deze uitbreiding verwijdert geen bestaande gegevens.
        if (! Schema::hasTable('shipments') || ! Schema::hasTable('shipment_events')) {
            throw new RuntimeException('Importeer eerst de bestaande pakketdienst-database uit stap 1.');
        }

        foreach (['weight_grams', 'length_cm', 'width_cm', 'height_cm', 'package_type', 'tracking_mail_sent_at'] as $column) {
            if (! Schema::hasColumn('shipments', $column)) {
                Schema::table('shipments', function (Blueprint $table) use ($column): void {
                    match ($column) {
                        'weight_grams' => $table->unsignedInteger($column)->nullable(),
                        'length_cm', 'width_cm', 'height_cm' => $table->decimal($column, 7, 2)->nullable(),
                        'package_type' => $table->string($column, 32)->nullable(),
                        'tracking_mail_sent_at' => $table->dateTime($column)->nullable(),
                    };
                });
            }
        }

        if (! Schema::hasColumn('shipment_events', 'details')) {
            Schema::table('shipment_events', fn (Blueprint $table) => $table->string('details', 500)->nullable());
        }

        // De bestaande statuscodes blijven geldig: alleen het volgnummer en label wijzigen.
        DB::transaction(function (): void {
            $statuses = \App\Services\Shipments\ShipmentWorkflow::statuses();
            foreach (array_keys($statuses) as $index => $code) {
                DB::table('shipment_statuses')->where('code', $code)->update(['step_no' => 100 + $index]);
            }
            foreach ($statuses as $code => [$step, $label]) {
                DB::table('shipment_statuses')->updateOrInsert(['code' => $code], ['step_no' => $step, 'label' => $label]);
            }
        });

        if (DB::getDriverName() === 'mysql' || DB::getDriverName() === 'mariadb') {
            // MariaDB: zowel een QR-scan als de Track & Trace-noodprocedure is afleverbewijs.
            $this->replaceCheck('shipment_events', 'chk_delivery_method',
                "status_code NOT IN ('afgeleverd','afgeleverd_buren') OR entry_method IN ('qr','handmatig')");
            $this->replaceCheck('billing_export_items', 'chk_export_delivered',
                "required_status IN ('afgeleverd','afgeleverd_buren')");
        }

        $view = "SELECT e.shipment_id, e.status_code, st.label AS status_label, e.location_label, e.occurred_at,
            CASE WHEN b.shipment_id IS NOT NULL THEN 'geexporteerd'
                WHEN e.status_code IN ('afgeleverd','afgeleverd_buren') THEN 'klaar_voor_export'
                ELSE 'nog_niet_bezorgd' END AS billing_status
            FROM shipment_events e JOIN shipment_statuses st ON st.code = e.status_code
            LEFT JOIN billing_export_items b ON b.shipment_id = e.shipment_id
            WHERE e.id = (SELECT MAX(h.id) FROM shipment_events h WHERE h.shipment_id = e.shipment_id)";

        if (DB::getDriverName() === 'sqlite') {
            DB::statement('DROP VIEW IF EXISTS shipment_progress');
            DB::statement('CREATE VIEW shipment_progress AS '.$view);
        } else {
            DB::statement('CREATE OR REPLACE SQL SECURITY INVOKER VIEW shipment_progress AS '.$view);
        }
    }

    private function replaceCheck(string $table, string $name, string $condition): void
    {
        $exists = DB::table('information_schema.TABLE_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', $table)->where('CONSTRAINT_NAME', $name)
            ->exists();

        if ($exists) {
            DB::statement("ALTER TABLE `$table` DROP CONSTRAINT `$name`");
        }

        DB::statement("ALTER TABLE `$table` ADD CONSTRAINT `$name` CHECK ($condition)");
    }

    public function down(): void
    {
        throw new RuntimeException('Deze uitbreiding bewaart nieuwe pakketgeschiedenis. Herstel zo nodig de vooraf gemaakte databaseback-up; breek de geschiedenis niet af met rollback.');
    }
};
