<?php

namespace Tests\Feature;

use App\Models\MasterDelegation;
use App\Models\ReportUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ReportUserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_puede_ver_gestion_de_usuarios_y_hacer_crud_basico(): void
    {
        config()->set('services.informes_auth.enabled', true);

        $admin = ReportUser::query()->create([
            'name' => 'Admin',
            'email' => 'admin@hrmotor.com',
            'password' => Hash::make('secret'),
            'role' => ReportUser::ROLE_ADMIN,
            'is_active' => true,
        ]);

        $session = [
            'informes_authenticated' => true,
            'report_user_id' => $admin->id,
            'report_user_role' => ReportUser::ROLE_ADMIN,
            'report_user_email' => $admin->email,
        ];

        $this->withSession($session)
            ->get('/informes/usuarios')
            ->assertOk()
            ->assertSee('Gestion de usuarios')
            ->assertSee('Crear usuario');

        $this->withSession($session)
            ->post('/informes/usuarios', [
                'name' => 'Director Uno',
                'email' => 'director1@hrmotor.com',
                'password' => 'synthetic-password-12',
                'role' => ReportUser::ROLE_DIRECTOR,
                'is_active' => '1',
            ])
            ->assertRedirect('/informes/usuarios');

        $createdUser = ReportUser::query()->where('email', 'director1@hrmotor.com')->first();

        $this->assertNotNull($createdUser);
        $this->assertSame(ReportUser::ROLE_DIRECTOR, $createdUser->role);

        $this->withSession($session)
            ->put('/informes/usuarios/'.$createdUser->id, [
                'name' => 'Director Dos',
                'email' => 'director2@hrmotor.com',
                'password' => '',
                'role' => ReportUser::ROLE_VIEWER,
                'is_active' => '0',
            ])
            ->assertRedirect('/informes/usuarios');

        $this->assertDatabaseHas('report_users', [
            'id' => $createdUser->id,
            'name' => 'Director Dos',
            'email' => 'director2@hrmotor.com',
            'role' => ReportUser::ROLE_VIEWER,
            'is_active' => false,
        ]);

        $this->withSession($session)
            ->delete('/informes/usuarios/'.$createdUser->id)
            ->assertRedirect('/informes/usuarios');

        $this->assertDatabaseMissing('report_users', [
            'id' => $createdUser->id,
        ]);
    }

    public function test_director_no_puede_entrar_en_gestion_de_usuarios(): void
    {
        $director = ReportUser::query()->create([
            'name' => 'Director',
            'email' => 'director@example.test',
            'password' => Hash::make('director-test-password'),
            'role' => ReportUser::ROLE_DIRECTOR,
            'is_active' => true,
        ]);

        $this->withSession([
            'informes_authenticated' => true,
            'report_user_id' => $director->id,
            'report_user_role' => $director->role,
            'report_user_email' => $director->email,
        ])
            ->get('/informes/usuarios')
            ->assertForbidden();
    }

    public function test_admin_puede_asignar_contact_center_viewer_sin_campos_de_ambito(): void
    {
        config()->set('services.informes_auth.enabled', true);

        $admin = ReportUser::query()->create([
            'name' => 'Admin',
            'email' => 'admin-contact-center@hrmotor.com',
            'password' => Hash::make('secret'),
            'role' => ReportUser::ROLE_ADMIN,
            'is_active' => true,
        ]);

        $session = [
            'informes_authenticated' => true,
            'report_user_id' => $admin->id,
            'report_user_role' => $admin->role,
            'report_user_email' => $admin->email,
        ];

        $this->withSession($session)
            ->get('/informes/usuarios')
            ->assertOk()
            ->assertSee('Contact Center - Solo lectura');

        $this->withSession($session)
            ->post('/informes/usuarios', [
                'name' => 'Lectura Contact Center',
                'email' => 'contact-center-viewer@hrmotor.com',
                'password' => 'synthetic-password-12',
                'role' => ReportUser::ROLE_CONTACT_CENTER_VIEWER,
                'is_active' => '1',
            ])
            ->assertRedirect('/informes/usuarios');

        $this->assertDatabaseHas('report_users', [
            'email' => 'contact-center-viewer@hrmotor.com',
            'role' => ReportUser::ROLE_CONTACT_CENTER_VIEWER,
            'area_zone' => null,
            'master_delegation_id' => null,
            'salesforce_user_id' => null,
            'is_active' => true,
        ]);
    }

    public function test_admin_no_puede_eliminar_su_propio_usuario(): void
    {
        config()->set('services.informes_auth.enabled', true);

        $admin = ReportUser::query()->create([
            'name' => 'Admin',
            'email' => 'admin@hrmotor.com',
            'password' => Hash::make('secret'),
            'role' => ReportUser::ROLE_ADMIN,
            'is_active' => true,
        ]);

        $session = [
            'informes_authenticated' => true,
            'report_user_id' => $admin->id,
            'report_user_role' => ReportUser::ROLE_ADMIN,
            'report_user_email' => $admin->email,
        ];

        $this->withSession($session)
            ->delete('/informes/usuarios/'.$admin->id)
            ->assertSessionHasErrors('delete');

        $this->assertDatabaseHas('report_users', [
            'id' => $admin->id,
        ]);
    }

    public function test_nuevo_area_manager_restringido_requiere_y_guarda_zona(): void
    {
        config()->set('services.informes_auth.enabled', true);

        $admin = ReportUser::query()->create([
            'name' => 'Admin',
            'email' => 'admin-zonas@hrmotor.com',
            'password' => Hash::make('secret'),
            'role' => ReportUser::ROLE_ADMIN,
            'is_active' => true,
        ]);
        $session = [
            'informes_authenticated' => true,
            'report_user_id' => $admin->id,
            'report_user_role' => ReportUser::ROLE_ADMIN,
            'report_user_email' => $admin->email,
        ];

        $this->withSession($session)
            ->post('/informes/usuarios', [
                'name' => 'Manager Norte',
                'email' => 'manager.norte@hrmotor.com',
                'password' => 'synthetic-password-12',
                'role' => ReportUser::ROLE_AREA_MANAGER,
                'is_active' => '1',
            ])
            ->assertSessionHasErrors('area_zone');

        $this->withSession($session)
            ->post('/informes/usuarios', [
                'name' => 'Manager Norte',
                'email' => 'manager.norte@hrmotor.com',
                'password' => 'synthetic-password-12',
                'role' => ReportUser::ROLE_AREA_MANAGER,
                'area_zone' => 'north',
                'is_active' => '1',
            ])
            ->assertRedirect('/informes/usuarios');

        $this->assertDatabaseHas('report_users', [
            'email' => 'manager.norte@hrmotor.com',
            'role' => ReportUser::ROLE_AREA_MANAGER,
            'area_zone' => 'north',
        ]);
    }

    public function test_responsable_de_delegacion_requiere_una_delegacion_activa(): void
    {
        config()->set('services.informes_auth.enabled', true);
        $admin = ReportUser::query()->create([
            'email' => 'admin-delegation@hrmotor.com', 'password' => 'synthetic-password-12',
            'role' => ReportUser::ROLE_ADMIN, 'is_active' => true,
        ]);
        $delegation = MasterDelegation::query()->create([
            'delegation_name' => 'HR MOTOR TORREJON', 'commercial_group' => 'Madrid', 'is_active' => true,
        ]);
        $session = [
            'informes_authenticated' => true, 'report_user_id' => $admin->id,
            'report_user_role' => ReportUser::ROLE_ADMIN, 'report_user_email' => $admin->email,
        ];
        $payload = [
            'email' => 'responsable@hrmotor.com', 'password' => 'synthetic-password-12',
            'role' => ReportUser::ROLE_DELEGATION_MANAGER, 'is_active' => '1',
        ];

        $this->withSession($session)->post('/informes/usuarios', $payload)
            ->assertSessionHasErrors('master_delegation_id');
        $this->withSession($session)->post('/informes/usuarios', [
            ...$payload, 'master_delegation_id' => $delegation->id,
        ])->assertRedirect('/informes/usuarios');

        $this->assertDatabaseHas('report_users', [
            'email' => 'responsable@hrmotor.com',
            'role' => ReportUser::ROLE_DELEGATION_MANAGER,
            'master_delegation_id' => $delegation->id,
        ]);
    }

    public function test_admin_puede_crear_y_editar_usuario_stock_only_sin_campos_de_ambito(): void
    {
        config()->set('services.informes_auth.enabled', true);
        $admin = ReportUser::query()->create([
            'email' => 'admin-stock-only@hrmotor.com',
            'password' => 'synthetic-password-12',
            'role' => ReportUser::ROLE_ADMIN,
            'is_active' => true,
        ]);
        $session = [
            'informes_authenticated' => true,
            'report_user_id' => $admin->id,
            'report_user_role' => $admin->role,
            'report_user_email' => $admin->email,
        ];

        $this->withSession($session)
            ->get('/informes/usuarios')
            ->assertOk()
            ->assertSee('value="'.ReportUser::ROLE_STOCK_ONLY.'"', false)
            ->assertSee('Stock exclusivamente');

        $this->withSession($session)
            ->post('/informes/usuarios', [
                'name' => 'Consulta Stock',
                'email' => 'stock-only@hrmotor.com',
                'password' => 'synthetic-password-12',
                'role' => ReportUser::ROLE_STOCK_ONLY,
                'is_active' => '1',
            ])
            ->assertRedirect('/informes/usuarios')
            ->assertSessionDoesntHaveErrors();

        $stockUser = ReportUser::query()->where('email', 'stock-only@hrmotor.com')->firstOrFail();
        $this->assertSame(ReportUser::ROLE_STOCK_ONLY, $stockUser->role);
        $this->assertNull($stockUser->area_zone);
        $this->assertNull($stockUser->master_delegation_id);
        $this->assertNull($stockUser->salesforce_user_id);

        $delegation = MasterDelegation::query()->create([
            'delegation_name' => 'Alcobendas',
            'commercial_group' => 'Madrid',
            'is_active' => true,
        ]);
        $scopedUser = ReportUser::query()->create([
            'email' => 'scoped-to-stock@hrmotor.com',
            'password' => 'synthetic-password-12',
            'role' => ReportUser::ROLE_DELEGATION_MANAGER,
            'area_zone' => 'north',
            'master_delegation_id' => $delegation->id,
            'salesforce_user_id' => '005-SCOPED',
            'is_active' => true,
        ]);

        $this->withSession($session)
            ->get('/informes/usuarios/'.$scopedUser->id.'/editar')
            ->assertOk()
            ->assertSee('value="'.ReportUser::ROLE_STOCK_ONLY.'"', false);

        $this->withSession($session)
            ->put('/informes/usuarios/'.$scopedUser->id, [
                'email' => $scopedUser->email,
                'password' => '',
                'role' => ReportUser::ROLE_STOCK_ONLY,
                'is_active' => '1',
            ])
            ->assertRedirect('/informes/usuarios')
            ->assertSessionDoesntHaveErrors();

        $scopedUser->refresh();
        $this->assertSame(ReportUser::ROLE_STOCK_ONLY, $scopedUser->role);
        $this->assertNull($scopedUser->area_zone);
        $this->assertNull($scopedUser->master_delegation_id);
        $this->assertNull($scopedUser->salesforce_user_id);
    }
}
