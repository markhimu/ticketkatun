<?php

namespace App\Support;

use InvalidArgumentException;

/** Typed view of events.settings (spec §7.3). Unknown keys are dropped; bad values throw. */
final class EventSettings
{
    public const LAYOUTS = ['1_per_a4', '2_per_a4', '3_per_a4', '4_per_a4'];

    public const DEFAULTS = [
        'offline_activation_required' => true,
        'require_approve_tap' => true,
        'show_buyer_phone_on_verify' => true,
        'show_seller_phone_on_verify' => true,
        'print_layout' => '2_per_a4',
        'allow_manager_pdf_download' => true,
        'refund_policy' => 'organizer_default',
        'qr_mode' => 'single',
        'serial_order' => 'online_first',
        'send_activation_sms' => false,
        'allow_seller_discount' => false,
        'accent_color' => '#D02A14', // Katun Red, text-safe shade (logo pack)
        'helpline' => null,
    ];

    private function __construct(private readonly array $values) {}

    public static function from(?array $stored): self
    {
        $v = self::DEFAULTS;
        foreach ($stored ?? [] as $key => $value) {
            if (array_key_exists($key, self::DEFAULTS)) {
                $v[$key] = $value;
            }
        }
        foreach (['offline_activation_required', 'require_approve_tap', 'show_buyer_phone_on_verify', 'show_seller_phone_on_verify', 'allow_manager_pdf_download', 'send_activation_sms', 'allow_seller_discount'] as $bool) {
            $v[$bool] = filter_var($v[$bool], FILTER_VALIDATE_BOOL);
        }
        if (! in_array($v['print_layout'], self::LAYOUTS, true)) {
            throw new InvalidArgumentException('Invalid print_layout.');
        }
        if (! in_array($v['qr_mode'], ['single', 'dual'], true)) {
            throw new InvalidArgumentException('Invalid qr_mode.');
        }
        if (! in_array($v['serial_order'], ['online_first', 'offline_first'], true)) {
            throw new InvalidArgumentException('Invalid serial_order.');
        }
        if (! preg_match('/^#[0-9A-Fa-f]{6}$/', (string) $v['accent_color'])) {
            $v['accent_color'] = self::DEFAULTS['accent_color'];
        }

        return new self($v);
    }

    public static function rules(): array
    {
        return [
            'settings' => ['sometimes', 'array'],
            'settings.offline_activation_required' => ['sometimes', 'boolean'],
            'settings.require_approve_tap' => ['sometimes', 'boolean'],
            'settings.show_buyer_phone_on_verify' => ['sometimes', 'boolean'],
            'settings.show_seller_phone_on_verify' => ['sometimes', 'boolean'],
            'settings.print_layout' => ['sometimes', 'in:'.implode(',', self::LAYOUTS)],
            'settings.allow_manager_pdf_download' => ['sometimes', 'boolean'],
            'settings.refund_policy' => ['sometimes', 'string', 'max:60'],
            'settings.qr_mode' => ['sometimes', 'in:single,dual'],
            'settings.serial_order' => ['sometimes', 'in:online_first,offline_first'],
            'settings.send_activation_sms' => ['sometimes', 'boolean'],
            'settings.allow_seller_discount' => ['sometimes', 'boolean'],
            'settings.accent_color' => ['sometimes', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'settings.helpline' => ['sometimes', 'nullable', 'string', 'max:20'],
        ];
    }

    public function get(string $key): mixed
    {
        return $this->values[$key];
    }

    public function __get(string $key): mixed
    {
        return $this->values[$key] ?? null;
    }

    public function toArray(): array
    {
        return $this->values;
    }
}
