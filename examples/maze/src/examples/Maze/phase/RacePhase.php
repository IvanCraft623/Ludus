<?php

declare(strict_types=1);

namespace examples\Maze\phase;

use examples\Maze\MazeArena;
use IvanCraft623\Ludus\arena\phase\ArenaPhase;
use IvanCraft623\Ludus\arena\phase\BasePhase;
use pocketmine\Server;
use pocketmine\utils\TextFormat;
use function intdiv;

final class RacePhase extends BasePhase{

	private const TIME_LIMIT_TICKS = 6000;
	private const EXIT_CHECK_INTERVAL_TICKS = 5;

	public function __construct(
		private readonly MazeArena $arena
	){
	}

	public function getName() : string{
		return "race";
	}

	public function start() : void{
		foreach($this->arena->getPlayers()->getActivePlayers() as $player){
			$this->arena->teleportToStart($player); // whoever walked ahead comes back
		}

		$this->arena->getPlayers()->broadcastTitle(TextFormat::GREEN . "Go!");
		$this->arena->notifyMatchStart();
	}

	public function tick(int $elapsedTicks) : ?ArenaPhase{
		if($elapsedTicks >= self::TIME_LIMIT_TICKS){
			return new EndingPhase($this->arena, null);
		}
		if($elapsedTicks % self::EXIT_CHECK_INTERVAL_TICKS !== 0){
			return null;
		}

		foreach($this->arena->getPlayers()->getActivePlayers() as $player){
			if($this->arena->getLayout()->isExit($player->getPosition())){
				return new EndingPhase($this->arena, $player);
			}
		}

		$this->arena->getPlayers()->broadcastTip(TextFormat::AQUA . "Find the gold floor: " . intdiv($elapsedTicks, Server::TARGET_TICKS_PER_SECOND) . "s");

		return null;
	}
}
