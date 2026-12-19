<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Models\Admin;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\User;
use App\Support\OrgContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Organizer panel: decide which organization the request acts for. The client may *select*
 * one with X-Organization-Id, but only organizations where the user is an active owner/manager
 * are accepted, and the id then scopes every query (global scope).
 *
 * Platform super admins and support staff (with 2FA) may select ANY organization and then act
 * with owner rights; policies still apply and every write is audited under their own account.
 */
class ResolveOrganization
{
    public function __construct(private readonly OrgContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $account = $request->user();
        $wanted = (string) $request->headers->get('X-Organization-Id', '');
        $membership = null;
        $memberships = collect();

        if ($account instanceof Admin) {
            // Platform admins act for any organizer by naming it; they never have memberships of their own.
            if ($wanted === '') {
                throw new ApiException('ORGANIZATION_REQUIRED', 'Choose an organizer first.', 422);
            }
            if (! $account->hasTwoFactorEnabled()) {
                throw new ApiException('TWO_FACTOR_REQUIRED', 'Set up two-factor authentication to use the admin panel.', 403);
            }
            $allow = config('ticketkatun.admin_ip_allowlist');
            if ($allow && ! in_array($request->ip(), $allow, true)) {
                throw ApiException::forbidden('Admin access is not allowed from this network.');
            }
            $org = Organization::query()->find($wanted) ?? throw ApiException::notFound();
            $membership = new OrganizationMember(['organization_id' => $org->id, 'user_id' => $account->id, 'role' => 'owner', 'is_active' => true]);
            $request->attributes->set('admin_acting', true);
        } elseif ($account instanceof User) {
            $memberships = $account->memberships()->withoutGlobalScopes()->where('is_active', true)
                ->whereIn('role', ['owner', 'manager'])->get();
            $membership = $wanted !== '' ? $memberships->firstWhere('organization_id', $wanted) : $memberships->first();
        } else {
            throw ApiException::forbidden('This page is not available for your account.');
        }
        if (! $membership) {
            throw $memberships->isEmpty() && $wanted === ''
                ? new ApiException('NO_ORGANIZATION', 'You are not a manager of any organization.', 403)
                : ApiException::forbidden('You are not a member of this organization.');
        }
        $this->context->set($membership->organization_id);
        $request->attributes->set('membership', $membership);

        try {
            return $next($request);
        } finally {
            $this->context->set(null);
        }
    }
}
