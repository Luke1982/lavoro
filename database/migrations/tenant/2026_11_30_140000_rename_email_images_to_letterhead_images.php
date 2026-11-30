<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/** The pictures of the header and footer serve PDFs too now, not only mails. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::rename('email_images', 'letterhead_images');
    }

    public function down(): void
    {
        Schema::rename('letterhead_images', 'email_images');
    }
};
