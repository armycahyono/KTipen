<?php

namespace App\Modules\SaaS\Console\Commands;

use App\Modules\Platform\Application\Services\SubscriptionBillingService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ProcessSubscriptionExpirationsCommand extends Command
{
    protected $signature = 'saas:process-expirations';

    protected $description = 'Tandai invoice jatuh tempo, add-on kedaluwarsa, dan subscription melewati masa tenggang sebagai expired tanpa menghapus data tenant.';

    public function handle(SubscriptionBillingService $billingService): int
    {
        try {
            $result = $billingService->processExpirations();

            $this->info(sprintf(
                'Expirations processed: %d invoices, %d add-ons, %d subscriptions.',
                $result['expired_invoices'],
                $result['expired_addons'],
                $result['expired_subscriptions']
            ));

            return self::SUCCESS;
        } catch (\Throwable $e) {
            Log::error('saas:process-expirations failed: ' . $e->getMessage(), [
                'exception' => $e,
            ]);
            $this->error('Gagal memproses kedaluwarsa: ' . $e->getMessage());

            return self::FAILURE;
        }
    }
}
