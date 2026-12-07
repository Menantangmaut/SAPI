<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasswordIsChanged
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null
            && $user->role === 'pegawai'
            && $user->must_change_password
            && ! $request->routeIs('employee.password.edit', 'employee.password.update', 'logout')) {
            return redirect()->route('employee.password.edit');
        }

        return $next($request);
    }
}
