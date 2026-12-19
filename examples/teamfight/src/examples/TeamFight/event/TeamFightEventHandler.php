<?php

declare(strict_types=1);

namespace examples\TeamFight\event;

use examples\TeamFight\TeamFightArena;
use IvanCraft623\Ludus\arena\ArenaEventHandler;
use IvanCraft623\Ludus\gameplay\PlacedBlockTracker;
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\block\BlockPlaceEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\player\Player;

/**
 * For the whole match: only wool that players placed can be broken, and whoever falls comes back up.
 */
final class TeamFightEventHandler extends ArenaEventHandler{

	public function __construct(
		private readonly TeamFightArena $arena,
		private readonly PlacedBlockTracker $placedBlocks
	){
	}

	public function onBlockPlace(BlockPlaceEvent $event) : void{
		foreach($event->getTransaction()->getBlocks() as [$x, $y, $z, $block]){
			$this->placedBlocks->addBlock($x, $y, $z);
		}
	}

	public function onBlockBreak(BlockBreakEvent $event) : void{
		$position = $event->getBlock()->getPosition();
		$x = $position->getFloorX();
		$y = $position->getFloorY();
		$z = $position->getFloorZ();

		if($this->placedBlocks->isPlaced($x, $y, $z)){
			$this->placedBlocks->removeBlock($x, $y, $z);
			$event->setDrops([]);
		}else{
			$event->cancel();
		}
	}

	public function onPlayerFallIntoVoid(EntityDamageEvent $event, Player $player) : void{
		$event->cancel();
		$this->arena->teleportToSpawn($player);
	}
}
