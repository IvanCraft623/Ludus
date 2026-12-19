<?php

declare(strict_types=1);

namespace examples\TeamFight\phase;

use examples\TeamFight\TeamFightArena;
use IvanCraft623\Ludus\arena\phase\BasePhase;
use pocketmine\player\Player;

abstract class TeamFightPhase extends BasePhase{

	public function __construct(
		protected readonly TeamFightArena $arena
	){
	}

	public function onPlayerLeave(Player $player) : void{
		$this->arena->announceLeave($player);
	}

	/**
	 * Whoever is out until the next round is still part of a team.
	 */
	public function onSpectatorLeave(Player $player) : void{
		$this->arena->announceLeave($player);
	}
}
