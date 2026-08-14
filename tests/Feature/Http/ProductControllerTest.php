<?php

namespace Tests\Feature\Http;

use App\Models\Branch;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ProductPolicy's actual rules: viewAny()/view() are true for every role
 * (single, central catalogue — no branch scoping), create()/update()/
 * delete() are true only for branch_manager directly, plus director/
 * it_officer via the app-wide Gate::before bypass. Sales Staff/Storekeeper
 * get view/search only.
 */
class ProductControllerTest extends TestCase
{
    use RefreshDatabase;

    protected Branch $cbd;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cbd = Branch::factory()->create(['code' => 'CBD']);
    }

    // --- view/search: every role ------------------------------------------

    public function test_every_role_can_view_the_index(): void
    {
        foreach ([
            User::factory()->director()->create(),
            User::factory()->itOfficer()->create(),
            User::factory()->branchManager($this->cbd)->create(),
            User::factory()->salesStaff($this->cbd)->create(),
            User::factory()->storekeeper($this->cbd)->create(),
        ] as $user) {
            $this->actingAs($user)->get(route('products.index'))->assertOk();
        }
    }

    // --- create: branch_manager + director/it_officer only ----------------

    public function test_branch_manager_can_create_a_product(): void
    {
        $manager = User::factory()->branchManager($this->cbd)->create();

        $response = $this->actingAs($manager)->post(route('products.store'), [
            'name' => 'Samsung 55" Smart TV',
            'brand' => 'Samsung',
            'model' => '55CU7700',
            'category' => 'TV',
            'unit_price' => 75000,
        ]);

        $response->assertRedirect(route('products.index'));

        $product = Product::where('name', 'Samsung 55" Smart TV')->sole();
        $this->assertSame('Samsung', $product->brand);
        $this->assertSame('75000.00', $product->unit_price);
        $this->assertFalse($product->is_service);
        $this->assertTrue($product->active);
        $this->assertSame('manual', $product->source);
        $this->assertSame($manager->id, $product->created_by);
    }

    public function test_director_can_create_a_product(): void
    {
        $director = User::factory()->director()->create();

        $this->actingAs($director)->post(route('products.store'), [
            'name' => 'Installation Service',
            'unit_price' => 2000,
            'is_service' => '1',
        ])->assertRedirect(route('products.index'));

        $product = Product::where('name', 'Installation Service')->sole();
        $this->assertTrue($product->is_service);
    }

    public function test_it_officer_can_create_a_product(): void
    {
        $itOfficer = User::factory()->itOfficer()->create();

        $this->actingAs($itOfficer)->post(route('products.store'), [
            'name' => 'HDMI Cable 2m',
            'unit_price' => 500,
        ])->assertRedirect(route('products.index'));

        $this->assertDatabaseHas('products', ['name' => 'HDMI Cable 2m']);
    }

    public function test_sales_staff_cannot_create_a_product(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();

        $this->actingAs($user)->get(route('products.create'))->assertForbidden();
        $this->actingAs($user)->post(route('products.store'), [
            'name' => 'Should not be created', 'unit_price' => 100,
        ])->assertForbidden();

        $this->assertDatabaseMissing('products', ['name' => 'Should not be created']);
    }

    public function test_storekeeper_cannot_create_a_product(): void
    {
        $user = User::factory()->storekeeper($this->cbd)->create();

        $this->actingAs($user)->get(route('products.create'))->assertForbidden();
        $this->actingAs($user)->post(route('products.store'), [
            'name' => 'Should not be created', 'unit_price' => 100,
        ])->assertForbidden();
    }

    // --- update -------------------------------------------------------------

    public function test_branch_manager_can_update_any_product(): void
    {
        // Not scoped to a "creating" branch — the catalogue is single and
        // central, and any Branch Manager can edit any product, per the
        // confirmed decision (no branch_id on Product at all).
        $manager = User::factory()->branchManager($this->cbd)->create();
        $product = Product::factory()->create(['name' => 'Old Name', 'unit_price' => 1000]);

        $this->actingAs($manager)->put(route('products.update', $product), [
            'name' => 'New Name',
            'unit_price' => 1500,
        ])->assertRedirect(route('products.index'));

        $product->refresh();
        $this->assertSame('New Name', $product->name);
        $this->assertSame('1500.00', $product->unit_price);
    }

    /** The checkbox must actually clear the flag when unchecked on update, not just leave it. */
    public function test_unchecking_is_service_on_update_actually_clears_it(): void
    {
        $manager = User::factory()->branchManager($this->cbd)->create();
        $product = Product::factory()->create(['is_service' => true]);

        $this->actingAs($manager)->put(route('products.update', $product), [
            'name' => $product->name,
            'unit_price' => $product->unit_price,
            // is_service intentionally omitted, matching an unchecked checkbox
        ])->assertRedirect(route('products.index'));

        $this->assertFalse($product->fresh()->is_service);
    }

    public function test_sales_staff_cannot_update_a_product(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();
        $product = Product::factory()->create();

        $this->actingAs($user)->get(route('products.edit', $product))->assertForbidden();
        $this->actingAs($user)->put(route('products.update', $product), [
            'name' => 'Hijacked', 'unit_price' => 1,
        ])->assertForbidden();
    }

    // --- deactivate / reactivate ---------------------------------------------

    public function test_branch_manager_can_deactivate_and_reactivate_a_product(): void
    {
        $manager = User::factory()->branchManager($this->cbd)->create();
        $product = Product::factory()->create(['active' => true]);

        $this->actingAs($manager)->post(route('products.deactivate', $product))->assertRedirect();
        $this->assertFalse($product->fresh()->active);

        $this->actingAs($manager)->post(route('products.reactivate', $product))->assertRedirect();
        $this->assertTrue($product->fresh()->active);
    }

    public function test_sales_staff_cannot_deactivate_a_product(): void
    {
        $user = User::factory()->salesStaff($this->cbd)->create();
        $product = Product::factory()->create(['active' => true]);

        $this->actingAs($user)->post(route('products.deactivate', $product))->assertForbidden();
        $this->assertTrue($product->fresh()->active);
    }

    public function test_storekeeper_cannot_deactivate_a_product(): void
    {
        $user = User::factory()->storekeeper($this->cbd)->create();
        $product = Product::factory()->create(['active' => true]);

        $this->actingAs($user)->post(route('products.deactivate', $product))->assertForbidden();
    }

    /** Deactivated products must stay listed (with a badge), or reactivate() would be unreachable. */
    public function test_deactivated_products_still_appear_in_the_index(): void
    {
        $director = User::factory()->director()->create();
        $product = Product::factory()->create(['name' => 'Discontinued Fan', 'active' => false]);

        $response = $this->actingAs($director)->get(route('products.index'));

        $response->assertOk();
        $response->assertSee('Discontinued Fan');
    }
}
