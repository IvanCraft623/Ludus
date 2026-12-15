<?php

declare(strict_types=1);

namespace examples\Spleef;

use IvanCraft623\Ludus\join\ArenaFactory;
use IvanCraft623\Ludus\join\ArenaRequest;
use Ramsey\Uuid\Uuid;

/**
 * Opens a match when no other has room.
 *
 * @implements ArenaFactory<SpleefArena>
 */
final class SpleefArenaFactory implements ArenaFactory{

	public function __construct(private readonly Spleef $plugin){
	}

	public function canCreateArena() : bool{
		return true;
	}

	public function getMaxGroupSize() : int{
		return SpleefArena::MAX_PLAYERS;
	}

	public function createArena(ArenaRequest $request) : SpleefArena{
		$map = $this->plugin->getMap();
		$arenaId = Uuid::uuid4();

		return new SpleefArena(
			$arenaId,
			$this->plugin->getLobby(),
			$map,
			$this->plugin->getArenaWorldManager()->createWorld($arenaId, $map->name)
		);
	}
}
