<?php

declare(strict_types=1);

namespace examples\Spleef\phase;

use examples\Spleef\event\SpleefEventHandler;
use examples\Spleef\SpleefArena;
use IvanCraft623\Ludus\arena\ArenaEventHandler;
use IvanCraft623\Ludus\arena\phase\BasePhase;
use pocketmine\player\Player;

abstract class SpleefPhase extends BasePhase{

	private readonly ArenaEventHandler $eventHandler;

	public function __construct(
		protected readonly SpleefArena $arena
	){
		$this->eventHandler = $this->createEventHandler();
	}

	public function getEventHandler() : ArenaEventHandler{
		return $this->eventHandler;
	}

	public function onPlayerJoin(Player $player) : void{
		$this->arena->announceJoin($player);
	}

	public function onPlayerLeave(Player $player) : void{
		$this->arena->announceLeave($player);
	}

	protected function createEventHandler() : ArenaEventHandler{
		return new SpleefEventHandler($this->arena);
	}
}
