<?php

declare(strict_types=1);

namespace examples\TeamFight\event;

use examples\TeamFight\TeamFightArena;
use IvanCraft623\Ludus\arena\ArenaEventHandler;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\player\Player;

/**
 * Only while fighting: teammates cannot hurt each other, and whoever dies or falls comes back later or is out.
 */
final class FightEventHandler extends ArenaEventHandler{

	public function __construct(
		private readonly TeamFightArena $arena
	){
	}

	public function onEntityDamage(EntityDamageEvent $event) : void{
		$victim = $event->getEntity();
		$attacker = $event instanceof EntityDamageByEntityEvent ? $event->getDamager() : null;
		if(
			$victim instanceof Player && $attacker instanceof Player &&
			!$this->arena->getRules()->friendlyFire->getValue() && $this->arena->getTeams()->areTeammates($victim, $attacker)
		){
			$event->cancel();
		}
	}

	public function onPlayerFallIntoVoid(EntityDamageEvent $event, Player $player) : void{
		$this->arena->defeat($player, null);
	}

	public function onPlayerDeath(EntityDamageEvent $event, Player $victim, ?Player $killer) : void{
		$event->cancel(); // no death screen
		$this->arena->defeat($victim, $killer);
	}
}
