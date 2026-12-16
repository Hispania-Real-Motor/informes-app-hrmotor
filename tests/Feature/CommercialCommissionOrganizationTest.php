<?php

namespace Tests\Feature;

use App\Models\CommercialCommissionClosure;
use App\Models\CommercialCommissionMonthSetting;
use App\Models\ReportUser;
use App\Models\SalesforceDelegationManagerHistory;
use App\Models\SalesforceUser;
use App\Models\StoreManagerCommissionTarget;
use App\Models\StoreManagerCommissionTargetEvent;
use App\Services\Reports\CommercialCommissions\CommercialCommissionFormulaConfigService;
use App\Services\Reports\CommercialCommissions\CommercialCommissionOrganizationService;
use App\Services\Reports\CommercialCommissions\StoreManagerCommissionTargetService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CommercialCommissionOrganizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_area_manager_catalogue_uses_stable_report_user_identity_and_preserves_inactive_history(): void
    {
        $active = $this->reportUser('Area Activo', 'active-area@example.test', ReportUser::ROLE_AREA_MANAGER, true, '005Qx00000AreaA1AA');
        $inactive = $this->reportUser('Area Histórico', 'inactive-area@example.test', ReportUser::ROLE_AREA_MANAGER, false, '005Qx00000AreaI1AA');
        SalesforceUser::query()->create([
            'salesforce_id' => $active->salesforce_user_id,
            'name' => 'Area Activo',
            'profile_name' => 'Area Manager',
            'is_active' => true,
        ]);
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
        SalesforceUser::query()->create([
            'salesforce_id' => $director->salesforce_user_id,
            'name' => 'Director Salesforce',
            'profile_name' => 'Compra/Venta',
            'is_active' => true,
        ]);

        $candidates = collect(app(CommercialCommissionOrganizationService::class)->storeManagerCandidates())->keyBy('id');

        $this->assertArrayHasKey('005Qx00000ABCDe1AA', $candidates->all());
        $this->assertArrayNotHasKey('005Qx00000ABCDe2AA', $candidates->all());
        $this->assertSame('005Qx00000ABCDe3AA', $candidates->get((string) $director->salesforce_user_id)['id']);
    }

    public function test_november_store_manager_only_save_does_not_rewrite_objectives_or_settings(): void
    {
        $actor = $this->reportUser('Admin responsables', 'store-manager-only@example.test', ReportUser::ROLE_ADMIN, true);
        $managerId = '005Qx00000ABCDe4AA';
        SalesforceUser::query()->create([
            'salesforce_id' => $managerId,
            'name' => 'Jefe Alicante',
            'profile_name' => 'Compra/Venta',
            'is_active' => true,
        ]);
        $this->seedNovemberOrganization();
        $this->seedDelegationHistory('Alicante', 'a00Qx00000L8Pv7IAN');

        $settingBefore = CommercialCommissionMonthSetting::query()->where('month', '2026-11')->firstOrFail()->settings;
        $targetBefore = StoreManagerCommissionTarget::query()
            ->where(['month' => '2026-11', 'store_key' => 'alicante'])
            ->firstOrFail()
            ->only(['delivery_target', 'purchase_target']);

        $result = app(CommercialCommissionOrganizationService::class)->saveForMonth('2026-11', [
            'store_manager' => [
                'alicante' => [
                    'manager_id' => $managerId,
                    'mode' => 'manual',
                    'evidence_type' => 'month_end',
                    'reference' => 'fixture-store-manager-only',
                ],
            ],
        ], $actor);

        $this->assertSame(1, $result['evidence_recorded']);
        $this->assertSame($settingBefore, CommercialCommissionMonthSetting::query()->where('month', '2026-11')->firstOrFail()->settings);
        $this->assertSame($targetBefore, StoreManagerCommissionTarget::query()
            ->where(['month' => '2026-11', 'store_key' => 'alicante'])
            ->firstOrFail()
            ->only(['delivery_target', 'purchase_target']));
        $this->assertSame(0, StoreManagerCommissionTargetEvent::query()->where('month', '2026-11')->count());
    }

    public function test_november_noop_organization_save_does_not_write_configuration_or_target_events(): void
    {
        $this->reportUser('Admin sin cambios', 'organization-noop@example.test', ReportUser::ROLE_ADMIN, true);
        $this->seedNovemberOrganization();
        $setting = CommercialCommissionMonthSetting::query()->where('month', '2026-11')->firstOrFail();
        $updatedAt = $setting->updated_at?->toISOString();

        $result = app(CommercialCommissionOrganizationService::class)->saveForMonth('2026-11', [], ReportUser::query()->firstOrFail());

        $this->assertSame(0, $result['targets_updated']);
        $this->assertSame(0, $result['evidence_recorded']);
        $this->assertSame($updatedAt, CommercialCommissionMonthSetting::query()->where('month', '2026-11')->firstOrFail()->updated_at?->toISOString());
        $this->assertSame(0, StoreManagerCommissionTargetEvent::query()->count());
    }

    public function test_blank_area_manager_objective_inputs_do_not_clear_persisted_values(): void
    {
        $actor = $this->reportUser('Admin objetivos en blanco', 'organization-blank-objectives@example.test', ReportUser::ROLE_ADMIN, true);
        $this->seedNovemberOrganization();

        $result = app(CommercialCommissionOrganizationService::class)->saveForMonth('2026-11', [
            'benefit_targets' => ['alicante' => ''],
            'guarantee_targets' => ['alicante' => ''],
        ], $actor);

        $settings = app(CommercialCommissionFormulaConfigService::class)->forMonth('2026-11');
        $this->assertFalse($result['area_manager_changed']);
        $this->assertSame(100.0, (float) data_get($settings, 'area_manager.assignments.alicante.objectives.benefit'));
        $this->assertSame(50.0, (float) data_get($settings, 'area_manager.assignments.alicante.objectives.guarantee'));
    }

    public function test_reconciliation_keeps_persisted_null_distinct_from_displayed_area_manager_value(): void
    {
        $this->reportUser('Admin lectura de objetivos', 'organization-null-target@example.test', ReportUser::ROLE_ADMIN, true);
        $this->seedNovemberOrganization();
        StoreManagerCommissionTarget::query()
            ->where(['month' => '2026-11', 'store_key' => 'alicante'])
            ->update(['delivery_target' => null]);

        $row = collect(app(CommercialCommissionOrganizationService::class)->forMonth('2026-11')['rows'])
            ->firstWhere('delegation_key', 'alicante');

        $this->assertSame(10.0, (float) $row['delivery_target']);
        $this->assertNull($row['store_manager_objectives']['deliveries']);
        $this->assertSame('divergent', $row['delivery_reconciliation']['status']);
        $this->assertSame(10.0, $row['delivery_reconciliation']['area_manager']);
        $this->assertNull($row['delivery_reconciliation']['store_manager']);
    }

    public function test_area_manager_closure_protects_direct_store_manager_target_changes(): void
    {
        $actor = $this->reportUser('Admin cierre Area Manager', 'organization-area-closure@example.test', ReportUser::ROLE_ADMIN, true);
        $this->seedNovemberOrganization();
        CommercialCommissionClosure::query()->create([
            'month' => '2026-11',
            'closure_scope' => CommercialCommissionClosure::SCOPE_AREA_MANAGER,
            'status' => CommercialCommissionClosure::STATUS_DEFINITIVE,
        ]);

        $this->expectException(ValidationException::class);
        app(StoreManagerCommissionTargetService::class)
            ->updateForMonth('2026-11', ['alicante' => ['delivery_target' => 14]], (int) $actor->id);
    }

    public function test_role_changed_area_manager_history_keeps_stable_identity_without_becoming_selectable(): void
    {
        $manager = $this->reportUser('Area con cambio de rol', 'organization-role-change@example.test', ReportUser::ROLE_AREA_MANAGER, true, '005Qx00000RoleCh1AA');
        SalesforceUser::query()->create([
            'salesforce_id' => $manager->salesforce_user_id,
            'name' => $manager->name,
            'profile_name' => 'Area Manager',
            'is_active' => true,
        ]);
        $config = app(CommercialCommissionFormulaConfigService::class);
        $managerKey = $config->areaManagerKeyForReportUser((int) $manager->id);
        $config->saveForMonth('2026-11', [
            'area_manager' => [
                'assignments' => [
                    'alicante' => [
                        'label' => 'Alicante',
                        'manager_key' => $managerKey,
                        'objectives' => ['deliveries' => 10],
                    ],
                ],
            ],
        ]);
        $manager->update(['role' => ReportUser::ROLE_COMMERCIAL]);

        $definition = collect($config->areaManagerDefinitions($config->forMonth('2026-11')))
            ->keyBy('key')
            ->get($managerKey);

        $this->assertSame('Area con cambio de rol', $definition['label']);
        $this->assertFalse($definition['selectable']);
        $this->assertSame('historical_role_changed', $definition['identity_status']);
    }

    public function test_november_target_reconciliation_updates_only_changed_field_after_explicit_confirmation(): void
    {
        $actor = $this->reportUser('Admin objetivos noviembre', 'organization-targets@example.test', ReportUser::ROLE_ADMIN, true);
        $this->seedNovemberOrganization();
        $organization = app(CommercialCommissionOrganizationService::class);

        $row = collect($organization->forMonth('2026-11')['rows'])->firstWhere('delegation_key', 'alicante');
        $this->assertSame('divergent', $row['delivery_reconciliation']['status']);
        $this->assertSame(10.0, $row['delivery_reconciliation']['area_manager']);
        $this->assertSame(12, $row['delivery_reconciliation']['store_manager']);

        $this->expectException(ValidationException::class);
        $organization->saveForMonth('2026-11', [
            'targets' => ['alicante' => ['delivery_target' => 14]],
        ], $actor);
    }

    public function test_november_target_reconciliation_preserves_other_stores_and_updates_delivery_then_purchase(): void
    {
        $actor = $this->reportUser('Admin conciliación', 'organization-reconcile@example.test', ReportUser::ROLE_ADMIN, true);
        $this->seedNovemberOrganization();
        $organization = app(CommercialCommissionOrganizationService::class);

        $result = $organization->saveForMonth('2026-11', [
            'targets' => ['alicante' => ['delivery_target' => 14]],
            'target_confirmations' => ['alicante' => ['delivery_target' => true]],
        ], $actor);

        $this->assertSame(1, $result['targets_updated']);
        $alicante = StoreManagerCommissionTarget::query()->where(['month' => '2026-11', 'store_key' => 'alicante'])->firstOrFail();
        $murcia = StoreManagerCommissionTarget::query()->where(['month' => '2026-11', 'store_key' => 'murcia'])->firstOrFail();
        $this->assertSame(14, $alicante->delivery_target);
        $this->assertSame(5, $alicante->purchase_target);
        $this->assertSame(22, $murcia->delivery_target);
        $this->assertSame(20.0, (float) data_get(app(CommercialCommissionFormulaConfigService::class)->forMonth('2026-11'), 'area_manager.assignments.murcia.objectives.deliveries'));

        $organization->saveForMonth('2026-11', [
            'targets' => ['alicante' => ['purchase_target' => 8]],
            'target_confirmations' => ['alicante' => ['purchase_target' => true]],
        ], $actor);

        $alicante = $alicante->fresh();
        $this->assertSame(14, $alicante->delivery_target);
        $this->assertSame(8, $alicante->purchase_target);
        $this->assertSame(14.0, (float) data_get(app(CommercialCommissionFormulaConfigService::class)->forMonth('2026-11'), 'area_manager.assignments.alicante.objectives.deliveries'));
        $this->assertSame(8.0, (float) data_get(app(CommercialCommissionFormulaConfigService::class)->forMonth('2026-11'), 'area_manager.assignments.alicante.objectives.purchases'));
        $this->assertSame(2, StoreManagerCommissionTargetEvent::query()->where('month', '2026-11')->count());
    }

    public function test_november_area_manager_only_change_preserves_store_manager_targets(): void
    {
        $actor = $this->reportUser('Admin Area Manager', 'organization-area-manager@example.test', ReportUser::ROLE_ADMIN, true);
        $newManager = $this->reportUser('Area Nuevo', 'organization-area-new@example.test', ReportUser::ROLE_AREA_MANAGER, true);
        SalesforceUser::query()->create([
            'salesforce_id' => '005Qx00000AreaN1AA',
            'name' => 'Area Nuevo',
            'profile_name' => 'Area Manager',
            'is_active' => true,
        ]);
        $newManager->update(['salesforce_user_id' => '005Qx00000AreaN1AA']);
        $this->seedNovemberOrganization();
        $organization = app(CommercialCommissionOrganizationService::class);
        $zone = collect($organization->forMonth('2026-11')['zones'])
            ->first(fn (array $row): bool => collect($row['delegations'])->contains('delegation_key', 'alicante'));
        $newManagerKey = app(CommercialCommissionFormulaConfigService::class)->areaManagerKeyForReportUser((int) $newManager->id);
        $targetBefore = StoreManagerCommissionTarget::query()
            ->where('month', '2026-11')
            ->orderBy('store_key')
            ->pluck('delivery_target', 'store_key')
            ->all();

        $result = $organization->saveForMonth('2026-11', [
            'zone_managers' => [$zone['key'] => $newManagerKey],
            'confirm_zone_managers' => true,
        ], $actor);

        $this->assertTrue($result['area_manager_changed']);
        $this->assertSame($targetBefore, StoreManagerCommissionTarget::query()
            ->where('month', '2026-11')
            ->orderBy('store_key')
            ->pluck('delivery_target', 'store_key')
            ->all());
        $this->assertSame(0, StoreManagerCommissionTargetEvent::query()->count());
        $this->assertSame($newManagerKey, data_get(
            app(CommercialCommissionFormulaConfigService::class)->forMonth('2026-11'),
            'area_manager.assignments.alicante.manager_key'
        ));
    }

    public function test_december_target_edit_is_partial_and_does_not_create_unrelated_configuration(): void
    {
        $actor = $this->reportUser('Admin diciembre', 'organization-december@example.test', ReportUser::ROLE_ADMIN, true);
        $config = app(CommercialCommissionFormulaConfigService::class);
        $config->saveForMonth('2026-12', [
            'area_manager' => [
                'assignments' => [
                    'alicante' => [
                        'label' => 'Alicante',
                        'manager_key' => 'david-baeza',
                        'objectives' => ['deliveries' => 8, 'purchases' => 4, 'benefit' => 100, 'guarantee' => 50],
                    ],
                ],
            ],
        ]);
        StoreManagerCommissionTarget::query()->create([
            'month' => '2026-12',
            'zone' => 'Levante',
            'store_key' => 'alicante',
            'store_name' => 'Alicante',
            'delivery_target' => 9,
            'purchase_target' => 4,
            'source_sha256' => str_repeat('d', 64),
            'source_label' => 'fixture-december',
            'source_type' => 'inherited',
            'source_month' => '2026-11',
        ]);
        $beforeFinancials = data_get(CommercialCommissionMonthSetting::query()->where('month', '2026-12')->firstOrFail()->settings, 'financials');

        $result = app(CommercialCommissionOrganizationService::class)->saveForMonth('2026-12', [
            'targets' => ['alicante' => ['delivery_target' => 10]],
            'target_confirmations' => ['alicante' => ['delivery_target' => true]],
        ], $actor);

        $this->assertSame(1, $result['targets_updated']);
        $this->assertSame(10, StoreManagerCommissionTarget::query()->where(['month' => '2026-12', 'store_key' => 'alicante'])->firstOrFail()->delivery_target);
        $this->assertSame(4, StoreManagerCommissionTarget::query()->where(['month' => '2026-12', 'store_key' => 'alicante'])->firstOrFail()->purchase_target);
        $this->assertSame($beforeFinancials, data_get(CommercialCommissionMonthSetting::query()->where('month', '2026-12')->firstOrFail()->settings, 'financials'));
        $this->assertSame(10.0, (float) data_get($config->forMonth('2026-12'), 'area_manager.assignments.alicante.objectives.deliveries'));
    }

    public function test_transient_not_applicable_target_cannot_become_an_economic_zero_or_nonzero_target(): void
    {
        $actor = $this->reportUser('Admin no aplicable', 'organization-not-applicable@example.test', ReportUser::ROLE_ADMIN, true);
        $config = app(CommercialCommissionFormulaConfigService::class);
        $config->saveForMonth('2026-11', [
            'area_manager' => [
                'assignments' => [
                    'malaga-santa-barbara' => [
                        'label' => 'Málaga Santa Bárbara',
                        'manager_key' => 'david-baeza',
                        'objectives' => ['deliveries' => null, 'purchases' => null, 'benefit' => null, 'guarantee' => null],
                    ],
                ],
            ],
        ]);
        StoreManagerCommissionTarget::query()->create([
            'month' => '2026-11',
            'zone' => 'Sur',
            'store_key' => 'malaga-santa-barbara',
            'store_name' => 'Málaga Santa Bárbara',
            'delivery_target' => 0,
            'purchase_target' => 0,
            'source_sha256' => str_repeat('b', 64),
            'source_label' => 'fixture-transient',
            'source_type' => 'admin_not_applicable',
            'source_month' => null,
        ]);

        app(CommercialCommissionOrganizationService::class)->saveForMonth('2026-11', [
            'targets' => ['malaga-santa-barbara' => ['delivery_target' => 0, 'purchase_target' => 0]],
        ], $actor);
        $this->assertSame(0, StoreManagerCommissionTargetEvent::query()->count());

        $this->expectException(ValidationException::class);
        app(CommercialCommissionOrganizationService::class)->saveForMonth('2026-11', [
            'targets' => ['malaga-santa-barbara' => ['delivery_target' => 1]],
            'target_confirmations' => ['malaga-santa-barbara' => ['delivery_target' => true]],
        ], $actor);
    }

    public function test_october_target_reference_remains_immutable_when_area_manager_differs(): void
    {
        $actor = $this->reportUser('Admin octubre', 'organization-october@example.test', ReportUser::ROLE_ADMIN, true);
        $config = app(CommercialCommissionFormulaConfigService::class);
        $config->saveForMonth('2026-10', [
            'area_manager' => [
                'assignments' => [
                    'alicante' => [
                        'label' => 'Alicante',
                        'manager_key' => 'david-baeza',
                        'objectives' => ['deliveries' => 12, 'purchases' => 5, 'benefit' => 100, 'guarantee' => 50],
                    ],
                ],
            ],
        ]);
        StoreManagerCommissionTarget::query()->create([
            'month' => '2026-10',
            'zone' => 'Levante',
            'store_key' => 'alicante',
            'store_name' => 'Alicante',
            'delivery_target' => 10,
            'purchase_target' => 5,
            'source_sha256' => str_repeat('c', 64),
            'source_label' => 'fixture-october-reference',
            'source_type' => 'imported',
            'source_month' => '2026-10',
        ]);
        $settingsBefore = CommercialCommissionMonthSetting::query()->where('month', '2026-10')->firstOrFail()->settings;

        $this->expectException(ValidationException::class);
        try {
            app(CommercialCommissionOrganizationService::class)->saveForMonth('2026-10', [
                'targets' => ['alicante' => ['delivery_target' => 11]],
                'target_confirmations' => ['alicante' => ['delivery_target' => true]],
            ], $actor);
        } finally {
            $this->assertSame($settingsBefore, CommercialCommissionMonthSetting::query()->where('month', '2026-10')->firstOrFail()->settings);
            $this->assertSame(10, StoreManagerCommissionTarget::query()->where(['month' => '2026-10', 'store_key' => 'alicante'])->firstOrFail()->delivery_target);
        }
    }

    public function test_zone_state_distinguishes_partial_and_mixed_without_auto_extending_a_manager(): void
    {
        $first = $this->reportUser('Area Uno', 'area-one@example.test', ReportUser::ROLE_AREA_MANAGER, true);
        $second = $this->reportUser('Area Dos', 'area-two@example.test', ReportUser::ROLE_AREA_MANAGER, true);
        foreach ([[$first, '005Qx00000AreaO1AA'], [$second, '005Qx00000AreaD1AA']] as [$areaManager, $salesforceId]) {
            SalesforceUser::query()->create([
                'salesforce_id' => $salesforceId,
                'name' => $areaManager->name,
                'profile_name' => 'Area Manager',
                'is_active' => true,
            ]);
            $areaManager->update(['salesforce_user_id' => $salesforceId]);
        }
        $config = app(CommercialCommissionFormulaConfigService::class);
        $organization = app(CommercialCommissionOrganizationService::class);
        $effective = $config->forMonth('2026-11');
        $zone = collect($organization->forMonth('2026-11')['zones'])
            ->first(fn (array $row): bool => $row['delegation_count'] >= 2);
        $zoneKey = $zone['key'];
        $zoneKeys = collect($zone['delegations'])->pluck('delegation_key')->values();
        $assignments = $effective['area_manager']['assignments'];
        foreach ($zoneKeys as $index => $delegationKey) {
            $assignments[$delegationKey]['manager_key'] = $index === 0
                ? $config->areaManagerKeyForReportUser((int) $first->id)
                : '';
        }
        $effective['area_manager']['assignments'] = $assignments;
        $config->saveForMonth('2026-11', $effective);
        $zone = collect($organization->forMonth('2026-11')['zones'])
            ->first(fn (array $row): bool => $row['key'] === $zoneKey);
        $this->assertSame('partial', $zone['assignment_state']);

        $assignments[$zoneKeys[1]]['manager_key'] = $config->areaManagerKeyForReportUser((int) $second->id);
        $effective['area_manager']['assignments'] = $assignments;
        $config->saveForMonth('2026-11', $effective);
        $zone = collect($organization->forMonth('2026-11')['zones'])
            ->first(fn (array $row): bool => $row['key'] === $zoneKey);
        $this->assertSame('mixed', $zone['assignment_state']);
    }

    public function test_historical_area_manager_key_cannot_be_assigned_to_a_new_zone(): void
    {
        $actor = $this->reportUser('Admin identidad histórica', 'organization-historical@example.test', ReportUser::ROLE_ADMIN, true);
        $config = app(CommercialCommissionFormulaConfigService::class);
        $config->saveForMonth('2026-11', [
            'area_manager' => [
                'assignments' => [
                    'alicante' => ['label' => 'Alicante', 'manager_key' => '', 'objectives' => []],
                ],
            ],
        ]);

        $this->expectException(ValidationException::class);
        app(CommercialCommissionOrganizationService::class)->saveForMonth('2026-11', [
            'zone_managers' => ['levante' => 'david-baeza'],
            'confirm_zone_managers' => true,
        ], $actor);
    }

    public function test_unaccredited_administrative_salesforce_identity_is_not_an_economic_candidate(): void
    {
        $this->reportUser('Administrador no acreditado', 'unaccredited-admin@example.test', ReportUser::ROLE_ADMIN, true, '005Qx00000ABCDe5AA');
        $this->reportUser('Area no acreditado', 'unaccredited-area@example.test', ReportUser::ROLE_AREA_MANAGER, true, '005Qx00000ABCDe6AA');

        $candidates = collect(app(CommercialCommissionOrganizationService::class)->storeManagerCandidates())->keyBy('id');

        $this->assertArrayNotHasKey('005Qx00000ABCDe5AA', $candidates->all());
        $this->assertArrayNotHasKey('005Qx00000ABCDe6AA', $candidates->all());
    }

    private function seedNovemberOrganization(): void
    {
        $config = app(CommercialCommissionFormulaConfigService::class);
        $config->saveForMonth('2026-11', [
            'area_manager' => [
                'assignments' => [
                    'alicante' => [
                        'label' => 'Alicante',
                        'manager_key' => 'david-baeza',
                        'objectives' => ['deliveries' => 10, 'purchases' => 5, 'benefit' => 100, 'guarantee' => 50],
                    ],
                    'murcia' => [
                        'label' => 'Murcia',
                        'manager_key' => 'david-baeza',
                        'objectives' => ['deliveries' => 20, 'purchases' => 6, 'benefit' => 200, 'guarantee' => 60],
                    ],
                ],
            ],
        ]);
        foreach ([
            ['store_key' => 'alicante', 'store_name' => 'Alicante', 'delivery_target' => 12, 'purchase_target' => 5],
            ['store_key' => 'murcia', 'store_name' => 'Murcia', 'delivery_target' => 22, 'purchase_target' => 6],
        ] as $target) {
            StoreManagerCommissionTarget::query()->create([
                'month' => '2026-11',
                'zone' => 'Levante',
                'source_sha256' => str_repeat('a', 64),
                'source_label' => 'fixture-november',
                'source_type' => 'imported',
                'source_month' => '2026-11',
                ...$target,
            ]);
        }
    }

    private function seedDelegationHistory(string $name, string $delegationId): void
    {
        SalesforceDelegationManagerHistory::query()->create([
            'source_key' => 'fixture:'.$delegationId.':2026-11',
            'delegation_salesforce_id' => $delegationId,
            'delegation_name' => $name,
            'delegation_key' => strtolower(str_replace(' ', '-', $name)),
            'manager_salesforce_user_id' => null,
            'manager_name' => null,
            'effective_at' => '2026-11-30 23:59:59',
            'coverage_from' => '2026-11-01 00:00:00',
            'coverage_to' => '2026-12-01 00:00:00',
            'observed_at' => '2026-12-01 00:00:00',
            'source' => 'fixture',
            'evidence_reference' => 'fixture-history',
            'recorded_by' => 'fixture',
            'history_verified' => true,
        ]);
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
