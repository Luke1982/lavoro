<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which customer a passkey belongs to, so a login with only a fingerprint
 * knows whose database to open before anyone has typed an address.
 */
return new class extends Migration
{
    protected $connection = 'central';

    public function up(): void
    {
        Schema::connection('central')->create('passkey_tenant_lookups', function (Blueprint $table) {
            $table->string('credential_id')->primary();
            $table->string('tenant_id');
            $table->timestamp('created_at')->nullable();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::connection('central')->dropIfExists('passkey_tenant_lookups');
    }
};
