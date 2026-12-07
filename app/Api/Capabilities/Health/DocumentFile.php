<?php

namespace App\Api\Capabilities\Health;

use App\Api\ApiFile;
use App\Medical\Documents\MedicalDocumentStore;
use App\Models\User;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** The original (PDF, HEIC) or the full JPEG, streamed as a non-cacheable attachment by the controller. Never a URL or a storage path. */
class DocumentFile extends DocumentHandler
{
    public function handle(User $user, array $input): array|ApiFile
    {
        [, , $row] = $this->document($user, $input);
        $this->assertStored((string) $row->path);

        $extension = match ($row->kind) {
            'pdf' => 'pdf',
            'heic' => 'heic',
            default => 'jpg',
        };
        $slug = trim(mb_substr(Str::slug((string) $row->title), 0, 60), '-');

        return new ApiFile('medical', (string) $row->path, $row->kind === 'image' ? 'image/jpeg' : (string) $row->mime, ($slug !== '' ? $slug : 'document').'.'.$extension);
    }

    /** A missing or malformed stored path answers like any other miss. */
    protected function assertStored(string $relative): void
    {
        try {
            $absolute = app(MedicalDocumentStore::class)->absolutePath($relative);
        } catch (InvalidArgumentException) {
            abort(404);
        }
        abort_unless(is_file($absolute), 404);
    }
}
