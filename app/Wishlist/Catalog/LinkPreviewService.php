<?php

namespace App\Wishlist\Catalog;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Autofill of the wish form from its first link. Writes nothing to wishes; results live in the cache for
 * 5 minutes and belong to the member who started them. Used by the web controller and the API.
 */
class LinkPreviewService
{
    /** Queues the fetch for an already validated http(s) URL and returns the token. */
    public function start(User $user, string $validatedUrl): string
    {
        $token = Str::random(40);
        Cache::put(FetchLinkPreview::key($token), ['status' => 'pending', 'user' => $user->id], FetchLinkPreview::TTL_SECONDS);
        FetchLinkPreview::dispatch($token, $validatedUrl, $user->id);

        return $token;
    }

    /**
     * @return array<string, mixed>|null null for an unknown token or another member's token
     */
    public function status(User $user, string $token): ?array
    {
        $entry = $this->entry($user, $token);
        if ($entry === null) {
            return null;
        }
        if ($entry['status'] !== 'done') {
            return ['status' => 'pending'];
        }

        return [
            'status' => 'done',
            'title' => $entry['title'],
            'description' => $entry['description'],
            'image' => (bool) $entry['image'],
            'failures' => (object) $entry['failures'],
        ];
    }

    /** JPEG thumbnail bytes of the picture found on the link, or null (unknown/foreign token or no picture). */
    public function thumbnail(User $user, string $token): ?string
    {
        $entry = $this->entry($user, $token);
        if ($entry === null || ($entry['thumb'] ?? null) === null) {
            return null;
        }

        return base64_decode($entry['thumb']);
    }

    /** @return array<string, mixed>|null */
    private function entry(User $user, string $token): ?array
    {
        $entry = Cache::get(FetchLinkPreview::key($token));

        return is_array($entry) && ($entry['user'] ?? null) === $user->id ? $entry : null;
    }
}
