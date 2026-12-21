<?php

declare(strict_types=1);

namespace examples\SpleefFull;

use IvanCraft623\Ludus\arena\ArenaManager;
use IvanCraft623\Ludus\join\JoinResult;
use IvanCraft623\Ludus\join\JoinService;
use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\command\utils\InvalidCommandSyntaxException;
use pocketmine\player\Player;
use pocketmine\plugin\PluginOwned;
use pocketmine\plugin\PluginOwnedTrait;

final class SpleefCommand extends Command implements PluginOwned{
	use PluginOwnedTrait;

	public function __construct(
		Spleef $plugin,
		private readonly JoinService $joinService,
		private readonly ArenaManager $arenas
	){
		parent::__construct("spleef", "Play Spleef", "/spleef <join [mode|map]|again|create|code <code>|watch <player>|vote <map>|leave>");
		$this->setPermission(Spleef::PERMISSION_JOIN);
		$this->owningPlugin = $plugin;
	}

	public function execute(CommandSender $sender, string $commandLabel, array $args) : void{
		if(!$sender instanceof Player){
			$sender->sendMessage("Only players can use this command.");
			return;
		}

		switch($args[0] ?? ""){
			case "join":
				$this->joinService->joinWithFilter($sender, $args[1] ?? null);
				return;
			case "again":
				$this->joinService->join($sender, $this->joinService->getLastPreferences($sender));
				return;
			case "create":
				$this->createPrivateGame($sender);
				return;
			case "code":
				$this->joinService->join($sender, code: $args[1] ?? "");
				return;
			case "watch":
				$this->watch($sender, $args[1] ?? null);
				return;
			case "vote":
				$arena = $this->arenas->getArenaByPlayer($sender);
				if($arena instanceof SpleefArena){
					$arena->vote($sender, $args[1] ?? "");
				}
				return;
			case "leave":
				$this->arenas->getArenaByPlayer($sender)?->removePlayer($sender);
				return;
			default:
				throw new InvalidCommandSyntaxException();
		}
	}

	private function createPrivateGame(Player $player) : void{
		if($this->joinService->joinNewPrivateArena($player) === JoinResult::JOINED){
			$player->sendMessage("Your friends can join with /spleef code " . $this->arenas->getArenaByPlayer($player)?->getCode());
		}
	}

	private function watch(Player $player, ?string $targetName) : void{
		if($targetName === null){
			$player->sendMessage("Write who you want to watch: /spleef watch <player>");
			return;
		}

		$target = $player->getServer()->getPlayerByPrefix($targetName);
		$arena = $target === null ? null : $this->arenas->getArenaByPlayer($target);

		if($arena === null){
			$player->sendMessage("That player isn't in a game.");
		}else{
			$this->joinService->spectate($player, $arena);
		}
	}
}
