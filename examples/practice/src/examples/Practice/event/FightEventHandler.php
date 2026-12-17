<?php

declare(strict_types=1);

namespace examples\Practice\event;

use examples\Practice\phase\FightPhase;
use IvanCraft623\Ludus\arena\ArenaEventHandler;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\player\Player;

final class FightEventHandler extends ArenaEventHandler{

	public function __construct(
		private readonly FightPhase $phase
	){
	}

	public function onEntityDamage(EntityDamageEvent $event) : void{
		// Only hits count, not a fall.
		if(!$event instanceof EntityDamageByEntityEvent){
			return;
		}

		if($event->getEntity() instanceof Player){
			$this->phase->recordHitTaken();
		}else{
			$this->phase->recordHitDealt();
		}
	}

	public function onPlayerDeath(EntityDamageEvent $event, Player $victim, ?Player $killer) : void{
		$event->cancel();
		$this->phase->lose();
	}
}
