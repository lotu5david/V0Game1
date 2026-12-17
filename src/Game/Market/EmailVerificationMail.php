<?php

declare(strict_types=1);

namespace App\Game\Market;

/**
 * Design 6.1 verification mail. Rules unchanged: link valid 24 hours;
 * `{验证链接}` is replaced by the sending program. Does not send by itself —
 * SMTP remains an ops prerequisite at cutover.
 */
final class EmailVerificationMail
{
    public const SUBJECT = '验证邮箱，解锁交易中心';

    /** Link lifetime in seconds (design 6.1). */
    public const LINK_TTL_SECONDS = 86400;

    public const BODY_TEMPLATE = <<<'TXT'
指挥官：

请验证你在本宇宙使用的邮箱。验证完成后，你的账号才能在交易中心挂单、接单，才能向其他指挥官转星徽或运输资源。未验证时，你仍可以查看行情。

请在 24 小时内点击下面的链接完成验证：
{验证链接}

如果这不是你本人的操作，请忽略本邮件。本邮件由系统自动发出，请勿直接回复。
TXT;

    public function subject(): string
    {
        return self::SUBJECT;
    }

    public function body(string $verifyUrl): string
    {
        return str_replace('{验证链接}', $verifyUrl, self::BODY_TEMPLATE);
    }

    /** @return array{token: string, expires_at: int} */
    public function issueToken(int $now): array
    {
        return [
            'token' => bin2hex(random_bytes(16)),
            'expires_at' => $now + self::LINK_TTL_SECONDS,
        ];
    }

    public function isTokenValid(?string $storedToken, ?int $expiresAt, string $presentedToken, int $now): bool
    {
        if ($storedToken === null || $storedToken === '' || $expiresAt === null) {
            return false;
        }
        if ($presentedToken === '' || !hash_equals($storedToken, $presentedToken)) {
            return false;
        }

        return $now <= $expiresAt;
    }
}
