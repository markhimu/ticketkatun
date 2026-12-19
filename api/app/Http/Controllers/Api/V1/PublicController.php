<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\TokenException;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\City;
use App\Models\Event;
use App\Models\EventAnalytics;
use App\Models\EventSlugHistory;
use App\Models\Faq;
use App\Models\Organization;
use App\Models\Page;
use App\Models\Post;
use App\Models\Setting;
use App\Models\Venue;
use App\Models\VerifyView;
use App\Services\TicketPresenter;
use App\Services\TicketVerifier;
use App\Support\EventView;
use App\Support\Integrations;
use App\Support\Pepper;
use App\Support\TicketToken;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PublicController extends Controller
{
    /** @return Builder<Event> */
    private function eventQuery(): Builder
    {
        return Event::query()->publiclyListed()->with(['category', 'city', 'venue', 'ticketTypes']);
    }

    /** @param iterable<Event> $events */
    private function cards(iterable $events): array
    {
        return collect($events)->map(fn (Event $e) => EventView::card($e))->values()->all();
    }

    public function home(): JsonResponse
    {
        $upcoming = fn () => $this->eventQuery()->upcoming()->whereNotIn('status', ['cancelled', 'completed']);
        $featuredIds = (array) Setting::get('featured_event_ids', []);

        return response()->json([
            'this_week' => $this->cards($upcoming()->whereBetween('starts_at', [now()->subHours(6), now()->addDays(7)])->orderBy('starts_at')->limit(12)->get()),
            'featured' => $this->cards($upcoming()->where(fn ($q) => $q->where('is_featured', true)->orWhereIn('id', $featuredIds))->orderBy('starts_at')->limit(8)->get()),
            'upcoming' => $this->cards($upcoming()->orderBy('starts_at')->limit(12)->get()),
            'categories' => $this->categoryList(),
            'cities' => $this->cityList(),
            'guides' => Post::query()->whereNotNull('published_at')->where('published_at', '<=', now())->latest('published_at')->limit(3)
                ->get(['slug', 'title_bn', 'title_en', 'excerpt_bn', 'excerpt_en', 'cover', 'published_at']),
            'settings' => $this->publicSettings(),
        ]);
    }

    public function events(Request $request): JsonResponse
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'category' => ['nullable', 'string', 'max:80'], 'city' => ['nullable', 'string', 'max:80'],
            'venue' => ['nullable', 'string', 'max:120'], 'organizer' => ['nullable', 'string', 'max:120'],
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'upcoming' => ['nullable', 'boolean'], 'past' => ['nullable', 'boolean'],
            'page' => ['nullable', 'integer', 'min:1', 'max:500'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:48'],
        ]);
        $q = $this->eventQuery();
        if ($s = $request->input('q')) {
            // Bound parameter; LIKE wildcards in user input are escaped.
            $like = '%'.addcslashes($s, '%_\\').'%';
            $q->where(fn ($w) => $w->where('title_bn', 'like', $like)->orWhere('title_en', 'like', $like)
                ->orWhereHas('venue', fn ($v) => $v->where('name', 'like', $like))
                ->orWhereRaw('JSON_SEARCH(lineup, "one", ?) IS NOT NULL', [$like]));
        }
        if ($c = $request->input('category')) {
            $q->whereHas('category', fn ($w) => $w->where('slug', $c));
        }
        if ($c = $request->input('city')) {
            $q->whereHas('city', fn ($w) => $w->where('slug', $c));
        }
        if ($v = $request->input('venue')) {
            $q->whereHas('venue', fn ($w) => $w->where('slug', $v));
        }
        if ($o = $request->input('organizer')) {
            $q->whereHas('organization', fn ($w) => $w->where('slug', $o));
        }
        if ($request->date('from')) {
            $q->where('starts_at', '>=', $request->date('from'));
        }
        if ($request->date('to')) {
            $q->where('starts_at', '<=', $request->date('to')->endOfDay());
        }
        if ($request->boolean('past')) {
            $q->where('starts_at', '<', now())->orderByDesc('starts_at');
        } else {
            if ($request->boolean('upcoming', true)) {
                $q->upcoming();
            }
            $q->orderBy('starts_at');
        }
        $page = $q->paginate((int) $request->input('per_page', 24));

        return response()->json([
            'data' => $this->cards($page->getCollection()),
            'meta' => ['page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(), 'per_page' => $page->perPage()],
        ]);
    }

    public function event(string $slug): JsonResponse
    {
        $event = Event::query()->where('slug', $slug)->first();
        if (! $event) {
            $old = EventSlugHistory::query()->where('old_slug', $slug)->first();
            $target = $old ? Event::query()->find($old->event_id) : null;
            if ($target && $target->isPubliclyVisible()) {
                return response()->json(['redirect' => $target->slug], 301);
            }
            abort(404);
        }
        if (! $event->isPubliclyVisible()) {
            abort(404);
        }
        $related = $this->eventQuery()->upcoming()->where('id', '!=', $event->id)
            ->where(fn ($w) => $w->where('category_id', $event->category_id)->orWhere('city_id', $event->city_id))
            ->orderBy('starts_at')->limit(4)->get();

        return response()->json(['data' => EventView::detail($event), 'related' => $this->cards($related)]);
    }

    public function trackView(string $id): JsonResponse
    {
        if (Event::query()->whereKey($id)->exists()) {
            EventAnalytics::bump($id, 'views');
        }

        return response()->json(['ok' => true]);
    }

    public function ics(string $slug): Response
    {
        $event = Event::query()->publiclyListed()->with('venue.city')->where('slug', $slug)->firstOrFail();
        $fmt = fn ($d) => $d->copy()->utc()->format('Ymd\THis\Z');
        $esc = fn (string $s) => str_replace([',', ';', "\n"], ['\\,', '\;', '\\n'], $s);
        $end = $event->ends_at ?? $event->starts_at->copy()->addHours(3);
        $url = config('ticketkatun.frontend_url').'/events/'.$event->slug;
        $loc = $event->venue ? $event->venue->name.($event->venue->city ? ', '.$event->venue->city->name_en : '') : '';
        $body = implode("\r\n", [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//TicketKatun//Events//EN', 'CALSCALE:GREGORIAN',
            'BEGIN:VEVENT', 'UID:'.$event->id.'@ticketkatun.com', 'DTSTAMP:'.$fmt(now()),
            'DTSTART:'.$fmt($event->starts_at), 'DTEND:'.$fmt($end),
            'SUMMARY:'.$esc($event->title_en), 'LOCATION:'.$esc($loc), 'URL:'.$url,
            'DESCRIPTION:'.$esc($event->summary_en ?? $event->title_en).'\\n'.$url,
            'END:VEVENT', 'END:VCALENDAR', '',
        ]);

        return response($body, 200, ['Content-Type' => 'text/calendar; charset=utf-8', 'Content-Disposition' => 'attachment; filename="'.$event->slug.'.ics"']);
    }

    private function categoryList(): array
    {
        $counts = Event::query()->publiclyListed()->upcoming()->selectRaw('category_id, COUNT(*) c')->groupBy('category_id')->pluck('c', 'category_id');

        return Category::query()->where('is_active', true)->orderBy('sort')->get(['id', 'slug', 'name_bn', 'name_en', 'icon'])
            ->map(fn ($c) => $c->toArray() + ['upcoming_count' => (int) ($counts[$c->id] ?? 0)])->all();
    }

    private function cityList(): array
    {
        $counts = Event::query()->publiclyListed()->upcoming()->selectRaw('city_id, COUNT(*) c')->groupBy('city_id')->pluck('c', 'city_id');

        return City::query()->orderBy('sort')->get(['id', 'slug', 'name_bn', 'name_en'])
            ->map(fn ($c) => $c->toArray() + ['upcoming_count' => (int) ($counts[$c->id] ?? 0)])->all();
    }

    public function categories(): JsonResponse
    {
        return response()->json(['data' => $this->categoryList()]);
    }

    public function cities(): JsonResponse
    {
        return response()->json(['data' => $this->cityList()]);
    }

    public function category(string $slug): JsonResponse
    {
        $c = Category::query()->where('slug', $slug)->where('is_active', true)->firstOrFail();
        $cities = City::query()->whereIn('id', Event::query()->publiclyListed()->upcoming()->where('category_id', $c->id)->select('city_id'))->get(['slug', 'name_bn', 'name_en']);

        return response()->json(['data' => $c->only(['slug', 'name_bn', 'name_en', 'icon', 'intro_bn', 'intro_en', 'faq']) + ['cities' => $cities]]);
    }

    public function city(string $slug): JsonResponse
    {
        $c = City::query()->where('slug', $slug)->firstOrFail();
        $cats = Category::query()->whereIn('id', Event::query()->publiclyListed()->upcoming()->where('city_id', $c->id)->select('category_id'))->get(['slug', 'name_bn', 'name_en']);

        return response()->json(['data' => $c->only(['slug', 'name_bn', 'name_en', 'intro_bn', 'intro_en', 'faq']) + ['categories' => $cats]]);
    }

    public function venues(): JsonResponse
    {
        return response()->json(['data' => Venue::query()->with('city:id,slug,name_bn,name_en')->orderBy('name')->get(['id', 'slug', 'name', 'address', 'city_id', 'capacity'])]);
    }

    public function venue(string $slug): JsonResponse
    {
        $v = Venue::query()->with('city')->where('slug', $slug)->firstOrFail();
        $events = $this->eventQuery()->where('venue_id', $v->id)->upcoming()->orderBy('starts_at')->limit(24)->get();

        return response()->json(['data' => [
            'slug' => $v->slug, 'name' => $v->name, 'address' => $v->address, 'about' => $v->about, 'capacity' => $v->capacity,
            'lat' => $v->lat, 'lng' => $v->lng, 'map_url' => $v->map_url, 'images' => array_map([EventView::class, 'image'], $v->images ?? []),
            'city' => $v->city?->only(['slug', 'name_bn', 'name_en']),
        ], 'events' => $this->cards($events)]);
    }

    public function organizer(string $slug): JsonResponse
    {
        $o = Organization::query()->where('slug', $slug)->where('status', 'approved')->firstOrFail();
        $events = $this->eventQuery()->where('organization_id', $o->id)->orderByDesc('starts_at')->limit(24)->get();

        return response()->json(['data' => [
            'slug' => $o->slug, 'name' => $o->name, 'about' => $o->about, 'logo' => EventView::image($o->logo_path),
            'website' => $o->website, 'facebook_url' => $o->facebook_url, 'phone' => $o->phone,
        ], 'events' => $this->cards($events)]);
    }

    public function posts(Request $request): JsonResponse
    {
        $page = Post::query()->whereNotNull('published_at')->where('published_at', '<=', now())->latest('published_at')
            ->paginate(12, ['slug', 'title_bn', 'title_en', 'excerpt_bn', 'excerpt_en', 'cover', 'category', 'published_at']);

        return response()->json(['data' => $page->items(), 'meta' => ['page' => $page->currentPage(), 'last_page' => $page->lastPage()]]);
    }

    public function post(string $slug): JsonResponse
    {
        $p = Post::query()->where('slug', $slug)->whereNotNull('published_at')->where('published_at', '<=', now())->firstOrFail();

        return response()->json(['data' => $p]);
    }

    public function page(string $slug): JsonResponse
    {
        return response()->json(['data' => Page::query()->where('slug', $slug)->where('is_published', true)->firstOrFail()]);
    }

    public function faqs(): JsonResponse
    {
        return response()->json(['data' => Faq::query()->orderBy('group')->orderBy('sort')->get()]);
    }

    private function publicSettings(): array
    {
        $s = collect(Setting::publicValues())->only([
            'brand_name', 'contact_phone', 'contact_whatsapp', 'contact_email', 'contact_address', 'contact_hours',
            'facebook_url', 'instagram_url', 'linkedin_url', 'x_url', 'youtube_url', 'trade_license',
            'refund_guarantee_bn', 'refund_guarantee_en', 'maintenance_mode', 'block_ai_crawlers',
        ])->all();
        $google = Integrations::enabled('google_login_enabled') ? (string) config('ticketkatun.google.client_id') : '';

        return $s + [
            'logo' => EventView::image(Setting::get('logo_path')),
            'gateways' => Integrations::enabledGateways(),
            'auth' => [
                'google_client_id' => $google !== '' ? $google : null,
                'email_otp' => Integrations::enabled('email_otp_enabled'),
                'sms_otp' => Integrations::enabled('sms_otp_enabled'),
            ],
        ];
    }

    /** Instant search for the header (3+ characters). Small, cached, no N+1. */
    public function search(Request $request): JsonResponse
    {
        $request->validate(['q' => ['required', 'string', 'min:3', 'max:80']]);
        $q = trim(mb_strtolower((string) $request->input('q')));
        $result = Cache::remember('search:'.md5($q), 60, function () use ($q) {
            $like = '%'.addcslashes($q, '%_\\').'%';
            $prefix = addcslashes($q, '%_\\').'%';
            $events = Event::query()->publiclyListed()->upcoming()->whereNotIn('status', ['cancelled'])
                ->with(['category', 'city', 'venue', 'ticketTypes'])
                ->where(fn ($w) => $w->where('title_en', 'like', $like)->orWhere('title_bn', 'like', $like)
                    ->orWhereHas('venue', fn ($v) => $v->where('name', 'like', $like))
                    ->orWhereHas('organization', fn ($o) => $o->where('name', 'like', $like))
                    ->orWhereHas('category', fn ($c) => $c->where('name_en', 'like', $like)->orWhere('name_bn', 'like', $like))
                    ->orWhereHas('city', fn ($c) => $c->where('name_en', 'like', $like)->orWhere('name_bn', 'like', $like)))
                ->orderByRaw('CASE WHEN title_en LIKE ? OR title_bn LIKE ? THEN 0 ELSE 1 END', [$prefix, $prefix])
                ->orderBy('starts_at')->limit(8)->get();

            return [
                'events' => $this->cards($events),
                'categories' => Category::query()->where('is_active', true)->where(fn ($w) => $w->where('name_en', 'like', $like)->orWhere('name_bn', 'like', $like))->limit(4)->get(['slug', 'name_en', 'name_bn', 'icon']),
                'cities' => City::query()->where(fn ($w) => $w->where('name_en', 'like', $like)->orWhere('name_bn', 'like', $like))->limit(4)->get(['slug', 'name_en', 'name_bn']),
                'venues' => Venue::query()->where('name', 'like', $like)->limit(4)->get(['slug', 'name']),
                'organizers' => Organization::query()->where('status', 'approved')->where('name', 'like', $like)->limit(4)->get(['slug', 'name']),
            ];
        });

        return response()->json(['data' => $result]);
    }

    public function settings(): JsonResponse
    {
        return response()->json(['data' => $this->publicSettings()]);
    }

    /** Data for /sitemap.xml (§21.1). */
    public function sitemap(): JsonResponse
    {
        $events = Event::query()->publiclyListed()->where('starts_at', '>=', now()->subMonths(12))->get(['slug', 'updated_at', 'category_id', 'city_id']);
        $combos = Event::query()->publiclyListed()->upcoming()->join('cities', 'cities.id', '=', 'events.city_id')->join('categories', 'categories.id', '=', 'events.category_id')
            ->selectRaw('cities.slug city, categories.slug category, MAX(events.updated_at) lastmod')->groupBy('cities.slug', 'categories.slug')->get();

        return response()->json([
            'events' => $events->map(fn ($e) => ['slug' => $e->slug, 'lastmod' => $e->updated_at?->toIso8601String()]),
            'categories' => Category::query()->where('is_active', true)->get(['slug', 'updated_at']),
            'cities' => City::query()->get(['slug', 'updated_at']),
            'city_categories' => $combos,
            'venues' => Venue::query()->get(['slug', 'updated_at']),
            'organizers' => Organization::query()->where('status', 'approved')->get(['slug', 'updated_at']),
            'posts' => Post::query()->whereNotNull('published_at')->where('published_at', '<=', now())->get(['slug', 'updated_at']),
            'pages' => Page::query()->where('is_published', true)->get(['slug', 'updated_at']),
        ]);
    }

    /**
     * §11: public verify page data. Every failure is a generic 404 "not valid" (never which step failed).
     */
    public function verify(Request $request, string $token, TicketVerifier $verifier, TicketPresenter $presenter): JsonResponse
    {
        return $this->verifyWith($request, $token, TicketToken::FORMAT_ENTRY, $verifier, $presenter);
    }

    public function verifyV(Request $request, string $token, TicketVerifier $verifier, TicketPresenter $presenter): JsonResponse
    {
        return $this->verifyWith($request, $token, TicketToken::FORMAT_VERIFY, $verifier, $presenter);
    }

    private function verifyWith(Request $request, string $token, int $format, TicketVerifier $verifier, TicketPresenter $presenter): JsonResponse
    {
        try {
            $ticket = $verifier->resolve($token, $format);
        } catch (TokenException $e) {
            Log::notice('Invalid ticket token on verify page', ['reason' => $e->reason->value, 'ip_hash' => substr(Pepper::hash('ip:'.$request->ip()), 0, 16)]);

            return response()->json(['error' => ['code' => 'TICKET_INVALID', 'message' => 'This ticket is not valid.', 'details' => (object) []]], 404);
        }
        VerifyView::create([
            'ticket_id' => $ticket->id,
            'ip_hash' => Pepper::hash('ip:'.$request->ip()),
            'user_agent_hash' => hash('sha256', (string) $request->userAgent()),
        ]);

        return response()->json(['data' => $presenter->forPublic($ticket)]);
    }

    /** /llms.txt source data. */
    public function llms(): JsonResponse
    {
        return response()->json([
            'categories' => Category::query()->where('is_active', true)->orderBy('sort')->get(['slug', 'name_en', 'name_bn']),
            'cities' => City::query()->orderBy('sort')->get(['slug', 'name_en', 'name_bn']),
            'upcoming' => Event::query()->publiclyListed()->upcoming()->with(['city', 'venue', 'ticketTypes'])->orderBy('starts_at')->limit(50)->get()
                ->map(fn ($e) => ['slug' => $e->slug, 'title_en' => $e->title_en, 'starts_at' => $e->starts_at->toIso8601String(), 'city' => $e->city?->name_en, 'venue' => $e->venue?->name,
                    'from_price' => $e->ticketTypes->where('is_hidden', false)->min('price_paisa')]),
            'settings' => $this->publicSettings(),
            'counts' => ['events' => DB::table('events')->whereNull('deleted_at')->count()],
        ]);
    }
}
