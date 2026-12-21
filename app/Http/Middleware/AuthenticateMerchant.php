<?php

namespace App\Http\Middleware;

use App\Models\Merchant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateMerchant
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = (string) ($request->bearerToken() ?: $request->query('token', ''));

        if ($token === '') {
            return $this->unauthorized($request, 'Missing merchant API token.');
        }

        $merchant = Merchant::query()
            ->where('api_token_hash', Merchant::hashToken($token))
            ->first();

        if ($merchant === null) {
            return $this->unauthorized($request, 'Invalid merchant API token.');
        }

        $routeMerchant = $request->route('merchant');
        if ($routeMerchant instanceof Merchant && $routeMerchant->id !== $merchant->id) {
            return $this->unauthorized($request, 'Token does not belong to this merchant.', 403);
        }

        $request->attributes->set('merchant', $merchant);

        return $next($request);
    }

    private function unauthorized(Request $request, string $message, int $status = 401): Response
    {
        if ($request->expectsJson() || $request->wantsJson()) {
            return response()->json(['message' => $message], $status);
        }

        return response($message, $status);
    }
}
