<?php

namespace Tests\Feature;

use App\Models\ContactCenterCommissionRosterMember;
use App\Models\SalesforceUser;
use App\Services\Reports\Leads\ObservedInterestDelegationResolver;
use App\Services\Reports\Leads\ObservedInterestOwnerProjection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ObservedInterestDelegationResolverTest extends TestCase
{
    use RefreshDatabase;

    public function test_resolves_accredited_call_and_contact_identities_by_date_without_inventing_zones(): void
    {
        $contactId = '005-contact-center';
        $callId = '005-call-center';

        SalesforceUser::query()->insert([
            [
                'salesforce_id' => $contactId,
                'name' => 'Vanesa Germán Bielsa',
                'profile_name' => 'Standard User',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'salesforce_id' => $callId,
                'name' => 'Vanessa Sanjuan',
                'profile_name' => 'Standard User',
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
        ContactCenterCommissionRosterMember::query()->create([
            'salesforce_user_id' => $contactId,
            'display_name' => 'Vanesa Germán Bielsa',
            'effective_from' => '2026-10-01',
            'effective_until' => '2026-11-30',
        ]);

        $resolver = app(ObservedInterestDelegationResolver::class);

        $contact = $resolver->resolve($contactId, 'Vanesa Germán Bielsa', '2026-11-15');
        $call = $resolver->resolve($callId, 'Vanessa Sanjuan', '2026-11-15');

        $this->assertSame(['delegation' => 'Contact Center', 'group' => 'Contact Center', 'zone' => null, 'team' => 'contact_center'], $contact);
        $this->assertSame(['delegation' => 'Call Center', 'group' => 'Call Center', 'zone' => null, 'team' => 'customer_service'], $call);
        $this->assertNull($resolver->resolve('005-other', 'Laura Hernandez', '2026-11-15'));
        $this->assertNull($resolver->resolve($contactId, 'Vanesa Germán Bielsa', '2026-12-01'));
    }

    public function test_resolves_existing_hmac_projection_keys_and_rejects_expired_contact_roster_identity(): void
    {
        $contactId = '005-contact-center';
        SalesforceUser::query()->insert([
            'salesforce_id' => $contactId,
            'name' => 'Vanesa Germán Bielsa',
            'profile_name' => 'Standard User',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        ContactCenterCommissionRosterMember::query()->create([
            'salesforce_user_id' => $contactId,
            'display_name' => 'Vanesa Germán Bielsa',
            'effective_from' => '2026-10-01',
            'effective_until' => '2026-11-30',
        ]);

        $contactKey = ObservedInterestOwnerProjection::ownerKey($contactId);
        $callKey = ObservedInterestOwnerProjection::ownerKey('005-call-center');
        $resolver = app(ObservedInterestDelegationResolver::class);
        $resolved = $resolver->resolveOwnerLabels([
            $contactKey => 'Vanesa Germán Bielsa',
            $callKey => 'Vanessa Sanjuan',
            ObservedInterestOwnerProjection::ownerKey('005-commercial') => 'Comercial Uno',
        ], '2026-11-29');
        $expired = $resolver->resolveOwnerLabels([
            $contactKey => 'Vanesa Germán Bielsa',
        ], '2026-12-01');

        $this->assertSame('Contact Center', $resolved[$contactKey]['delegation']);
        $this->assertSame('Call Center', $resolved[$callKey]['delegation']);
        $this->assertArrayNotHasKey(ObservedInterestOwnerProjection::ownerKey('005-commercial'), $resolved);
        $this->assertArrayNotHasKey($contactKey, $expired);
    }
}
