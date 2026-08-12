<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\DeliveryNote;
use App\Models\ProformaInvoice;
use App\Models\Quotation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

/**
 * The only sanctioned way to edit a document that's in a terminal status
 * (a voided quotation/delivery note, or a voided/fulfilled pro forma).
 *
 * Gate::before grants Director/IT Officer every ability unconditionally,
 * including plain 'update' — so without this service they could silently
 * edit a closed document exactly like a draft, with no trace. This wraps
 * that override in a distinct, deliberate action: a reason is mandatory,
 * and the audit_log entry is 'reopened_{status}' rather than a generic
 * update, so it reads unambiguously in the trail. Restricted roles
 * (branch_manager/sales_staff/storekeeper) are hard-blocked here — there is
 * no ownership/branch exception, unlike the normal view/update/void rules.
 */
class DocumentReopenService
{
    /**
     * @var array<class-string<Model>, list<string>>
     */
    private const TERMINAL_STATUSES = [
        Quotation::class => ['voided'],
        ProformaInvoice::class => ['voided', 'fulfilled'],
        DeliveryNote::class => ['voided'],
    ];

    /**
     * @var array<class-string<Model>, string>
     */
    private const DOCUMENT_TYPES = [
        Quotation::class => 'quotation',
        ProformaInvoice::class => 'proforma_invoice',
        DeliveryNote::class => 'delivery_note',
    ];

    /**
     * @param  array<string, mixed>  $changes  Field changes to apply alongside the reopen, if any.
     */
    public function reopen(User $user, Model $document, string $reason, array $changes = []): Model
    {
        if (trim($reason) === '') {
            throw new InvalidArgumentException('A reason is required to edit a fulfilled or voided document.');
        }

        $terminalStatuses = self::TERMINAL_STATUSES[$document::class] ?? null;

        if ($terminalStatuses === null) {
            throw new InvalidArgumentException($document::class.' is not a reopenable document type.');
        }

        if (! in_array($document->status, $terminalStatuses, true)) {
            throw new InvalidArgumentException(
                "Document status '{$document->status}' is not terminal — use the normal update flow instead of reopen()."
            );
        }

        if (Gate::forUser($user)->denies('reopen', $document)) {
            throw new AuthorizationException('Only Directors and IT Officers may edit a fulfilled or voided document.');
        }

        $statusAtReopen = $document->status;

        $document->forceFill([...$changes, 'reopen_reason' => $reason])->save();

        AuditLog::create([
            'user_id' => $user->id,
            'action' => "reopened_{$statusAtReopen}",
            'document_type' => self::DOCUMENT_TYPES[$document::class],
            'document_id' => $document->id,
            'meta' => ['reason' => $reason, 'status_at_reopen' => $statusAtReopen],
        ]);

        return $document;
    }
}
