<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ActivateRequest;
use App\Http\Requests\SellerLookupRequest;
use App\Models\Ticket;
use App\Services\ActivationService;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SellerController extends Controller
{
    public function __construct(private readonly ActivationService $activation) {}

    public function scan(SellerLookupRequest $request): JsonResponse
    {
        return response()->json($this->activation->lookup(
            $request->user(), $request->attributes->get('device'),
            $request->filled('token') ? (string) $request->input('token') : null,
            $request->input('event_id'), $request->filled('serial') ? (int) $request->input('serial') : null,
            $request->input('manual_code'), $request->ip(),
        ));
    }

    public function activate(ActivateRequest $request): JsonResponse
    {
        return response()->json($this->activation->activate(
            $request->user(), $request->attributes->get('device'), $request->input('ticket_id'),
            $request->only(['buyer_phone', 'buyer_name', 'sale_method', 'amount_paisa']), $request->ip(),
        ));
    }

    public function mySales(Request $request): JsonResponse
    {
        $request->validate(['event_id' => ['nullable', 'string', 'size:26']]);
        $q = Ticket::query()->where('sold_by_user_id', $request->user()->id)->where('channel', 'offline')
            ->when($request->input('event_id'), fn ($w, $id) => $w->where('event_id', $id));
        $byMethod = (clone $q)->whereIn('status', ['active', 'used'])->selectRaw('sale_method, COUNT(*) c, SUM(sale_amount_paisa) s')->groupBy('sale_method')->get()
            ->map(fn ($r) => ['method' => $r->sale_method, 'count' => (int) $r->getAttribute('c'), 'amount' => Money::present((int) $r->getAttribute('s'))]);
        $recent = (clone $q)->with('ticketType')->latest('sold_at')->limit(50)->get()->map(fn ($t) => [
            'serial' => $t->serial, 'ticket_type' => $t->ticketType->name_en, 'status' => $t->status->value,
            'sold_at' => $t->sold_at?->toIso8601String(), 'method' => $t->sale_method, 'amount' => Money::present((int) $t->sale_amount_paisa),
            'buyer_phone_masked' => $t->holder_phone_masked,
        ]);

        return response()->json([
            'count' => (int) $byMethod->sum(fn (array $r): int => $r['count']),
            'amount' => Money::present((int) $byMethod->sum(fn (array $r): int => $r['amount']['paisa'])),
            'by_method' => $byMethod->values(),
            'recent' => $recent,
        ]);
    }
}
