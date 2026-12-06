<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE TABLE stock_levels (
            sku varchar(100) PRIMARY KEY,
            available bigint NOT NULL CHECK (available >= 0)
        )');
        DB::statement("CREATE TABLE stock_reservations (
            id uuid PRIMARY KEY,
            sku varchar(100) NOT NULL REFERENCES stock_levels(sku),
            quantity integer NOT NULL CHECK (quantity > 0),
            ttl_seconds integer NOT NULL CHECK (ttl_seconds BETWEEN 1 AND 86400),
            status text NOT NULL CHECK (status IN ('held', 'confirmed', 'expired')),
            expires_at timestamptz NOT NULL
        )");
        DB::statement("CREATE INDEX stock_expiry_idx ON stock_reservations (expires_at, id) WHERE status = 'held'");
    }

    public function down(): void
    {
        DB::statement('DROP TABLE stock_reservations');
        DB::statement('DROP TABLE stock_levels');
    }
};
