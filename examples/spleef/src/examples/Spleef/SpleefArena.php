<?php

declare(strict_types=1);

namespace examples\Spleef;

use examples\Spleef\phase\WaitingPhase;
use IvanCraft623\Ludus\arena\BaseArena;
use IvanCraft623\Ludus\arena\phase\ArenaPhase;
use IvanCraft623\Ludus\gameplay\spawn\ShuffledSpawnSelector;
use IvanCraft623\Ludus\gameplay\spawn\SpawnSelector;
use IvanCraft623\Ludus\lobby\ServerLobby;
use IvanCraft623\Ludus\map\SpawnMap;
use pocketmine\player\GameMode;
use pocketmine\player\Player;
use pocketmine\utils\TextFormat;
use pocketmine\world\sound\NoteInstrument;
use pocketmine\world\sound\NoteSound;
use pocketmine\world\sound\PopSound;
use pocketmine\world\World;
use Ramsey\Uuid\UuidInterface;
use function count;

final class SpleefArena extends BaseArena{

	public const MIN_PLAYERS = 2;
	public const MAX_PLAYERS = 4;

	private SpawnSelector $spawnSelector;

	public function __construct(
		UuidInterface $uniqueId,
		ServerLobby $lobby,
		private readonly SpawnMap $map,
		private readonly World $world
	){
		parent::__construct($uniqueId, $lobby);
		$this->spawnSelector = new ShuffledSpawnSelector($world, $map->spawns);
	}

	public function getMaxPlayers() : int{
		return self::MAX_PLAYERS;
	}

	public function getWorld() : World{
		return $this->world;
	}

	/**
	 * Says where each player appears.
	 */
	public function getSpawnSelector() : SpawnSelector{
		return $this->spawnSelector;
	}

	public function announceJoin(Player $player) : void{
		$count = count($this->getPlayers()->getActivePlayers()) . "/" . self::MAX_PLAYERS;

		$this->getPlayers()->broadcastMessage(TextFormat::GREEN . $player->getName() . " joined " . TextFormat::GRAY . "($count)");
		$this->getPlayers()->broadcastSound(new PopSound());
	}

	public function announceLeave(Player $player) : void{
		$this->getPlayers()->broadcastMessage(TextFormat::GRAY . $player->getName() . " left");
	}

	/**
	 * Turns a player who fell into a spectator.
	 */
	public function eliminate(Player $player) : void{
		if(!$this->getPlayers()->moveToSpectators($player)){
			return;
		}

		$this->spawnSpectator($player);
		$player->sendTitle(TextFormat::RED . "You fell!", TextFormat::GRAY . "Now you are spectating");
		$remaining = count($this->getPlayers()->getActivePlayers());
		$this->getPlayers()->broadcastMessage(TextFormat::RED . $player->getName() . " fell! " . TextFormat::GRAY . "$remaining left");
		$this->getPlayers()->broadcastSound(new NoteSound(NoteInstrument::DOUBLE_BASS, 6));
	}

	/**
	 * Whether a player is already below the floor.
	 */
	public function isBelowFloor(Player $player) : bool{
		return $player->getPosition()->y < $this->map->spawns[0]->y - 1;
	}

	protected function createInitialPhase() : ArenaPhase{
		return new WaitingPhase($this);
	}

	protected function spawnPlayer(Player $player) : bool{
		if(!$player->teleport($this->spawnSelector->selectSpawn($player))){
			return false;
		}

		$this->resetPlayer($player, GameMode::ADVENTURE);

		return true;
	}

	protected function spawnSpectator(Player $player) : bool{
		if(!$player->teleport($this->spawnSelector->selectSpawn($player))){
			return false;
		}

		$this->resetPlayer($player, GameMode::SPECTATOR);

		return true;
	}
}
