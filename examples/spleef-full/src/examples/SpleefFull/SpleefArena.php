<?php

declare(strict_types=1);

namespace examples\SpleefFull;

use examples\SpleefFull\phase\WaitingPhase;
use IvanCraft623\Ludus\arena\BaseArena;
use IvanCraft623\Ludus\arena\phase\ArenaPhase;
use IvanCraft623\Ludus\gameplay\OptionVotes;
use IvanCraft623\Ludus\gameplay\spawn\ShuffledSpawnSelector;
use IvanCraft623\Ludus\gameplay\spawn\SpawnSelector;
use IvanCraft623\Ludus\lobby\ServerLobby;
use IvanCraft623\Ludus\lobby\WaitingLobbyData;
use IvanCraft623\Ludus\map\SpawnMap;
use IvanCraft623\Ludus\option\JoinProperties;
use IvanCraft623\Ludus\world\ArenaWorldManager;
use IvanCraft623\Ludus\world\template\WorldTemplateException;
use Logger;
use pocketmine\player\GameMode;
use pocketmine\player\Player;
use pocketmine\utils\TextFormat;
use pocketmine\world\sound\NoteInstrument;
use pocketmine\world\sound\NoteSound;
use pocketmine\world\sound\PopSound;
use pocketmine\world\World;
use pocketmine\world\WorldException;
use Ramsey\Uuid\UuidInterface;
use function array_map;
use function count;
use function implode;
use function strcasecmp;

final class SpleefArena extends BaseArena{

	public const MIN_PLAYERS = 2;
	public const MAX_PLAYERS = 4;

	private SpawnSelector $spawnSelector;
	/** @var OptionVotes<SpawnMap> */
	private OptionVotes $votes;
	private SpawnMap $map; // the first one until they have voted
	private ?World $world = null;

	/**
	 * @param non-empty-list<SpawnMap> $maps those that players can vote for, or only the one they asked for
	 */
	public function __construct(
		UuidInterface $uniqueId,
		ServerLobby $lobby,
		WaitingLobbyData $waitingLobby,
		private readonly World $waitingWorld,
		?string $code,
		public readonly Mode $mode,
		private readonly array $maps,
		private readonly Logger $logger,
		private readonly ArenaWorldManager $worlds
	){
		parent::__construct($uniqueId, $lobby, $code);
		$this->votes = new OptionVotes($this->getPlayers());
		$this->map = $maps[0];
		$this->spawnSelector = new ShuffledSpawnSelector($waitingWorld, $waitingLobby->spawns);
	}

	public function getMaxPlayers() : int{
		return self::MAX_PLAYERS;
	}

	public function getWorld() : ?World{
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

	public function getJoinProperties() : JoinProperties{
		$properties = parent::getJoinProperties()->setOption($this->mode);

		return $this->isVoting() ? $properties : $properties->setOption($this->map);
	}

	public function isArenaWorld(World $world) : bool{
		return $this->worlds->hasWorld($this->getUniqueId(), $world);
	}

	/**
	 * Whether players can still choose the map.
	 */
	public function isVoting() : bool{
		return count($this->maps) > 1 && $this->world === null;
	}

	public function vote(Player $player, string $mapName) : void{
		if(!$this->isVoting()){
			$player->sendMessage("The map is already chosen: " . $this->map->name);
			return;
		}

		foreach($this->maps as $map){
			if(strcasecmp($map->name, $mapName) === 0){
				$this->votes->setVote($player, $map);
				$this->getPlayers()->broadcastMessage($player->getName() . " voted for $map->name. It has " . $this->votes->getVoteCount($map) . " votes.");
				return;
			}
		}

		$player->sendMessage("You can vote for: " . implode(", ", array_map(static fn(SpawnMap $map) : string => $map->name, $this->maps)));
	}

	/**
	 * Takes everyone from the waiting lobby to the map with the most votes.
	 *
	 * @return bool false if its world could not be created, so the match closes
	 */
	public function openMap() : bool{
		$this->map = $this->votes->selectWinner($this->maps);
		try{
			$this->world = $this->worlds->createWorld($this->getUniqueId(), $this->map->name);
		}catch(WorldException | WorldTemplateException $e){
			$this->logger->logException($e);
			$this->getPlayers()->broadcastMessage(TextFormat::RED . "The map could not be opened.");
			$this->close();
			return false;
		}

		$this->spawnSelector = new ShuffledSpawnSelector($this->world, $this->map->spawns);
		foreach($this->getPlayers() as $player){
			$player->teleport($this->spawnSelector->selectSpawn($player));
		}
		$this->worlds->removeWorld($this->waitingWorld);

		return true;
	}
}
