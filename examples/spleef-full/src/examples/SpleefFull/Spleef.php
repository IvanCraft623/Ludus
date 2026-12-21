<?php

declare(strict_types=1);

namespace examples\SpleefFull;

use Closure;
use IvanCraft623\Ludus\arena\ArenaListener;
use IvanCraft623\Ludus\arena\ArenaManager;
use IvanCraft623\Ludus\editor\MapEditorManager;
use IvanCraft623\Ludus\join\entity\JoinEntitySettings;
use IvanCraft623\Ludus\join\entity\JoinNpc;
use IvanCraft623\Ludus\join\JoinService;
use IvanCraft623\Ludus\join\sign\JoinSignListener;
use IvanCraft623\Ludus\leaderboard\LeaderboardEntry;
use IvanCraft623\Ludus\leaderboard\LeaderboardManager;
use IvanCraft623\Ludus\lobby\ServerLobby;
use IvanCraft623\Ludus\lobby\WaitingLobby;
use IvanCraft623\Ludus\map\MapManager;
use IvanCraft623\Ludus\map\SpawnMap;
use IvanCraft623\Ludus\world\ArenaWorldManager;
use pocketmine\data\SavedDataLoadingException;
use pocketmine\entity\Human;
use pocketmine\entity\InvalidSkinException;
use pocketmine\entity\Skin;
use pocketmine\plugin\PluginBase;
use pocketmine\scheduler\ClosureTask;
use pocketmine\Server;
use pocketmine\utils\Config;
use Symfony\Component\Filesystem\Path;

final class Spleef extends PluginBase{

	public const PERMISSION_JOIN = "spleef.join";
	public const PERMISSION_MANAGE = "spleef.manage";

	private const PREFIX = "spleef"; //of its worlds and commands
	private const LEADERBOARD_REFRESH_TICKS = 60 * Server::TARGET_TICKS_PER_SECOND;

	private ArenaManager $arenas;
	private ArenaWorldManager $worlds;
	private ServerLobby $lobby;
	private WaitingLobby $waitingLobby;
	/** @var MapManager<SpawnMap> */
	private MapManager $maps;
	private MapEditorManager $editors;
	private JoinService $joinService;
	private JoinSignListener $joinSigns;
	private JoinEntitySettings $npcSettings;
	private WinsLeaderboard $wins;
	private LeaderboardManager $leaderboards;

	protected function onLoad() : void{
		$this->arenas = new ArenaManager();
		$this->lobby = new ServerLobby($this->getServer()->getWorldManager());
		$this->worlds = new ArenaWorldManager($this, $this->arenas, self::PREFIX, Path::join($this->getDataFolder(), "templates"));
		$this->waitingLobby = $this->createWaitingLobby();
		$this->maps = $this->createMapManager();
		$this->editors = new MapEditorManager($this);
		$this->createWaysToJoin();
		$this->wins = new WinsLeaderboard(new Config(Path::join($this->getDataFolder(), "wins.json"), Config::JSON));
		$this->leaderboards = $this->createLeaderboards();
		$this->registerEntities();
	}

	protected function onEnable() : void{
		$this->loadWorlds();
		$this->registerCommands();
		(new ArenaListener($this, $this->arenas))->enable();
		$this->startLeaderboards();
		$this->joinSigns->enable();
		$this->editors->enable();
	}

	protected function onDisable() : void{
		$this->editors->disable();
		$this->joinSigns->disable();
		$this->arenas->closeAll();
		$this->worlds->disable();
	}

	private function createWaitingLobby() : WaitingLobby{
		return new WaitingLobby(Path::join($this->getDataFolder(), "lobby"), $this->worlds, $this->getLogger());
	}

	/**
	 * @return MapManager<SpawnMap>
	 */
	private function createMapManager() : MapManager{
		$path = Path::join($this->getDataFolder(), "maps");

		return new MapManager($path, $path, $this->worlds->getTemplateManager(), $this->getLogger(), SpawnMap::fromArray(...));
	}

	private function createWaysToJoin() : void{
		$factory = new SpleefJoinFactory($this);
		$availabilityProvider = $factory->createAvailabilityProvider();

		$this->joinService = $factory->createJoinService();
		$this->joinSigns = $factory->createJoinSigns($this->joinService, $availabilityProvider);
		$this->npcSettings = $factory->createNpcSettings($this->joinService, $availabilityProvider);
	}

	private function createLeaderboards() : LeaderboardManager{
		return new LeaderboardManager(
			$this,
			["wins" => $this->wins->createSettings()],
			$this->loadSkin(...)
		);
	}

	/**
	 * Finds the skin PocketMine-MP saved with the data of a player.
	 *
	 * @param Closure(?Skin) : void $onLoaded
	 */
	private function loadSkin(LeaderboardEntry $entry, Closure $onLoaded) : void{
		$data = $this->getServer()->getOfflinePlayerData($entry->name);

		try{
			$skin = $data === null ? null : Human::parseSkinNBT($data);
		}catch(SavedDataLoadingException | InvalidSkinException){
			$skin = null;
		}

		$onLoaded($skin);
	}

	private function registerEntities() : void{
		JoinNpc::register(self::PREFIX . ":join_npc", fn() : JoinEntitySettings => $this->npcSettings);
		LeaderboardManager::registerEntities(self::PREFIX, fn() : LeaderboardManager => $this->leaderboards);
	}

	private function loadWorlds() : void{
		$this->worlds->enable();

		$this->maps->saveDefaultMaps($this->getResources());
		$this->maps->loadMaps();

		$this->saveResource("lobby/WaitingLobby.json");
		$this->saveResource("lobby/WaitingLobby.zip");
		if(!$this->waitingLobby->load()){
			$this->getLogger()->warning("There is no waiting lobby, so nobody can join");
		}
	}

	private function registerCommands() : void{
		$this->getServer()->getCommandMap()->registerAll(self::PREFIX, [
			new SpleefCommand($this, $this->joinService, $this->arenas),
			new SpleefNpcCommand($this, $this->npcSettings),
			new SpleefLeaderboardCommand($this, $this->leaderboards),
			new SpleefEditorCommand($this, $this->editors, $this->maps, $this->lobby)
		]);
	}

	private function startLeaderboards() : void{
		$this->arenas->getMatchEndHooks()->add($this->wins->addWins(...));
		$this->leaderboards->enable();
		$this->getScheduler()->scheduleRepeatingTask(new ClosureTask($this->leaderboards->refresh(...)), self::LEADERBOARD_REFRESH_TICKS);
	}

	public function getArenaManager() : ArenaManager{
		return $this->arenas;
	}

	public function getArenaWorldManager() : ArenaWorldManager{
		return $this->worlds;
	}

	public function getLobby() : ServerLobby{
		return $this->lobby;
	}

	public function getWaitingLobby() : WaitingLobby{
		return $this->waitingLobby;
	}

	/**
	 * @return MapManager<SpawnMap>
	 */
	public function getMaps() : MapManager{
		return $this->maps;
	}
}
