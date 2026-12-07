<?php

namespace App\Api\Capabilities\Shopping;

use App\Api\ApiDenied;
use App\Api\ApiFile;
use App\Api\CapabilityHandler;
use App\Http\Requests\Shopping\UploadShoppingImageRequest;
use App\Models\User;
use App\Wishlist\Catalog\ImageRejected;
use App\Wishlist\Catalog\WishImageWriteFailed;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;

/**
 * Shared work of the six picture and logo capabilities. Reads stream the stored JPEG through ApiFile (never a path, URL or
 * base64 in JSON); uploads run the web FormRequest and ShoppingImageStore (sniffing, re-encoding, size and pixel limits).
 * The web throttles uploads to 20 per minute per user; the API keeps its own counter of the same size (the budgets are separate).
 */
abstract class ShoppingImageHandler implements CapabilityHandler
{
    public const UPLOADS_PER_MINUTE = 20;

    protected function stream(?string $path, string $downloadName): ApiFile
    {
        abort_if($path === null || ! Storage::disk('local')->exists($path), 404);

        return new ApiFile('local', $path, 'image/jpeg', $downloadName);
    }

    protected function variant(array $input): string
    {
        return ($input['variant'] ?? 'full') === 'thumb' ? 'thumb' : 'full';
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  callable(string): void  $save  receives the uploaded bytes
     */
    protected function upload(User $user, array $input, string $routeParam, string $pattern, callable $save): void
    {
        $request = ShoppingForm::resolve(UploadShoppingImageRequest::class, $user, 'POST', $pattern, [$routeParam => (string) $input[$routeParam]], $input);

        $key = 'api-shopping-images:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, self::UPLOADS_PER_MINUTE)) {
            throw new ApiDenied('too_many_requests', ['Retry-After' => (string) RateLimiter::availableIn($key)]);
        }
        RateLimiter::hit($key, 60);

        $file = $request->file('image');
        $bytes = $file instanceof UploadedFile && $file->isValid() ? @file_get_contents((string) $file->getRealPath()) : false;
        if ($bytes === false) {
            throw new ApiDenied('validation_failed', [], ['image.image.err_type']);
        }

        try {
            $save($bytes);
        } catch (ImageRejected $e) {
            $message = match ($e->reason) {
                'too_large' => 'image.err_size',
                'too_many_pixels' => 'image.err_pixels',
                'busy' => 'image.err_write',
                default => 'image.err_type',
            };
            throw new ApiDenied($e->reason === 'busy' ? 'server_error' : 'validation_failed', [], $e->reason === 'busy' ? [] : ['image.'.$message]);
        } catch (WishImageWriteFailed) {
            throw new ApiDenied('server_error');
        }
    }
}
