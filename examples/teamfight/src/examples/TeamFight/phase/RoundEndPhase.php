<?php

declare(strict_types=1);

namespace examples\TeamFight\phase;

use IvanCraft623\Ludus\arena\phase\ArenaPhase;
use pocketmine\utils\TextFormat;
use pocketmine\world\sound\XpLevelUpSound;
use function count;

final class RoundEndPhase extends RoundPhase{

	private const DURATION_TICKS = 80;

	public function getName() : string{
		return "round_end";
	}

	public function start() : void{
		$standing = $this->arena->getStandingTeams();
		$title = TextFormat::GRAY . "Draw";

		if(count($standing) === 1){
			$this->arena->addPoint($standing[0]);
			$title = $standing[0]->getColorPrefix() . $standing[0]->getDisplayName() . " wins the round!";
		}

		$this->arena->getPlayers()->broadcastTitle($title, $this->arena->formatScores());
		$this->arena->getPlayers()->broadcastSound(new XpLevelUpSound(10));
	}

	public function tick(int $elapsedTicks) : ?ArenaPhase{
		if($elapsedTicks < self::DURATION_TICKS){
			return null;
		}

		$winner = $this->arena->findWinner();

		return $winner === null ? new PreparationPhase($this->arena) : new EndingPhase($this->arena, $winner);
	}
}
