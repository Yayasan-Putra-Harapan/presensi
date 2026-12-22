<?php

namespace App\Http\Middleware;

use App\Enums\Role;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pemakaian di route: ->middleware('role:admin,pengelola')
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        $diizinkan = array_map(fn (string $role) => Role::from($role), $roles);

        abort_unless($user !== null && $user->punyaRole(...$diizinkan), 403, 'Anda tidak memiliki akses ke halaman ini.');

        return $next($request);
    }
}
