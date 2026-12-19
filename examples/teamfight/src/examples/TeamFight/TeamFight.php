<?php

declare(strict_types=1);

namespace examples\TeamFight;

use InvalidArgumentException;
use IvanCraft623\Ludus\arena\ArenaListener;
use IvanCraft623\Ludus\arena\ArenaManager;
use IvanCraft623\Ludus\join\JoinListener;
use IvanCraft623\Ludus\join\JoinService;
use IvanCraft623\Ludus\lobby\ServerLobby;
use IvanCraft623\Ludus\world\ArenaWorldManager;
use IvanCraft623\Ludus\world\template\WorldTemplateException;
use pocketmine\plugin\DisablePluginException;
use pocketmine\plugin\PluginBase;
use Symfony\Component\Filesystem\Path;

final class TeamFight extends PluginBase{

	public const MAP_NAME = "Arena";
	public const PERMISSION_JOIN = "teamfight.join";

	private const PREFIX = "teamfight"; //of its worlds and commands

	private ArenaManager $arenas;
	private ArenaWorldManager $worlds;
	private ServerLobby $lobby;
	private TeamFightRules $rules;
	private JoinService $joinService;

	protected function onLoad() : void{
		$this->arenas = new ArenaManager();
		$this->lobby = new ServerLobby($this->getServer()->getWorldManager());
		$this->worlds = new ArenaWorldManager($this, $this->arenas, self::PREFIX, Path::join($this->getDataFolder(), "templates"));
		$this->rules = new TeamFightRules();
		$this->joinService = (new TeamFightJoinFactory($this))->createJoinService();
	}

	protected function onEnable() : void{
		$this->loadRules();
		$this->loadMap();
		$this->enableJoining();
		(new ArenaListener($this, $this->arenas))->enable();
	}

	protected function onDisable() : void{
		$this->arenas->closeAll();
		$this->worlds->disable();
	}

	private function loadRules() : void{
		try{
			$this->rules->readValues($this->getConfig()->getAll());
		}catch(InvalidArgumentException $e){
			$this->getLogger()->critical("Invalid config.yml: " . $e->getMessage());
			throw new DisablePluginException();
		}
	}

	private function loadMap() : void{
		$mapFile = "maps/Arena.zip";
		$this->saveResource($mapFile);
		$this->worlds->enable();

		try{
			$this->worlds->getTemplateManager()->loadTemplate(self::MAP_NAME, Path::join($this->getDataFolder(), $mapFile));
		}catch(WorldTemplateException $e){
			$this->getLogger()->critical("Could not load the map: " . $e->getMessage());
			throw new DisablePluginException();
		}
	}

	private function enableJoining() : void{
		$this->getServer()->getCommandMap()->register(self::PREFIX, new TeamFightCommand($this, $this->joinService, $this->arenas));
		(new JoinListener($this, $this->joinService))->enable(); // takes back whoever disconnected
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

	public function getRules() : TeamFightRules{
		return $this->rules;
	}
}
