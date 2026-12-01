<?php

namespace App\Console\Commands;

use App\Services\Campaigns\CampaignOperationalAttributionBuilder;
use App\Services\Reports\MonthlyOperationalPeriod;
use Illuminate\Console\Command;
use Throwable;

final class ActivateCampaignOperationalAttributionCommand extends Command
{
    protected $signature = 'campaigns:activate-operational-attribution {month : Mes habilitado en formato YYYY-MM} {run : ID del run preparado} {--confirm : Autoriza la activación provisional}';

    protected $description = 'Activa un run provisional preparado tras comprobar de nuevo todas sus fuentes.';

    public function handle(CampaignOperationalAttributionBuilder $builder): int
    {
        $month = (string) $this->argument('month');
        $run = (string) $this->argument('run');
        if (! ctype_digit($run) || (int) $run < 1 || ! $this->option('confirm')
            || MonthlyOperationalPeriod::forMonth($month, MonthlyOperationalPeriod::CAMPAIGNS) === null
            || ! MonthlyOperationalPeriod::isEnabled(MonthlyOperationalPeriod::CAMPAIGNS, $month)) {
            $this->error('Indique un mes operacional YYYY-MM habilitado, un run positivo y --confirm.');

            return self::FAILURE;
        }

        try {
            $period = MonthlyOperationalPeriod::forMonth($month, MonthlyOperationalPeriod::CAMPAIGNS);
            $result = $builder->activate($period['year'], $period['month'], (int) $run);
        } catch (Throwable) {
            $this->error('No se activó la atribución. Revise la evidencia administrativa de forma segura.');

            return self::FAILURE;
        }

        $this->line(json_encode($result, JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
