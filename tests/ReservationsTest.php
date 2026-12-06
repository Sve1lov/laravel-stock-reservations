<?php

declare(strict_types=1);

namespace Sve1lov\Stock\Tests;

use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Sve1lov\Stock\Reservations;

final class ReservationsTest extends DatabaseTestCase
{
    private Reservations $stock;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('stock_levels')->insert(['sku' => 'A-1', 'available' => 1]);
        $this->stock = app(Reservations::class);
    }

    public function test_replay_and_confirmation_are_idempotent(): void
    {
        $id = (string) Str::uuid();
        self::assertSame('held', $this->stock->reserve($id, 'A-1', 1));
        self::assertSame('held', $this->stock->reserve($id, 'A-1', 1));
        self::assertTrue($this->stock->confirm($id));
        self::assertTrue($this->stock->confirm($id));
        self::assertSame('confirmed', $this->stock->reserve($id, 'A-1', 1));
        self::assertEquals(0, DB::table('stock_levels')->value('available'));

        $this->expectException(DomainException::class);
        $this->stock->reserve($id, 'A-1', 1, 60);
    }

    public function test_elapsed_hold_returns_stock_once(): void
    {
        $id = (string) Str::uuid();
        $this->stock->reserve($id, 'A-1', 1);
        DB::table('stock_reservations')->update(['expires_at' => '2000-01-01T00:00:00Z']);
        self::assertFalse($this->stock->confirm($id));

        $this->artisan('stock:expire')->expectsOutput('Expired: 1')->assertSuccessful();
        self::assertSame(0, $this->stock->expire());
        self::assertSame('expired', $this->stock->reserve($id, 'A-1', 1));
        self::assertEquals(1, DB::table('stock_levels')->value('available'));
    }

    public function test_two_concurrent_deliveries_of_one_order_share_the_reservation(): void
    {
        $id = (string) Str::uuid();
        DB::beginTransaction();
        try {
            DB::table('stock_levels')->where('sku', 'A-1')->lock('for no key update')->first();
            $first = $this->startWorker($id);
            $second = $this->startWorker($id);
            $this->waitForBlockedWorkers($first, $second);
        } finally {
            DB::rollBack();
        }

        foreach ([$first, $second] as $worker) {
            self::assertSame(0, $worker->wait(), $worker->getErrorOutput());
            self::assertSame('held', $worker->getOutput());
        }
        self::assertSame(1, DB::table('stock_reservations')->count());
        self::assertEquals(0, DB::table('stock_levels')->value('available'));
    }

    public function test_two_buyers_compete_for_the_last_unit(): void
    {
        DB::beginTransaction();
        try {
            DB::table('stock_levels')->where('sku', 'A-1')->lock('for no key update')->first();
            $first = $this->startWorker((string) Str::uuid());
            $second = $this->startWorker((string) Str::uuid());
            $this->waitForBlockedWorkers($first, $second);
        } finally {
            DB::rollBack();
        }

        self::assertSame(0, $first->wait(), $first->getErrorOutput());
        self::assertSame(0, $second->wait(), $second->getErrorOutput());
        self::assertEqualsCanonicalizing(['held', 'Insufficient stock.'], [$first->getOutput(), $second->getOutput()]);
        self::assertSame(1, DB::table('stock_reservations')->count());
        self::assertEquals(0, DB::table('stock_levels')->value('available'));
    }
}
