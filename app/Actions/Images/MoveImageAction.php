<?php

namespace App\Actions\Images;

use App\Actions\Shares\ShareRecordAction;
use App\Domain\Signals\Attachments\ImageMoved;
use App\Domain\Signals\Signals;
use App\Models\Image;
use App\Models\Share;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Moves photos to another record, or to the other side of the same one. Only
 * their link moves: the photo, its files and its drawing stay as they are, so
 * nothing is copied and nothing is left behind.
 *
 * Shared from where it was, a photo is no longer shared from there: a share
 * belongs to the record a photo lives on. Where it was, and how, is handed back,
 * so moving it back puts all of that back.
 *
 * Photos moved together from one place are told as one move, so dropping a stack
 * on a werkbon reads as a single entry on its timeline.
 *
 * On another record a photo arrives now, as an upload would: the photos of a
 * werkbon's day are counted by when they arrived on it (DailyPhotos).
 */
class MoveImageAction
{
    public function __construct(private ShareRecordAction $share) {}

    /**
     * @param  Model  $to  Anything with an images() morph relation.
     * @return array{imageable_type: string, imageable_id: int, internal: bool, main: bool, shared: bool}|null Where it was; null when it hung off nothing.
     */
    public function execute(Image $image, Model $to, bool $internal, bool $main = false, bool $shared = false): ?array
    {
        return $this->executeMany([$image], $to, $internal, [$image->id => ['main' => $main, 'shared' => $shared]])[$image->id] ?? null;
    }

    /**
     * @param  iterable<Image>  $images
     * @param  array<int, array{main?: bool, shared?: bool}>  $placements  Per image id, whether it becomes the main photo and is shared here.
     * @return array<int, array{imageable_type: string, imageable_id: int, internal: bool, main: bool, shared: bool}> Where each was, by image id; one that hung off nothing is left out.
     */
    public function executeMany(iterable $images, Model $to, bool $internal, array $placements = []): array
    {
        $origins = [];
        $moves = [];

        foreach ($images as $image) {
            $link = DB::table('imageables')->where('image_id', $image->id)->orderBy('id')->first();
            $from = $image->attachedRecord();

            if ($link === null || $from === null) {
                continue;
            }

            $was_shared = $image->isSharedFrom($from);

            if ($was_shared) {
                $this->share->execute($image, $from, false);
            }

            DB::table('imageables')->where('id', $link->id)->update([
                'imageable_type' => $to->getMorphClass(),
                'imageable_id' => $to->getKey(),
                'internal' => $internal,
                'main' => (bool) ($placements[$image->id]['main'] ?? false),
                'updated_at' => now(),
                ...($from->is($to) ? [] : ['created_at' => now()]),
            ]);

            $origins[$image->id] = [
                'imageable_type' => $from->getMorphClass(),
                'imageable_id' => $from->getKey(),
                'internal' => (bool) $link->internal,
                'main' => (bool) ($link->main ?? false),
                'shared' => $was_shared,
            ];
            $place = $from->getMorphClass() . ':' . $from->getKey() . ':' . (int) $link->internal;
            $moves[$place] ??= ['from' => $from, 'internal' => (bool) $link->internal, 'images' => collect()];
            $moves[$place]['images']->push($image);
        }

        foreach ($moves as $move) {
            Signals::dispatch(new ImageMoved($to, $move['images'], $internal, $move['from'], $move['internal']));
        }

        foreach ($origins as $image_id => $origin) {
            if (($placements[$image_id]['shared'] ?? false) && Share::canShareFrom($to)) {
                $this->share->execute(Image::find($image_id), $to, true);
            }
        }

        return $origins;
    }
}
