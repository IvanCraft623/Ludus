<?php

declare(strict_types=1);

namespace examples\TeamFight\phase;

use examples\TeamFight\TeamFightArena;
use IvanCraft623\Ludus\arena\phase\ArenaPhase;
use IvanCraft623\Ludus\arena\phase\WaitingPhase as LudusWaitingPhase;
use pocketmine\player\Player;
use pocketmine\utils\TextFormat;
use pocketmine\world\sound\PopSound;
use function count;

/**
 * @extends LudusWaitingPhase<TeamFightArena>
 */
final class WaitingPhase extends LudusWaitingPhase{

	private const COUNTDOWN_SECONDS = 15;
	private const FULL_COUNTDOWN_SECONDS = 5;

	public function getMinPlayers() : int{
		return TeamFightArena::MIN_PLAYERS;
	}

	public function getCountdownSeconds() : int{
		return self::COUNTDOWN_SECONDS;
	}

	public function getFullCountdownSeconds() : int{
		return self::FULL_COUNTDOWN_SECONDS;
	}

	protected function createNextPhase() : ArenaPhase{
		return $this->arena->startMatch();
	}

	public function onPlayerJoin(Player $player) : void{
		$count = count($this->arena->getPlayers()->getActivePlayers()) . "/" . $this->arena->getMaxPlayers();
		$this->arena->getPlayers()->broadcastMessage(TextFormat::GREEN . $player->getName() . " joined " . TextFormat::GRAY . "($count)");
		$this->arena->getPlayers()->broadcastSound(new PopSound());
	}

	public function onPlayerLeave(Player $player) : void{
		$this->arena->announceLeave($player);
	}

	protected function onWaitingSecond() : void{
		$this->arena->getPlayers()->broadcastTip(TextFormat::GRAY . "Waiting for more players...");
	}

	protected function onCountdownSecond(int $remainingSeconds) : void{
		$this->arena->getPlayers()->broadcastTip(TextFormat::YELLOW . "Starting in $remainingSeconds");
	}
}
