<?php

declare(strict_types=1);

namespace examples\TeamFight;

use pocketmine\item\Durable;
use pocketmine\item\VanillaItems;

/**
 * What players fight with, chosen in config.yml.
 */
enum Sword{

	case WOODEN;
	case STONE;
	case IRON;

	public function createItem() : Durable{
		return match($this){
			self::WOODEN => VanillaItems::WOODEN_SWORD(),
			self::STONE => VanillaItems::STONE_SWORD(),
			self::IRON => VanillaItems::IRON_SWORD()
		};
	}
}
