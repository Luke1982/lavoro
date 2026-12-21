<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The right to manage standard attachments is gone from every customer: a file
 * on a standard e-mail is a document of it now, and whoever manages standard
 * e-mails uploads, picks and deletes it as far as their rights on documents
 * allow.
 */
return new class extends Migration
{
    protected $connection = 'central';

    public function up(): void
    {
        DB::connection('central')->table('seat_permission_rules')->where('name', 'standardattachment.manage')->delete();
    }

    public function down(): void
    {
        DB::connection('central')->table('seat_permission_rules')->insertOrIgnore([
            'name' => 'standardattachment.manage',
            'label' => 'Mag standaard bijlagen beheren',
            'field_allowed' => false,
            'office_allowed' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
};
