<?php

namespace Tests\Feature\Policies;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Cases #40-43 of the Policy Test Case Matrix (Audit Log section).
 */
class AuditLogPolicyTest extends TestCase
{
    use RefreshDatabase;

    /** #40 Director: viewAny audit log. */
    public function test_director_can_view_audit_log(): void
    {
        $this->assertTrue(User::factory()->director()->create()->can('viewAny', AuditLog::class));
    }

    /** #41 IT Officer: viewAny audit log. */
    public function test_it_officer_can_view_audit_log(): void
    {
        $this->assertTrue(User::factory()->itOfficer()->create()->can('viewAny', AuditLog::class));
    }

    /**
     * #42 Branch Manager: no audit log access, per the current default.
     * Flagged as an open item in the spec and in CLAUDE.md — confirm with
     * the client whether managers should get a branch-scoped view.
     */
    public function test_branch_manager_cannot_view_audit_log_per_current_default(): void
    {
        $this->assertFalse(User::factory()->branchManager()->create()->can('viewAny', AuditLog::class));
    }

    /** #43 Sales Staff / Storekeeper: no audit log access. */
    public function test_sales_staff_and_storekeeper_cannot_view_audit_log(): void
    {
        $this->assertFalse(User::factory()->salesStaff()->create()->can('viewAny', AuditLog::class));
        $this->assertFalse(User::factory()->storekeeper()->create()->can('viewAny', AuditLog::class));
    }
}
