<?php

declare(strict_types=1);

namespace App\Game\Assembly;

/**
 * Default 舰-xxxxx / 炮-xxxxx names, and player rename rules (2–16 chars).
 * Banned terms follow the planner list already used for config comments.
 */
final class BlueprintName
{
    public const MIN_LEN = 2;
    public const MAX_LEN = 16;

    /** @var list<string> */
    private const BANNED = [
        'aslit', 'crlit', 'iopla', 'g.e.l.d', 'geld', 'lyra', 'voidverse',
        'xenogen', 'vxp', "vaa'r", 'vaar', 'qwant', "\u{963F}\u{8033}\u{6202}\u{65AF}",
        'ogame', 'pr0game', '2moons',
    ];

    public function validate(string $name): array
    {
        $name = trim($name);
        $len = mb_strlen($name);
        if ($len < self::MIN_LEN || $len > self::MAX_LEN) {
            return ['ok' => false, 'reason' => 'name_length', 'name' => $name];
        }
        $lower = mb_strtolower($name);
        foreach (self::BANNED as $needle) {
            if ($needle !== '' && mb_strpos($lower, $needle) !== false) {
                return ['ok' => false, 'reason' => 'name_banned', 'name' => $name];
            }
        }

        return ['ok' => true, 'reason' => '', 'name' => $name];
    }
}
