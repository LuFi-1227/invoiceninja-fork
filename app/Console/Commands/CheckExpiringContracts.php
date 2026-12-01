<?php

namespace App\Console\Commands;

use App\Models\Contract;
use Illuminate\Console\Command;

class CheckExpiringContracts extends Command
{
    protected $signature = 'contracts:check-expiring';

    protected $description = 'Marks expired contracts (past end_date without auto_renew) and logs upcoming expirations.';

    public function handle(): int
    {
        $today = now()->toDateString();

        $expiredCount = Contract::query()
            ->whereNotIn('status', [Contract::STATUS_CANCELLED, Contract::STATUS_EXPIRED])
            ->where('auto_renew', false)
            ->whereNotNull('end_date')
            ->where('end_date', '<', $today)
            ->update(['status' => Contract::STATUS_EXPIRED]);

        $this->info("Contratos expirados atualizados: {$expiredCount}");

        return self::SUCCESS;
    }
}
