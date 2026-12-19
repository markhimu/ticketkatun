<?php

namespace App\Support;

/**
 * The organization the current organizer-panel request acts for. Set only by the
 * ResolveOrganization middleware after membership is verified; never from raw client input.
 */
final class OrgContext
{
    private ?string $organizationId = null;

    public function set(?string $organizationId): void
    {
        $this->organizationId = $organizationId;
    }

    public function id(): ?string
    {
        return $this->organizationId;
    }
}
