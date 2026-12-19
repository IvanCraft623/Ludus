<?php

declare(strict_types=1);

namespace examples\TeamFight;

use IvanCraft623\Ludus\arena\ArenaManager;
use IvanCraft623\Ludus\join\JoinService;
use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\command\utils\InvalidCommandSyntaxException;
use pocketmine\player\Player;
use pocketmine\plugin\PluginOwned;
use pocketmine\plugin\PluginOwnedTrait;

final class TeamFightCommand extends Command implements PluginOwned{
	use PluginOwnedTrait;

	public function __construct(
		TeamFight $plugin,
		private readonly JoinService $joinService,
		private readonly ArenaManager $arenas
	){
		parent::__construct("teamfight", "Join or leave a game of Team Fight", "/teamfight <join|leave>");
		$this->setPermission(TeamFight::PERMISSION_JOIN);
		$this->owningPlugin = $plugin;
	}

	public function execute(CommandSender $sender, string $commandLabel, array $args) : void{
		if(!$sender instanceof Player){
			$sender->sendMessage("Only players can use this command.");
			return;
		}

		switch($args[0] ?? ""){
			case "join":
				$this->joinService->join($sender);
				return;
			case "leave":
				$this->arenas->getArenaByPlayer($sender)?->removePlayer($sender);
				return;
			default:
				throw new InvalidCommandSyntaxException();
		}
	}
}
