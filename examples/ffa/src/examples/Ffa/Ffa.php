<?php

declare(strict_types=1);

namespace examples\Ffa;

use InvalidArgumentException;
use IvanCraft623\Ludus\arena\ArenaListener;
use IvanCraft623\Ludus\arena\ArenaManager;
use IvanCraft623\Ludus\config\InvalidConfigException;
use IvanCraft623\Ludus\join\JoinService;
use IvanCraft623\Ludus\lobby\ServerLobby;
use IvanCraft623\Ludus\map\SpawnMap;
use IvanCraft623\Ludus\world\ArenaWorldManager;
use IvanCraft623\Ludus\world\template\WorldTemplateException;
use pocketmine\plugin\DisablePluginException;
use pocketmine\plugin\PluginBase;
use pocketmine\utils\Config;
use Symfony\Component\Filesystem\Path;

final class Ffa extends PluginBase{

	public const PERMISSION_JOIN = "ffa.join";

	private const PREFIX = "ffa"; //of its worlds and commands
	private const MAP_FILE = "maps/Arena.zip";
	private const MAP_DATA_FILE = "maps/Arena.json";

	private ArenaManager $arenas;
	private ArenaWorldManager $worlds;
	private ServerLobby $lobby;
	private SpawnMap $map;
	private FfaSettings $settings;
	private JoinService $joinService;

	protected function onLoad() : void{
		$this->arenas = new ArenaManager();
		$this->lobby = new ServerLobby($this->getServer()->getWorldManager());
		$this->worlds = new ArenaWorldManager($this, $this->arenas, self::PREFIX, Path::join($this->getDataFolder(), "templates"));
		$this->joinService = (new FfaJoinFactory($this))->createJoinService();
	}

	protected function onEnable() : void{
		$this->saveDefaultFiles();
		$this->loadMap();
		$this->registerCommand();
		(new ArenaListener($this, $this->arenas))->enable();
	}

	protected function onDisable() : void{
		$this->arenas->closeAll();
		$this->worlds->disable();
	}

	private function saveDefaultFiles() : void{
		$this->saveDefaultConfig();
		$this->saveResource(self::MAP_DATA_FILE);
		$this->saveResource(self::MAP_FILE);
	}

	private function loadMap() : void{
		$this->worlds->enable();

		try{
			$this->settings = FfaSettings::fromArray($this->getConfig()->getAll());
			$this->map = SpawnMap::fromArray((new Config(Path::join($this->getDataFolder(), self::MAP_DATA_FILE), Config::JSON))->getAll());
			$this->worlds->getTemplateManager()->loadTemplate($this->map->name, Path::join($this->getDataFolder(), self::MAP_FILE));
		}catch(InvalidConfigException | InvalidArgumentException | WorldTemplateException $e){
			$this->getLogger()->critical("Could not load the FFA: " . $e->getMessage());
			throw new DisablePluginException();
		}
	}

	private function registerCommand() : void{
		$this->getServer()->getCommandMap()->register(self::PREFIX, new FfaCommand($this, $this->joinService, $this->arenas));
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

	public function getMap() : SpawnMap{
		return $this->map;
	}

	public function getSettings() : FfaSettings{
		return $this->settings;
	}
}
