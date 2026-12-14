<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerificarTokenModulo
{
    public function handle(Request $request, Closure $next, string $modulo): Response
    {
        $tokenSecreto = config("services.silogtran.tokens.{$modulo}");

        if (!$tokenSecreto || $request->query('token') !== $tokenSecreto) {
            return response()->json(['error' => 'Acceso denegado'], 401);
        }

        return $next($request);
    }
}