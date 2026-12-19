<?php

declare(strict_types=1);

namespace examples\Maze\phase;

use examples\Maze\MazeArena;
use IvanCraft623\Ludus\arena\phase\ArenaPhase;
use IvanCraft623\Ludus\arena\phase\BasePhase;
use pocketmine\Server;
use pocketmine\utils\TextFormat;
use function intdiv;

/**
 * Others can still join, and the maze is generated meanwhile.
 */
final class CountdownPhase extends BasePhase{

	private const DURATION_SECONDS = 10;

	public function __construct(
		private readonly MazeArena $arena
	){
	}

	public function getName() : string{
		return "countdown";
	}

	public function isJoinable() : bool{
		return true;
	}

	public function tick(int $elapsedTicks) : ?ArenaPhase{
		if($elapsedTicks % Server::TARGET_TICKS_PER_SECOND !== 0){
			return null;
		}

		$remainingSeconds = self::DURATION_SECONDS - intdiv($elapsedTicks, Server::TARGET_TICKS_PER_SECOND);
		if($remainingSeconds === 0){
			return new RacePhase($this->arena);
		}

		$this->arena->getPlayers()->broadcastTip(TextFormat::YELLOW . "Starting in $remainingSeconds");

		return null;
	}
}
