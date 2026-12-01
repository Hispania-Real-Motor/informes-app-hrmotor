<?php

namespace App\Console\Commands;

use App\Services\Campaigns\CampaignOperationalAttributionBuilder;
use App\Services\Reports\MonthlyOperationalPeriod;
use Illuminate\Console\Command;
use Throwable;

final class BuildCampaignOperationalAttributionCommand extends Command
{
    protected $signature = 'campaigns:build-operational-attribution {month : Mes habilitado en formato YYYY-MM} {--confirm : Autoriza solo la preparación local}';

    protected $description = 'Prepara atribución provisional versionada sin activarla ni modificar la atribución oficial.';

    public function handle(CampaignOperationalAttributionBuilder $builder): int
    {
        $month = (string) $this->argument('month');
        if (! $this->option('confirm')
            || MonthlyOperationalPeriod::forMonth($month, MonthlyOperationalPeriod::CAMPAIGNS) === null
            || ! MonthlyOperationalPeriod::isEnabled(MonthlyOperationalPeriod::CAMPAIGNS, $month)) {
            $this->error('Indique un mes operacional YYYY-MM habilitado y --confirm.');

            return self::FAILURE;
        }

        try {
            $period = MonthlyOperationalPeriod::forMonth($month, MonthlyOperationalPeriod::CAMPAIGNS);
            $result = $builder->build($period['year'], $period['month']);
        } catch (Throwable) {
            $this->error('No se preparó una nueva atribución. Revise las fuentes y el estado administrativo de forma segura.');

            return self::FAILURE;
        }

        $this->line(json_encode($result, JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
