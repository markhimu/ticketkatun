<?php

namespace App\Policies;

use App\Enums\OrgRole;
use App\Models\Account;
use App\Models\Admin;
use App\Models\Event;
use App\Models\User;

/**
 * Permission matrix §5 for event-level actions. Platform admins (super admin and manager) may do
 * everything an organizer owner may; customers nothing.
 */
class EventPolicy
{
    private function role(Account $user, Event $event): ?OrgRole
    {
        return $user instanceof User ? $user->membershipFor($event->organization_id)?->role : null;
    }

    private function isMgmt(Account $user, Event $event): bool
    {
        return $user instanceof Admin || (bool) $this->role($user, $event)?->isManagement();
    }

    private function isOwner(Account $user, Event $event): bool
    {
        return $user instanceof Admin || $this->role($user, $event) === OrgRole::Owner;
    }

    public function view(Account $user, Event $event): bool
    {
        return $this->isMgmt($user, $event);
    }

    public function update(Account $user, Event $event): bool
    {
        return $this->isMgmt($user, $event);
    }

    public function generateTickets(Account $user, Event $event): bool
    {
        return $this->isMgmt($user, $event);
    }

    public function downloadPdf(Account $user, Event $event): bool
    {
        if ($this->isOwner($user, $event)) {
            return true;
        }

        return $this->role($user, $event) === OrgRole::Manager && $event->setting('allow_manager_pdf_download');
    }

    public function bulkStatus(Account $user, Event $event): bool
    {
        return $this->isMgmt($user, $event);
    }

    /** Issue, activate, suspend, watch single tickets (ticket board). */
    public function manageTickets(Account $user, Event $event): bool
    {
        return $this->isMgmt($user, $event);
    }

    public function manageStaff(Account $user, Event $event): bool
    {
        return $this->isMgmt($user, $event);
    }

    public function manageDevices(Account $user, Event $event): bool
    {
        return $this->isMgmt($user, $event);
    }

    public function overrideCheckin(Account $user, Event $event): bool
    {
        return $this->isOwner($user, $event);
    }

    public function reports(Account $user, Event $event): bool
    {
        return $this->isMgmt($user, $event);
    }

    public function exportFullPhones(Account $user, Event $event): bool
    {
        return $this->isOwner($user, $event);
    }

    public function requestRefund(Account $user, Event $event): bool
    {
        return $this->isOwner($user, $event);
    }

    public function approve(Account $user, Event $event): bool
    {
        return $user instanceof Admin;
    }
}
