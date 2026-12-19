<?php

declare(strict_types=1);

namespace examples\Maze\phase;

use examples\Maze\MazeArena;
use IvanCraft623\Ludus\arena\phase\ArenaPhase;
use IvanCraft623\Ludus\arena\phase\BasePhase;
use pocketmine\player\Player;
use pocketmine\utils\TextFormat;

final class EndingPhase extends BasePhase{

	private const DURATION_TICKS = 100;

	public function __construct(
		private readonly MazeArena $arena,
		private readonly ?Player $winner
	){
	}

	public function getName() : string{
		return "ending";
	}

	public function start() : void{
		$winner = $this->winner;

		$this->arena->getPlayers()->broadcastTitle($winner === null ?
			TextFormat::GRAY . "Nobody made it" :
			TextFormat::GOLD . $winner->getName() . " made it in " . $this->arena->getMatchDurationSeconds() . "s"
		);
		$this->arena->notifyMatchEnd($winner === null ? [] : [$winner]);
	}

	public function tick(int $elapsedTicks) : ?ArenaPhase{
		if($elapsedTicks >= self::DURATION_TICKS){
			$this->arena->close();
		}

		return null;
	}
}
