<?php

declare(strict_types=1);

namespace App\Controller\Game;

use App\Game\Government\GovernmentCatalog;
use App\Game\Government\GovernmentService;
use App\Routing\GameRoute;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpFoundation\Session\Flash\FlashBagInterface;
use Symfony\Component\HttpFoundation\Response;

/** Government doctrine selection page and POST action. */
final class GovernmentController extends AbstractGameController
{
    #[GameRoute('game', 'game/government', 'government')]
    public function show(): Response
    {
        $levels = $this->researchLevels();
        $choices = $this->government()->choices((int) $this->state->USER['id']);
        $tiers = GovernmentCatalog::tiers();
        foreach ($tiers as $tier => &$definition) {
            $choice = $choices[$tier] ?? null;
            $definition['unlocked'] = GovernmentService::isUnlocked($definition['requirements'], $levels);
            $definition['choice'] = $choice;
            $definition['cooldown_until'] = $choice === null ? null : $choice['changed_at'] + GovernmentCatalog::COOLDOWN;
            $definition['cooldown_remaining'] = $choice === null
                ? 0
                : max(0, $definition['cooldown_until'] - $this->state->runtime->timestamp);
            $definition['requirements_status'] = [];
            foreach ($definition['requirements'] as $research => $required) {
                $definition['requirements_status'][$research] = [
                    'required' => $required,
                    'current'  => $levels[$research] ?? 0,
                ];
            }
        }
        unset($definition);

        return $this->render('game/page.government.default.html.twig', [
            'governmentTiers'    => $tiers,
            'governmentCatalog'  => GovernmentCatalog::tiers(),
            'governmentSnapshot' => GovernmentService::effectSnapshot($choices),
            'governmentNotice'   => $this->flashBag()->get('government_notice'),
        ]);
    }

    #[GameRoute('game', 'game/government/doctrine', 'government', 'choose', ['POST'])]
    public function choose(): Response
    {
        $result = $this->government()->choose(
            (int) $this->state->USER['id'],
            (int) $this->state->USER['universe'],
            $this->input()->int('tier'),
            $this->input()->string('doctrine'),
            $this->state->runtime->timestamp,
            $this->researchLevels(),
        );
        $message = match ($result) {
            GovernmentService::OK        => 'Doctrine selected. This tier is now locked for 30 days.',
            GovernmentService::UNCHANGED => 'That doctrine is already selected.',
            GovernmentService::LOCKED    => 'The research requirements for this tier are not met.',
            GovernmentService::COOLDOWN  => 'This tier is still on its 30-day cooldown.',
            GovernmentService::INVALID   => 'That doctrine is not available for this tier.',
            default                      => 'Government is not available for this player.',
        };
        $this->flashBag()->add('government_notice', $message);

        return $this->redirectToRoute('game_government_show');
    }

    private function government(): GovernmentService
    {
        return new GovernmentService($this->db);
    }

    private function flashBag(): FlashBagInterface
    {
        $session = $this->state->request->getSession();
        if (!$session instanceof FlashBagAwareSessionInterface) {
            throw new \LogicException('The Government page requires a flash-enabled session.');
        }

        return $session->getFlashBag();
    }

    /**
     * Read levels from the current user row. Candidate columns include the canonical names used by V0Game's research
     * table and straightforward variants so this module remains usable as the wiki research content is installed.
     *
     * @return array<string, int>
     */
    private function researchLevels(): array
    {
        return GovernmentService::researchLevelsFromUserRow($this->state->USER) + [
            'government_network' => 0,
            'photonic_computing' => 0,
            'robot_engineering'  => 0,
            'energy_research'    => 0,
            'subspace_drives'    => 0,
            'neural_networks'    => 0,
            'matter_compression' => 0,
        ];
    }
}
