<?php

namespace Tests\Feature\Livewire;

use App\Livewire\ProductsIndex;
use App\Models\Branch;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProductsIndexTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $cbd;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cbd = Branch::factory()->create(['code' => 'CBD']);
    }

    public function test_search_matches_on_name(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();
        $match = Product::factory()->create(['name' => 'Samsung 55" Smart TV']);
        $other = Product::factory()->create(['name' => 'LG Washing Machine']);

        $response = Livewire::actingAs($user)
            ->test(ProductsIndex::class)
            ->set('search', 'Samsung 55');

        $response->assertSee($match->name);
        $response->assertDontSee($other->name);
    }

    public function test_search_matches_on_brand(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();
        $match = Product::factory()->create(['name' => 'TV Model A', 'brand' => 'Samsung']);
        $other = Product::factory()->create(['name' => 'TV Model B', 'brand' => 'LG']);

        $response = Livewire::actingAs($user)
            ->test(ProductsIndex::class)
            ->set('search', 'Samsung');

        $response->assertSee($match->name);
        $response->assertDontSee($other->name);
    }

    public function test_search_matches_on_model(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();
        $match = Product::factory()->create(['name' => 'TV Model A', 'model' => '55CU7700']);
        $other = Product::factory()->create(['name' => 'TV Model B', 'model' => 'XYZ-999']);

        $response = Livewire::actingAs($user)
            ->test(ProductsIndex::class)
            ->set('search', '55CU7700');

        $response->assertSee($match->name);
        $response->assertDontSee($other->name);
    }

    public function test_blank_search_shows_every_product(): void
    {
        $user = User::factory()->director()->create();
        $a = Product::factory()->create();
        $b = Product::factory()->create();

        $response = Livewire::actingAs($user)->test(ProductsIndex::class);

        $response->assertSee($a->name);
        $response->assertSee($b->name);
    }

    /** Every role can search — ProductPolicy::viewAny() is true for everyone (single, central catalogue). */
    public function test_storekeeper_can_search(): void
    {
        $user = User::factory()->storekeeper($this->cbd)->create();
        $product = Product::factory()->create(['name' => 'Searchable Item']);

        Livewire::actingAs($user)
            ->test(ProductsIndex::class)
            ->set('search', 'Searchable')
            ->assertSee($product->name);
    }
}
