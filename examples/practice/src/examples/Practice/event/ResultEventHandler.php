<?php

declare(strict_types=1);

namespace examples\Practice\event;

use examples\Practice\phase\ResultPhase;
use IvanCraft623\Ludus\arena\ArenaEventHandler;
use pocketmine\event\player\PlayerItemUseEvent;

final class ResultEventHandler extends ArenaEventHandler{

	public function __construct(
		private readonly ResultPhase $phase
	){
	}

	public function onPlayerItemUse(PlayerItemUseEvent $event) : void{
		$event->cancel();
		$this->phase->useItem($event->getPlayer(), $event->getItem());
	}
}
