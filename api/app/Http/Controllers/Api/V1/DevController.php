<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\SellerRange;
use App\Models\Ticket;
use App\Support\ManualCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * E2E test helper: returns serial + manual code of unsold printed tickets so browser tests can
 * use manual entry (CI has no camera). Only exists when E2E_HELPERS=true and never in production.
 */
class DevController extends Controller
{
    public static function enabled(): bool
    {
        return (bool) config('app.e2e_helpers') && ! app()->isProduction();
    }

    public function codes(Request $request): JsonResponse
    {
        abort_unless(self::enabled(), 404);
        $data = $request->validate(['event' => ['required', 'string', 'size:26'], 'type' => ['required', 'string', 'max:60'], 'n' => ['nullable', 'integer', 'min:1', 'max:10']]);
        $tickets = Ticket::query()->withoutGlobalScopes()->where('event_id', $data['event'])->where('channel', 'offline')->where('status', 'inactive')
            ->whereHas('ticketType', fn ($q) => $q->where('name_en', $data['type']))
            ->whereNotIn('serial', SellerRange::query()->where('event_id', $data['event'])->get()->flatMap(fn ($r) => range($r->serial_from, $r->serial_to)))
            ->orderBy('serial')->limit($data['n'] ?? 2)->get();

        return response()->json(['data' => $tickets->map(fn ($t) => ['serial' => $t->serial, 'code' => ManualCode::format(ManualCode::for($t->id, $t->token_version))])]);
    }
}
