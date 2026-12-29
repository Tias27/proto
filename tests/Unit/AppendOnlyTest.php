<?php

namespace Tests\Unit;

use App\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class AppendOnlyTest extends TestCase
{
    use RefreshDatabase;

    public function test_audit_log_cannot_be_updated_or_deleted_through_the_app(): void
    {
        $log = AuditLog::create(['action' => 'test']);
        $this->assertNull($log->getUpdatedAtColumn());

        try {
            $log->update(['action' => 'ubah']);
            $this->fail('update seharusnya ditolak');
        } catch (LogicException) {
        }
        try {
            $log->delete();
            $this->fail('delete seharusnya ditolak');
        } catch (LogicException) {
        }
        $this->assertDatabaseHas('audit_logs', ['id' => $log->id, 'action' => 'test']);
    }
}
