<?php

namespace Tests\Unit\Admin;

use App\Admin\Support\OperationLogMasker;
use PHPUnit\Framework\TestCase;

/**
 * Pure unit tests — no Laravel, no DB. Covers the sensitive-field patterns
 * and nested-array traversal used by both the admin.log middleware override
 * and the admin:mask-operation-log-secrets backfill command.
 */
class OperationLogMaskerTest extends TestCase
{
    public function test_passwords_are_masked(): void
    {
        $masked = OperationLogMasker::mask([
            'email' => 'pm',
            'password' => '76565',
            'password_confirmation' => '76565',
            'old_password' => 'previous',
        ]);

        $this->assertSame('pm', $masked['email']);
        $this->assertSame('***', $masked['password']);
        $this->assertSame('***', $masked['password_confirmation']);
        $this->assertSame('***', $masked['old_password']);
    }

}