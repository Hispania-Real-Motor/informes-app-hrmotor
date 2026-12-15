<?php

namespace Tests\Feature;

use App\Models\CommercialCommissionClosure;
use App\Models\ReportUser;
use App\Models\SalesforceDelegationManagerHistory;
use App\Models\SalesforceUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DelegationManagerEvidenceImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_dry_run_accepts_a_valid_manager_outside_salesforce_users_without_persisting(): void
    {
        $this->catalogDelegation();
        $path = $this->csv([$this->validRow()]);

        try {
            $this->artisan('commissions:import-delegation-manager-evidence', ['file' => $path, '--dry-run' => true])
                ->expectsOutput('Dry-run correcto: 1 filas validas.')
                ->assertSuccessful();
        } finally {
            @unlink($path);
        }

        $this->assertDatabaseMissing('salesforce_delegation_manager_history', [
            'source_key' => 'confirmed-close:a01000000000001:2026-07',
        ]);
        $this->assertDatabaseMissing('salesforce_users', ['salesforce_id' => '005000000000999']);
    }

    public function test_import_persists_an_area_manager_as_store_manager_without_creating_users_or_changing_permissions(): void
    {
        $this->catalogDelegation();
        $areaManager = ReportUser::query()->create([
            'name' => 'Kosta',
            'email' => 'kosta-import-test@example.test',
            'password' => 'secret123',
            'role' => ReportUser::ROLE_AREA_MANAGER,
            'salesforce_user_id' => '005000000000999',
            'area_zone' => 'north',
            'permissions' => [],
            'is_active' => true,
        ]);
        $reportUserCount = ReportUser::query()->count();
        $path = $this->csv([$this->validRow(['manager_name' => 'Kosta'])]);

        try {
            $this->artisan('commissions:import-delegation-manager-evidence', ['file' => $path])
                ->expectsOutput('Import completado: 1 evidencias registradas.')
                ->assertSuccessful();
        } finally {
            @unlink($path);
        }

        $this->assertDatabaseHas('salesforce_delegation_manager_history', [
            'source_key' => 'confirmed-close:a01000000000001:2026-07',
            'manager_salesforce_user_id' => '005000000000999',
            'manager_name' => 'Kosta',
            'history_verified' => false,
        ]);
        $this->assertSame($reportUserCount, ReportUser::query()->count());
        $this->assertSame(ReportUser::ROLE_AREA_MANAGER, $areaManager->fresh()->role);
        $this->assertSame([], $areaManager->fresh()->permissions);
        $this->assertDatabaseMissing('salesforce_users', ['salesforce_id' => '005000000000999']);
    }

    public function test_import_also_accepts_a_manager_already_present_in_salesforce_users(): void
    {
        $this->catalogDelegation();
        SalesforceUser::query()->create(['salesforce_id' => '005000000000999', 'name' => 'Responsable existente']);
        $path = $this->csv([$this->validRow()]);

        try {
            $this->artisan('commissions:import-delegation-manager-evidence', ['file' => $path])->assertSuccessful();
        } finally {
            @unlink($path);
        }

        $this->assertDatabaseHas('salesforce_delegation_manager_history', [
            'source_key' => 'confirmed-close:a01000000000001:2026-07',
            'manager_salesforce_user_id' => '005000000000999',
        ]);
    }

    public function test_a_blocking_csv_error_keeps_the_import_atomic(): void
    {
        $this->catalogDelegation();
        $path = $this->csv([
            $this->validRow(),
            $this->validRow(['delegation_name' => 'Otra', 'manager_id' => 'invalid-id']),
        ]);

        try {
            $this->artisan('commissions:import-delegation-manager-evidence', ['file' => $path])
                ->expectsOutputToContain('manager_id no es un ID Salesforce valido')
                ->expectsOutput('Import cancelado: ninguna fila ha sido persistida.')
                ->assertFailed();
        } finally {
            @unlink($path);
        }

        $this->assertDatabaseMissing('salesforce_delegation_manager_history', [
            'source_key' => 'confirmed-close:a01000000000001:2026-07',
        ]);
    }

    public function test_provisional_november_evidence_is_persisted_without_verifying_history(): void
    {
        $this->catalogDelegation();
        $path = $this->csv([$this->validRow([
            'month' => '2026-11',
            'evidence_type' => 'provisional_month_end',
            'recorded_by' => 'operator-fixture',
        ])]);

        try {
            $this->artisan('commissions:import-delegation-manager-evidence', ['file' => $path])
                ->expectsOutput('Import completado: 1 evidencias registradas.')
                ->assertSuccessful();
        } finally {
            @unlink($path);
        }

        $this->assertDatabaseHas('salesforce_delegation_manager_history', [
            'source_key' => 'provisional-close:a01000000000001:2026-11',
            'history_verified' => false,
            'coverage_from' => '2026-11-30 23:59:59',
        ]);
    }

    public function test_operator_placeholder_is_rejected_before_any_import(): void
    {
        $this->catalogDelegation();
        $path = $this->csv([$this->validRow([
            'month' => '2026-11',
            'recorded_by' => 'REEMPLAZAR_POR_RESPONSABLE',
        ])]);

        try {
            $this->artisan('commissions:import-delegation-manager-evidence', ['file' => $path])
                ->expectsOutputToContain('recorded_by debe sustituirse por la identidad real del operador')
                ->expectsOutput('Import cancelado: ninguna fila ha sido persistida.')
                ->assertFailed();
        } finally {
            @unlink($path);
        }

        $this->assertDatabaseMissing('salesforce_delegation_manager_history', [
            'source_key' => 'confirmed-close:a01000000000001:2026-11',
        ]);
    }

    public function test_november_business_contract_validates_shape_without_persisting_assignments(): void
    {
        $rows = [];
        for ($index = 1; $index <= 34; $index++) {
            $delegationId = 'a01'.str_pad((string) $index, 12, '0', STR_PAD_LEFT);
            SalesforceDelegationManagerHistory::query()->create([
                'source_key' => 'catalog-'.$index,
                'delegation_salesforce_id' => $delegationId,
                'delegation_name' => 'Tienda fixture '.$index,
                'delegation_key' => 'tienda-fixture-'.$index,
                'effective_at' => '2026-08-01 00:00:00',
                'coverage_from' => '2026-08-01 00:00:00',
                'coverage_to' => '2026-08-02 00:00:00',
                'observed_at' => '2026-08-01 00:00:00',
                'source' => 'daily_observation',
                'history_verified' => false,
            ]);
            $rows[] = $this->validRow([
                'delegation_id' => $delegationId,
                'delegation_name' => 'Tienda fixture '.$index,
                'manager_id' => '005'.str_pad((string) ((($index - 1) % 26) + 1), 12, '0', STR_PAD_LEFT),
                'manager_name' => 'Responsable fixture '.((($index - 1) % 26) + 1),
                'month' => '2026-11',
                'source' => 'it_confirmation',
                'reference' => 'ACTA-NOV-2026',
                'recorded_by' => 'operator-fixture',
                'evidence_type' => $index <= 30 ? 'month_end' : 'provisional_month_end',
            ]);
        }
        $path = $this->csv($rows);

        try {
            $this->artisan('commissions:import-delegation-manager-evidence', [
                'file' => $path,
                '--contract' => 'store-manager-2026-11',
                '--dry-run' => true,
            ])
                ->expectsOutput('Dry-run correcto: 34 filas validas.')
                ->assertSuccessful();
        } finally {
            @unlink($path);
        }

        $this->assertSame(34, SalesforceDelegationManagerHistory::query()->count());
        $this->assertDatabaseMissing('salesforce_delegation_manager_history', [
            'source_key' => 'confirmed-close:a01000000000001:2026-11',
        ]);
    }

    public function test_definitive_closure_protects_the_period_from_import(): void
    {
        $this->catalogDelegation();
        CommercialCommissionClosure::query()->create([
            'month' => '2026-11',
            'closure_scope' => CommercialCommissionClosure::SCOPE_DELEGATIONS,
            'status' => CommercialCommissionClosure::STATUS_DEFINITIVE,
        ]);
        $path = $this->csv([$this->validRow(['month' => '2026-11'])]);

        try {
            $this->artisan('commissions:import-delegation-manager-evidence', ['file' => $path])
                ->expectsOutputToContain('periodo 2026-11 esta protegido por un cierre definitivo')
                ->expectsOutput('Import cancelado: ninguna fila ha sido persistida.')
                ->assertFailed();
        } finally {
            @unlink($path);
        }

        $this->assertDatabaseMissing('salesforce_delegation_manager_history', [
            'source_key' => 'confirmed-close:a01000000000001:2026-11',
        ]);
    }

    private function catalogDelegation(): void
    {
        SalesforceDelegationManagerHistory::query()->create([
            'source_key' => 'catalog:alicante',
            'delegation_salesforce_id' => 'a01000000000001',
            'delegation_name' => 'Alicante',
            'delegation_key' => 'alicante',
            'effective_at' => '2026-08-01 00:00:00',
            'coverage_from' => '2026-08-01 00:00:00',
            'coverage_to' => '2026-08-02 00:00:00',
            'observed_at' => '2026-08-01 00:00:00',
            'source' => 'daily_observation',
            'history_verified' => false,
        ]);
    }

    /** @param array<string, string> $overrides */
    private function validRow(array $overrides = []): array
    {
        return array_merge([
            'delegation_id' => 'a01000000000001',
            'delegation_name' => 'Alicante',
            'manager_id' => '005000000000999',
            'manager_name' => 'Responsable externo',
            'month' => '2026-07',
            'source' => 'direction_confirmation',
            'reference' => 'ACTA-JULIO-2026',
            'recorded_by' => 'it-audit',
            'evidence_type' => 'month_end',
        ], $overrides);
    }

    /** @param array<int, array<string, string>> $rows */
    private function csv(array $rows): string
    {
        $path = tempnam(sys_get_temp_dir(), 'delegation-manager-');
        $handle = fopen($path, 'wb');
        $headers = ['delegation_id', 'delegation_name', 'manager_id', 'manager_name', 'month', 'source', 'reference', 'recorded_by', 'evidence_type'];
        fputcsv($handle, $headers);
        foreach ($rows as $row) {
            fputcsv($handle, array_map(fn (string $header): string => $row[$header] ?? '', $headers));
        }
        fclose($handle);

        return $path;
    }
}
