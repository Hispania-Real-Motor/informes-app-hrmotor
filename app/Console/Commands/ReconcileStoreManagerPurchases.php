<?php

namespace App\Console\Commands;

use App\Services\Reports\CommercialCommissions\CommercialCommissionDashboardService;
use Illuminate\Console\Command;

class ReconcileStoreManagerPurchases extends Command
{
    protected $signature = 'commissions:reconcile-store-manager-purchases
        {month : Mes en formato YYYY-MM}
        {--delegation=Palma : Nombre de delegación física a conciliar}
        {--expected= : Número comunicado por negocio, si procede}';

    protected $description = 'Diagnóstico read-only de compras físicas del plan de jefes de tienda';

    public function handle(CommercialCommissionDashboardService $dashboard): int
    {
        $expected = $this->option('expected');
        $expectedCount = $expected === null || $expected === ''
            ? null
            : filter_var($expected, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($expected !== null && $expectedCount === false) {
            $this->error('La opción --expected debe ser un entero.');

            return self::INVALID;
        }

        $result = $dashboard->reconcileStoreManagerPurchases(
            (string) $this->argument('month'),
            (string) $this->option('delegation'),
            $expectedCount === false ? null : $expectedCount,
        );
        $this->line(json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));

        return ($result['target_found'] ?? false) === true ? self::SUCCESS : self::FAILURE;
    }
}
