<?php

namespace App\Api\Capabilities\Health;

use App\Api\ApiDenied;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Routing\Route;
use Illuminate\Validation\ValidationException;

/**
 * Runs one of the web health FormRequests for an API call, so every rule and the person lookup are the web's own. The
 * request is built in memory (no session, no redirect) and bound to a throwaway route that carries the route parameters.
 * A person the holder may not see or change answers 404 (the web answers 403), identical to an unknown id.
 */
final class HealthForm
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

        $request = $class::create('/'.$path, $method, $input);
        $request->setUserResolver(fn () => $user);
        $route = new Route([$method], $pattern, fn () => null);
        $route->bind($request);
        $request->setRouteResolver(fn () => $route);
        $request->setContainer(app())->setRedirector(app('redirect'));

        try {
            $request->validateResolved();
        } catch (AuthorizationException) {
            throw new ApiDenied('not_found');
        } catch (ValidationException $e) {
            throw new ApiDenied('validation_failed', [], self::keys($e));
        }

        return $request;
    }

    /** Field plus message key (for example "visited_on.visit.err_date"); anything that is not a plain key becomes "invalid". @return list<string> */
    private static function keys(ValidationException $e): array
    {
        return self::errorKeys($e->errors());
    }

    /**
     * @param  array<string, list<string>>  $errors  field => messages
     * @return list<string>
     */
    public static function errorKeys(array $errors): array
    {
        $keys = [];
        foreach ($errors as $field => $messages) {
            foreach ((array) $messages as $message) {
                $keys[] = $field.'.'.(preg_match('/^[a-z_]+(\.[a-z_]+)+$/', (string) $message) === 1 ? preg_replace('/^health\./', '', (string) $message) : 'invalid');
            }
        }

        return array_values(array_unique($keys));
    }
}
