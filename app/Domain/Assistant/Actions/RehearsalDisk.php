<?php

namespace App\Domain\Assistant\Actions;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\File;
use Illuminate\Http\UploadedFile;

/**
 * A disk that reads as the real one and writes nothing.
 *
 * A rehearsal is rolled back, and a rollback takes back the database but not
 * the disk: rehearsing the removal of an import deleted its spreadsheet while
 * the import stayed. So during a rehearsal every disk is this one: a file put
 * or deleted is noted, for the button to say, and not done.
 */
final class RehearsalDisk extends FilesystemAdapter
{
    /** @var array<int, string> */
    public array $written = [];

    /** @var array<int, string> */
    public array $deleted = [];

    public static function over(FilesystemAdapter $disk): self
    {
        return new self($disk->getDriver(), $disk->getAdapter(), $disk->getConfig());
    }

    public function put($path, $contents, $options = [])
    {
        if ($contents instanceof File || $contents instanceof UploadedFile) {
            return $this->putFile($path, $contents, $options);
        }

        $this->written[] = (string) $path;

        return true;
    }

    public function putFileAs($path, $file, $name = null, $options = [])
    {
        $name = is_string($name) ? $name : (is_string($file) ? basename($file) : $file->hashName());
        $stored = trim($path . '/' . $name, '/');
        $this->written[] = $stored;

        return $stored;
    }

    public function writeStream($path, $resource, array $options = [])
    {
        $this->written[] = (string) $path;

        return true;
    }

    public function prepend($path, $data, $separator = PHP_EOL)
    {
        return $this->put($path, $data);
    }

    public function append($path, $data, $separator = PHP_EOL)
    {
        return $this->put($path, $data);
    }

    public function delete($paths)
    {
        array_push($this->deleted, ...array_map('strval', is_array($paths) ? $paths : func_get_args()));

        return true;
    }

    public function deleteDirectory($directory)
    {
        $this->deleted[] = (string) $directory;

        return true;
    }

    public function copy($from, $to)
    {
        $this->written[] = (string) $to;

        return true;
    }

    public function move($from, $to)
    {
        $this->written[] = (string) $to;
        $this->deleted[] = (string) $from;

        return true;
    }

    public function makeDirectory($path)
    {
        return true;
    }

    public function setVisibility($path, $visibility)
    {
        return true;
    }
}
