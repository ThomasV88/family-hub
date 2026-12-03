<?php

namespace App\Api;

/** A binary result of a capability (responseType file): the controller streams it. */
final readonly class ApiFile
{
    public function __construct(
        public string $disk,
        public string $path,
        public string $mime,
        public string $downloadName,
    ) {}
}
