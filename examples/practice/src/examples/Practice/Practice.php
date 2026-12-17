<?php

declare(strict_types=1);

namespace examples\Practice;

use IvanCraft623\Ludus\arena\ArenaListener;
use IvanCraft623\Ludus\arena\ArenaManager;
use IvanCraft623\Ludus\join\JoinService;
use IvanCraft623\Ludus\lobby\ServerLobby;
use IvanCraft623\Ludus\world\ArenaWorldManager;
use IvanCraft623\Ludus\world\template\WorldTemplateException;
use pocketmine\plugin\DisablePluginException;
use pocketmine\plugin\PluginBase;
use Symfony\Component\Filesystem\Path;

final class Practice extends PluginBase{

	public const MAP_NAME = "Dojo";
	public const PERMISSION_JOIN = "practice.join";

	private const PREFIX = "practice"; //of its worlds and commands

	private ArenaManager $arenas;
	private ArenaWorldManager $worlds;
	private ServerLobby $lobby;
	private JoinService $joinService;

	protected function onLoad() : void{
		$this->arenas = new ArenaManager();
		$this->lobby = new ServerLobby($this->getServer()->getWorldManager());
		$this->worlds = new ArenaWorldManager($this, $this->arenas, self::PREFIX, Path::join($this->getDataFolder(), "templates"));
		$this->joinService = (new PracticeJoinFactory($this))->createJoinService();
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

	private function loadMap() : void{
		$mapFile = "maps/Dojo.zip";
		$this->saveResource($mapFile);
		$this->worlds->enable();

		try{
			$this->worlds->getTemplateManager()->loadTemplate(self::MAP_NAME, Path::join($this->getDataFolder(), $mapFile));
		}catch(WorldTemplateException $e){
			$this->getLogger()->critical("Could not load the map: " . $e->getMessage());
			throw new DisablePluginException();
		}
	}

	private function registerCommand() : void{
		$this->getServer()->getCommandMap()->register(self::PREFIX, new PracticeCommand($this, $this->joinService, $this->arenas));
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
}
