<?php

declare(strict_types=1);

namespace examples\SpleefFull;

use IvanCraft623\Ludus\editor\MapEditorManager;
use IvanCraft623\Ludus\editor\MapEditorRefusal;
use IvanCraft623\Ludus\lobby\ServerLobby;
use IvanCraft623\Ludus\map\MapManager;
use IvanCraft623\Ludus\map\SpawnMap;
use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\command\utils\InvalidCommandSyntaxException;
use pocketmine\player\Player;
use pocketmine\plugin\PluginOwned;
use pocketmine\plugin\PluginOwnedTrait;

final class SpleefEditorCommand extends Command implements PluginOwned{
	use PluginOwnedTrait;

	/**
	 * @param MapManager<SpawnMap> $maps
	 */
	public function __construct(
		Spleef $plugin,
		private readonly MapEditorManager $editors,
		private readonly MapManager $maps,
		private readonly ServerLobby $lobby
	){
		parent::__construct("spleefeditor", "Set up the maps of Spleef", "/spleefeditor <open|close> [world]");
		$this->setPermission(Spleef::PERMISSION_MANAGE);
		$this->owningPlugin = $plugin;
	}

	public function execute(CommandSender $sender, string $commandLabel, array $args) : void{
		if(!$sender instanceof Player){
			return;
		}

		switch($args[0] ?? ""){
			case "open":
				$this->openEditor($sender, $args[1] ?? throw new InvalidCommandSyntaxException());
				return;
			case "close":
				$this->editors->closeSession($sender);
				return;
			default:
				throw new InvalidCommandSyntaxException();
		}
	}

	private function openEditor(Player $player, string $worldName) : void{
		$worldManager = $player->getServer()->getWorldManager();
		$worldManager->loadWorld($worldName);
		$world = $worldManager->getWorldByName($worldName);
		if($world === null){
			$player->sendMessage("There is no world called $worldName.");
			return;
		}

		$refusal = $this->editors->openSession(new SpleefMapEditor($player, $world, $this->lobby, $this->maps));
		if($refusal !== null){
			$player->sendMessage(match($refusal){
				MapEditorRefusal::DEFAULT_WORLD => "$worldName is the default world of the server. Edit a copy of it.",
				MapEditorRefusal::ALREADY_EDITED => "Someone is already editing $worldName.",
				MapEditorRefusal::SPAWN_NOT_GENERATED => "The spawn of $worldName is in a place that was never generated.",
				MapEditorRefusal::TELEPORT_CANCELLED => "You can't go to $worldName now."
			});
		}
	}
}
