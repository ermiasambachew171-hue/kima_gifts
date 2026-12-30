<?php

namespace App\Http\Middleware;

use App\Services\RecaptchaVerifier;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyRecaptcha
{
    public function handle(Request $request, Closure $next, string $action): Response
    {
        app(RecaptchaVerifier::class)->verify($request, $action);

        return $next($request);
    }
}
