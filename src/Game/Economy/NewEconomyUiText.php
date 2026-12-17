<?php

declare(strict_types=1);

namespace App\Game\Economy;

use App\Game\Core\UniverseRuleset;

/**
 * Locked player-facing Chinese copy for the new-economy resource page and top bar.
 * Do not compare the rules with an external game in this text.
 */
final class NewEconomyUiText
{
    public static function resourceName(int $resourceId): string
    {
        $rules = UniverseRuleset::for(1);
        if ($resourceId === 0) {
            return $rules->softCurrencyPlayerName();
        }

        return $rules->playerName($resourceId);
    }

    /** @return array<int|string, string> */
    public static function resourceNames(): array
    {
        $rules = UniverseRuleset::for(1);

        return [
            RESOURCE_METAL => $rules->playerName(RESOURCE_METAL),
            RESOURCE_CRYSTAL => $rules->playerName(RESOURCE_CRYSTAL),
            RESOURCE_DEUT => $rules->playerName(RESOURCE_DEUT),
            RESOURCE_SILICA => $rules->playerName(RESOURCE_SILICA),
            RESOURCE_ENERGY => $rules->playerName(RESOURCE_ENERGY),
            'soft' => $rules->softCurrencyPlayerName(),
        ];
    }

    public const STOPPED_FULL = '已停产，请升级资源仓库或调整份额';
    public const RELIEF_REMAINING = '仓容缓解剩余时间';
    public const FULL_IN = '满仓倒计时';
    public const SHARE_TITLE = '仓库份额';
    public const SHARE_HINT = '四矿份额合计必须为 100%，每档最小 5%，步进 1%。保存后立即按新份额裁切可用上限；已超出的库存不删除，该矿停产直到消耗下去。';
    public const RADIATION = '行星辐射';
    public const BUNKER = '资源地堡';
    public const WAREHOUSE = '资源仓库';
    public const NO_PROC_TECH = '新规则产量不含加工科技加成，也不含军官系数。';

    /** Compact labels for the glass-tile resource bar tooltips. */
    public const RES_HOURLY = '每小时产量';
    public const RES_STORAGE = '仓储';
    public const ENERGY_TOTAL = '总电能';
    public const ENERGY_USED = '已用电能';
}
