<?php

namespace App\Api;

/**
 * A binary result of a capability (responseType file): the controller streams it, as a stored file (disk and path) or,
 * for a result that exists only in memory (a rendered PDF page, a generated export), from $bytes.
 */
final readonly class ApiFile
{
    public function __construct(
        public string $disk,
        public string $path,
        public string $mime,
        public string $downloadName,
        public ?string $bytes = null,
    ) {}
}
