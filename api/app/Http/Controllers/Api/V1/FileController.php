<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\Admin;
use App\Models\Event;
use App\Models\Organization;
use App\Models\Ticket;
use App\Models\TicketBatch;
use App\Models\User;
use App\Services\TicketPdfRenderer;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Signed, expiring (15 min) downloads. The signature binds the URL to the user it was issued
 * to; that user's permission is checked again at download time, and every download is audited.
 */
class FileController extends Controller
{
    /** The signed URL names the account it was issued to: an organizer-side user or an admin. */
    private function actAs(string $userId): Account
    {
        $user = User::query()->find($userId) ?? Admin::query()->findOrFail($userId);
        Auth::setUser($user);

        return $user;
    }

    public function batch(string $batch, string $user): BinaryFileResponse
    {
        $u = $this->actAs($user);
        $b = TicketBatch::query()->findOrFail($batch);
        $event = Event::query()->withoutGlobalScopes()->findOrFail($b->event_id);
        abort_unless(Gate::forUser($u)->allows('downloadPdf', $event), 403);
        abort_unless($b->zip_path && Storage::disk('local')->exists($b->zip_path), 404);

        TicketBatch::query()->whereKey($b->id)->update(['downloaded_count' => $b->downloaded_count + 1, 'last_downloaded_at' => now()]);
        Audit::record('batch.download', $b, null, ['serial_from' => $b->serial_from, 'serial_to' => $b->serial_to, 'count' => $b->count], $event->organization_id);

        return response()->download(Storage::disk('local')->path($b->zip_path), 'ticketkatun-'.$event->slug.'-batch-'.$b->id.'.zip', ['Cache-Control' => 'no-store']);
    }

    public function singleTicket(string $ticket, string $user, TicketPdfRenderer $renderer): Response
    {
        $u = $this->actAs($user);
        $t = Ticket::query()->withoutGlobalScopes()->with('ticketType')->findOrFail($ticket);
        $event = Event::query()->withoutGlobalScopes()->findOrFail($t->event_id);
        abort_unless(Gate::forUser($u)->allows('downloadPdf', $event), 403);
        Audit::record('ticket.pdf_download', $t, null, ['serial' => $t->serial, 'token_version' => $t->token_version], $event->organization_id);
        $batch = new TicketBatch(['event_id' => $event->id, 'layout' => '1_per_a4']);
        $batch->id = 0;

        return response($renderer->renderBatchChunk($batch, collect([$t])), 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="ticket-'.$t->serial.'.pdf"', 'Cache-Control' => 'no-store',
        ]);
    }

    /** Several tickets of one event in one PDF (ticket board selection). The id list is covered by the signature. */
    public function ticketSet(Request $request, string $event, string $user, TicketPdfRenderer $renderer): Response
    {
        $u = $this->actAs($user);
        $e = Event::query()->withoutGlobalScopes()->findOrFail($event);
        abort_unless(Gate::forUser($u)->allows('downloadPdf', $e), 403);
        $ids = array_slice(array_filter(explode(',', (string) $request->query('ids'))), 0, 100);
        $tickets = Ticket::query()->withoutGlobalScopes()->with('ticketType')->where('event_id', $e->id)->whereIn('id', $ids)
            ->whereIn('status', ['inactive', 'active'])->orderBy('serial')->get();
        abort_if($tickets->isEmpty(), 404);
        Audit::record('ticket.pdf_download', $e, null, ['count' => $tickets->count(), 'serials' => $tickets->pluck('serial')->take(20)->all()], $e->organization_id);
        $batch = new TicketBatch(['event_id' => $e->id, 'layout' => (string) ($e->setting('print_layout') ?: '2_per_a4')]);
        $batch->id = 0;

        return response($renderer->renderBatchChunk($batch, $tickets), 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="tickets-'.$tickets->first()->serial.'.pdf"', 'Cache-Control' => 'no-store',
        ]);
    }

    public function document(string $organization): BinaryFileResponse
    {
        $org = Organization::query()->findOrFail($organization);
        abort_unless($org->trade_license_path && Storage::disk('local')->exists($org->trade_license_path), 404);

        return response()->download(Storage::disk('local')->path($org->trade_license_path), 'trade-license-'.$org->slug.'.'.pathinfo($org->trade_license_path, PATHINFO_EXTENSION), ['Cache-Control' => 'no-store']);
    }
}
