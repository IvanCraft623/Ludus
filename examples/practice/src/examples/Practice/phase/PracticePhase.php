<?php

declare(strict_types=1);

namespace examples\Practice\phase;

use examples\Practice\PracticeArena;
use IvanCraft623\Ludus\arena\phase\ArenaPhase;
use IvanCraft623\Ludus\arena\phase\BasePhase;
use pocketmine\player\Player;

/**
 * Closes the arena as soon as its only player leaves, whatever the phase.
 */
abstract class PracticePhase extends BasePhase{

	public function __construct(
		protected readonly PracticeArena $arena
	){
	}

	final public function tick(int $elapsedTicks) : ?ArenaPhase{
		$player = $this->arena->getPlayer();
		if($player === null){
			$this->arena->close();
			return null;
		}

		return $this->update($player, $elapsedTicks);
	}

	abstract protected function update(Player $player, int $elapsedTicks) : ?ArenaPhase;
}
