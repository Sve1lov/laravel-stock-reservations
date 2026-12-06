<?php

declare(strict_types=1);

namespace Sve1lov\Stock;

use DomainException;
use Illuminate\Database\Connection;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class Reservations
{
    public function __construct(private readonly Connection $db) {}

    public function reserve(string $id, string $sku, int $quantity, int $ttlSeconds = 900): string
    {
        if (! Str::isUuid($id) || $sku === '' || mb_strlen($sku) > 100
            || $quantity < 1 || $quantity > 2147483647 || $ttlSeconds < 1 || $ttlSeconds > 86400) {
            throw new InvalidArgumentException('Invalid reservation parameters.');
        }

        return $this->db->transaction(function () use ($id, $sku, $quantity, $ttlSeconds) {
            $inserted = $this->db->affectingStatement("
                INSERT INTO stock_reservations (id, sku, quantity, ttl_seconds, status, expires_at)
                VALUES (?, ?, ?, ?, 'held', clock_timestamp() + make_interval(secs => ?))
                ON CONFLICT (id) DO NOTHING
            ", [$id, $sku, $quantity, $ttlSeconds, $ttlSeconds]);

            if ($inserted === 0) {
                $existing = $this->db->table('stock_reservations')->where('id', $id)->firstOrFail();
                if ($existing->sku !== $sku || (int) $existing->quantity !== $quantity || (int) $existing->ttl_seconds !== $ttlSeconds) {
                    throw new DomainException('Reservation ID already used for different parameters.');
                }

                return $existing->status;
            }

            $updated = $this->db->table('stock_levels')
                ->where('sku', $sku)->where('available', '>=', $quantity)
                ->decrement('available', $quantity);

            if ($updated === 0) {
                throw new DomainException('Insufficient stock.');
            }

            return 'held';
        }, 3);
    }

    public function confirm(string $id): bool
    {
        if (! Str::isUuid($id)) {
            throw new InvalidArgumentException('Invalid reservation ID.');
        }

        return $this->db->transaction(function () use ($id) {
            $reservation = $this->db->table('stock_reservations')->where('id', $id)->lockForUpdate()->first();
            if ($reservation === null || $reservation->status !== 'held') {
                return $reservation?->status === 'confirmed';
            }

            return $this->db->table('stock_reservations')->where('id', $id)
                ->whereRaw('expires_at > clock_timestamp()')->update(['status' => 'confirmed']) === 1;
        }, 3);
    }

    public function expire(int $limit = 500): int
    {
        if ($limit < 1 || $limit > 5000) {
            throw new InvalidArgumentException('Batch size must be between 1 and 5000.');
        }

        return $this->db->transaction(function () use ($limit) {
            $expired = $this->db->table('stock_reservations')->select(['id', 'sku', 'quantity'])
                ->where('status', 'held')->whereRaw('expires_at <= statement_timestamp()')
                ->orderBy('expires_at')->orderBy('id')->limit($limit)
                ->lock('for update skip locked')->get();

            if ($expired->isEmpty()) {
                return 0;
            }

            foreach ($expired->groupBy('sku')->sortKeys() as $sku => $reservations) {
                $this->db->table('stock_levels')->where('sku', (string) $sku)
                    ->increment('available', $reservations->sum('quantity'));
            }

            return $this->db->table('stock_reservations')->whereIn('id', $expired->pluck('id'))
                ->update(['status' => 'expired']);
        }, 3);
    }
}
