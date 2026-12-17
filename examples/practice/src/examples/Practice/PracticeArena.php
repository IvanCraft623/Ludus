<?php

declare(strict_types=1);

namespace examples\Practice;

use examples\Practice\phase\CountdownPhase;
use IvanCraft623\Ludus\arena\BaseArena;
use IvanCraft623\Ludus\arena\phase\ArenaPhase;
use IvanCraft623\Ludus\lobby\ServerLobby;
use IvanCraft623\Ludus\option\JoinProperties;
use IvanCraft623\Ludus\world\SpawnPoint;
use pocketmine\player\GameMode;
use pocketmine\player\Player;
use pocketmine\world\format\Chunk;
use pocketmine\world\World;
use Ramsey\Uuid\UuidInterface;
use function array_values;

final class PracticeArena extends BaseArena{

	private readonly SpawnPoint $playerSpawn;
	private readonly SpawnPoint $botSpawn;
	private ?PracticeBot $bot = null;

	public function __construct(
		UuidInterface $uniqueId,
		ServerLobby $lobby,
		private readonly Kit $kit,
		private readonly Difficulty $difficulty,
		private readonly World $world
	){
		parent::__construct($uniqueId, $lobby);
		$this->playerSpawn = new SpawnPoint(8.5, 65.0, 16.0, 270.0);
		$this->botSpawn = new SpawnPoint(23.5, 65.0, 16.0, 90.0);
	}

	/**
	 * The one who is practicing, or null if they left.
	 */
	public function getPlayer() : ?Player{
		return array_values($this->getPlayers()->getActivePlayers())[0] ?? null;
	}

	public function getBot() : ?PracticeBot{
		return $this->bot;
	}

	public function getMaxPlayers() : int{
		return 1;
	}

	public function getJoinProperties() : JoinProperties{
		return parent::getJoinProperties()->setOption($this->kit)->setOption($this->difficulty);
	}

	public function getWorld() : World{
		return $this->world;
	}

	/**
	 * Puts the player and a new bot face to face, both with the same kit.
	 */
	public function prepareFight(Player $player) : void{
		$this->removeBot();

		$this->resetPlayer($player, GameMode::ADVENTURE);
		$player->teleport($this->playerSpawn->toLocation($this->world));
		$this->kit->createEquipment()->equip($player);

		// The player has just arrived, so the bot's chunk may not be loaded yet, and it would fall through the floor.
		$botLocation = $this->botSpawn->toLocation($this->world);
		$this->world->loadChunk($botLocation->getFloorX() >> Chunk::COORD_BIT_SIZE, $botLocation->getFloorZ() >> Chunk::COORD_BIT_SIZE);

		$this->bot = new PracticeBot($botLocation, $player->getSkin(), $this->difficulty);
		$this->bot->setNameTag("Bot (" . $this->difficulty->value . ")");
		$this->kit->createEquipment()->equip($this->bot);
		$this->bot->spawnToAll();
	}

	public function removeBot() : void{
		// If it has just died, it disappears by itself after falling over.
		if($this->bot !== null && $this->bot->isAlive() && !$this->bot->isClosed()){
			$this->bot->flagForDespawn();
		}
		$this->bot = null;
	}

	protected function createInitialPhase() : ArenaPhase{
		return new CountdownPhase($this);
	}

	protected function spawnPlayer(Player $player) : bool{
		return $player->teleport($this->playerSpawn->toLocation($this->world));
	}

	protected function spawnSpectator(Player $player) : bool{
		if(!$player->teleport($this->playerSpawn->toLocation($this->world))){
			return false;
		}

		$this->resetPlayer($player, GameMode::SPECTATOR);

		return true;
	}
}
