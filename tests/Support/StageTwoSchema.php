<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

class StageTwoSchema
{
    public static function create(bool $metDomein = true): void
    {
        // Deze tests werken uitsluitend in een nieuwe, vluchtige SQLite-database.
        if (! app()->environment('testing') || DB::getDriverName() !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            throw new \RuntimeException('Stap 3-tests vereisen SQLite :memory:; de echte database wordt niet gebruikt.');
        }

        foreach ([
            'CREATE TABLE regions (code TEXT PRIMARY KEY, name TEXT NOT NULL UNIQUE, sorting_bin TEXT NOT NULL UNIQUE)',
            "CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, email TEXT NOT NULL UNIQUE, password TEXT NOT NULL, account_role TEXT NOT NULL DEFAULT 'klant', courier_region_code TEXT REFERENCES regions(code), is_active INTEGER DEFAULT 1, email_verified_at DATETIME, two_factor_secret TEXT, two_factor_recovery_codes TEXT, two_factor_confirmed_at DATETIME, remember_token TEXT, created_at DATETIME, updated_at DATETIME, CHECK ((account_role = 'koerier' AND courier_region_code IS NOT NULL) OR (account_role <> 'koerier' AND courier_region_code IS NULL)))",
            'CREATE TABLE password_reset_tokens (email TEXT PRIMARY KEY, token TEXT NOT NULL, created_at DATETIME)',
            'CREATE TABLE personal_access_tokens (id INTEGER PRIMARY KEY AUTOINCREMENT, tokenable_type TEXT NOT NULL, tokenable_id INTEGER NOT NULL, name TEXT NOT NULL, token TEXT NOT NULL UNIQUE, abilities TEXT, last_used_at DATETIME, expires_at DATETIME NOT NULL, created_at DATETIME, updated_at DATETIME)',
            'CREATE TABLE shipment_statuses (code TEXT PRIMARY KEY, step_no INTEGER NOT NULL UNIQUE CHECK(step_no > 0), label TEXT NOT NULL)',
            "CREATE TABLE shipments (id INTEGER PRIMARY KEY AUTOINCREMENT, tracking_code TEXT NOT NULL UNIQUE, sender_id INTEGER NOT NULL REFERENCES users(id), recipient_id INTEGER REFERENCES users(id), courier_id INTEGER REFERENCES users(id), recipient_region_code TEXT NOT NULL REFERENCES regions(code), sender_name TEXT NOT NULL, sender_street TEXT NOT NULL, sender_house_number INTEGER NOT NULL CHECK(sender_house_number > 0), sender_addition TEXT NOT NULL DEFAULT '', sender_postcode TEXT NOT NULL, sender_city TEXT NOT NULL, recipient_name TEXT NOT NULL, recipient_email TEXT NOT NULL, recipient_street TEXT NOT NULL, recipient_house_number INTEGER NOT NULL CHECK(recipient_house_number > 0), recipient_addition TEXT NOT NULL DEFAULT '', recipient_postcode TEXT NOT NULL, recipient_city TEXT NOT NULL, created_at DATETIME, updated_at DATETIME)",
            "CREATE TABLE shipment_events (id INTEGER PRIMARY KEY AUTOINCREMENT, shipment_id INTEGER NOT NULL REFERENCES shipments(id), status_code TEXT NOT NULL REFERENCES shipment_statuses(code), actor_id INTEGER NOT NULL REFERENCES users(id), entry_method TEXT NOT NULL CHECK(entry_method IN ('web','qr','handmatig','automatisch')), location_label TEXT NOT NULL, occurred_at DATETIME NOT NULL, UNIQUE(shipment_id,status_code))",
            'CREATE TABLE billing_clients (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL UNIQUE, is_active INTEGER NOT NULL DEFAULT 1, created_at DATETIME, updated_at DATETIME)',
            'CREATE TABLE billing_exports (id INTEGER PRIMARY KEY AUTOINCREMENT, billing_client_id INTEGER NOT NULL REFERENCES billing_clients(id), request_key TEXT NOT NULL, created_at DATETIME, UNIQUE(billing_client_id,request_key))',
            "CREATE TABLE billing_export_items (shipment_id INTEGER PRIMARY KEY, billing_export_id INTEGER NOT NULL REFERENCES billing_exports(id), required_status TEXT NOT NULL DEFAULT 'afgeleverd' CHECK(required_status IN ('afgeleverd','afgeleverd_buren')), FOREIGN KEY(shipment_id,required_status) REFERENCES shipment_events(shipment_id,status_code))",
            'CREATE TABLE traffic_imports (id INTEGER PRIMARY KEY AUTOINCREMENT, published_at DATETIME, imported_at DATETIME)',
            'CREATE TABLE traffic_reports (id INTEGER PRIMARY KEY AUTOINCREMENT, traffic_import_id INTEGER NOT NULL REFERENCES traffic_imports(id), source_key TEXT, category TEXT, road_name TEXT, location_label TEXT, description TEXT, delay_seconds INTEGER, starts_at DATETIME, ends_at DATETIME)',
            'CREATE TABLE traffic_report_regions (traffic_report_id INTEGER REFERENCES traffic_reports(id), region_code TEXT REFERENCES regions(code), PRIMARY KEY(traffic_report_id,region_code))',
            'CREATE VIEW current_traffic AS SELECT id AS traffic_report_id FROM traffic_reports',
        ] as $sql) {
            DB::statement($sql);
        }

        DB::table('regions')->insert([
            ['code' => 'UT', 'name' => 'Utrecht', 'sorting_bin' => 'C-02'],
            ['code' => 'GE', 'name' => 'Gelderland', 'sorting_bin' => 'A-04'],
        ]);
        foreach (['aangemeld', 'binnengekomen', 'gesorteerd', 'met_koerier', 'afgeleverd'] as $i => $code) {
            DB::table('shipment_statuses')->insert(['code' => $code, 'step_no' => $i + 1, 'label' => $code]);
        }

        (require database_path('migrations/2026_11_27_000001_expand_speedypackage_workflow.php'))->up();
        (require database_path('migrations/2026_11_27_000002_add_region_resolution_to_shipments.php'))->up();
        if ($metDomein) {
            (require database_path('migrations/2026_12_01_000003_align_speedypackage_domain.php'))->up();
            (require database_path('migrations/2026_12_02_000004_add_delivery_options_and_route_closures.php'))->up();
            (require database_path('migrations/2026_12_03_000005_add_ndw_location_fields.php'))->up();
        }
    }
}
