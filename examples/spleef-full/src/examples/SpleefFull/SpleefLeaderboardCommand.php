<?php

declare(strict_types=1);

namespace examples\SpleefFull;

use IvanCraft623\Ludus\leaderboard\LeaderboardManager;
use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\command\utils\InvalidCommandSyntaxException;
use pocketmine\player\Player;
use pocketmine\plugin\PluginOwned;
use pocketmine\plugin\PluginOwnedTrait;
use function max;

final class SpleefLeaderboardCommand extends Command implements PluginOwned{
	use PluginOwnedTrait;

	public function __construct(
		Spleef $plugin,
		private readonly LeaderboardManager $leaderboards
	){
		parent::__construct("spleefboard", "Place the best players of Spleef", "/spleefboard <text|podium> [rank]");
		$this->setPermission(Spleef::PERMISSION_MANAGE);
		$this->owningPlugin = $plugin;
	}

	public function execute(CommandSender $sender, string $commandLabel, array $args) : void{
		if(!$sender instanceof Player){
			return;
		}

		switch($args[0] ?? ""){
			case "text":
				$this->leaderboards->createText($sender->getLocation())->spawnToAll();
				return;
			case "podium":
				$rank = max(1, (int) ($args[1] ?? 1));
				$this->leaderboards->createTopPlayerNpc($sender->getLocation())->setRank($rank)->spawnToAll();
				return;
			default:
				throw new InvalidCommandSyntaxException();
		}
	}
}
