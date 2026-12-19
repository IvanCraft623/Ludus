<?php

declare(strict_types=1);

namespace examples\TeamFight;

use examples\TeamFight\event\TeamFightEventHandler;
use examples\TeamFight\phase\PreparationPhase;
use examples\TeamFight\phase\WaitingPhase;
use IvanCraft623\Ludus\arena\ArenaEventHandler;
use IvanCraft623\Ludus\arena\BaseArena;
use IvanCraft623\Ludus\arena\phase\ArenaPhase;
use IvanCraft623\Ludus\gameplay\PlacedBlockTracker;
use IvanCraft623\Ludus\gameplay\team\Team;
use IvanCraft623\Ludus\gameplay\team\TeamManager;
use IvanCraft623\Ludus\lobby\ServerLobby;
use IvanCraft623\Ludus\player\PlayerEquipment;
use IvanCraft623\Ludus\world\SpawnPoint;
use pocketmine\block\utils\DyeColor;
use pocketmine\block\VanillaBlocks;
use pocketmine\item\VanillaItems;
use pocketmine\player\GameMode;
use pocketmine\player\Player;
use pocketmine\Server;
use pocketmine\utils\TextFormat;
use pocketmine\world\World;
use Ramsey\Uuid\UuidInterface;
use function array_chunk;
use function array_filter;
use function array_values;
use function count;
use function implode;

final class TeamFightArena extends BaseArena{

	public const MIN_PLAYERS = 2;
	public const MAX_PLAYERS = self::TEAM_SIZE * 2;

	private const TEAM_SIZE = 4;
	private const TEAM_RED = "red";
	private const TEAM_BLUE = "blue";
	private const WOOL_COUNT = 32;
	private const RESPAWN_TICKS = 3 * Server::TARGET_TICKS_PER_SECOND;
	private const RETURN_SECONDS = 60;

	private readonly SpawnPoint $waitingSpawn;
	private readonly TeamManager $teams;
	private readonly PlacedBlockTracker $placedBlocks;
	private readonly TeamFightEventHandler $eventHandler;

	/** @var array<string, int> team ID => rounds won */
	private array $scores = [];

	/** @var array<string, int> player UUID bytes => times they have come back in this round */
	private array $respawns = [];

	/** @var array<int, int> entity ID => ticks until they come back */
	private array $respawnTicks = [];

	public function __construct(
		UuidInterface $uniqueId,
		ServerLobby $lobby,
		private readonly TeamFightRules $rules,
		private readonly World $world
	){
		parent::__construct($uniqueId, $lobby);
		$this->waitingSpawn = new SpawnPoint(5.5, 21, 24, 270);
		$this->teams = new TeamManager($this->getPlayers(), [
			new Team(self::TEAM_RED, self::TEAM_SIZE, "Red", TextFormat::RED, new SpawnPoint(24, 21, 5.5, 0)),
			new Team(self::TEAM_BLUE, self::TEAM_SIZE, "Blue", TextFormat::BLUE, new SpawnPoint(24, 21, 42.5, 180))
		]);
		$this->placedBlocks = new PlacedBlockTracker();
		$this->eventHandler = new TeamFightEventHandler($this, $this->placedBlocks);
	}

	public function getMaxPlayers() : int{
		return self::MAX_PLAYERS;
	}

	public function getWorld() : World{
		return $this->world;
	}

	public function getEventHandler() : ArenaEventHandler{
		return $this->eventHandler;
	}

	public function getRules() : TeamFightRules{
		return $this->rules;
	}

	public function getTeams() : TeamManager{
		return $this->teams;
	}

	public function announceLeave(Player $player) : void{
		$this->getPlayers()->broadcastMessage(TextFormat::GRAY . $player->getName() . " left");
	}

	/**
	 * Makes the teams and returns the first round.
	 */
	public function startMatch() : ArenaPhase{
		$groups = $this->getPlayers()->getGroups();
		if(count($groups) === 1){
			// A single party would end up on the same team, with nobody to fight.
			$groups = array_chunk($groups[0], 1);
		}

		$this->teams->assignGroups($groups);
		$this->notifyMatchStart();

		return new PreparationPhase($this);
	}

	/**
	 * Brings everyone back to their team's side, with a new kit and no wool on the map.
	 */
	public function prepareRound() : void{
		foreach($this->placedBlocks->getPositions() as $position){
			$this->world->setBlock($position, VanillaBlocks::AIR());
		}
		$this->placedBlocks->clear();
		$this->respawns = $this->respawnTicks = [];

		foreach($this->teams->getTeams() as $team){
			foreach($team->getMembers() as $player){
				$this->getPlayers()->moveToActivePlayers($player); // whoever was out plays again
				$this->bringToFight($player);
			}
		}
	}

	/**
	 * Puts a player on their team's side, with a new kit.
	 */
	public function bringToFight(Player $player) : void{
		$team = $this->teams->getTeamByPlayer($player);
		if($team === null){
			return;
		}

		$this->getPlayers()->setRespawning($player, false);
		$this->resetPlayer($player, GameMode::SURVIVAL);
		$this->teleportToSpawn($player);
		$this->giveKit($player, $team);
	}

