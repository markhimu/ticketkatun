<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Models\Account;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `account:admin`, `account:user`, `account:customer` (comma list allowed). Every authenticated route
 * group names the account table(s) it serves, so a token from one portal never works on another.
 */
class EnsureAccountType
{
    public function handle(Request $request, Closure $next, string ...$types): Response
    {
        $account = $request->user();
        if (! $account instanceof Account || ! in_array($account->accountType(), $types, true)) {
            throw ApiException::forbidden('This page is not available for your account.');
        }

        return $next($request);
    }
}
