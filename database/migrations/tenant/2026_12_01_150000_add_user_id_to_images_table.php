<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Who took a photo. The lightbox names them, and on an appointment it is what
 * makes a photo one technician's own, counted towards their minimum.
 *
 * Photos from before are given their uploader from the activity trail where it
 * says so beyond doubt: an upload records the id of its first photo and how many
 * came in, which in one request are consecutive ids, so only photos in that run
 * and on that same record are claimed. Anything else stays without a name.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('images', function (Blueprint $table) {
            $table->foreignIdFor(User::class)->nullable()->after('annotations')->constrained()->nullOnDelete();
        });

        DB::table('activities')
            ->join('users', 'users.id', '=', 'activities.user_id')
            ->where('activities.event_key', 'image.attached')
            ->where('activities.actor_type', 'user')
            ->whereNotNull('activities.subject_type')
            ->select('activities.id', 'activities.user_id', 'activities.subject_type', 'activities.subject_id', 'activities.metadata')
            ->orderBy('activities.id')
            ->chunk(500, function ($uploads) {
                foreach ($uploads as $upload) {
                    $metadata = json_decode((string) $upload->metadata, true) ?: [];
                    $first_id = (int) ($metadata['thumbnail_image_id'] ?? 0);
                    $count = max(1, (int) ($metadata['count'] ?? 1));

                    if ($first_id === 0) {
                        continue;
                    }

                    DB::table('images')
                        ->whereNull('user_id')
                        ->whereBetween('id', [$first_id, $first_id + $count - 1])
                        ->whereIn('id', DB::table('imageables')
                            ->where('imageable_type', $upload->subject_type)
                            ->where('imageable_id', $upload->subject_id)
                            ->select('image_id'))
                        ->update(['user_id' => $upload->user_id]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('images', function (Blueprint $table) {
            $table->dropConstrainedForeignIdFor(User::class);
        });
    }
};
