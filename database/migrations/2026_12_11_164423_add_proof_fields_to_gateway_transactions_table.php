<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gateway_transactions', function (Blueprint $table) {
            $table->string('proof_path')->nullable()->after('status');
            $table->string('proof_hash', 64)->nullable()->after('proof_path');
            $table->timestamp('proof_uploaded_at')->nullable()->after('proof_hash');
            $table->text('notes')->nullable()->after('proof_uploaded_at');
        });
    }

    public function down(): void
    {
        Schema::table('gateway_transactions', function (Blueprint $table) {
            $table->dropColumn(['proof_path', 'proof_hash', 'proof_uploaded_at', 'notes']);
        });
    }
};
