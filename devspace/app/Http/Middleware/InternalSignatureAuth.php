<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class InternalSignatureAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) config('devspace.internal.secret');
        $signature = (string) $request->header('X-DevSpace-Signature', '');
        $timestamp = (string) $request->header('X-DevSpace-Timestamp', '');

        if ($secret === '' || $signature === '' || ! ctype_digit($timestamp)) {
            return response()->json(['message' => 'Unauthorized.'], 401);
        }

        if (abs(now()->getTimestamp() - (int) $timestamp) > 300) {
            return response()->json(['message' => 'Signature expired.'], 401);
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$request->getContent(), $secret);

        if (! hash_equals($expected, $signature)) {
            return response()->json(['message' => 'Invalid signature.'], 401);
        }

        return $next($request);
    }
}
