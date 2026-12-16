<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureApiUserIsActive
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && ! $user->is_active) {
            return response()->json([
                'message' => 'Sua conta está desativada. Entre em contato com a administração.',
                'code' => 'account_inactive',
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
