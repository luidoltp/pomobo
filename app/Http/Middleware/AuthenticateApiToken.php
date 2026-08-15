<?php

namespace App\Http\Middleware;

use App\Services\ApiTokenService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateApiToken
{
    public function __construct(private readonly ApiTokenService $tokens) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $token = $this->tokens->authenticate($request->bearerToken());
        if ($token === null) {
            return new JsonResponse(['error' => ['code' => 'unauthenticated', 'message' => 'Invalid bearer token.']], 401);
        }
        $request->attributes->set('api_token', $token);

        return $next($request);
    }
}
