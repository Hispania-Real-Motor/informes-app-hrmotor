<?php

namespace App\Console\Commands;

use App\Services\Reports\CommercialCommissions\CommercialCommissionDashboardService;
use Illuminate\Console\Command;

class ReconcileStoreManagerDeliveries extends Command
{
    protected $signature = 'commissions:reconcile-store-manager-deliveries
        {month : Mes en formato YYYY-MM}';

    protected $description = 'Diagnóstico read-only de tiendas físicas de entregas del plan de jefes de tienda';

    public function handle(CommercialCommissionDashboardService $dashboard): int
    {
        $result = $dashboard->reconcileStoreManagerDeliveries((string) $this->argument('month'));
        $this->line(json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));

        return ($result['ready'] ?? false) && ($result['issues'] ?? []) === []
            ? self::SUCCESS
            : self::FAILURE;
    }
}
