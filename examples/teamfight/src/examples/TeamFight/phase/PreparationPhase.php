<?php

declare(strict_types=1);

namespace examples\TeamFight\phase;

use IvanCraft623\Ludus\arena\phase\ArenaPhase;
use IvanCraft623\Ludus\arena\phase\PhasePolicy;
use pocketmine\Server;
use pocketmine\utils\TextFormat;
use pocketmine\world\sound\NoteInstrument;
use pocketmine\world\sound\NoteSound;
use function intdiv;

/**
 * Time to build, before anyone can be hurt.
 */
final class PreparationPhase extends RoundPhase{

	private const DURATION_SECONDS = 8;
	private const LAST_SECONDS = 3;

	public function getName() : string{
		return "preparation";
	}

	public function getPolicy() : PhasePolicy{
		return new PhasePolicy(allowBlockBreak: true, allowBlockPlace: true, allowInventoryEdit: true);
	}

	public function start() : void{
		$this->arena->prepareRound();
		$this->arena->getPlayers()->broadcastTitle(TextFormat::YELLOW . "Get ready!", $this->arena->formatScores());
	}

	public function tick(int $elapsedTicks) : ?ArenaPhase{
		if($elapsedTicks % Server::TARGET_TICKS_PER_SECOND !== 0){
			return null;
		}

		$remainingSeconds = self::DURATION_SECONDS - intdiv($elapsedTicks, Server::TARGET_TICKS_PER_SECOND);
		if($remainingSeconds === 0){
			return new FightPhase($this->arena);
		}

		$this->arena->getPlayers()->broadcastTip(TextFormat::YELLOW . "Fight in $remainingSeconds");
		if($remainingSeconds <= self::LAST_SECONDS){
			$this->arena->getPlayers()->broadcastSound(new NoteSound(NoteInstrument::PLING, 12));
		}

		return null;
	}
}
