<?php

declare(strict_types=1);

namespace examples\Spleef;

use IvanCraft623\Ludus\arena\ArenaListener;
use IvanCraft623\Ludus\arena\ArenaManager;
use IvanCraft623\Ludus\join\JoinService;
use IvanCraft623\Ludus\lobby\ServerLobby;
use IvanCraft623\Ludus\map\SpawnMap;
use IvanCraft623\Ludus\world\ArenaWorldManager;
use IvanCraft623\Ludus\world\SpawnPoint;
use IvanCraft623\Ludus\world\template\WorldTemplateException;
use pocketmine\plugin\DisablePluginException;
use pocketmine\plugin\PluginBase;
use Symfony\Component\Filesystem\Path;

final class Spleef extends PluginBase{

	public const PERMISSION_JOIN = "spleef.join";

	private const PREFIX = "spleef"; //of its worlds and commands

	private ArenaManager $arenas;
	private ArenaWorldManager $worlds;
	private ServerLobby $lobby;
	private SpawnMap $map;
	private JoinService $joinService;

	protected function onLoad() : void{
		$this->arenas = new ArenaManager();
		$this->lobby = new ServerLobby($this->getServer()->getWorldManager());
		$this->worlds = new ArenaWorldManager($this, $this->arenas, self::PREFIX, Path::join($this->getDataFolder(), "templates"));
		$this->map = $this->createMap();
		$joinFactory = new SpleefJoinFactory($this);
		$this->joinService = $joinFactory->createJoinService();
	}

	protected function onEnable() : void{
		$this->loadMap();
		$this->registerCommand();
		(new ArenaListener($this, $this->arenas))->enable();
	}

	protected function onDisable() : void{
		$this->arenas->closeAll();
		$this->worlds->disable();
	}

	private function createMap() : SpawnMap{
		return new SpawnMap("Snow", [
			new SpawnPoint(4.5, 21.0, 4.5),
			new SpawnPoint(11.5, 21.0, 4.5),
			new SpawnPoint(4.5, 21.0, 11.5),
			new SpawnPoint(11.5, 21.0, 11.5)
		]);
	}

	private function loadMap() : void{
		$mapFile = "maps/Snow.zip";
		$this->saveResource($mapFile);
		$this->worlds->enable();

		try{
			$this->worlds->getTemplateManager()->loadTemplate($this->map->name, Path::join($this->getDataFolder(), $mapFile));
		}catch(WorldTemplateException $e){
			$this->getLogger()->critical("Could not load the map: " . $e->getMessage());
			throw new DisablePluginException();
		}
	}

	private function registerCommand() : void{
		$this->getServer()->getCommandMap()->register(self::PREFIX, new SpleefCommand($this, $this->joinService, $this->arenas));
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
}
