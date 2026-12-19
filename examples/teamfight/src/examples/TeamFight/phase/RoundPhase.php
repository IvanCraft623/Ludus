<?php

declare(strict_types=1);

namespace examples\TeamFight\phase;

use pocketmine\player\Player;
use pocketmine\utils\TextFormat;

/**
 * Any phase of a round. Nobody new can enter, but those who disconnect can come back.
 */
abstract class RoundPhase extends TeamFightPhase{

	public function onPlayerLeave(Player $player) : void{
		parent::onPlayerLeave($player);
		$this->arena->awaitReturn($player);
	}

	public function onPlayerJoin(Player $player) : void{
		$this->arena->getPlayers()->broadcastMessage(TextFormat::GREEN . $player->getName() . " is back");
		$this->arena->bringToFight($player);
	}
}
