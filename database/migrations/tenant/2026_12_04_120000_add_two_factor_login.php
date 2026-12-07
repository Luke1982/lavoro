<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The second step of logging in, off for everyone to begin with: an
 * administrator switches it on per person, with any mix of e-mail, an
 * authenticator app and a passkey.
 *
 * The methods are a JSON list in a plain string column, so the column can
 * carry a default: [] is the password alone.
 *
 * The authenticator secret is encrypted by the model. The last time step that
 * was accepted is kept so the same six digits cannot be used twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('two_factor_methods', 100)->default('[]')->after('password');
            $table->text('two_factor_secret')->nullable()->after('two_factor_methods');
            $table->timestamp('two_factor_confirmed_at')->nullable()->after('two_factor_secret');
            $table->unsignedBigInteger('two_factor_last_step')->nullable()->after('two_factor_confirmed_at');
        });

        Schema::create('passkeys', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(User::class)->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('credential_id', 255)->unique();
            $table->text('credential');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });

        Schema::create('trusted_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(User::class)->constrained()->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->string('name');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trusted_devices');
        Schema::dropIfExists('passkeys');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['two_factor_methods', 'two_factor_secret', 'two_factor_confirmed_at', 'two_factor_last_step']);
        });
    }
};
