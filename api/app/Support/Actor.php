<?php

namespace App\Support;

use App\Models\Admin;
use App\Models\Customer;
use App\Models\User;

/**
 * Resolves "who did it" columns (activated_by, voided_by, created_by, …) that may point at an admin
 * or an organizer-side account. ULIDs are unique across both tables, so the id alone is enough.
 */
final class Actor
{
    /**
     * @param  array<int, ?string>  $ids
     * @return array<string, array{name: string, type: string}>
     */
    public static function names(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids)));
        if (! $ids) {
            return [];
        }
        $out = [];
        foreach (User::query()->whereIn('id', $ids)->get(['id', 'name']) as $u) {
            $out[$u->id] = ['name' => $u->name, 'type' => 'user'];
        }
        foreach (Admin::query()->whereIn('id', $ids)->get(['id', 'name']) as $a) {
            $out[$a->id] = ['name' => $a->name, 'type' => 'admin'];
        }
        foreach (Customer::query()->whereIn('id', array_diff($ids, array_keys($out)))->get(['id', 'name']) as $c) {
            $out[$c->id] = ['name' => $c->name, 'type' => 'customer'];
        }

        return $out;
    }

    public static function name(?string $id): ?string
    {
        return $id ? (self::names([$id])[$id]['name'] ?? null) : null;
    }
}
