<?php

declare(strict_types=1);

namespace examples\SpleefFull\phase;

use examples\SpleefFull\event\SpleefEventHandler;
use examples\SpleefFull\SpleefArena;
use IvanCraft623\Ludus\arena\ArenaEventHandler;
use IvanCraft623\Ludus\arena\phase\ArenaPhase;
use IvanCraft623\Ludus\arena\phase\WaitingPhase as LudusWaitingPhase;
use pocketmine\player\Player;
use pocketmine\Server;
use pocketmine\utils\TextFormat;
use pocketmine\world\sound\NoteInstrument;
use pocketmine\world\sound\NoteSound;

/**
 * @extends LudusWaitingPhase<SpleefArena>
 */
final class WaitingPhase extends LudusWaitingPhase{

	private const COUNTDOWN_SECONDS = 15;
	private const FULL_COUNTDOWN_SECONDS = 5;
	private const LAST_SECONDS = 5;

	private readonly ArenaEventHandler $eventHandler;

	public function __construct(SpleefArena $arena){
		parent::__construct($arena);
		$this->eventHandler = new SpleefEventHandler($arena);
	}

	public function getEventHandler() : ArenaEventHandler{
		return $this->eventHandler;
	}

	public function getMinPlayers() : int{
		return SpleefArena::MIN_PLAYERS;
	}

	public function getCountdownSeconds() : int{
		return self::COUNTDOWN_SECONDS;
	}

	public function getFullCountdownSeconds() : int{
		return self::FULL_COUNTDOWN_SECONDS;
	}

	protected function createNextPhase() : ?ArenaPhase{
		return $this->arena->openMap() ? new IngamePhase($this->arena) : null;
	}

	public function onPlayerJoin(Player $player) : void{
		$this->arena->announceJoin($player);
		if($this->arena->isVoting()){
			$player->sendMessage("Choose the map with /spleef vote <map>");
		}
	}

	public function onPlayerLeave(Player $player) : void{
		$this->arena->announceLeave($player);
	}

	protected function onWaitingSecond() : void{
		$this->arena->getPlayers()->broadcastTip(TextFormat::GRAY . "Waiting for more players...");
	}

	protected function onCountdownSecond(int $remainingSeconds) : void{
		if($remainingSeconds > self::LAST_SECONDS){
			$this->arena->getPlayers()->broadcastTip(TextFormat::YELLOW . "Starting in $remainingSeconds");
			return;
		}

		$this->arena->getPlayers()->broadcastTitle(TextFormat::YELLOW . $remainingSeconds, fadeIn: 0, stay: Server::TARGET_TICKS_PER_SECOND, fadeOut: 5);
		$this->arena->getPlayers()->broadcastSound(new NoteSound(NoteInstrument::PLING, 12));
	}
}
