<?php

namespace Tests\Feature\Policies;

use App\Models\Branch;
use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Cases #38-39 of the Policy Test Case Matrix (Client section).
 */
class ClientPolicyTest extends TestCase
{
    use RefreshDatabase;

    /** #38 Any document-creating role: viewAny/create clients. */
    public function test_any_document_creating_role_can_view_and_create_clients(): void
    {
        $branch = Branch::factory()->create();

        foreach ([
            User::factory()->director()->create(),
            User::factory()->itOfficer()->create(),
            User::factory()->branchManager($branch)->create(),
            User::factory()->salesStaff($branch)->create(),
            User::factory()->storekeeper($branch)->create(),
        ] as $user) {
            $this->assertTrue($user->can('viewAny', Client::class), "role={$user->role} should be able to list clients");
            $this->assertTrue($user->can('create', Client::class), "role={$user->role} should be able to create a client");
        }
    }

    /** #39 Storekeeper: create a new client record while creating a Delivery Note. */
    public function test_storekeeper_can_create_a_client(): void
    {
        $storekeeper = User::factory()->storekeeper()->create();

        $this->assertTrue($storekeeper->can('create', Client::class));
    }
}
