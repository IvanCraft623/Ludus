<?php

declare(strict_types=1);

namespace examples\Practice;

use IvanCraft623\Ludus\arena\ArenaManager;
use IvanCraft623\Ludus\join\JoinService;
use IvanCraft623\Ludus\option\JoinPreferences;
use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\command\utils\InvalidCommandSyntaxException;
use pocketmine\player\Player;
use pocketmine\plugin\PluginOwned;
use pocketmine\plugin\PluginOwnedTrait;

final class PracticeCommand extends Command implements PluginOwned{
	use PluginOwnedTrait;

	public function __construct(
		Practice $plugin,
		private readonly JoinService $joinService,
		private readonly ArenaManager $arenas
	){
		parent::__construct("practice", "Fight against a bot", "/practice <sword|axe|fist|leave> [easy|normal|hard]");
		$this->setPermission(Practice::PERMISSION_JOIN);
		$this->owningPlugin = $plugin;
	}

	public function execute(CommandSender $sender, string $commandLabel, array $args) : void{
		if(!$sender instanceof Player){
			$sender->sendMessage("Only players can use this command.");
			return;
		}

		$choice = $args[0] ?? Kit::SWORD->value;
		if($choice === "leave"){
			$this->arenas->getArenaByPlayer($sender)?->removePlayer($sender);
			return;
		}

		$kit = Kit::tryFrom($choice);
		$difficulty = Difficulty::tryFrom($args[1] ?? Difficulty::NORMAL->value);
		if($kit === null || $difficulty === null){
			throw new InvalidCommandSyntaxException();
		}

		$this->joinService->join($sender, (new JoinPreferences())->withRequired($kit)->withRequired($difficulty));
	}
}
