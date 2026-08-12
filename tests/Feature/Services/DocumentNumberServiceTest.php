<?php

namespace Tests\Feature\Services;

use App\Models\Branch;
use App\Models\DocumentSequence;
use App\Services\DocumentNumberService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * M2 Spec §2 / §5 step 2: numbering, monthly reset, concurrent-creation safety.
 */
class DocumentNumberServiceTest extends TestCase
{
    use RefreshDatabase;

    protected DocumentNumberService $service;

    protected Branch $cbd;

    protected Branch $rivers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(DocumentNumberService::class);
        $this->cbd = Branch::factory()->create(['code' => 'CBD']);
        $this->rivers = Branch::factory()->create(['code' => '2RV']);

        $this->travelTo(now()->setDate(2026, 6, 15));
    }

    public function test_first_document_of_the_month_is_sequence_one(): void
    {
        $this->assertSame('HWP-CBD-QT-01-0626', $this->service->next($this->cbd, 'QT'));
    }

    public function test_sequence_increments_on_each_call(): void
    {
        $this->assertSame('HWP-CBD-QT-01-0626', $this->service->next($this->cbd, 'QT'));
        $this->assertSame('HWP-CBD-QT-02-0626', $this->service->next($this->cbd, 'QT'));
        $this->assertSame('HWP-CBD-QT-03-0626', $this->service->next($this->cbd, 'QT'));
    }

    public function test_sequence_is_independent_per_branch(): void
    {
        $this->assertSame('HWP-CBD-QT-01-0626', $this->service->next($this->cbd, 'QT'));
        $this->assertSame('HWP-CBD-QT-02-0626', $this->service->next($this->cbd, 'QT'));

        // Two Rivers starts its own count at 01, unaffected by CBD's count.
        $this->assertSame('HWP-2RV-QT-01-0626', $this->service->next($this->rivers, 'QT'));
    }

    public function test_sequence_is_independent_per_document_type(): void
    {
        $this->assertSame('HWP-CBD-QT-01-0626', $this->service->next($this->cbd, 'QT'));
        $this->assertSame('HWP-CBD-QT-02-0626', $this->service->next($this->cbd, 'QT'));

        // Pro Forma starts its own count at 01, unaffected by Quotation's count.
        $this->assertSame('HWP-CBD-PF-01-0626', $this->service->next($this->cbd, 'PF'));
    }

    public function test_sequence_resets_monthly(): void
    {
        $this->assertSame('HWP-CBD-QT-01-0626', $this->service->next($this->cbd, 'QT'));
        $this->assertSame('HWP-CBD-QT-02-0626', $this->service->next($this->cbd, 'QT'));

        $this->travelTo(now()->addMonthNoOverflow());

        $this->assertSame('HWP-CBD-QT-01-0726', $this->service->next($this->cbd, 'QT'));
    }

    public function test_resumes_from_an_existing_counter_rather_than_restarting(): void
    {
        DocumentSequence::factory()->create([
            'branch_id' => $this->cbd->id,
            'doc_type' => 'QT',
            'period' => '0626',
            'last_sequence' => 17,
        ]);

        $this->assertSame('HWP-CBD-QT-18-0626', $this->service->next($this->cbd, 'QT'));
    }

    public function test_only_one_document_sequences_row_exists_per_branch_doc_type_period(): void
    {
        $this->service->next($this->cbd, 'QT');
        $this->service->next($this->cbd, 'QT');
        $this->service->next($this->cbd, 'QT');

        $this->assertSame(1, DocumentSequence::query()
            ->where('branch_id', $this->cbd->id)
            ->where('doc_type', 'QT')
            ->where('period', '0626')
            ->count());
    }

    /**
     * Concurrent-creation safety: the specific race this service guards
     * against is two requests both finding no document_sequences row for
     * the same branch+type+period and both attempting to create it. That
     * requires genuine multi-connection concurrency to trigger directly,
     * which isn't practically reproducible against this suite's in-memory
     * SQLite database (no real row/gap locking, and a fresh :memory:
     * connection is an empty, unrelated database). What IS deterministically
     * testable, and is the actual foundation the service's recovery logic
     * depends on: that the database rejects a duplicate (branch_id, doc_type,
     * period) row with exactly the exception type DocumentNumberService
     * catches. If this ever stopped being true (e.g. the unique index were
     * dropped, or the DB driver's exception mapping changed), the service's
     * "lost the race, that's fine" recovery would silently stop working —
     * this test is what would catch that.
     */
    public function test_the_database_rejects_a_duplicate_sequence_row_with_the_exception_the_service_expects(): void
    {
        DocumentSequence::create([
            'branch_id' => $this->cbd->id,
            'doc_type' => 'QT',
            'period' => '0626',
            'last_sequence' => 0,
        ]);

        $this->expectException(UniqueConstraintViolationException::class);

        DocumentSequence::create([
            'branch_id' => $this->cbd->id,
            'doc_type' => 'QT',
            'period' => '0626',
            'last_sequence' => 0,
        ]);
    }
}
