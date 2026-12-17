<?php

declare(strict_types=1);

namespace examples\Practice;

use IvanCraft623\Ludus\option\JoinOption;
use IvanCraft623\Ludus\player\PlayerEquipment;
use pocketmine\item\Item;
use pocketmine\item\VanillaItems;

/**
 * What both the player and the bot fight with.
 */
enum Kit : string implements JoinOption{

	public const TYPE_ID = "kit";

	case SWORD = "sword";
	case AXE = "axe";
	case FIST = "fist";

	public function getTypeId() : string{
		return self::TYPE_ID;
	}

	public function getName() : string{
		return $this->value;
	}

	public function createEquipment() : PlayerEquipment{
		$equipment = (new PlayerEquipment())->setItem(0, $this->getWeapon());
		if($this === self::FIST){
			return $equipment;
		}

		return $equipment->setArmor(VanillaItems::IRON_HELMET(), VanillaItems::IRON_CHESTPLATE(), VanillaItems::IRON_LEGGINGS(), VanillaItems::IRON_BOOTS());
	}

	private function getWeapon() : Item{
		return match($this){
			self::SWORD => VanillaItems::DIAMOND_SWORD(),
			self::AXE => VanillaItems::DIAMOND_AXE(),
			self::FIST => VanillaItems::AIR()
		};
	}
}
