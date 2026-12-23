<?php

namespace App\Console\Commands;

use App\Services\Reports\FinancialCommissions\FinancialVehicleClassificationDiagnosticService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Throwable;

class DiagnoseFinancialVehicleClassificationCommand extends Command
{
    protected $signature = 'reports:diagnose-financial-vehicle-classification
        {--month= : Mes civil YYYY-MM}
        {--from= : Inicio inclusivo YYYY-MM-DD}
        {--to= : Fin exclusivo YYYY-MM-DD}
        {--json : Imprime el diagnostico completo como JSON}';

    protected $description = 'Reconcilia localmente Product2.Family y el estado financiero sin consultar Salesforce ni escribir datos.';

    public function handle(FinancialVehicleClassificationDiagnosticService $diagnostic): int
    {
        try {
            [$from, $to] = $this->period();
            $result = $diagnostic->diagnose($from, $to);
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        if ($this->option('json')) {
            $this->line((string) json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));

            return self::SUCCESS;
        }

        $this->info('Diagnostico local de clasificacion financiera (solo lectura).');
        $this->line('Periodo: '.$result['from'].' <= fecha firma < '.$result['to']);
        $this->line('Operaciones: '.$result['operations_count']);
        $this->table(
            ['Product2.Family', 'Operaciones', 'VN', 'VO', 'Pendientes'],
            collect($result['family_values'])->map(fn (array $row): array => [
                $row['family'], $row['operations_count'], $row['mapped_vn'], $row['mapped_vo'], $row['pending_classification'],
            ])->all(),
        );
        $this->table(
            ['Estado financiación', 'Operaciones', 'Importe financiado'],
            collect($result['financing_statuses'])->map(fn (array $row): array => [
                $row['status'], $row['operations_count'], number_format((float) $row['importe_financiado'], 2, '.', ''),
            ])->all(),
        );
        $this->table(
            ['Opportunity', 'Family', 'Segmento', 'Financiación', 'Importe financiado', 'Comisión', 'Descuento', 'Garantía', 'Cartera original', 'Beneficiario efectivo', 'Estado'],
            collect($result['operations'])->map(fn (array $row): array => [
                $row['opportunity_id'], $row['product_family'] ?? '[null/ausente]', $row['financial_vehicle_segment'] ?? 'pendiente',
                $row['financial_financing_status'] ?? 'pendiente', $row['importe_financiado'] ?? 'pendiente',
                $row['financial_commission'] ?? 'pendiente', $row['financial_discount'] ?? 'pendiente',
                $row['garantia_total'] ?? 'pendiente', $row['original_portfolio'],
                $row['effective_beneficiary'] ?? 'pendiente', $row['effective_beneficiary_status'],
            ])->all(),
        );

        return self::SUCCESS;
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function period(): array
    {
        $month = $this->option('month');
        $fromOption = $this->option('from');
        $toOption = $this->option('to');
        if ($month !== null && ($fromOption !== null || $toOption !== null)) {
            throw new \InvalidArgumentException('Usa --month o --from/--to, no ambos.');
        }
        if ($month !== null) {
            $from = CarbonImmutable::createFromFormat('!Y-m', (string) $month, config('app.timezone'));
            if ($from === false) {
                throw new \InvalidArgumentException('El mes debe tener formato YYYY-MM.');
            }

            return [$from->startOfMonth(), $from->startOfMonth()->addMonth()];
        }
        if ($fromOption === null || $toOption === null) {
            throw new \InvalidArgumentException('Indica --month o ambos --from y --to.');
        }

        return [
            CarbonImmutable::parse((string) $fromOption, config('app.timezone'))->startOfDay(),
            CarbonImmutable::parse((string) $toOption, config('app.timezone'))->startOfDay(),
        ];
    }
}
