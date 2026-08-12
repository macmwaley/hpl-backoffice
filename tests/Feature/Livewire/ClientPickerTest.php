<?php

namespace Tests\Feature\Livewire;

use App\Livewire\ClientPicker;
use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ClientPickerTest extends TestCase
{
    use RefreshDatabase;

    public function test_typing_a_search_term_shows_matching_clients(): void
    {
        $user = User::factory()->salesStaff()->create();
        $client = Client::factory()->create(['name' => 'Acme Hardware Ltd']);
        Client::factory()->create(['name' => 'Unrelated Traders']);

        Livewire::actingAs($user)
            ->test(ClientPicker::class)
            ->set('search', 'Acme')
            ->assertSee('Acme Hardware Ltd')
            ->assertDontSee('Unrelated Traders')
            ->assertSet('results', fn ($results) => $results->pluck('id')->all() === [$client->id]);
    }

    public function test_selecting_a_client_dispatches_client_selected_and_resets_search(): void
    {
        $user = User::factory()->salesStaff()->create();
        $client = Client::factory()->create(['name' => 'Acme Hardware Ltd']);

        Livewire::actingAs($user)
            ->test(ClientPicker::class)
            ->set('search', 'Acme')
            ->call('selectClient', $client->id)
            ->assertDispatched('client-selected', clientId: $client->id)
            ->assertSet('search', '');
    }

    public function test_create_new_client_link_prefills_name_from_the_search_term(): void
    {
        $user = User::factory()->salesStaff()->create();

        Livewire::actingAs($user)
            ->test(ClientPicker::class)
            ->set('search', 'Brand New Co')
            ->call('openCreateForm')
            ->assertSet('showCreateForm', true)
            ->assertSet('name', 'Brand New Co');
    }

    public function test_saving_the_inline_form_creates_a_client_and_dispatches_selection(): void
    {
        $user = User::factory()->salesStaff()->create();

        $component = Livewire::actingAs($user)
            ->test(ClientPicker::class)
            ->call('openCreateForm')
            ->set('name', 'Inline Created Ltd')
            ->set('type', 'corporate')
            ->set('pin', 'P987654321A')
            ->set('taxExempt', true)
            ->call('save');

        $client = Client::query()->where('name', 'Inline Created Ltd')->sole();

        $this->assertSame('corporate', $client->type);
        $this->assertTrue($client->tax_exempt);
        $component->assertDispatched('client-selected', clientId: $client->id);
        $component->assertSet('showCreateForm', false);
    }

    public function test_saving_requires_a_name(): void
    {
        $user = User::factory()->salesStaff()->create();

        Livewire::actingAs($user)
            ->test(ClientPicker::class)
            ->call('openCreateForm')
            ->set('name', '')
            ->call('save')
            ->assertHasErrors(['name' => 'required']);

        $this->assertSame(0, Client::query()->count());
    }

    public function test_pin_field_is_only_shown_for_corporate_clients(): void
    {
        $user = User::factory()->salesStaff()->create();

        Livewire::actingAs($user)
            ->test(ClientPicker::class)
            ->call('openCreateForm')
            ->assertSet('type', 'individual')
            ->assertDontSee('KRA PIN')
            ->set('type', 'corporate')
            ->assertSee('KRA PIN');
    }
}
