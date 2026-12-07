<?php

use App\Models\Asset;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ServiceJob;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Everything the RME link keeps, only in the database of a customer with the rme
 * module (see ModuleSchemas). Every table starts with rme_ so nothing here can
 * meet a table of the application, and nothing outside the module refers to one.
 *
 * What a product, customer or machine needs for the RDW is a table beside it
 * rather than a column on it: the ordinary tables stay the same for every customer.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rme_settings', function (Blueprint $table) {
            $table->id();
            $table->string('gateway', 20)->default('webreb');
            $table->string('environment', 20)->default('production');
            $table->json('trigger_outcomes')->nullable();
            $table->timestamp('last_exchange_at')->nullable();
            $table->text('last_exchange_error')->nullable();
            $table->timestamps();
        });

        Schema::create('rme_certificates', function (Blueprint $table) {
            $table->id();
            $table->string('filename');
            $table->longText('contents');
            $table->text('password')->nullable();
            $table->string('subject')->nullable();
            $table->string('issuer')->nullable();
            $table->timestamp('valid_from')->nullable();
            $table->timestamp('valid_until')->nullable();
            $table->string('fingerprint', 64)->nullable();
            $table->foreignIdFor(User::class, 'uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('rme_products', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(Product::class)->unique()->constrained()->cascadeOnDelete();
            $table->string('instrument_kind', 3);
            $table->string('nmi_certificate_number', 40)->nullable();
            $table->timestamps();
        });

        Schema::create('rme_customers', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(Customer::class)->unique()->constrained()->cascadeOnDelete();
            $table->string('ki_number', 7)->nullable();
            $table->string('company_number', 5)->nullable();
            $table->timestamps();
        });

        Schema::create('rme_assets', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(Asset::class)->unique()->constrained()->cascadeOnDelete();
            $table->date('registered_on')->nullable();
            $table->string('registered_via', 10)->nullable();
            $table->date('first_inspection_on')->nullable();
            $table->string('nmi_certificate_number', 40)->nullable();
            $table->unsignedInteger('sequence_number')->nullable();
            $table->string('remark', 100)->nullable();
            $table->timestamps();
        });

        Schema::create('rme_technicians', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(User::class)->unique()->constrained()->cascadeOnDelete();
            $table->string('name', 30)->nullable();
            $table->string('code', 7)->nullable();
            $table->timestamps();
        });

        Schema::create('rme_batches', function (Blueprint $table) {
            $table->id();
            $table->string('process', 10);
            $table->string('gateway', 20);
            $table->string('environment', 20);
            $table->string('reference', 30);
            $table->string('filename');
            $table->longText('contents');
            $table->unsignedInteger('record_count');
            $table->string('status', 20)->index();
            $table->timestamp('sent_at')->nullable();
            $table->foreignIdFor(User::class, 'sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('error')->nullable();
            $table->timestamps();

            $table->unique(['process', 'reference']);
        });

        Schema::create('rme_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(ServiceJob::class)->nullable()->constrained()->nullOnDelete();
            $table->foreignIdFor(Asset::class)->nullable()->constrained()->nullOnDelete();
            $table->string('process', 10)->nullable();
            $table->string('status', 20)->index();
            $table->string('held_reason')->nullable();
            $table->foreignId('rme_batch_id')->nullable()->constrained('rme_batches')->nullOnDelete();
            $table->json('record')->nullable();
            $table->string('result_message')->nullable();
            $table->date('inspected_on');
            $table->date('due_on');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('rme_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rme_batch_id')->nullable()->constrained('rme_batches')->nullOnDelete();
            $table->string('kind', 20);
            $table->string('remote_name')->index();
            $table->string('process', 10)->nullable();
            $table->string('reference', 30)->nullable();
            $table->longText('contents');
            $table->json('outcomes')->nullable();
            $table->text('summary')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rme_reports');
        Schema::dropIfExists('rme_submissions');
        Schema::dropIfExists('rme_batches');
        Schema::dropIfExists('rme_technicians');
        Schema::dropIfExists('rme_assets');
        Schema::dropIfExists('rme_customers');
        Schema::dropIfExists('rme_products');
        Schema::dropIfExists('rme_certificates');
        Schema::dropIfExists('rme_settings');
    }
};
