<?php

namespace App\Console\Commands;

use App\Services\OrderService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class ExpireOrderReservationsCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'orders:expire-reservations {--chunk=100 : Quantidade de pedidos avaliados por lote}';

    /**
     * @var string
     */
    protected $description = 'Expira em lotes pedidos pendentes cuja reserva de estoque venceu, restaurando o estoque uma única vez.';

    public function handle(OrderService $orderService): int
    {
        $lock = Cache::lock('orders:expire-reservations', 300);

        if (! $lock->get()) {
            $this->info('Processamento de expiração de reservas já está em execução.');

            return self::SUCCESS;
        }

        try {
            $chunkSize = max(1, (int) $this->option('chunk'));
            $expiredCount = $orderService->expireOverdueReservations($chunkSize);

            $this->info("Reservas vencidas expiradas: {$expiredCount}.");

            return self::SUCCESS;
        } finally {
            $lock->release();
        }
    }
}
