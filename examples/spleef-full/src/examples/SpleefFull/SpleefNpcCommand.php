<?php

declare(strict_types=1);

namespace examples\SpleefFull;

use IvanCraft623\Ludus\join\entity\JoinEntitySettings;
use IvanCraft623\Ludus\join\entity\JoinNpc;
use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\plugin\PluginOwned;
use pocketmine\plugin\PluginOwnedTrait;

final class SpleefNpcCommand extends Command implements PluginOwned{
	use PluginOwnedTrait;

	public function __construct(
		Spleef $plugin,
		private readonly JoinEntitySettings $npcSettings
	){
		parent::__construct("spleefnpc", "Place an NPC that takes players to Spleef");
		$this->setPermission(Spleef::PERMISSION_MANAGE);
		$this->owningPlugin = $plugin;
	}

	public function execute(CommandSender $sender, string $commandLabel, array $args) : void{
		if(!$sender instanceof Player){
			return;
		}

		$npc = new JoinNpc($sender->getLocation(), $sender->getSkin(), $this->npcSettings);
		$npc->setFilter($args[0] ?? null);
		$npc->spawnToAll();
	}
}
