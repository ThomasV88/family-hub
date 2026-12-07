<?php

namespace App\Api\Capabilities\Finance;

use App\Api\ApiDenied;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route;
use Illuminate\Validation\ValidationException;

/**
 * Runs one of the web finance FormRequests for an API call, so every rule, the hidden-equals-unknown resolution of
 * accounts, budgets, transactions and recurring items and the cross-field checks are the web's own, not a copy.
 * The request is built in memory (no session, no redirect), bound to a throwaway route that carries the route parameters.
 */
final class FinanceForm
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

        // Uploaded files travel in the file bag of the request, not in its parameters (multipart import).
        $files = array_filter($input, fn ($v) => $v instanceof UploadedFile);
        $input = array_diff_key($input, $files);

        $request = $class::create('/'.$path, $method, $input, [], $files);
        $request->setUserResolver(fn () => $user);
        $route = new Route([$method], $pattern, fn () => null);
        $route->bind($request);
        $request->setRouteResolver(fn () => $route);
        $request->setContainer(app())->setRedirector(app('redirect'));

        try {
            $request->validateResolved();
        } catch (ValidationException $e) {
            throw new ApiDenied('validation_failed', [], self::keys($e));
        }

        return $request;
    }

    /** Field plus message key (for example "amount.error.amount"); anything that is not a plain key becomes "invalid". @return list<string> */
    private static function keys(ValidationException $e): array
    {
        $keys = [];
        foreach ($e->errors() as $field => $messages) {
            foreach ($messages as $message) {
                $keys[] = $field.'.'.(preg_match('/^[a-z_]+(\.[a-z_]+)+$/', (string) $message) === 1 ? preg_replace('/^finance\./', '', (string) $message) : 'invalid');
            }
        }

        return array_values(array_unique($keys));
    }
}
