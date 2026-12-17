<?php

declare(strict_types=1);

namespace examples\Practice;

use IvanCraft623\Ludus\join\ArenaFactory;
use IvanCraft623\Ludus\join\ArenaRequest;
use pocketmine\world\World;
use Ramsey\Uuid\Uuid;

/**
 * Opens an arena for every fight, since each has room for only one player.
 *
 * @implements ArenaFactory<PracticeArena>
 */
final class PracticeArenaFactory implements ArenaFactory{

	public function __construct(private readonly Practice $plugin){
	}

	public function canCreateArena() : bool{
		return true;
	}

	public function getMaxGroupSize() : int{
		return 1;
	}

	public function createArena(ArenaRequest $request) : PracticeArena{
		$kit = $request->preferences->getRequired(Kit::class)[0] ?? Kit::SWORD;
		$difficulty = $request->preferences->getRequired(Difficulty::class)[0] ?? Difficulty::NORMAL;
		$arenaId = Uuid::uuid4();
		$world = $this->plugin->getArenaWorldManager()->createWorld($arenaId, Practice::MAP_NAME);
		$world->setTime(World::TIME_DAY);
		$world->stopTime();

		return new PracticeArena($arenaId, $this->plugin->getLobby(), $kit, $difficulty, $world);
	}
}
