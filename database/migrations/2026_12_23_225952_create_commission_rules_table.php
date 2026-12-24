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
        Schema::create('commission_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('barber_id')->nullable()->constrained()->cascadeOnDelete();
            $table->decimal('percentage', 5, 2);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['company_id', 'is_active']);
        });

        DB::statement('ALTER TABLE commission_rules ADD CONSTRAINT commission_rules_percentage_check CHECK (percentage >= 0 AND percentage <= 100)');
        DB::statement('CREATE UNIQUE INDEX commission_rules_company_barber_unique ON commission_rules (company_id, barber_id) WHERE barber_id IS NOT NULL');
        DB::statement('CREATE UNIQUE INDEX commission_rules_company_default_unique ON commission_rules (company_id) WHERE barber_id IS NULL');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS commission_rules_company_default_unique');
        DB::statement('DROP INDEX IF EXISTS commission_rules_company_barber_unique');
        Schema::dropIfExists('commission_rules');
    }
};
