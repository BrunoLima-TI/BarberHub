<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('commissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('service_order_item_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('barber_id')->constrained()->restrictOnDelete();
            $table->foreignId('service_id')->constrained()->restrictOnDelete();
            $table->string('service_name');
            $table->foreignId('commission_rule_id')->nullable()->constrained()->nullOnDelete();
            $table->string('rule_source', 20);
            $table->decimal('percentage', 5, 2);
            $table->decimal('base_amount', 10, 2);
            $table->decimal('amount', 10, 2);
            $table->string('status', 20)->default('pending');
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancellation_reason', 500)->nullable();
            $table->timestamps();

            $table->index(['company_id', 'barber_id', 'created_at']);
            $table->index(['company_id', 'status']);
            $table->index(['company_id', 'service_order_id']);
            $table->index(['company_id', 'service_id']);
        });

        DB::statement("ALTER TABLE commissions ADD CONSTRAINT commissions_status_check CHECK (status IN ('pending', 'cancelled'))");
        DB::statement("ALTER TABLE commissions ADD CONSTRAINT commissions_rule_source_check CHECK (rule_source IN ('barber', 'default'))");
        DB::statement('ALTER TABLE commissions ADD CONSTRAINT commissions_percentage_check CHECK (percentage >= 0 AND percentage <= 100)');
        DB::statement('ALTER TABLE commissions ADD CONSTRAINT commissions_base_amount_check CHECK (base_amount >= 0)');
        DB::statement('ALTER TABLE commissions ADD CONSTRAINT commissions_amount_check CHECK (amount >= 0)');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('commissions');
    }
};
