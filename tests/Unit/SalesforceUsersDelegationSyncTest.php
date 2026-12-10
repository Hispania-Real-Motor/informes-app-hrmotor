<?php

namespace Tests\Unit;

use App\Models\CommercialCommissionRosterMember;
use App\Models\CommercialDelegationSnapshot;
use App\Models\ContactCenterCommissionRosterMember;
use App\Models\SalesforceOpportunity;
use App\Models\SalesforceUser;
use App\Services\Reports\MonthlyCommercial\Sync\SalesforceMonthlyUsersSyncService;
use App\Services\Reports\MonthlyCommercial\Sync\SalesforceUserEmploymentDateFieldResolver;
use App\Services\Reports\ReservationsSales\CommercialDelegationSnapshotService;
use App\Services\Salesforce\SalesforceClient;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class SalesforceUsersDelegationSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_descubre_unico_candidato_laboral_y_excluye_fechas_tecnicas(): void
    {
        $client = new class extends SalesforceClient
        {
            public function __construct() {}

            public function describe(string $object): array
            {
                return [
                    'name' => $object,
                    'fields' => [
                        ['name' => 'CreatedDate', 'type' => 'datetime', 'label' => 'Created Date'],
                        ['name' => 'LastLoginDate', 'type' => 'datetime', 'label' => 'Last Login Date'],
                        [
                            'name' => 'TEST_EMPLOYMENT_START__c',
                            'type' => 'date',
                            'label' => 'Fecha de incorporación laboral',
                            'description' => 'Fecha de inicio de empleo mantenida por Recursos Humanos.',
                            'isAccessible' => true,
                        ],
                    ],
                ];
            }
        };

        config(['commercial_commissions.salesforce_employment_date_field' => null]);
        $result = (new SalesforceUserEmploymentDateFieldResolver($client))->discover();

        $this->assertSame('candidate', $result['status']);
        $this->assertNull($result['selected_field']);
        $this->assertSame('TEST_EMPLOYMENT_START__c', data_get($result, 'candidate_field.name'));
        $this->assertFalse(data_get($result, 'approval.business_approved'));
        config(['commercial_commissions.salesforce_employment_date_field' => 'TEST_EMPLOYMENT_START__c']);
        $approved = (new SalesforceUserEmploymentDateFieldResolver($client))->discover();
        $this->assertSame('approved', $approved['status']);
        $this->assertSame('TEST_EMPLOYMENT_START__c', data_get($approved, 'selected_field.name'));
        $this->assertNotContains('CreatedDate', collect($result['candidates'])->pluck('name')->all());
        $this->assertNotContains('LastLoginDate', collect($result['candidates'])->pluck('name')->all());
    }

    public function test_created_date_exige_metadatos_compatibles_y_accesibles(): void
    {
        $client = Mockery::mock(SalesforceClient::class);
        $client->shouldReceive('describe')->times(3)->andReturn(
            ['name' => 'User', 'fields' => []],
            ['name' => 'User', 'fields' => [[
                'name' => 'CreatedDate',
                'type' => 'datetime',
                'label' => 'Created Date',
                'isAccessible' => false,
            ]]],
            ['name' => 'User', 'fields' => [[
                'name' => 'CreatedDate',
                'type' => 'string',
                'label' => 'Created Date',
                'isAccessible' => true,
            ]]],
        );
        config(['commercial_commissions.salesforce_employment_date_field' => 'CreatedDate']);

        foreach (range(1, 3) as $ignored) {
            $result = (new SalesforceUserEmploymentDateFieldResolver($client))->discover();

            $this->assertSame('approved_field_unavailable', $result['status']);
            $this->assertNull($result['approved_field']);
            $this->assertFalse(data_get($result, 'approval.business_approved'));
        }
    }

    public function test_no_selecciona_un_campo_laboral_si_los_metadatos_son_ambiguos(): void
    {
        $client = new class extends SalesforceClient
        {
            public function __construct() {}

            public function describe(string $object): array
            {
                return [
                    'name' => $object,
                    'fields' => [
                        ['name' => 'TEST_EMPLOYMENT_START__c', 'type' => 'date', 'label' => 'Fecha de incorporación laboral'],
                        ['name' => 'TEST_REHIRE_DATE__c', 'type' => 'date', 'label' => 'Fecha de reincorporación laboral'],
                    ],
                ];
            }
        };

        $result = (new SalesforceUserEmploymentDateFieldResolver($client))->discover();

        $this->assertSame('ambiguous', $result['status']);
        $this->assertNull($result['selected_field']);
        $this->assertCount(2, $result['candidates']);
    }

    public function test_marca_not_found_si_el_unico_campo_laboral_no_es_accesible(): void
    {
        $client = new class extends SalesforceClient
        {
            public function __construct() {}

            public function describe(string $object): array
            {
                return [
                    'name' => $object,
                    'fields' => [[
                        'name' => 'TEST_EMPLOYMENT_START__c',
                        'type' => 'date',
                        'label' => 'Fecha de incorporación laboral',
                        'isAccessible' => false,
                    ]],
                ];
            }
        };

        $result = (new SalesforceUserEmploymentDateFieldResolver($client))->discover();

        $this->assertSame('not_found', $result['status']);
        $this->assertNull($result['selected_field']);
    }

    public function test_sincroniza_la_fecha_laboral_del_roster_sin_usar_created_date(): void
    {
        CommercialCommissionRosterMember::query()->create([
            'month' => '2026-11',
            'delegation_key' => 'palma',
            'delegation_name' => 'Palma',
            'salesforce_user_id' => '005-roster-employment',
            'member_name' => 'Usuario roster',
            'coverage_from' => '2026-11-01 00:00:00',
            'coverage_to' => '2026-12-01 00:00:00',
            'source' => 'fixture',
            'evidence_reference' => 'fixture-employment',
            'recorded_by' => 'integration-test',
            'history_verified' => true,
        ]);
        $client = new class extends SalesforceClient
        {
            public array $queries = [];

            public function __construct() {}

            public function describe(string $object): array
            {
                return [
                    'name' => $object,
                    'fields' => [[
                        'name' => 'TEST_EMPLOYMENT_START__c',
                        'type' => 'date',
                        'label' => 'Fecha de incorporación laboral',
                        'description' => 'Fecha de inicio de empleo.',
                    ]],
                ];
            }

            public function query(string $soql): array
            {
                $this->queries[] = $soql;

                if (! str_contains($soql, 'WHERE Id IN')) {
                    return [];
                }

                return [[
                    'Id' => '005-roster-employment',
                    'Name' => 'Usuario roster',
                    'Email' => 'roster@example.test',
                    'CreatedDate' => '2026-10-20T08:00:00.000+0000',
                    'TEST_EMPLOYMENT_START__c' => '2026-08-31',
                    'Profile' => ['Name' => 'Marketing'],
                    'USR_SEL_Delegacion__c' => 'Palma',
                    'Comision_Tasador__c' => false,
                    'IsActive' => false,
                ]];
            }
        };

        config(['commercial_commissions.salesforce_employment_date_field' => 'TEST_EMPLOYMENT_START__c']);

        $result = (new SalesforceMonthlyUsersSyncService($client))->sync();
        $user = SalesforceUser::query()->where('salesforce_id', '005-roster-employment')->firstOrFail();

        $this->assertSame(1, $result['tracked_refresh_queries']);
        $this->assertSame('approved', data_get($result, 'employment_date_discovery.status'));
        $this->assertSame('approved', $user->employment_date_evidence_status);
        $this->assertSame('2026-08-31', $user->employment_date?->toDateString());
        $this->assertSame('TEST_EMPLOYMENT_START__c', $user->employment_date_field);
        $this->assertSame('salesforce.User.TEST_EMPLOYMENT_START__c', $user->employment_date_source);
        $this->assertFalse($user->is_active);
        $this->assertNotSame($user->created_date?->toDateString(), $user->employment_date?->toDateString());
        $this->assertStringContainsString('TEST_EMPLOYMENT_START__c', implode("\n", $client->queries));
    }

    public function test_sincroniza_created_date_autorizado_sin_duplicar_soql_y_mantiene_idempotencia(): void
    {
        CommercialCommissionRosterMember::query()->create([
            'month' => '2026-11',
            'delegation_key' => 'palma',
            'delegation_name' => 'Palma',
            'salesforce_user_id' => '005-created-date',
            'member_name' => 'Usuario CreatedDate',
            'coverage_from' => '2026-11-01 00:00:00',
            'coverage_to' => '2026-12-01 00:00:00',
            'source' => 'fixture',
            'evidence_reference' => 'fixture-created-date',
            'recorded_by' => 'integration-test',
            'history_verified' => true,
        ]);

        $client = new class extends SalesforceClient
        {
            public array $queries = [];

            public function __construct() {}

            public function describe(string $object): array
            {
                return [
                    'name' => $object,
                    'fields' => [
                        ['name' => 'CreatedDate', 'type' => 'datetime', 'label' => 'Created Date', 'isAccessible' => true],
                        ['name' => 'LastLoginDate', 'type' => 'datetime', 'label' => 'Last Login Date', 'isAccessible' => true],
                    ],
                ];
            }

            public function query(string $soql): array
            {
                $this->queries[] = $soql;
                if (! str_contains($soql, 'WHERE Id IN')) {
                    return [];
                }

                return [[
                    'Id' => '005-created-date',
                    'Name' => 'Usuario CreatedDate',
                    'Email' => 'created-date@example.test',
                    'CreatedDate' => '2026-08-31T23:30:00.000+0000',
                    'Profile' => ['Name' => 'Marketing'],
                    'USR_SEL_Delegacion__c' => 'Palma',
                    'Comision_Tasador__c' => false,
                    'IsActive' => false,
                ]];
            }
        };

        config(['commercial_commissions.salesforce_employment_date_field' => 'CreatedDate']);
        CarbonImmutable::setTestNow('2026-12-10 10:00:00');
        $service = new SalesforceMonthlyUsersSyncService($client);

        $first = $service->sync();
        $user = SalesforceUser::query()->where('salesforce_id', '005-created-date')->firstOrFail();
        $firstSyncedAt = $user->employment_date_synced_at?->toIso8601String();

        $this->assertSame(1, $first['saved']);
        $this->assertSame('approved', data_get($first, 'employment_date_discovery.status'));
        $this->assertSame('2026-09-01', $user->employment_date?->toDateString());
        $this->assertSame('CreatedDate', $user->employment_date_field);
        $this->assertSame('salesforce.User.CreatedDate', $user->employment_date_source);
        $this->assertSame('approved', $user->employment_date_evidence_status);
        $this->assertCount(2, $client->queries);
        foreach ($client->queries as $query) {
            $this->assertSame(1, substr_count($query, 'CreatedDate'));
        }

        $client->queries = [];
        CarbonImmutable::setTestNow('2026-12-10 10:05:00');
        $second = $service->sync();
        $user->refresh();

        $this->assertSame(1, $second['unchanged']);
        $this->assertSame(0, $second['updated']);
        $this->assertSame($firstSyncedAt, $user->employment_date_synced_at?->toIso8601String());
        $this->assertSame('2026-09-01', $user->employment_date?->toDateString());
        foreach ($client->queries as $query) {
            $this->assertSame(1, substr_count($query, 'CreatedDate'));
        }
    }

    public function test_created_date_invalido_o_nulo_queda_pendiente_sin_interrumpir_la_sincronizacion(): void
    {
        $client = new class extends SalesforceClient
        {
            public array $record = [
                'Id' => '005-created-date-invalid',
                'Name' => 'Usuario CreatedDate inválido',
                'Email' => 'created-date-invalid@example.test',
                'CreatedDate' => 'not-a-date',
                'Profile' => ['Name' => 'Compra/Venta'],
                'USR_SEL_Delegacion__c' => 'Palma',
                'Comision_Tasador__c' => false,
                'IsActive' => true,
            ];

            public function __construct() {}

            public function describe(string $object): array
            {
                return [
                    'name' => $object,
                    'fields' => [[
                        'name' => 'CreatedDate',
                        'type' => 'datetime',
                        'label' => 'Created Date',
                        'isAccessible' => true,
                    ]],
                ];
            }

            public function query(string $soql): array
            {
                return [$this->record];
            }
        };

        config(['commercial_commissions.salesforce_employment_date_field' => 'CreatedDate']);
        $service = new SalesforceMonthlyUsersSyncService($client);

        $invalid = $service->sync();
        $user = SalesforceUser::query()->where('salesforce_id', '005-created-date-invalid')->firstOrFail();
        $this->assertSame('approved_invalid_value', $user->employment_date_evidence_status);
        $this->assertNull($user->employment_date);
        $this->assertNull($user->created_date);
        $this->assertSame('approved', data_get($invalid, 'employment_date_discovery.status'));

        $client->record['CreatedDate'] = null;
        $missing = $service->sync();
        $user->refresh();
        $this->assertSame('approved_missing_value', $user->employment_date_evidence_status);
        $this->assertNull($user->employment_date);
        $this->assertSame(1, $missing['updated']);
    }

    public function test_guarda_delegacion_de_usuario_salesforce(): void
    {
        $client = new class extends SalesforceClient
        {
            public string $soql = '';

            public function __construct() {}

            public function query(string $soql): array
            {
                $this->soql = $soql;

                return [[
                    'Id' => '005-commercial',
                    'Name' => 'Comercial Madrid',
                    'Email' => 'comercial.madrid@hrmotor.com',
                    'CreatedDate' => '2026-04-10T14:11:59.000+0000',
                    'Profile' => ['Name' => 'Compra/Venta'],
                    'USR_SEL_Delegacion__c' => 'HR MOTOR MADRID',
                    'Comision_Tasador__c' => true,
                    'IsActive' => true,
                ]];
            }
        };

        $result = (new SalesforceMonthlyUsersSyncService($client))->sync();

        $this->assertSame(1, $result['saved']);
        $this->assertDatabaseHas('salesforce_users', [
            'salesforce_id' => '005-commercial',
            'user_delegation' => 'HR MOTOR MADRID',
        ]);
        $user = SalesforceUser::firstOrFail();

        $this->assertSame('HR MOTOR MADRID', $user->user_delegation);
        $this->assertSame('comercial.madrid@hrmotor.com', $user->email);
        $this->assertTrue($user->is_active);
        $this->assertTrue($user->commission_appraiser);
        $this->assertInstanceOf(CarbonInterface::class, $user->created_date);
        $this->assertSame('2026-04-10 14:11:59', $user->created_date->utc()->format('Y-m-d H:i:s'));
        $this->assertStringContainsString('CreatedDate', $client->soql);
    }

    public function test_preserva_la_ultima_fecha_exitosa_pero_invalida_su_uso_si_el_descubrimiento_posterior_es_ambiguo(): void
    {
        config(['commercial_commissions.salesforce_employment_date_field' => 'TEST_EMPLOYMENT_START__c']);
        $resolver = Mockery::mock(SalesforceUserEmploymentDateFieldResolver::class);
        $resolver->shouldReceive('discover')->once()->andReturn([
            'status' => 'approved',
            'selected_field' => ['name' => 'TEST_EMPLOYMENT_START__c'],
            'approved_field' => ['name' => 'TEST_EMPLOYMENT_START__c'],
        ]);
        $resolver->shouldReceive('discover')->once()->andReturn([
            'status' => 'ambiguous',
            'selected_field' => null,
            'approved_field' => null,
            'candidates' => [
                ['name' => 'TEST_EMPLOYMENT_START__c'],
                ['name' => 'TEST_REHIRE_DATE__c'],
            ],
        ]);
        $client = new class extends SalesforceClient
        {
            public function __construct() {}

            public function query(string $soql): array
            {
                $record = [
                    'Id' => '005-stale-employment',
                    'Name' => 'Evidencia stale',
                    'Email' => 'stale@example.test',
                    'CreatedDate' => '2026-04-10T14:11:59.000+0000',
                    'Profile' => ['Name' => 'Marketing'],
                    'USR_SEL_Delegacion__c' => 'Palma',
                    'Comision_Tasador__c' => false,
                    'IsActive' => true,
                ];
                if (str_contains($soql, 'TEST_EMPLOYMENT_START__c')) {
                    $record['TEST_EMPLOYMENT_START__c'] = '2026-08-31';
                }

                return [$record];
            }
        };

        $service = new SalesforceMonthlyUsersSyncService($client, employmentDateResolver: $resolver);
        $service->sync();
        $first = SalesforceUser::query()->where('salesforce_id', '005-stale-employment')->firstOrFail();

        CarbonImmutable::setTestNow('2026-12-09 10:00:00');
        $service->sync();
        $second = SalesforceUser::query()->where('salesforce_id', '005-stale-employment')->firstOrFail();

        $this->assertSame('2026-08-31', $second->employment_date?->toDateString());
        $this->assertSame('TEST_EMPLOYMENT_START__c', $second->employment_date_field);
        $this->assertSame('approved', $first->employment_date_evidence_status);
        $this->assertSame('discovery_ambiguous', $second->employment_date_evidence_status);
    }

    public function test_no_reescribe_usuario_identico_y_actualiza_un_cambio_real(): void
    {
        $client = new class extends SalesforceClient
        {
            public array $record = [
                'Id' => '005-stable',
                'Name' => 'Comercial estable',
                'Email' => 'stable@example.test',
                'Profile' => ['Name' => 'Compra/Venta'],
                'USR_SEL_Delegacion__c' => 'MADRID',
                'Comision_Tasador__c' => false,
                'IsActive' => true,
                'CreatedDate' => '2026-04-10T14:11:59.000+0000',
                'attributes' => ['type' => 'User', 'url' => '/users/005-stable'],
                'OptionalNull' => null,
            ];

            public function __construct() {}

            public function query(string $soql): array
            {
                return [$this->record];
            }
        };

        $service = new SalesforceMonthlyUsersSyncService($client);
        CarbonImmutable::setTestNow('2026-05-03 10:00:00');
        $first = $service->sync();
        $originalUpdatedAt = SalesforceUser::where('salesforce_id', '005-stable')->value('updated_at');

        CarbonImmutable::setTestNow('2026-05-03 10:15:00');
        $client->record['attributes'] = ['url' => '/users/005-stable', 'type' => 'User'];
        $client->record['OptionalNull'] = '';
        $second = $service->sync();

        $this->assertSame(1, $first['inserted']);
        $this->assertSame(1, $second['unchanged']);
        $this->assertSame(0, $second['updated']);
        $this->assertEquals($originalUpdatedAt, SalesforceUser::where('salesforce_id', '005-stable')->value('updated_at'));

        $client->record['USR_SEL_Delegacion__c'] = 'ALCOBENDAS';
        CarbonImmutable::setTestNow('2026-05-03 10:30:00');
        $third = $service->sync();

        $this->assertSame(1, $third['updated']);
        $this->assertSame('ALCOBENDAS', SalesforceUser::where('salesforce_id', '005-stable')->value('user_delegation'));
        $this->assertNotEquals($originalUpdatedAt, SalesforceUser::where('salesforce_id', '005-stable')->value('updated_at'));
    }

    public function test_persiste_inactivos_para_historial_sin_ocultar_su_estado(): void
    {
        $client = new class extends SalesforceClient
        {
            public string $soql = '';

            public function __construct() {}

            public function query(string $soql): array
            {
                $this->soql = $soql;

                return [[
                    'Id' => '005-inactive-history', 'Name' => 'Histórico', 'Email' => null,
                    'Profile' => ['Name' => 'Compra/Venta'], 'USR_SEL_Delegacion__c' => 'HR MOTOR ALICANTE',
                    'Comision_Tasador__c' => false, 'IsActive' => false,
                ]];
            }
        };

        (new SalesforceMonthlyUsersSyncService($client))->sync();

        $this->assertDatabaseHas('salesforce_users', [
            'salesforce_id' => '005-inactive-history',
            'is_active' => false,
        ]);
        $this->assertNull(SalesforceUser::query()->firstOrFail()->created_date);
        $this->assertStringNotContainsString('IsActive = true', $client->soql);
    }

    public function test_refresca_usuario_conocido_fuera_del_filtro_y_cierra_snapshot_sin_falsear_is_active(): void
    {
        SalesforceUser::query()->create([
            'salesforce_id' => '005-profile-change', 'name' => 'Cambio perfil',
            'profile_name' => 'Compra/Venta', 'user_delegation' => 'HR MOTOR ALICANTE',
            'is_active' => true, 'commission_appraiser' => false,
        ]);
        CommercialDelegationSnapshot::query()->create([
            'salesforce_user_id' => '005-profile-change', 'delegation' => 'Alicante',
            'zone' => 'Zona Mediterraneo', 'observed_from' => '2026-08-01 00:00:00', 'source' => 'test',
        ]);
        $client = new class extends SalesforceClient
        {
            public array $queries = [];

            public function __construct() {}

            public function query(string $soql): array
            {
                $this->queries[] = $soql;
                if (! str_contains($soql, 'WHERE Id IN')) {
                    return [];
                }

                return [[
                    'Id' => '005-profile-change', 'Name' => 'Cambio perfil', 'Email' => null,
                    'CreatedDate' => '2026-04-10T14:11:59.000+0000',
                    'Profile' => ['Name' => 'Marketing'], 'USR_SEL_Delegacion__c' => 'HR MOTOR ALICANTE',
                    'Comision_Tasador__c' => false, 'IsActive' => true,
                ]];
            }
        };

        $result = (new SalesforceMonthlyUsersSyncService($client))->sync();
        app(CommercialDelegationSnapshotService::class)->captureCurrentUsers(CarbonImmutable::parse('2026-08-26 07:15:00', 'UTC'));

        $this->assertSame(1, $result['tracked_refresh_queries']);
        $this->assertSame('Marketing', SalesforceUser::query()->value('profile_name'));
        $this->assertTrue(SalesforceUser::query()->firstOrFail()->is_active);
        $this->assertSame(
            '2026-04-10 14:11:59',
            SalesforceUser::query()->firstOrFail()->created_date->utc()->format('Y-m-d H:i:s')
        );
        $this->assertSame(0, CommercialDelegationSnapshot::query()->whereNull('observed_until')->count());
        $this->assertStringContainsString("'005-profile-change'", implode("\n", $client->queries));
        $this->assertStringContainsString('CreatedDate', implode("\n", $client->queries));
    }

    public function test_roster_contact_center_se_refresca_en_un_unico_batch_sin_ampliar_la_query_principal(): void
    {
        foreach (['005Qx00000RosterA1', '005Qx00000RosterB2', '005Qx00000RosterC3'] as $id) {
            ContactCenterCommissionRosterMember::query()->create([
                'salesforce_user_id' => $id,
                'display_name' => 'Agente roster',
                'effective_from' => '2026-09-01',
            ]);
        }

        $this->assertDatabaseMissing('salesforce_users', ['salesforce_id' => '005Qx00000RosterA1']);

        $client = new class extends SalesforceClient
        {
            public array $queries = [];

            public function __construct() {}

            public function query(string $soql): array
            {
                $this->queries[] = $soql;

                if (! str_contains($soql, 'WHERE Id IN')) {
                    return [];
                }

                return [[
                    'Id' => '005Qx00000RosterA1', 'Name' => 'Agente Salesforce', 'Email' => null,
                    'CreatedDate' => '2026-09-09T07:42:09.000+0000', 'Profile' => ['Name' => 'CALL COMUNIDAD'],
                    'USR_SEL_Delegacion__c' => null, 'Comision_Tasador__c' => false, 'IsActive' => true,
                ]];
            }
        };

        $result = (new SalesforceMonthlyUsersSyncService($client))->sync();
        $tracked = collect($client->queries)->filter(fn (string $query): bool => str_contains($query, 'WHERE Id IN'));

        $this->assertSame(1, $result['tracked_refresh_queries']);
        $this->assertCount(1, $tracked);
        $this->assertStringContainsString("'005Qx00000RosterA1'", $tracked->first());
        $this->assertStringNotContainsString('CALL COMUNIDAD', $client->queries[0]);
        $this->assertDatabaseHas('salesforce_users', ['salesforce_id' => '005Qx00000RosterA1', 'profile_name' => 'CALL COMUNIDAD']);
    }

    public function test_oportunidades_compartidas_recuperan_owner_y_participante_en_un_batch(): void
    {
        SalesforceOpportunity::query()->create([
            'salesforce_id' => 'OPP-TRACKED-SHARED',
            'owner_id' => '005Qx00000OwnerA1',
            'shared_delivery_id' => '005Qx00000OwnerB2',
        ]);

        $client = new class extends SalesforceClient
        {
            public array $queries = [];

            public function __construct() {}

            public function query(string $soql): array
            {
                $this->queries[] = $soql;

                if (! str_contains($soql, 'WHERE Id IN')) {
                    return [];
                }

                return [
                    [
                        'Id' => '005Qx00000OwnerA1',
                        'Name' => 'Owner A',
                        'Email' => null,
                        'CreatedDate' => '2026-09-09T07:42:09.000+0000',
                        'Profile' => ['Name' => 'Compra/Venta'],
                        'USR_SEL_Delegacion__c' => 'A Coruña',
                        'Comision_Tasador__c' => false,
                        'IsActive' => true,
                    ],
                    [
                        'Id' => '005Qx00000OwnerB2',
                        'Name' => 'Owner B',
                        'Email' => null,
                        'CreatedDate' => '2026-09-09T07:42:09.000+0000',
                        'Profile' => ['Name' => 'Compra/Venta'],
                        'USR_SEL_Delegacion__c' => 'Bilbao',
                        'Comision_Tasador__c' => false,
                        'IsActive' => true,
                    ],
                ];
            }
        };

        $result = (new SalesforceMonthlyUsersSyncService($client))->sync();
        $tracked = collect($client->queries)->filter(fn (string $query): bool => str_contains($query, 'WHERE Id IN'));

        $this->assertSame(1, $result['tracked_refresh_queries']);
        $this->assertCount(1, $tracked);
        $this->assertStringContainsString("'005Qx00000OwnerA1'", $tracked->first());
        $this->assertStringContainsString("'005Qx00000OwnerB2'", $tracked->first());
        $this->assertDatabaseHas('salesforce_users', ['salesforce_id' => '005Qx00000OwnerA1']);
        $this->assertDatabaseHas('salesforce_users', ['salesforce_id' => '005Qx00000OwnerB2']);
    }
}