	/**
	 * Someone died or fell: they come back in a few seconds, or are out if they can't any more.
	 */
	public function defeat(Player $player, ?Player $killer) : void{
		if(!$this->getPlayers()->isActivePlayer($player) || $this->getPlayers()->isRespawning($player)){
			return;
		}

		$this->getPlayers()->broadcastMessage($this->formatName($player) . TextFormat::GRAY . ($killer === null ? " fell" : " was killed by " . $this->formatName($killer)));
		$this->respawnOrEliminate($player);
	}

	/**
	 * Also for whoever comes back after a disconnect, so leaving doesn't save anyone.
	 */
	public function respawnOrEliminate(Player $player) : void{
		$key = $player->getUniqueId()->getBytes();
		$respawns = $this->respawns[$key] ?? 0;

		$this->resetPlayer($player, GameMode::SPECTATOR);
		if($respawns < $this->rules->respawns->getValue()){
			$this->respawns[$key] = $respawns + 1;
			$this->respawnTicks[$player->getId()] = self::RESPAWN_TICKS;
			$this->getPlayers()->setRespawning($player, true);
			$player->sendTitle(TextFormat::RED . "You died!", TextFormat::GRAY . "Wait a moment");
		}else{
			$this->getPlayers()->moveToSpectators($player);
			$player->sendTitle(TextFormat::RED . "You are out!", TextFormat::GRAY . "Until the next round");
		}
	}

	public function tickRespawns() : void{
		foreach($this->respawnTicks as $playerId => $ticks){
			$this->respawnTicks[$playerId] = $ticks - 1;
			if($ticks > 1){
				continue;
			}

			unset($this->respawnTicks[$playerId]);
			$player = $this->getPlayers()->getActivePlayers()[$playerId] ?? null;
			if($player !== null){
				$this->bringToFight($player);
			}
		}
	}

	/**
	 * Keeps the place of whoever disconnects, but not of those who leave on their own.
	 */
	public function awaitReturn(Player $player) : void{
		if(!$player->isOnline()){
			$this->getPlayers()->getHeldPlaces()->holdForReturn($player, self::RETURN_SECONDS);
		}
	}

	/**
	 * @return list<Team> teams with someone who fights or is coming back
	 */
	public function getStandingTeams() : array{
		return array_values(array_filter($this->teams->getTeams(), $this->teams->isAlive(...)));
	}

	/**
	 * Returns who has won the match, or null if there is another round.
	 */
	public function findWinner() : ?Team{
		$teamsWithMembers = [];

		foreach($this->teams->getTeams() as $team){
			if($this->getScore($team) >= $this->rules->roundsToWin->getValue()){
				return $team;
			}
			if(count($team->getMembers()) !== 0 || $this->teams->isAlive($team)){
				$teamsWithMembers[] = $team;
			}
		}

		// The other team left.
		return count($teamsWithMembers) === 1 ? $teamsWithMembers[0] : null;
	}

	public function addPoint(Team $team) : void{
		$this->scores[$team->getId()] = $this->getScore($team) + 1;
	}

	public function getScore(Team $team) : int{
		return $this->scores[$team->getId()] ?? 0;
	}

	public function formatScores() : string{
		$scores = [];
		foreach($this->teams->getTeams() as $team){
			$scores[] = $team->getColorPrefix() . $team->getDisplayName() . " " . $this->getScore($team);
		}

		return implode(TextFormat::GRAY . " - ", $scores);
	}

	public function teleportToSpawn(Player $player) : bool{
		$spawn = $this->teams->getTeamByPlayer($player)?->getSpawn() ?? $this->waitingSpawn;

		return $player->teleport($spawn->toLocation($this->world));
	}

	protected function createInitialPhase() : ArenaPhase{
		return new WaitingPhase($this);
	}

	protected function spawnPlayer(Player $player) : bool{
		if(!$this->teleportToSpawn($player)){
			return false;
		}

		$this->resetPlayer($player, GameMode::ADVENTURE);

		return true;
	}

	private function giveKit(Player $player, Team $team) : void{
		$color = $team->getId() === self::TEAM_RED ? DyeColor::RED : DyeColor::BLUE;

		(new PlayerEquipment())
			->setItem(0, $this->rules->sword->getValue()->createItem()->setUnbreakable())
			->setItem(1, VanillaBlocks::WOOL()->setColor($color)->asItem()->setCount(self::WOOL_COUNT))
			->setItem(2, VanillaItems::SHEARS()->setUnbreakable())
			->setArmor(VanillaItems::LEATHER_TUNIC()->setCustomColor($color->getRgbValue())->setUnbreakable())
			->equip($player);
	}

	private function formatName(Player $player) : string{
		return ($this->teams->getTeamByPlayer($player)?->getColorPrefix() ?? "") . $player->getName();
	}
}
