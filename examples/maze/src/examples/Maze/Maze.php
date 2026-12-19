<?php

declare(strict_types=1);

namespace examples\Maze;

use IvanCraft623\Ludus\arena\ArenaListener;
use IvanCraft623\Ludus\arena\ArenaManager;
use IvanCraft623\Ludus\join\JoinService;
use IvanCraft623\Ludus\lobby\ServerLobby;
use IvanCraft623\Ludus\world\ArenaWorldManager;
use pocketmine\plugin\PluginBase;
use pocketmine\world\generator\GeneratorManager;
use pocketmine\world\generator\InvalidGeneratorOptionsException;
use Symfony\Component\Filesystem\Path;

final class Maze extends PluginBase{

	public const PERMISSION_JOIN = "maze.join";

	private const PREFIX = "maze"; //of its worlds and commands

	private ArenaManager $arenas;
	private ArenaWorldManager $worlds;
	private ServerLobby $lobby;
	private JoinService $joinService;

	protected function onLoad() : void{
		$this->arenas = new ArenaManager();
		$this->lobby = new ServerLobby($this->getServer()->getWorldManager());
		$this->worlds = new ArenaWorldManager($this, $this->arenas, self::PREFIX, Path::join($this->getDataFolder(), "templates"));
		$this->registerGenerator();
		$this->joinService = (new MazeJoinFactory($this))->createJoinService();
	}

	protected function onEnable() : void{
		$this->worlds->enable();
		$this->registerCommand();
		(new ArenaListener($this, $this->arenas))->enable();
	}

	protected function onDisable() : void{
		$this->arenas->closeAll();
		$this->worlds->disable();
	}

	private function registerGenerator() : void{
		GeneratorManager::getInstance()->addGenerator(
			MazeGenerator::class,
			self::PREFIX,
			static fn(string $options) => MazeSize::tryFrom($options) === null ? new InvalidGeneratorOptionsException("Unknown size '$options'") : null
		);
	}

	private function registerCommand() : void{
		$this->getServer()->getCommandMap()->register(self::PREFIX, new MazeCommand($this, $this->joinService, $this->arenas));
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
