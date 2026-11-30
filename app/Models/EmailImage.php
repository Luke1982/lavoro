<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * A picture in the header or footer of the e-mails, such as a quality mark. It
 * lives only as long as the layout uses it.
 */
class EmailImage extends Model
{
    protected $fillable = [
        'path',
        'width',
    ];

    protected $casts = [
        'width' => 'integer',
    ];

    public static function upload(UploadedFile $file): self
    {
        return self::create([
            'path' => $file->store('email-images', 'public'),
            'width' => (getimagesize($file->getRealPath()) ?: [0])[0],
        ]);
    }

    /**
     * Removes the pictures the layout no longer shows. One uploaded in the last
     * day is spared: it may belong to a layout somebody is still putting
     * together. The files go once the removal is committed.
     *
     * @param  array<int, int>  $used_ids
     */
    public static function pruneExcept(array $used_ids): void
    {
        $unused = self::query()
            ->whereNotIn('id', $used_ids)
            ->where('created_at', '<', now()->subDay())
            ->get();

        if ($unused->isEmpty()) {
            return;
        }

        self::query()->whereKey($unused->modelKeys())->delete();

        DB::afterCommit(fn () => Storage::disk('public')->delete($unused->pluck('path')->all()));
    }

    public function file(): ?string
    {
        $disk = Storage::disk('public');

        return $disk->exists($this->path) ? $disk->path($this->path) : null;
    }
}
