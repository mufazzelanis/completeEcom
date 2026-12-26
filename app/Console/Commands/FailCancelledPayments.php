<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Services\OrderPaymentSync;
use Illuminate\Console\Command;

/** Orders cancelled before "cancel fails the payment" existed still say "pending". Lists them; --apply fixes them. */
class FailCancelledPayments extends Command
{
    protected $signature = 'orders:fail-cancelled-payments {--apply : Change them (without this it only counts)}';

    protected $description = 'Mark the payment of already cancelled, never paid orders as failed';

    public function handle(): int
    {
        $query = Order::where('status', 'cancelled')->where('payment_status', 'pending');
        $n = (clone $query)->count();
        if (! $this->option('apply')) {
            $this->info("{$n} cancelled order(s) still have a pending payment. Run again with --apply to mark them failed.");

            return self::SUCCESS;
        }
        $done = 0;
        $query->chunkById(200, function ($orders) use (&$done) {
            foreach ($orders as $order) {
                if (OrderPaymentSync::fail($order)) {
                    $done++;
                    \App\Reports\Support\Summary::touch($order->created_at);
                }
            }
        });
        $this->info("{$done} order(s): payment marked failed.");

        return self::SUCCESS;
    }
}
