<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Exige ao menos uma das abilities informadas (separadas por `|` ou vírgula) via Gate.
 */
class EnsureApiAbility
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$abilities): Response
    {
        $user = $request->user();
        $required = [];

        foreach ($abilities as $group) {
            foreach (explode('|', $group) as $item) {
                $trimmed = trim($item);
                if ($trimmed !== '') {
                    $required[] = $trimmed;
                }
            }
        }

        if (! $user instanceof User || $required === [] || ! Gate::forUser($user)->any($required)) {
            return response()->json([
                'message' => 'Você não tem permissão para acessar este recurso.',
                'code' => 'forbidden',
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
