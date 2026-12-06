<?php

declare(strict_types=1);

namespace Sve1lov\Stock;

use Illuminate\Console\Command;

final class ExpireReservations extends Command
{
    protected $signature = 'stock:expire {--limit=500 : Maximum reservations per run}';
    protected $description = 'Return expired inventory holds to available stock';

    public function handle(Reservations $reservations): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 5000],
        ]);

        if ($limit === false) {
            $this->error('Use a limit from 1 to 5000.');
            return self::INVALID;
        }

        $this->info('Expired: '.$reservations->expire($limit));

        return self::SUCCESS;
    }
}
