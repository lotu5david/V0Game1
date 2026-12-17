<?php

declare(strict_types=1);

namespace App\Game\PlayMode;

/**
 * Snapshot of design 9.5 account_play_mode. Timestamps are unix UTC seconds.
 */
final class AccountPlayMode
{
    public function __construct(
        public int $userId,
        public bool $minerEnabled = false,
        public ?int $minerChangedAt = null,
        public bool $vacationEnabled = false,
        public ?int $vacationStartedAt = null,
        public ?int $vacationMinEndAt = null,
        public ?int $vacationEndedAt = null,
        public ?int $vacationCoolUntil = null,
    ) {}

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row): self
    {
        return new self(
            userId: (int) ($row['user_id'] ?? $row['id'] ?? 0),
            minerEnabled: (int) ($row['miner_enabled'] ?? 0) === 1 || !empty($row['miner_enabled']),
            minerChangedAt: self::ts($row['miner_changed_at'] ?? null),
            vacationEnabled: (int) ($row['vacation_enabled'] ?? 0) === 1 || !empty($row['vacation_enabled']),
            vacationStartedAt: self::ts($row['vacation_started_at'] ?? null),
            vacationMinEndAt: self::ts($row['vacation_min_end_at'] ?? null),
            vacationEndedAt: self::ts($row['vacation_ended_at'] ?? null),
            vacationCoolUntil: self::ts($row['vacation_cool_until'] ?? null),
        );
    }

    public static function empty(int $userId): self
    {
        return new self(userId: $userId);
    }

    /**
     * @return array<string, mixed>
     */
    public function toRow(): array
    {
        return [
            'user_id' => $this->userId,
            'miner_enabled' => $this->minerEnabled ? 1 : 0,
            'miner_changed_at' => $this->minerChangedAt,
            'vacation_enabled' => $this->vacationEnabled ? 1 : 0,
            'vacation_started_at' => $this->vacationStartedAt,
            'vacation_min_end_at' => $this->vacationMinEndAt,
            'vacation_ended_at' => $this->vacationEndedAt,
            'vacation_cool_until' => $this->vacationCoolUntil,
        ];
    }

    public function with(
        ?bool $minerEnabled = null,
        ?int $minerChangedAt = null,
        bool $clearMinerChangedAt = false,
        ?bool $vacationEnabled = null,
        ?int $vacationStartedAt = null,
        bool $clearVacationStartedAt = false,
        ?int $vacationMinEndAt = null,
        bool $clearVacationMinEndAt = false,
        ?int $vacationEndedAt = null,
        bool $clearVacationEndedAt = false,
        ?int $vacationCoolUntil = null,
        bool $clearVacationCoolUntil = false,
    ): self {
        return new self(
            userId: $this->userId,
            minerEnabled: $minerEnabled ?? $this->minerEnabled,
            minerChangedAt: $clearMinerChangedAt ? null : ($minerChangedAt ?? $this->minerChangedAt),
            vacationEnabled: $vacationEnabled ?? $this->vacationEnabled,
            vacationStartedAt: $clearVacationStartedAt ? null : ($vacationStartedAt ?? $this->vacationStartedAt),
            vacationMinEndAt: $clearVacationMinEndAt ? null : ($vacationMinEndAt ?? $this->vacationMinEndAt),
            vacationEndedAt: $clearVacationEndedAt ? null : ($vacationEndedAt ?? $this->vacationEndedAt),
            vacationCoolUntil: $clearVacationCoolUntil ? null : ($vacationCoolUntil ?? $this->vacationCoolUntil),
        );
    }

    private static function ts(mixed $v): ?int
    {
        if ($v === null || $v === '' || $v === false) {
            return null;
        }
        if (is_int($v) || (is_string($v) && ctype_digit($v))) {
            return (int) $v;
        }
        if (is_string($v)) {
            $t = strtotime($v . ' UTC');

            return $t === false ? null : $t;
        }

        return null;
    }
}
