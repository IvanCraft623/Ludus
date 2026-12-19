<?php

declare(strict_types=1);

namespace examples\TeamFight;

use IvanCraft623\Ludus\join\ArenaFactory;
use IvanCraft623\Ludus\join\ArenaRequest;
use Ramsey\Uuid\Uuid;

/**
 * @implements ArenaFactory<TeamFightArena>
 */
final class TeamFightArenaFactory implements ArenaFactory{

	public function __construct(private readonly TeamFight $plugin){
	}

	public function canCreateArena() : bool{
		return true;
	}

	public function getMaxGroupSize() : int{
		return TeamFightArena::MAX_PLAYERS;
	}

	public function createArena(ArenaRequest $request) : TeamFightArena{
		$arenaId = Uuid::uuid4();
		$world = $this->plugin->getArenaWorldManager()->createWorld($arenaId, TeamFight::MAP_NAME);

		return new TeamFightArena($arenaId, $this->plugin->getLobby(), $this->plugin->getRules(), $world);
	}
}
