<?php

declare(strict_types=1);

namespace examples\Ffa;

use IvanCraft623\Ludus\join\ArenaFactory;
use IvanCraft623\Ludus\join\ArenaRequest;
use pocketmine\world\World;
use Ramsey\Uuid\Uuid;
use const PHP_INT_MAX;

/**
 * @implements ArenaFactory<FfaArena>
 */
final class FfaArenaFactory implements ArenaFactory{

	public function __construct(private readonly Ffa $plugin){
	}

	public function canCreateArena() : bool{
		return true;
	}

	public function getMaxGroupSize() : int{
		return PHP_INT_MAX;
	}

	public function createArena(ArenaRequest $request) : FfaArena{
		$map = $this->plugin->getMap();
		$arenaId = Uuid::uuid4();
		$world = $this->plugin->getArenaWorldManager()->createWorld($arenaId, $map->name);
		$world->setTime(World::TIME_DAY);
		$world->stopTime();

		return new FfaArena($arenaId, $this->plugin->getLobby(), $map, $this->plugin->getSettings(), $world);
	}
}
