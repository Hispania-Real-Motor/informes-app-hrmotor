<?php

namespace App\Console\Commands;

use App\Services\Reports\CommercialCommissions\DelegationManagerEvidenceService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ImportDelegationManagerEvidenceCommand extends Command
{
    protected $signature = 'commissions:import-delegation-manager-evidence
        {file : CSV UTF-8 con cabeceras de evidencia}
        {--dry-run : Valida todas las filas sin persistir}
        {--contract= : Contrato empresarial opcional, por ejemplo store-manager-2026-11}';

    protected $description = 'Importa en lote evidencia auditada de jefes de tienda';

    public function handle(DelegationManagerEvidenceService $evidence): int
    {
        try {
            $rows = $this->readCsv((string) $this->argument('file'));
            $validation = $evidence->validateBatch($rows);
            $validated = $validation['validated'];
            foreach ($validation['errors'] as $index => $errors) {
                foreach ($errors as $error) {
                    $this->error('Fila '.($index + 2).': '.$error);
                }
            }
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        if (count($validated) !== count($rows)) {
            $this->error('Import cancelado: ninguna fila ha sido persistida.');

            return self::FAILURE;
        }

        if ($this->option('contract') !== null) {
            try {
                $evidence->validateBusinessContract(array_values($validated), (string) $this->option('contract'));
            } catch (ValidationException $exception) {
                foreach ($exception->errors()['evidence'] ?? ['Contrato de importacion no valido.'] as $error) {
                    $this->error('Contrato: '.$error);
                }
                $this->error('Import cancelado: ninguna fila ha sido persistida.');

                return self::FAILURE;
            }
        }

        if ($this->option('dry-run')) {
            $this->writePreview($evidence->preview($validated));
            $this->info('Dry-run correcto: '.count($validated).' filas validas.');

            return self::SUCCESS;
        }

        try {
            DB::transaction(fn () => $evidence->recordBatch($validated));
        } catch (ValidationException $exception) {
            foreach ($exception->errors()['evidence'] ?? ['Evidencia no valida.'] as $error) {
                $this->error($error);
            }
            $this->error('Import cancelado: ninguna fila ha sido persistida.');

            return self::FAILURE;
        }
        $this->info('Import completado: '.count($validated).' evidencias registradas.');

        return self::SUCCESS;
    }

    /** @param array<int, array<string, mixed>> $preview */
    private function writePreview(array $preview): void
    {
        foreach ($preview as $row) {
            $previous = $row['previous_manager_id'] === null
                ? 'sin evidencia previa'
                : $row['previous_manager_id'].' ('.$row['previous_manager_name'].')';
            $this->line(sprintf(
                '%s | anterior: %s | nuevo: %s (%s) | %s | %s',
                $row['delegation_name'],
                $previous,
                $row['manager_id'],
                $row['manager_name'],
                $row['evidence_type'],
                $row['change'],
            ));
        }
    }

    /** @return array<int, array<string, string>> */
    private function readCsv(string $path): array
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('No se puede leer el CSV indicado.');
        }

        $headers = fgetcsv($handle);
        $required = ['delegation_id', 'delegation_name', 'manager_id', 'manager_name', 'month', 'source', 'reference', 'recorded_by', 'evidence_type'];
        if (! is_array($headers) || array_diff($required, $headers) !== []) {
            fclose($handle);
            throw new RuntimeException('El CSV no contiene todas las cabeceras requeridas.');
        }

        $rows = [];
        while (($values = fgetcsv($handle)) !== false) {
            if ($values === [null] || $values === []) {
                continue;
            }
            if (count($headers) !== count($values)) {
                fclose($handle);
                throw new RuntimeException('El CSV contiene una fila con un numero de columnas invalido.');
            }
            $rows[] = array_combine($headers, $values);
        }
        fclose($handle);

        if ($rows === []) {
            throw new RuntimeException('El CSV no contiene evidencias.');
        }

        return $rows;
    }
}
