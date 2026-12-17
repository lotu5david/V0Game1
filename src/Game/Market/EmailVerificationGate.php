<?php

declare(strict_types=1);

namespace App\Game\Market;

/** Design 6.1: verified email required for write actions; browse always allowed. */
final class EmailVerificationGate
{
    public function isVerified(?string $emailVerifiedAt): bool
    {
        return $emailVerifiedAt !== null && $emailVerifiedAt !== '';
    }

    /** @return array{ok: bool, reason?: string} */
    public function assertCanWrite(?string $emailVerifiedAt): array
    {
        if ($this->isVerified($emailVerifiedAt)) {
            return ['ok' => true];
        }

        return ['ok' => false, 'reason' => 'email_unverified'];
    }

    public function canBrowse(): bool
    {
        return true;
    }
}
