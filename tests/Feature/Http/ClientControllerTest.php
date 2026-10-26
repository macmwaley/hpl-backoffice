<?php

namespace Tests\Feature\Http;

use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClientControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_returns_clients_matching_the_search_term(): void
    {
        $user = User::factory()->salesStaff()->create();
        Client::factory()->create(['name' => 'Acme Hardware Ltd']);
        Client::factory()->create(['name' => 'Beta Traders']);

        $response = $this->actingAs($user)->getJson('/clients?q=Acme');

        $response->assertOk();
        $response->assertJsonCount(1);
        $response->assertJsonFragment(['name' => 'Acme Hardware Ltd']);
    }

    public function test_index_with_no_search_term_returns_up_to_ten_clients(): void
    {
        $user = User::factory()->salesStaff()->create();
        Client::factory()->count(15)->create();

        $response = $this->actingAs($user)->getJson('/clients');

        $response->assertOk();
        $response->assertJsonCount(10);
    }

    public function test_store_creates_a_client(): void
    {
        $user = User::factory()->salesStaff()->create();

        $response = $this->actingAs($user)->postJson('/clients', [
            'name' => 'New Client Ltd',
            'type' => 'corporate',
            'pin' => 'P123456789Z',
            'tax_exempt' => true,
        ]);

        $response->assertCreated();
        $this->assertDatabaseHas('clients', [
            'name' => 'New Client Ltd',
            'type' => 'corporate',
            'pin' => 'P123456789Z',
            'tax_exempt' => true,
        ]);
    }

    public function test_store_defaults_tax_exempt_to_false_when_omitted(): void
    {
        $user = User::factory()->salesStaff()->create();

        $response = $this->actingAs($user)->postJson('/clients', [
            'name' => 'Individual Client',
            'type' => 'individual',
        ]);

        $response->assertCreated();
        $this->assertDatabaseHas('clients', [
            'name' => 'Individual Client',
            'tax_exempt' => false,
        ]);
    }

    public function test_store_requires_name_and_a_valid_type(): void
    {
        $user = User::factory()->salesStaff()->create();

        $response = $this->actingAs($user)->postJson('/clients', [
            'type' => 'not-a-real-type',
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['name', 'type']);
    }

    public function test_html_index_and_edit_pages_are_available(): void
    {
        $user = User::factory()->salesStaff()->create();
        $client = Client::factory()->create(['name' => 'Editable Client']);

        $this->actingAs($user)
            ->get(route('clients.index'))
            ->assertOk()
            ->assertSee('Editable Client')
            ->assertSee(route('clients.edit', $client));

        $this->actingAs($user)
            ->get(route('clients.edit', $client))
            ->assertOk()
            ->assertSee('Edit client')
            ->assertSee('KRA PIN');
    }

    public function test_update_persists_all_editable_client_details(): void
    {
        $user = User::factory()->salesStaff()->create();
        $client = Client::factory()->create();

        $this->actingAs($user)
            ->put(route('clients.update', $client), [
                'name' => 'Updated Client Ltd',
                'type' => 'corporate',
                'pin' => 'P051234567X',
                'phone' => '0700123456',
                'email' => 'accounts@example.test',
                'address' => 'Nairobi',
                'tax_exempt' => '1',
            ])
            ->assertRedirect(route('clients.edit', $client))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('clients', [
            'id' => $client->id,
            'name' => 'Updated Client Ltd',
            'pin' => 'P051234567X',
            'phone' => '0700123456',
            'email' => 'accounts@example.test',
            'address' => 'Nairobi',
            'tax_exempt' => true,
        ]);
    }

    public function test_every_role_can_view_and_create_clients(): void
    {
        foreach ([
            User::factory()->director()->create(),
            User::factory()->itOfficer()->create(),
            User::factory()->branchManager()->create(),
            User::factory()->salesStaff()->create(),
            User::factory()->storekeeper()->create(),
        ] as $user) {
            $this->actingAs($user)->getJson('/clients')->assertOk();

            $this->actingAs($user)->postJson('/clients', [
                'name' => "Client for {$user->role}",
                'type' => 'individual',
            ])->assertCreated();
        }
    }
}
