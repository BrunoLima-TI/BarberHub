<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::statement("ALTER TABLE service_orders ADD CONSTRAINT service_orders_status_check CHECK (status IN ('paid', 'cancelled'))");
        DB::statement('ALTER TABLE service_orders ADD CONSTRAINT service_orders_price_check CHECK (price >= 0)');
        DB::statement('ALTER TABLE service_orders ADD CONSTRAINT service_orders_duration_minutes_check CHECK (duration_minutes > 0)');

        DB::statement('ALTER TABLE service_order_items ADD CONSTRAINT service_order_items_price_check CHECK (price >= 0)');
        DB::statement('ALTER TABLE service_order_items ADD CONSTRAINT service_order_items_duration_minutes_check CHECK (duration_minutes > 0)');

        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_amount_check CHECK (amount > 0)');
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_method_check CHECK (method IN ('pix', 'cash', 'credit_card', 'debit_card'))");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE payments DROP CONSTRAINT IF EXISTS payments_method_check');
        DB::statement('ALTER TABLE payments DROP CONSTRAINT IF EXISTS payments_amount_check');
        DB::statement('ALTER TABLE service_order_items DROP CONSTRAINT IF EXISTS service_order_items_duration_minutes_check');
        DB::statement('ALTER TABLE service_order_items DROP CONSTRAINT IF EXISTS service_order_items_price_check');
        DB::statement('ALTER TABLE service_orders DROP CONSTRAINT IF EXISTS service_orders_duration_minutes_check');
        DB::statement('ALTER TABLE service_orders DROP CONSTRAINT IF EXISTS service_orders_price_check');
        DB::statement('ALTER TABLE service_orders DROP CONSTRAINT IF EXISTS service_orders_status_check');
    }
};
