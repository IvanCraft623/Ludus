<?php

declare(strict_types=1);

namespace examples\Maze;

use IvanCraft623\Ludus\arena\ArenaManager;
use IvanCraft623\Ludus\join\JoinService;
use IvanCraft623\Ludus\option\JoinPreferences;
use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\command\utils\InvalidCommandSyntaxException;
use pocketmine\player\Player;
use pocketmine\plugin\PluginOwned;
use pocketmine\plugin\PluginOwnedTrait;

final class MazeCommand extends Command implements PluginOwned{
	use PluginOwnedTrait;

	public function __construct(
		Maze $plugin,
		private readonly JoinService $joinService,
		private readonly ArenaManager $arenas
	){
		parent::__construct("maze", "Race through a new maze", "/maze [small|large|leave]");
		$this->setPermission(Maze::PERMISSION_JOIN);
		$this->owningPlugin = $plugin;
	}

	public function execute(CommandSender $sender, string $commandLabel, array $args) : void{
		if(!$sender instanceof Player){
			$sender->sendMessage("Only players can use this command.");
			return;
		}

		$choice = $args[0] ?? MazeSize::SMALL->value;
		if($choice === "leave"){
			$this->arenas->getArenaByPlayer($sender)?->removePlayer($sender);
			return;
		}

		$size = MazeSize::tryFrom($choice);
		if($size === null){
			throw new InvalidCommandSyntaxException();
		}

		$this->joinService->join($sender, (new JoinPreferences())->withRequired($size));
	}
}
