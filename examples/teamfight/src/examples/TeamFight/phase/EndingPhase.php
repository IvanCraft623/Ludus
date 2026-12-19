<?php

declare(strict_types=1);

namespace examples\TeamFight\phase;

use examples\TeamFight\TeamFightArena;
use IvanCraft623\Ludus\arena\phase\ArenaPhase;
use IvanCraft623\Ludus\gameplay\team\Team;
use pocketmine\utils\TextFormat;
use pocketmine\world\sound\XpLevelUpSound;

final class EndingPhase extends TeamFightPhase{

	private const DURATION_TICKS = 100;

	public function __construct(
		TeamFightArena $arena,
		private readonly Team $winner
	){
		parent::__construct($arena);
	}

	public function getName() : string{
		return "ending";
	}

	public function start() : void{
		foreach($this->arena->getPlayers() as $player){
			$player->sendTitle(
				$this->winner->hasMember($player) ? TextFormat::GOLD . "Victory!" : TextFormat::GRAY . "Defeat",
				$this->arena->formatScores()
			);
		}
		$this->arena->getPlayers()->broadcastSound(new XpLevelUpSound(30));
		$this->arena->notifyMatchEnd($this->winner->getMembers());
	}

	public function tick(int $elapsedTicks) : ?ArenaPhase{
		if($elapsedTicks >= self::DURATION_TICKS){
			$this->arena->close();
		}

		return null;
	}
}
