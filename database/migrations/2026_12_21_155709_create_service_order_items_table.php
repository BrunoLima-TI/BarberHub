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
        Schema::create('service_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->constrained()->restrictOnDelete();
            $table->string('service_name');
            $table->decimal('price', 10, 2);
            $table->unsignedSmallInteger('duration_minutes');
            $table->timestamps();

            $table->unique(['service_order_id', 'service_id']);
            $table->index(['company_id', 'service_order_id']);
        });

        // Backfill: cada atendimento existente passa a ter um item com o snapshot legado.
        DB::table('service_orders')
            ->orderBy('id')
            ->chunkById(100, function ($orders): void {
                $now = now();
                $rows = [];

                foreach ($orders as $order) {
                    $rows[] = [
                        'company_id' => $order->company_id,
                        'service_order_id' => $order->id,
                        'service_id' => $order->service_id,
                        'service_name' => $order->service_name,
                        'price' => $order->price,
                        'duration_minutes' => $order->duration_minutes,
                        'created_at' => $order->created_at ?? $now,
                        'updated_at' => $order->updated_at ?? $now,
                    ];
                }

                if ($rows !== []) {
                    DB::table('service_order_items')->insert($rows);
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('service_order_items');
    }
};
