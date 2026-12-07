<?php

namespace App\Domain\Rme\Webreb;

/** A file WEBREB lists as ready to fetch. */
final class RemoteFile
{
    public function __construct(
        public readonly string $name,
        public readonly string $href,
        public readonly ?string $proc_ident,
        public readonly ?string $proc_func,
        public readonly ?string $md5,
    ) {}
}
