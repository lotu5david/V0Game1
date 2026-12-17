<?php

declare(strict_types=1);

// Work copy: new-economy branch. Do not deploy to 117 before cutover. Do not write back to /tmp/v0game-src.

namespace App\Controller\Game;

use App\Game\Core\UniverseRuleset;
use App\Game\Market\EmailVerificationGate;
use App\Game\Market\MarketAsset;
use App\Game\Market\MarketEquivalence;
use App\Routing\GameRoute;
use Symfony\Component\HttpFoundation\Response;

/**
 * P3 market center shell (design 6). Not the classic /game/market page.
 * Domain services are covered by tests/run_p3_market.php; this controller only
 * gates the universe whitelist and email browse/write split until DB wiring
 * at cutover.
 */
class MarketCenterController extends AbstractGameController
{
    #[GameRoute('game', 'game/market-center', 'marketCenter')]
    public function show(): Response
    {
        $universe = (int) $this->state->USER['universe'];
        $rules = UniverseRuleset::for($universe);
        if (!$rules->hasMarketV2()) {
            return $this->redirectToRoute('game_overview_show');
        }
        $gate = new EmailVerificationGate();
        $verified = $gate->isVerified($this->state->USER['email_verified_at'] ?? null);

        return $this->render('game/page.marketCenter.default.html.twig', [
            'verified' => $verified,
            'canWrite' => $verified,
            'assets' => array_map(
                static fn (string $res) => [
                    'key' => $res,
                    'name' => MarketAsset::playerName($res),
                    'equivalent' => MarketEquivalence::of($res),
                ],
                MarketAsset::all(),
            ),
            'copy' => [
                'title' => '交易中心',
                'browseOnly' => '验证邮箱后才能挂单、接单、转星徽或向其他指挥官运输资源。现在可以浏览行情。',
                'feeHint' => '挂单费从星徽余额扣除；电能不能上架。',
                'navHint' => '自行运输按现有航行时间计算，须在 36 小时内送达；代运固定 30 分钟，不占舰队槽。',
            ],
        ]);
    }
}
