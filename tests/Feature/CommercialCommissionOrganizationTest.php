<?php

namespace Tests\Feature;

use App\Models\ReportUser;
use App\Models\SalesforceUser;
use App\Services\Reports\CommercialCommissions\CommercialCommissionFormulaConfigService;
use App\Services\Reports\CommercialCommissions\CommercialCommissionOrganizationService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CommercialCommissionOrganizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_area_manager_catalogue_uses_stable_report_user_identity_and_preserves_inactive_history(): void
    {
        $active = $this->reportUser('Area Activo', 'active-area@example.test', ReportUser::ROLE_AREA_MANAGER, true);
        $inactive = $this->reportUser('Area Histórico', 'inactive-area@example.test', ReportUser::ROLE_AREA_MANAGER, false);
        $config = app(CommercialCommissionFormulaConfigService::class);

        $config->saveForMonth('2026-06', [
            'area_manager' => [
                'assignments' => [
                    'alicante' => [
                        'label' => 'Alicante',
                        'manager_key' => $config->areaManagerKeyForReportUser((int) $inactive->id),
                        'active' => true,
                        'objectives' => [
                            'deliveries' => 10,
                            'benefit' => 100,
                            'guarantee' => 50,
                            'purchases' => 2,
                        ],
                    ],
                ],
            ],
        ]);

        $settings = $config->forMonth('2026-06');
        $definitions = collect($config->areaManagerDefinitions($settings))->keyBy('key');
        $activeKey = $config->areaManagerKeyForReportUser((int) $active->id);
        $inactiveKey = $config->areaManagerKeyForReportUser((int) $inactive->id);

        $this->assertSame('Area Activo', $definitions->get($activeKey)['label']);
        $this->assertTrue($definitions->get($activeKey)['selectable']);
        $this->assertSame('Area Histórico', $definitions->get($inactiveKey)['label']);
        $this->assertFalse($definitions->get($inactiveKey)['active']);
        $this->assertFalse($definitions->get($inactiveKey)['selectable']);

        $inactive->update(['name' => 'Area Histórico Renombrado']);
        $renamed = collect($config->areaManagerDefinitions($config->forMonth('2026-06')))->keyBy('key');

        $this->assertArrayHasKey($inactiveKey, $renamed->all());
        $this->assertSame('Area Histórico Renombrado', $renamed->get($inactiveKey)['label']);
        $this->assertSame((int) $inactive->id, $config->reportUserIdForAreaManagerKey($inactiveKey));
    }

    public function test_organization_panel_contains_one_monthly_panel_and_keeps_legacy_goals_inside_it(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-06-26 12:00:00'));
        config()->set('services.informes_auth.enabled', true);
        $session = $this->administratorSession();
        app(CommercialCommissionFormulaConfigService::class)->saveForMonth('2026-06', [
            'delegations' => [
                'goals' => [
                    'alicante' => ['label' => 'Alicante', 'target_deliveries' => 35],
                ],
            ],
        ]);

        $response = $this->withSession($session)
            ->get('/informes/configuracion-comisiones?month=2026-06');

        $response->assertOk()
            ->assertSee('Organización y objetivos por delegación')
            ->assertSee('name="organization[legacy_goals][alicante][target_deliveries]"', false)
            ->assertDontSee('<h2>Objetivos de jefes de tienda</h2>', false);

        $this->assertSame(1, substr_count($response->getContent(), 'Organización y objetivos por delegación'));
    }

    public function test_missing_area_manager_objective_is_not_normalized_as_zero_in_reconciliation(): void
    {
        $config = app(CommercialCommissionFormulaConfigService::class);
        $config->saveForMonth('2026-06', [
            'area_manager' => [
                'assignments' => [
                    'alicante' => [
                        'label' => 'Alicante',
                        'manager_key' => 'david-baeza',
                        'active' => true,
                        'objectives' => ['benefit' => 100],
                    ],
                ],
            ],
        ]);

        $row = collect(app(CommercialCommissionOrganizationService::class)->forMonth('2026-06')['rows'])
            ->firstWhere('delegation_key', 'alicante');

        $this->assertNotNull($row);
        $this->assertNull($row['area_manager_objectives']['deliveries']);
        $this->assertSame('missing', $row['delivery_reconciliation']['status']);
        $this->assertNull($row['delivery_reconciliation']['area_manager']);
    }

    public function test_july_shared_goals_use_the_area_manager_source_and_persist_both_kpis_together(): void
    {
        $actor = $this->reportUser('Admin objetivos', 'shared-goals-admin@example.test', ReportUser::ROLE_ADMIN, true);
        $config = app(CommercialCommissionFormulaConfigService::class);
        $config->saveForMonth('2026-07', [
            'area_manager' => [
                'assignments' => [
                    'alicante' => [
                        'label' => 'Alicante',
                        'manager_key' => 'david-baeza',
                        'objectives' => [
                            'deliveries' => 21,
                            'purchases' => 7,
                            'benefit' => 100,
                            'guarantee' => 50,
                        ],
                    ],
                ],
            ],
        ]);

        $organization = app(CommercialCommissionOrganizationService::class);
        $row = collect($organization->forMonth('2026-07')['rows'])->firstWhere('delegation_key', 'alicante');

        $this->assertTrue($organization->forMonth('2026-07')['shared_targets']);
        $this->assertNull($row['target']);
        $this->assertSame(21.0, $row['delivery_target']);
        $this->assertSame(7.0, $row['purchase_target']);

        $organization->saveForMonth('2026-07', [
            'shared_goals' => [
                'alicante' => ['delivery_target' => 24, 'purchase_target' => 8],
            ],
        ], $actor);

        $saved = $config->forMonth('2026-07');
        $this->assertSame(24.0, data_get($saved, 'area_manager.assignments.alicante.objectives.deliveries'));
        $this->assertSame(8.0, data_get($saved, 'area_manager.assignments.alicante.objectives.purchases'));
        $this->assertSame(24, data_get($saved, 'delegations.goals.alicante.target_deliveries'));
    }

    public function test_store_manager_candidates_are_active_salesforce_identities_only(): void
    {
        SalesforceUser::query()->create([
            'salesforce_id' => '005Qx00000ABCDe1AA',
            'name' => 'Comercial Elegible',
            'profile_name' => 'Compra/Venta',
            'is_active' => true,
        ]);
        SalesforceUser::query()->create([
            'salesforce_id' => '005Qx00000ABCDe2AA',
            'name' => 'Comercial Inactivo',
            'profile_name' => 'Compra/Venta',
            'is_active' => false,
        ]);
        $director = $this->reportUser(
            'Director Salesforce',
            'director-candidate@example.test',
            ReportUser::ROLE_DIRECTOR,
            true,
            '005Qx00000ABCDe3AA'
        );

        $candidates = collect(app(CommercialCommissionOrganizationService::class)->storeManagerCandidates())->keyBy('id');

        $this->assertArrayHasKey('005Qx00000ABCDe1AA', $candidates->all());
        $this->assertArrayNotHasKey('005Qx00000ABCDe2AA', $candidates->all());
        $this->assertSame('005Qx00000ABCDe3AA', $candidates->get((string) $director->salesforce_user_id)['id']);
    }

    private function reportUser(string $name, string $email, string $role, bool $active, ?string $salesforceId = null): ReportUser
    {
        return ReportUser::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make('secret'),
            'role' => $role,
            'is_active' => $active,
            'salesforce_user_id' => $salesforceId,
        ]);
    }

    private function administratorSession(): array
    {
        $admin = $this->reportUser('Admin', 'organization-admin@example.test', ReportUser::ROLE_ADMIN, true);

        return [
            'informes_authenticated' => true,
            'report_user_id' => $admin->id,
            'report_user_role' => ReportUser::ROLE_ADMIN,
            'report_user_email' => $admin->email,
        ];
    }
}
