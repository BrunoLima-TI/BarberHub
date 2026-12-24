<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_order_id')->constrained()->restrictOnDelete();
            $table->string('method', 20);
            $table->decimal('amount', 10, 2);
            $table->timestamp('paid_at');
            $table->timestamps();

            $table->unique(['service_order_id', 'method']);
            $table->index(['company_id', 'paid_at']);
            $table->index(['company_id', 'method']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
