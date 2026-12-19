<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\GateApproveRequest;
use App\Http\Requests\GateScanRequest;
use App\Models\Event;
use App\Models\Gate;
use App\Models\ScanLog;
use App\Models\Ticket;
use App\Services\CheckinService;
use App\Services\StaffAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GateController extends Controller
{
    public function __construct(private readonly CheckinService $checkin, private readonly StaffAccess $access) {}

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        $assigned = $this->access->assignedEvents($user);
        $mode = $request->user()->currentAccessToken()->can('scan:check') ? 'gate' : 'sell';

        return response()->json([
            'user' => ['id' => $user->id, 'name' => $user->name],
            'mode' => $mode,
            'events' => collect($assigned)->filter(fn ($a) => $mode === 'gate' ? $a['can_scan'] : $a['can_sell'])->map(function ($a) {
                $e = $a['event'];
                $gates = Gate::query()->where('event_id', $e->id)->where('is_active', true)
                    ->when($a['gate_ids'] !== null, fn ($q) => $q->whereIn('id', $a['gate_ids']))->get(['id', 'name', 'allowed_ticket_type_ids']);

                return [
                    'id' => $e->id, 'title_bn' => $e->title_bn, 'title_en' => $e->title_en, 'starts_at' => $e->starts_at->toIso8601String(),
                    'require_approve_tap' => (bool) $e->setting('require_approve_tap'),
                    'gates' => $gates,
                ];
            })->values(),
        ]);
    }

    private function gate(int $id): Gate
    {
        $gate = Gate::query()->with('event')->find($id);
        if (! $gate) {
            throw ApiException::notFound('Gate not found.');
        }

        return $gate;
    }

    public function scan(GateScanRequest $request): JsonResponse
    {
        $gate = $this->gate((int) $request->input('gate_id'));

        return response()->json($this->checkin->scan(
            $request->user(), $request->attributes->get('device'), $gate,
            $request->filled('token') ? (string) $request->input('token') : null,
            $request->filled('token') ? null : (int) $request->input('serial'),
            $request->filled('token') ? null : (string) $request->input('manual_code'),
            $request->ip(),
        ));
    }

    /** Staff typed the 5 hidden phone digits the guest told them: does it match the ticket? */
    public function phoneCheck(Request $request): JsonResponse
    {
        $data = $request->validate(['phone_check' => ['required', 'string', 'max:1000'], 'digits' => ['required', 'digits:5']]);

        return response()->json(['match' => $this->checkin->checkHiddenDigits($request->user(), $request->attributes->get('device'), $data['phone_check'], $data['digits'])]);
    }

    public function approve(GateApproveRequest $request): JsonResponse
    {
        return response()->json($this->checkin->approve($request->user(), $request->attributes->get('device'), $request->input('scan_session_id'), $request->ip()));
    }

    public function stats(Request $request, string $eventId): JsonResponse
    {
        $event = Event::query()->findOrFail($eventId);
        $member = $this->access->member($request->user(), $event);
        if (! $member) {
            throw ApiException::forbidden();
        }
        $entered = Ticket::query()->where('event_id', $event->id)->where('status', 'used')->count();
        $total = Ticket::query()->where('event_id', $event->id)->whereIn('status', ['active', 'used'])->count();
        $mine = ScanLog::query()->where('event_id', $event->id)->where('user_id', $request->user()->id)->where('result', 'approved')->count();

        return response()->json(['entered' => $entered, 'total' => $total, 'my_approved' => $mine]);
    }
}
