<?php

declare(strict_types=1);

namespace examples\SpleefFull\event;

use pocketmine\block\BlockTypeIds;
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\player\Player;

final class IngameEventHandler extends SpleefEventHandler{

	public function onBlockBreak(BlockBreakEvent $event) : void{
		if($event->getBlock()->getTypeId() !== BlockTypeIds::SNOW){
			$event->cancel();
		}

		$event->setDrops([]);
	}

	public function onPlayerFallIntoVoid(EntityDamageEvent $event, Player $player) : void{
		if($this->arena->getPlayers()->isActivePlayer($player)){
			$this->arena->eliminate($player);
		}else{
			parent::onPlayerFallIntoVoid($event, $player);
		}
	}
}
