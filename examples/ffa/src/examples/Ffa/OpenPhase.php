<?php

declare(strict_types=1);

namespace examples\Ffa;

use IvanCraft623\Ludus\arena\phase\ArenaPhase;
use IvanCraft623\Ludus\arena\phase\BasePhase;
use IvanCraft623\Ludus\arena\phase\PhasePolicy;
use pocketmine\player\Player;
use pocketmine\utils\TextFormat;

/**
 * The only phase of an FFA: always open, and it never ends.
 */
final class OpenPhase extends BasePhase{

	private const STATUS_INTERVAL_TICKS = 10;

	public function __construct(
		private readonly FfaArena $arena
	){
	}

	public function getName() : string{
		return "open";
	}

	public function isJoinable() : bool{
		return true;
	}

	public function getPolicy() : PhasePolicy{
		return new PhasePolicy(allowPvp: true, allowDamage: true, allowInventoryEdit: true);
	}

	public function onPlayerJoin(Player $player) : void{
		$this->arena->getPlayers()->broadcastMessage(TextFormat::GREEN . $player->getName() . " joined the fight");
	}

	public function onPlayerLeave(Player $player) : void{
		$this->arena->getPlayers()->broadcastMessage(TextFormat::GRAY . $player->getName() . " left the fight");
	}

	public function tick(int $elapsedTicks) : ?ArenaPhase{
		if($elapsedTicks % self::STATUS_INTERVAL_TICKS === 0){
			$this->arena->showStatus();
		}

		return null;
	}
}
