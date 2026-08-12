<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\DocumentSequence;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Formats document numbers as HWP-{BranchCode}-{DocType}-{Sequence}-{MMYY},
 * per PRD §10.1. The sequence resets monthly, per branch, per document
 * type — backed by the document_sequences counter table (Build Plan §2)
 * rather than COUNT(*) on the documents table, specifically so two staff
 * creating documents at the same moment never collide on the same number.
 *
 * Call this once, at the moment a document is actually persisted — not on
 * form load, or an abandoned draft burns a sequence number.
 */
class DocumentNumberService
{
    public function next(Branch $branch, string $docType): string
    {
        $period = now()->format('my'); // MMYY, e.g. 0626

        $sequence = DB::transaction(function () use ($branch, $docType, $period) {
            $this->ensureRowExists($branch, $docType, $period);

            $sequence = DocumentSequence::query()
                ->where('branch_id', $branch->id)
                ->where('doc_type', $docType)
                ->where('period', $period)
                ->lockForUpdate()
                ->first();

            $sequence->increment('last_sequence');

            return $sequence;
        });

        return sprintf('HWP-%s-%s-%02d-%s', $branch->code, $docType, $sequence->last_sequence, $period);
    }

    /**
     * firstOrCreate() alone isn't safe here: if two requests race to create
     * the row for the SAME branch+type+period at the same moment, both can
     * find no row and both attempt to insert, and the document_sequences
     * unique constraint means one of them gets a UniqueConstraintViolation
     * instead of the row it expected. That's fine — it just means the row
     * exists now, courtesy of the other request, so there's nothing left to
     * do. The lockForUpdate() read above is what actually serializes the
     * increment once the row is guaranteed to exist.
     */
    private function ensureRowExists(Branch $branch, string $docType, string $period): void
    {
        try {
            DocumentSequence::firstOrCreate(
                ['branch_id' => $branch->id, 'doc_type' => $docType, 'period' => $period],
                ['last_sequence' => 0]
            );
        } catch (UniqueConstraintViolationException) {
            // Lost the race to create it — the row exists now, that's all we needed.
        }
    }
}
