<?php

namespace App\Api\Capabilities\Shopping;

use App\Api\ApiDenied;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route;
use Illuminate\Validation\ValidationException;

/**
 * Runs one of the web shopping FormRequests for an API call, so the web's rules, normalisation and message keys apply
 * unchanged. The request is built in memory (no session, no redirect) and bound to a throwaway route that carries the
 * route parameters. Uploaded files are handed over as files, the rest as input.
 */
final class ShoppingForm
{
    /**
     * @template T of FormRequest
     *
     * @param  class-string<T>  $class
     * @param  array<string, string>  $routeParams  name => value of the web route parameters
     * @param  array<string, mixed>  $input
     * @return T
     */
    public static function resolve(string $class, User $user, string $method, string $pattern, array $routeParams, array $input): FormRequest
    {
        $path = $pattern;
        foreach ($routeParams as $name => $value) {
            $path = str_replace('{'.$name.'}', $value, $path);
            unset($input[$name]);
        }
        $files = [];
        foreach ($input as $key => $value) {
            if ($value instanceof UploadedFile) {
                $files[$key] = $value;
                unset($input[$key]);
            }
        }

        $request = $class::create('/'.$path, $method, $input, [], $files);
        $request->setUserResolver(fn () => $user);
        $route = new Route([$method], $pattern, fn () => null);
        $route->bind($request);
        foreach ($routeParams as $name => $value) {
            $route->setParameter($name, $value);
        }
        $request->setRouteResolver(fn () => $route);
        $request->setContainer(app())->setRedirector(app('redirect'));

        try {
            $request->validateResolved();
        } catch (AuthorizationException) {
            throw new ApiDenied('not_found');
        } catch (ValidationException $e) {
            throw new ApiDenied('validation_failed', [], self::errorKeys($e->errors()));
        }

        return $request;
    }

    /**
     * Field plus message key ("image.image.err_type"); anything that is not a plain key becomes "invalid".
     *
     * @param  array<string, list<string>>  $errors  field => messages
     * @return list<string>
     */
    public static function errorKeys(array $errors): array
    {
        $keys = [];
        foreach ($errors as $field => $messages) {
            foreach ((array) $messages as $message) {
                $keys[] = $field.'.'.(preg_match('/^[a-z_]+(\.[a-z_]+)+$/', (string) $message) === 1 ? preg_replace('/^shopping\./', '', (string) $message) : 'invalid');
            }
        }

        return array_values(array_unique($keys));
    }
}
