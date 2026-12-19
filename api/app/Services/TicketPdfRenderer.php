<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Order;
use App\Models\Setting;
use App\Models\Ticket;
use App\Models\TicketBatch;
use App\Support\Mask;
use App\Support\Money;
use App\Support\Phone;
use App\Support\TicketToken;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\HTMLParserMode;
use Mpdf\Mpdf;

/**
 * Printable tickets with mPDF + OTL so Bangla conjuncts shape correctly (spec §9.3, §9.4).
 */
final class TicketPdfRenderer
{
    public function __construct(
        private readonly TicketToken $tokens,
        private readonly QrRenderer $qr,
        private readonly TicketPresenter $presenter,
    ) {}

    public function mpdf(): Mpdf
    {
        $tmp = storage_path('app/mpdf');
        if (! is_dir($tmp)) {
            mkdir($tmp, 0775, true);
        }
        $fontDirs = (new ConfigVariables)->getDefaults()['fontDir'];
        $fontData = (new FontVariables)->getDefaults()['fontdata'];

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'orientation' => 'P',
            'margin_left' => 5, 'margin_right' => 5, 'margin_top' => 5, 'margin_bottom' => 5,
            'margin_header' => 0, 'margin_footer' => 0,
            'tempDir' => $tmp,
            'fontDir' => array_merge($fontDirs, [resource_path('fonts')]),
            'fontdata' => $fontData + [
                'hindsiliguri' => ['R' => 'HindSiliguri-Regular.ttf', 'B' => 'HindSiliguri-Bold.ttf', 'useOTL' => 0xFF],
                'notosans' => ['R' => 'NotoSans-Regular.ttf', 'B' => 'NotoSans-Bold.ttf'],
            ],
            'default_font' => 'notosans',
            'autoScriptToLang' => false,
            'autoLangToFont' => false,
        ]);
        $mpdf->SetCreator('TicketKatun');
        $mpdf->SetDisplayMode('fullpage');

        return $mpdf;
    }

    /** One PDF for a chunk of offline tickets. */
    public function renderBatchChunk(TicketBatch $batch, Collection $tickets): string
    {
        $event = Event::query()->withoutGlobalScopes()->with(['venue.city', 'organization'])->findOrFail($batch->event_id);
        $perPage = (int) substr($batch->layout, 0, 1);
        $total = $this->presenter->totalFor($event->id);

        $mpdf = $this->mpdf();
        $mpdf->WriteHTML($this->css($event), HTMLParserMode::HEADER_CSS);
        $footer = 'Batch #'.$batch->id.' • Generated '.now('Asia/Dhaka')->format('j M Y').' for '.$event->organization->name;
        $gap = 4.0; // mm between slots, the dashed cut line runs through the middle
        $slot = (287 - ($perPage - 1) * $gap) / $perPage;
        foreach ($tickets->values()->chunk($perPage) as $p => $pageTickets) {
            if ($p > 0) {
                $mpdf->AddPage();
            }
            $html = '';
            foreach ($pageTickets->values() as $i => $ticket) {
                $top = 5 + $i * ($slot + $gap);
                $html .= '<div style="position:absolute; left:5mm; top:'.round($top, 2).'mm; width:200mm; height:'.round($slot, 2).'mm; border:0.4mm solid #222;">'
                    .$this->ticketBlock($event, $ticket, $total, $slot - 1, $perPage, false, footer: $footer).'</div>';
                if ($i < $perPage - 1) {
                    $cut = $top + $slot + $gap / 2;
                    $html .= '<div style="position:absolute; left:0; top:'.round($cut, 2).'mm; width:210mm; height:0; border-top:0.3mm dashed #888;"></div>'
                        .'<div style="position:absolute; left:3mm; top:'.round($cut - 2.2, 2).'mm; font-size:6pt; color:#888;">✂</div>';
                }
            }
            $mpdf->WriteHTML($html, HTMLParserMode::HTML_BODY);
        }

        return $mpdf->Output('', 'S');
    }

    /** Buyer PDF: one ticket per A4 page (§9.4). */
    public function renderOrder(Order $order): string
    {
        $tickets = Ticket::query()->withoutGlobalScopes()->where('order_id', $order->id)->whereIn('status', ['active', 'used'])->with('ticketType')->orderBy('serial')->get();

        return $this->renderETickets($order, $tickets);
    }

    /**
     * E-tickets (one per A4 page) for an order's tickets.
     *
     * @param  Collection<int, Ticket>  $tickets
     */
    public function renderETickets(Order $order, Collection $tickets): string
    {
        $event = Event::query()->withoutGlobalScopes()->with(['venue.city', 'organization'])->findOrFail($order->event_id);
        $total = $this->presenter->totalFor($event->id);

        $mpdf = $this->mpdf();
        $mpdf->SetTitle('TicketKatun e-ticket '.$order->code);
        $mpdf->WriteHTML($this->css($event), HTMLParserMode::HEADER_CSS);
        foreach ($tickets->values() as $i => $ticket) {
            if ($i > 0) {
                $mpdf->AddPage();
            }
            $holder = ['name' => $order->buyer_name, 'phone' => $order->buyer_phone_masked, 'email' => Mask::email($order->buyer_email), 'order' => $order->code];
            $mpdf->WriteHTML('<div style="margin: 8mm 10mm 0 10mm;">'.$this->ticketBlock($event, $ticket, $total, 0, 1, true,
                footer: 'Order '.$order->code.' • Issued to '.$order->buyer_name, holder: $holder).'</div>', HTMLParserMode::HTML_BODY);
        }

        return $mpdf->Output('', 'S');
    }

    private function css(Event $event): string
    {
        // Brand colours from the logo pack: Ink Black #141414, Katun Red (text-safe shade #D02A14).
        $accent = $event->setting('accent_color') ?: '#D02A14';

        return <<<CSS
            body { font-family: notosans; font-size: 9pt; color: #1A1A1A; }
            .bn { font-family: hindsiliguri; }
            .t { width: 100%; border-collapse: collapse; }
            .band { background-color: #141414; color: #ffffff; }
            .wordmark { font-weight: bold; font-size: 15pt; color: #ffffff; }
            .wordmark-accent { color: {$accent}; }
            .orgname { font-weight: bold; font-size: 10pt; color: #ffffff; }
            .title-en { font-weight: bold; font-size: 17pt; color: #141414; }
            .title-bn { font-family: hindsiliguri; font-weight: bold; font-size: 12pt; color: #444444; }
            .label { color: #6B7280; font-size: 6.8pt; text-transform: uppercase; letter-spacing: 0.6pt; }
            .value { font-weight: bold; font-size: 10.5pt; color: #1A1A1A; }
            .muted { color: #6B7280; font-size: 7.5pt; }
            .serial { font-weight: bold; font-size: 15pt; color: #141414; }
            .type { font-weight: bold; font-size: 11pt; color: {$accent}; }
            .code { font-family: dejavusansmono; font-weight: bold; font-size: 12pt; letter-spacing: 1.5pt; color: #141414; }
            .rules { font-size: 7.4pt; color: #374151; line-height: 1.35; }
            .rules-title { font-weight: bold; font-size: 8.5pt; color: #141414; }
            .box { background-color: #F7F6F4; border: 0.25mm solid #E7E5E2; }
            .pill { background-color: {$accent}; color: #ffffff; font-weight: bold; font-size: 7.5pt; }
            CSS;
    }

    /** Converts a public-disk image (WebP/PNG/JPEG) to a cached PNG path mPDF can embed, or null. */
    public function logoPath(?string $publicPath): ?string
    {
        if (! $publicPath || str_starts_with($publicPath, 'http')) {
            return null;
        }
        $disk = Storage::disk('public');
        if (! $disk->exists($publicPath)) {
            return null;
        }
        $src = $disk->path($publicPath);
        $out = storage_path('app/mpdf/logos/'.md5($publicPath.'|'.filemtime($src)).'.png');
        if (is_file($out)) {
            return $out;
        }
        $img = @imagecreatefromstring((string) file_get_contents($src));
        if (! $img) {
            return null;
        }
        @mkdir(dirname($out), 0775, true);
        imagealphablending($img, false);
        imagesavealpha($img, true);
        imagepng($img, $out, 6);
        imagedestroy($img);

        return $out;
    }

    private function platformLogo(float $heightMm): string
    {
        $path = $this->logoPath(Setting::get('logo_path'));
        if ($path) {
            return '<img src="'.e($path).'" style="height:'.$heightMm.'mm;" />';
        }

        // Official reverse logo (white "ticket", red "katun") on the dark band.
        return '<img src="'.e(resource_path('brand/logo-reverse.svg')).'" style="height:'.$heightMm.'mm;" />';
    }

    private function organizerLogo(Event $event, float $heightMm): string
    {
        $path = $this->logoPath($event->organization->logo_path);

        return $path
            ? '<img src="'.e($path).'" style="height:'.$heightMm.'mm;" />'
            : '<span class="orgname">'.e($event->organization->name).'</span>';
    }

    /**
     * @param  float  $heightMm  0 = natural height (e-ticket page)
     * @param  array{name?: ?string, phone?: ?string, order?: ?string}|null  $holder
     */
    private function ticketBlock(Event $event, Ticket $ticket, int $total, float $heightMm, int $perPage, bool $cutLine, string $footer, ?array $holder = null): string
    {
        $dual = $event->setting('qr_mode') === 'dual';
        $entryToken = $this->tokens->issue($ticket);
        $entryUrl = config('ticketkatun.public_base_url').'/t/'.$entryToken;
        $eticket = $heightMm <= 0;
        $qrSize = $eticket ? 62 : match ($perPage) {
            1 => 66, 2 => 52, 3 => 40, default => 32
        }; // never below 30 mm
        $compact = $perPage >= 3;
        $logoH = $compact ? 6 : 8.5;

        if ($dual) {
            $verifyUrl = $this->tokens->verifyUrl($ticket);
            $small = max(30, $qrSize - 10);
            $qrHtml = '<table class="t"><tr>'
                .'<td style="text-align:center"><img src="'.$this->qr->dataUri($verifyUrl).'" style="width:'.$small.'mm;height:'.$small.'mm" /><div class="muted">Verify / যাচাই</div></td>'
                .'<td style="text-align:center"><img src="'.$this->qr->dataUri($entryToken).'" style="width:'.$small.'mm;height:'.$small.'mm" /><div class="muted">Entry (gate only)</div></td>'
                .'</tr></table>';
            $qrWidth = $small * 2 + 10;
        } else {
            $qrHtml = '<img src="'.$this->qr->dataUri($entryUrl).'" style="width:'.$qrSize.'mm;height:'.$qrSize.'mm" />'
                .'<div class="muted" style="margin-top:1mm">Scan to verify • <span class="bn">স্ক্যান করে যাচাই করুন</span></div>';
            $qrWidth = $qrSize + 8;
        }

        $type = $ticket->ticketType;
        $start = $event->starts_at->copy()->timezone($event->timezone);
        $doors = $event->doors_open_at?->copy()->timezone($event->timezone);
        $venue = $event->venue ? e($event->venue->name.($event->venue->city ? ', '.$event->venue->city->name_en : '')) : '';
        $helpline = e((string) (Phone::display($event->setting('helpline') ?? $event->organization->phone) ?? $event->organization->phone ?? ''));
        $serial = e($ticket->serialLabel($total));
        $manual = e($this->presenter->manualCode($ticket));
        $price = str_replace('৳', '<span class="bn">৳</span>', e(Money::format((int) $type->price_paisa)));
        $holderName = $holder['name'] ?? $ticket->holder_name;
        $holderPhone = $holder['phone'] ?? $ticket->holder_phone_masked;
        $holderEmail = $holder['email'] ?? $ticket->holder_email_masked;
        // Name, phone and e-mail each on their own line.
        $holderLines = array_values(array_filter([
            $holderName ? '<div class="value">'.e((string) $holderName).'</div>' : null,
            $holderPhone ? '<div class="muted" style="font-size:9pt;font-weight:bold">'.e((string) $holderPhone).'</div>' : null,
            $holderEmail ? '<div class="muted" style="font-size:8.5pt">'.e((string) $holderEmail).'</div>' : null,
        ]));
        $support = e((string) Setting::get('contact_phone')).' • '.e((string) Setting::get('contact_email'));

        $band = '<table class="t band"><tr>'
            .'<td style="padding:'.($compact ? '2mm 4mm' : '3.5mm 5mm').';vertical-align:middle;">'.$this->platformLogo($logoH).'</td>'
            .'<td style="padding:'.($compact ? '2mm 4mm' : '3.5mm 5mm').';vertical-align:middle;text-align:right;">'.$this->organizerLogo($event, $logoH).'</td>'
            .'</tr></table>';

        $cell = fn (string $label, string $value) => '<td style="padding:1.2mm 3mm 1.2mm 0;vertical-align:top;"><div class="label">'.$label.'</div><div class="value">'.$value.'</div></td>';
        $details = '<table class="t" style="margin-top:'.($compact ? 1 : 3).'mm"><tr>'
            .$cell('Date', e($start->format('D, j M Y')))
            .$cell('Time', e($start->format('g:i A')).($doors && ! $compact ? '<span class="muted"> (doors '.e($doors->format('g:i A')).')</span>' : ''))
            .'</tr><tr>'
            .$cell('Ticket', '<span class="type">'.e($type->name_en).'</span>'.($compact ? '' : ' <span class="bn" style="font-size:9pt;color:#6B7280">'.e($type->name_bn).'</span>'))
            .$cell('Price', $price)
            .'</tr><tr>'
            .$cell('Ticket no.', '<span class="serial">'.$serial.'</span>')
            .$cell('Code', '<span class="code">'.$manual.'</span>')
            .'</tr>'
            .(($holderLines || ! empty($holder['order'])) ? '<tr>'
                .'<td style="padding:1.2mm 3mm 1.2mm 0;vertical-align:top;"><div class="label">Holder</div>'.($holderLines ? implode('', $holderLines) : '<div class="value">—</div>').'</td>'
                .$cell('Order', e((string) ($holder['order'] ?? '—')))
                .'</tr>' : '')
            .'</table>';

        $lines = (array) trans('tickets.instructions', [], 'en');
        $linesBn = (array) trans('tickets.instructions', [], 'bn');
        if ($compact) {
            $rules = '<div class="rules" style="margin-top:1mm">'.e((string) trans('tickets.instructions_short', [], 'en')).'</div>';
        } else {
            $li = '';
            foreach ($lines as $n => $line) {
                $li .= '<tr><td style="width:5mm;vertical-align:top;padding:0.6mm 0;"><span class="pill" style="padding:0 1.2mm;">'.($n + 1).'</span></td>'
                    .'<td class="rules" style="padding:0.6mm 0;vertical-align:top;">'.e($line).'<br/><span class="bn">'.e($linesBn[$n] ?? '').'</span></td></tr>';
            }
            $rules = '<div class="box" style="margin-top:4mm;padding:3mm 4mm;">'
                .'<div class="rules-title">'.e((string) trans('tickets.instructions_title', [], 'en')).' <span class="bn">• '.e((string) trans('tickets.instructions_title', [], 'bn')).'</span></div>'
                .'<table class="t" style="margin-top:1.5mm">'.$li.'</table></div>';
        }

        // Offline tickets are printed before they are sold: the buyer checks activation with the seller present.
        $warning = '';
        if ($ticket->channel->value === 'offline' && in_array($ticket->status->value, ['inactive', 'available'], true)) {
            $fs = $compact ? '7.5pt' : '8.5pt';
            $warning = '<div style="margin-top:'.($compact ? 1 : 3).'mm;border:0.6mm solid #B91C1C;background:#FEF2F2;padding:'.($compact ? '1.2mm 2.5mm' : '2.5mm 4mm').';">'
                .'<div style="font-weight:bold;color:#B91C1C;font-size:'.($compact ? '9pt' : '11pt').'">'.e((string) trans('tickets.offline_warning_title', [], 'en')).' <span class="bn">/ '.e((string) trans('tickets.offline_warning_title', [], 'bn')).'</span></div>'
                .'<div style="font-weight:bold;color:#111827;font-size:'.$fs.';margin-top:0.6mm">'.e((string) trans('tickets.offline_warning', [], 'en')).'</div>'
                .'<div class="bn" style="font-weight:bold;color:#111827;font-size:'.$fs.';margin-top:0.4mm">'.e((string) trans('tickets.offline_warning', [], 'bn')).'</div>'
                .'</div>';
        }

        $html = $band
            .'<table class="t"><tr>'
            .'<td style="vertical-align:top;padding:'.($compact ? '2mm 3mm 1mm 4mm' : '5mm 4mm 2mm 5mm').';">'
            .'<div class="title-en" style="'.($compact ? 'font-size:12pt' : '').'">'.e($event->title_en).'</div>'
            .($compact ? '' : '<div class="title-bn">'.e($event->title_bn).'</div>')
            .'<div class="muted" style="margin-top:1mm;font-size:8.5pt">'.$venue.'</div>'
            .$details
            .'</td>'
            .'<td style="width:'.$qrWidth.'mm;vertical-align:middle;text-align:center;padding:'.($compact ? '2mm' : '5mm 4mm').';border-left:0.3mm dashed #C9CEDA;">'.$qrHtml.'</td>'
            .'</tr></table>'
            .'<div style="padding:0 '.($compact ? '4mm' : '5mm').';">'.$warning.$rules
            .'<div class="muted" style="margin-top:'.($compact ? 1 : 3).'mm">'.e((string) trans('tickets.one_entry', [], 'en')).' Organizer helpline: '.$helpline.' • TicketKatun: '.$support.'</div>'
            .'<div class="muted" style="font-size:6pt;margin-top:0.8mm">'.e($footer).'</div></div>';

        return $eticket ? '<div style="border:0.35mm solid #D5D9E3;">'.$html.'</div>' : $html;
    }
}
