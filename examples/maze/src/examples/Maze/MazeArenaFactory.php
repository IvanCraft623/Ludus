<?php

declare(strict_types=1);

namespace examples\Maze;

use IvanCraft623\Ludus\join\ArenaFactory;
use IvanCraft623\Ludus\join\ArenaRequest;
use pocketmine\world\World;
use pocketmine\world\WorldCreationOptions;
use Ramsey\Uuid\Uuid;

/**
 * Creates each match with a new maze.
 *
 * @implements ArenaFactory<MazeArena>
 */
final class MazeArenaFactory implements ArenaFactory{

	public function __construct(private readonly Maze $plugin){
	}

	public function canCreateArena() : bool{
		return true;
	}

	public function getMaxGroupSize() : int{
		return MazeArena::MAX_PLAYERS;
	}

	public function createArena(ArenaRequest $request) : MazeArena{
		$size = $request->preferences->getRequired(MazeSize::class)[0] ?? MazeSize::SMALL;
		$arenaId = Uuid::uuid4();
		$options = WorldCreationOptions::create()
			->setGeneratorClass(MazeGenerator::class)
			->setGeneratorOptions($size->value)
			->setSpawnPosition($size->getCenter());
		$world = $this->plugin->getArenaWorldManager()->generateWorld($arenaId, $options, $size->getRadiusChunks());
		$world->setTime(World::TIME_DAY);
		$world->stopTime();

		return new MazeArena($arenaId, $this->plugin->getLobby(), $size, $world);
	}
}
