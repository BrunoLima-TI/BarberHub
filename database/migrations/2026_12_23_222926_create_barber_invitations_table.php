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
        Schema::create('barber_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('barber_id')->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->string('token_hash', 64)->unique();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('pending');
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'barber_id', 'status']);
            $table->index(['company_id', 'email']);
        });

        DB::statement("ALTER TABLE barber_invitations ADD CONSTRAINT barber_invitations_status_check CHECK (status IN ('pending', 'accepted', 'revoked'))");
        DB::statement("CREATE UNIQUE INDEX barber_invitations_one_pending_per_barber ON barber_invitations (barber_id) WHERE status = 'pending'");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS barber_invitations_one_pending_per_barber');
        Schema::dropIfExists('barber_invitations');
    }
};
