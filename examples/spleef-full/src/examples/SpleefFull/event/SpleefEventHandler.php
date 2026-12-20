<?php

declare(strict_types=1);

namespace examples\SpleefFull\event;

use examples\SpleefFull\SpleefArena;
use IvanCraft623\Ludus\arena\ArenaEventHandler;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\player\Player;

/**
 * Used by every phase, except while playing: whoever falls goes back to a spawn.
 */
class SpleefEventHandler extends ArenaEventHandler{

	public function __construct(
		protected readonly SpleefArena $arena
	){
	}

	public function onPlayerFallIntoVoid(EntityDamageEvent $event, Player $player) : void{
		$player->teleport($this->arena->getSpawnSelector()->selectSpawn($player));
	}
}
