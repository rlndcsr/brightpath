<?php

namespace Tests\Unit;

use App\Enums\AccountStatus;
use App\Models\User;
use PHPUnit\Framework\TestCase;

/**
 * data-model.md User.status, OD-2, FR-043: exactly "active" and "suspended"; only "active" grants
 * access, and unknown values fail closed without throwing.
 */
class AccountStatusEnumTest extends TestCase
{
    public function test_the_allowed_values_are_exactly_active_and_suspended(): void
    {
        $this->assertSame(['active', 'suspended'], array_map(
            fn (AccountStatus $status) => $status->value,
            AccountStatus::cases(),
        ));
    }

    public function test_only_active_grants_access(): void
    {
        $this->assertTrue(AccountStatus::Active->grantsAccess());
        $this->assertFalse(AccountStatus::Suspended->grantsAccess());
    }

    public function test_user_is_active_only_for_the_active_status(): void
    {
        foreach (['active' => true, 'suspended' => false, 'deleted' => false, 'ACTIVE' => false, '' => false] as $value => $expected) {
            $user = new User;
            $user->setRawAttributes(['status' => $value]);

            $this->assertSame($expected, $user->isActive(), "status [{$value}]");
        }
    }

    public function test_a_missing_status_fails_closed(): void
    {
        $user = new User;
        $user->setRawAttributes(['status' => null]);

        $this->assertFalse($user->isActive());
    }
}
