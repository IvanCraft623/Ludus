<?php

declare(strict_types=1);

namespace examples\TeamFight\phase;

use examples\TeamFight\event\FightEventHandler;
use examples\TeamFight\TeamFightArena;
use IvanCraft623\Ludus\arena\ArenaEventHandler;
use IvanCraft623\Ludus\arena\phase\ArenaPhase;
use IvanCraft623\Ludus\arena\phase\PhasePolicy;
use pocketmine\player\Player;
use pocketmine\Server;
use pocketmine\utils\TextFormat;
use pocketmine\world\sound\NoteInstrument;
use pocketmine\world\sound\NoteSound;
use function count;

final class FightPhase extends RoundPhase{

	private const MAX_DURATION_TICKS = 2 * 60 * Server::TARGET_TICKS_PER_SECOND;

	private readonly ArenaEventHandler $eventHandler;

	public function __construct(TeamFightArena $arena){
		parent::__construct($arena);
		$this->eventHandler = new FightEventHandler($arena);
	}

	public function getName() : string{
		return "fight";
	}

	public function getPolicy() : PhasePolicy{
		return new PhasePolicy(allowBlockBreak: true, allowBlockPlace: true, allowPvp: true, allowDamage: true, allowInventoryEdit: true);
	}

	public function getEventHandler() : ArenaEventHandler{
		return $this->eventHandler;
	}

	public function start() : void{
		$this->arena->getPlayers()->broadcastTitle(TextFormat::RED . "Fight!");
		$this->arena->getPlayers()->broadcastSound(new NoteSound(NoteInstrument::PLING, 24));
	}

	public function onPlayerJoin(Player $player) : void{
		$this->arena->respawnOrEliminate($player);
	}

	public function tick(int $elapsedTicks) : ?ArenaPhase{
		$this->arena->tickRespawns();

		return count($this->arena->getStandingTeams()) <= 1 || $elapsedTicks >= self::MAX_DURATION_TICKS ? new RoundEndPhase($this->arena) : null;
	}
}
