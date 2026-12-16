<?php

declare(strict_types=1);

namespace examples\Ffa;

use IvanCraft623\Ludus\arena\ArenaEventHandler;
use pocketmine\event\entity\EntityDamageByChildEntityEvent;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\event\entity\ProjectileHitBlockEvent;
use pocketmine\player\Player;
use pocketmine\world\sound\FizzSound;
use pocketmine\world\sound\XpCollectSound;

final class FfaEventHandler extends ArenaEventHandler{

	public function __construct(
		private readonly FfaArena $arena
	){
	}

	public function onEntityDamage(EntityDamageEvent $event) : void{
		$victim = $event->getEntity();
		if(!$victim instanceof Player){
			return;
		}

		// For an arrow, the damager is whoever shot it.
		$attacker = $event instanceof EntityDamageByEntityEvent ? $event->getDamager() : null;

		if($this->arena->isProtected($victim)){
			$event->cancel();
			if($attacker instanceof Player){
				$attacker->broadcastSound(new FizzSound(), [$attacker]);
			}
			return;
		}

		if($attacker instanceof Player){
			$this->arena->recordHit($victim, $attacker);
			if($event instanceof EntityDamageByChildEntityEvent){
				// From far away, the shooter can't tell whether the arrow hit.
				$attacker->broadcastSound(new XpCollectSound(), [$attacker]);
			}
		}
	}

	public function onProjectileHitBlock(ProjectileHitBlockEvent $event) : void{
		// The match never ends, so missed arrows would pile up.
		$event->getEntity()->flagForDespawn();
	}

	public function onPlayerDeath(EntityDamageEvent $event, Player $victim, ?Player $killer) : void{
		$event->cancel(); // no death screen: they appear again right away
		$this->arena->kill($victim);
	}

	public function onPlayerFallIntoVoid(EntityDamageEvent $event, Player $player) : void{
		$event->cancel();
		if($this->arena->getPlayers()->isActivePlayer($player)){
			$this->arena->kill($player);
		}else{
			$player->teleport($this->arena->getSpawnSelector()->selectSpawn($player));
		}
	}
}
