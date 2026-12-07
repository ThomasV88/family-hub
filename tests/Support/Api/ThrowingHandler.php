<?php

namespace Tests\Support\Api;

use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Throws what the input names: a status code number, "model" or "boom". The message carries a marker that must never leak. */
class ThrowingHandler implements CapabilityHandler
{
    public function handle(User $user, array $input): array|ApiFile
    {
        $what = (string) ($input['what'] ?? 'boom');
        if (ctype_digit($what)) {
            throw new HttpException((int) $what, 'LEAK-MARKER');
        }
        if ($what === 'model') {
            throw new ModelNotFoundException('LEAK-MARKER');
        }

        throw new \RuntimeException('LEAK-MARKER');
    }
}
