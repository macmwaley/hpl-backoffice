<?php

namespace Tests\Feature\Services;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Client;
use App\Models\DeliveryNote;
use App\Models\ProformaInvoice;
use App\Models\Quotation;
use App\Models\User;
use App\Services\DocumentReopenService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DocumentReopenServiceTest extends TestCase
{
    use RefreshDatabase;

    protected DocumentReopenService $service;

    protected Branch $branch;

    protected User $director;

    protected User $itOfficer;

    protected User $managerCbd;

    protected User $salesCbd;

    protected User $storekeeperCbd;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(DocumentReopenService::class);
        $this->branch = Branch::factory()->create();

        $this->director = User::factory()->director()->create();
        $this->itOfficer = User::factory()->itOfficer()->create();
        $this->managerCbd = User::factory()->branchManager($this->branch)->create();
        $this->salesCbd = User::factory()->salesStaff($this->branch)->create();
        $this->storekeeperCbd = User::factory()->storekeeper($this->branch)->create();
    }

    public function test_director_can_reopen_a_fulfilled_proforma_with_a_reason(): void
    {
        $pf = ProformaInvoice::factory()->create([
            'branch_id' => $this->branch->id,
            'client_id' => Client::factory(),
            'status' => 'fulfilled',
        ]);

        $result = $this->service->reopen($this->director, $pf, 'Client requested a price correction after fulfillment.');

        $this->assertSame('Client requested a price correction after fulfillment.', $result->fresh()->reopen_reason);

        $entry = AuditLog::query()->where('document_id', $pf->id)->sole();
        $this->assertSame('reopened_fulfilled', $entry->action);
        $this->assertSame('proforma_invoice', $entry->document_type);
        $this->assertSame($this->director->id, $entry->user_id);
        $this->assertSame('Client requested a price correction after fulfillment.', $entry->meta['reason']);
        $this->assertSame('fulfilled', $entry->meta['status_at_reopen']);
    }

    public function test_reopen_applies_field_changes_alongside_the_reason(): void
    {
        $pf = ProformaInvoice::factory()->create([
            'branch_id' => $this->branch->id,
            'client_id' => Client::factory(),
            'status' => 'voided',
            'voided_reason' => 'Client cancelled order.',
        ]);

        $this->service->reopen($this->itOfficer, $pf, 'Reinstating at client request.', ['status' => 'sent']);

        $pf->refresh();
        $this->assertSame('sent', $pf->status);
        $this->assertSame('Reinstating at client request.', $pf->reopen_reason);
    }

    public function test_it_officer_can_reopen_a_voided_quotation(): void
    {
        $quotation = Quotation::factory()->create([
            'branch_id' => $this->branch->id,
            'client_id' => Client::factory(),
            'status' => 'voided',
        ]);

        $this->service->reopen($this->itOfficer, $quotation, 'Voided in error.');

        $entry = AuditLog::query()->where('document_id', $quotation->id)->sole();
        $this->assertSame('reopened_voided', $entry->action);
        $this->assertSame('quotation', $entry->document_type);
    }

    public function test_director_can_reopen_a_voided_delivery_note(): void
    {
        $note = DeliveryNote::factory()->create([
            'branch_id' => $this->branch->id,
            'client_id' => Client::factory(),
            'status' => 'voided',
        ]);

        $this->service->reopen($this->director, $note, 'Voided in error, goods were actually issued.');

        $entry = AuditLog::query()->where('document_id', $note->id)->sole();
        $this->assertSame('reopened_voided', $entry->action);
        $this->assertSame('delivery_note', $entry->document_type);
    }

    public function test_empty_reason_is_rejected_with_no_side_effects(): void
    {
        $pf = ProformaInvoice::factory()->create([
            'branch_id' => $this->branch->id,
            'client_id' => Client::factory(),
            'status' => 'fulfilled',
        ]);

        $this->expectException(InvalidArgumentException::class);

        try {
            $this->service->reopen($this->director, $pf, '   ');
        } finally {
            $this->assertNull($pf->fresh()->reopen_reason);
            $this->assertSame(0, AuditLog::query()->count());
        }
    }

    public function test_non_terminal_status_is_rejected_even_for_director(): void
    {
        $quotation = Quotation::factory()->create([
            'branch_id' => $this->branch->id,
            'client_id' => Client::factory(),
            'status' => 'draft',
        ]);

        $this->expectException(InvalidArgumentException::class);

        try {
            $this->service->reopen($this->director, $quotation, 'Some reason');
        } finally {
            $this->assertSame(0, AuditLog::query()->count());
        }
    }

    /**
     * @return list<array{0: string}>
     */
    public static function restrictedRoleProvider(): array
    {
        return [['managerCbd'], ['salesCbd'], ['storekeeperCbd']];
    }

    #[DataProvider('restrictedRoleProvider')]
    public function test_restricted_roles_are_hard_blocked_with_no_side_effects(string $property): void
    {
        $pf = ProformaInvoice::factory()->create([
            'branch_id' => $this->branch->id,
            'client_id' => Client::factory(),
            'status' => 'fulfilled',
        ]);

        $user = $this->{$property};

        $this->expectException(AuthorizationException::class);

        try {
            $this->service->reopen($user, $pf, 'Trying to sneak an edit through.');
        } finally {
            $this->assertNull($pf->fresh()->reopen_reason);
            $this->assertSame(0, AuditLog::query()->count());
        }
    }

    public function test_branch_manager_cannot_reopen_even_their_own_branchs_document(): void
    {
        $pf = ProformaInvoice::factory()->create([
            'branch_id' => $this->branch->id,
            'client_id' => Client::factory(),
            'created_by' => $this->managerCbd->id,
            'status' => 'voided',
        ]);

        $this->expectException(AuthorizationException::class);
        $this->service->reopen($this->managerCbd, $pf, 'It is my own branch, surely I can.');
    }
}
