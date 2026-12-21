<?php

declare(strict_types=1);

namespace examples\SpleefFull;

use IvanCraft623\Ludus\join\entity\JoinEntity;
use IvanCraft623\Ludus\join\entity\JoinEntitySettings;
use IvanCraft623\Ludus\join\JoinAvailability;
use IvanCraft623\Ludus\join\JoinAvailabilityProvider;
use IvanCraft623\Ludus\join\JoinRefusal;
use IvanCraft623\Ludus\join\JoinService;
use IvanCraft623\Ludus\join\JoinSettings;
use IvanCraft623\Ludus\join\LocalAvailabilityProvider;
use IvanCraft623\Ludus\join\LocalMatchmaker;
use IvanCraft623\Ludus\join\sign\JoinSignListener;
use IvanCraft623\Ludus\join\sign\JoinSignSettings;
use IvanCraft623\Ludus\join\StandardRefusal;
use IvanCraft623\Ludus\join\ThrottledAvailabilityProvider;
use IvanCraft623\Ludus\option\JoinPreferences;
use pocketmine\entity\Entity;
use pocketmine\player\Player;
use function strtolower;

/**
 * Creates what takes players into a match.
 */
final class SpleefJoinFactory{

	private const MAX_ARENAS = 20;

	private readonly LocalMatchmaker $matchmaker;
	private readonly JoinSettings $settings;

	public function __construct(private readonly Spleef $plugin){
		$this->matchmaker = (new LocalMatchmaker($plugin->getArenaManager(), new SpleefArenaFactory($plugin), $plugin->getLogger()))
			->setMaxArenas(self::MAX_ARENAS);
		$this->settings = $this->createJoinSettings();
	}

	public function createJoinService() : JoinService{
		return new JoinService(
			$this->plugin->getArenaManager(),
			$this->matchmaker,
			$this->plugin->getLobby(),
			$this->settings,
			$this->plugin->getLogger()
		);
	}

	/**
	 * Counts who is playing, for the signs and the NPCs.
	 */
	public function createAvailabilityProvider() : JoinAvailabilityProvider{
		return new ThrottledAvailabilityProvider(
			new LocalAvailabilityProvider($this->plugin->getArenaManager(), $this->matchmaker, $this->settings),
			$this->plugin->getScheduler()
		);
	}

	private function createJoinSettings() : JoinSettings{
		return (new JoinSettings((new JoinMessenger())->sendResult(...)))
			->setFilterParser($this->parseFilter(...))
			->setMaxPartySize(SpleefArena::MAX_PLAYERS)
			->setPermission(Spleef::PERMISSION_JOIN);
	}

	/**
	 * Turns a mode or a map someone wrote into what they want to play.
	 */
	private function parseFilter(string $filter) : JoinPreferences|JoinRefusal{
		$option = Mode::tryFrom(strtolower($filter)) ?? $this->plugin->getMaps()->getMap($filter);

		return $option === null ? StandardRefusal::UNKNOWN_OPTION : (new JoinPreferences())->withRequired($option);
	}

	public function createJoinSigns(JoinService $joinService, JoinAvailabilityProvider $availabilityProvider) : JoinSignListener{
		return new JoinSignListener($this->plugin, $availabilityProvider, new JoinSignSettings(
			marker: "[spleef]",
			createPermission: Spleef::PERMISSION_MANAGE,
			removePermission: Spleef::PERMISSION_MANAGE,
			formatLines: static fn(JoinAvailability $availability) : array => [
				$availability->joinable ? "Tap to join" : "Full",
				$availability->playerCount . " playing"
			],
			onUse: $joinService->joinWithFilter(...)
		));
	}

	public function createNpcSettings(JoinService $joinService, JoinAvailabilityProvider $availabilityProvider) : JoinEntitySettings{
		return new JoinEntitySettings(
			$availabilityProvider,
			static function(Player $player, Entity&JoinEntity $entity) use ($joinService) : void{
				if($player->isSneaking() && $player->hasPermission(Spleef::PERMISSION_MANAGE)){
					$entity->flagForDespawn();
					return;
				}

				$joinService->joinWithFilter($player, $entity->getFilter());
			},
			static fn(?Player $viewer, JoinAvailability $availability, ?string $filter) : string => "Spleef\n" . $availability->playerCount . " playing"
		);
	}
}
