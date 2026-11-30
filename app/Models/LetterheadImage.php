<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * A picture on the letterhead, such as a quality mark. It lives only as long
 * as a letterhead shows it.
 */
class LetterheadImage extends Model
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
            'path' => $file->store('letterhead-images', 'public'),
            'width' => (getimagesize($file->getRealPath()) ?: [0])[0],
        ]);
    }

    /**
     * Removes the pictures no letterhead shows. One uploaded in the last day is
     * spared: it may belong to a letterhead somebody is still putting together. The files go once the removal is committed.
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
