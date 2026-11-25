<?php

/*
 *  _               _
 * | |             | |
 * | |    _   _  __| |_   _ ___
 * | |   | | | |/ _` | | | / __|
 * | |___| |_| | (_| | |_| \__ \
 * |______\__,_|\__,_|\__,_|___/
 *
 * A composable PocketMine-MP virion for building minigames.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * @author IvanCraft623
 */

declare(strict_types=1);

namespace IvanCraft623\Ludus\player;

use IvanCraft623\Ludus\testing\TestPlayer;
use PHPUnit\Framework\TestCase;
use pocketmine\entity\effect\EffectInstance;
use pocketmine\entity\effect\VanillaEffects;
use pocketmine\item\VanillaItems;

final class PlayerResetTraitTest extends TestCase{
	use PlayerResetTrait;

	public function testNothingComesBackAfterwards() : void{
		$player = new TestPlayer(1);
		$player->getInventory()->setItem(0, VanillaItems::STICK());
		$player->getCraftingGrid()->setItem(0, VanillaItems::DIAMOND()->setCount(5));
		$player->getCursorInventory()->setItem(0, VanillaItems::GOLD_INGOT());

		$this->resetPlayer($player);
		$player->removeCurrentWindow(); // as any teleport does

		self::assertSame([], $player->getInventory()->getContents());
		self::assertSame([], $player->getCraftingGrid()->getContents());
	}

	public function testWhatTheyWearAndTheirEffectsAreTakenAway() : void{
		$player = new TestPlayer(1);
		$player->getArmorInventory()->setHelmet(VanillaItems::IRON_HELMET());
		$player->getOffHandInventory()->setItem(0, VanillaItems::TOTEM());
		$player->getEffects()->add(new EffectInstance(VanillaEffects::SPEED(), 200));

		$this->resetPlayer($player);

		self::assertSame([], $player->getArmorInventory()->getContents());
		self::assertSame([], $player->getOffHandInventory()->getContents());
		self::assertSame([], $player->getEffects()->all());
	}

	public function testExtraHeartsAreTakenAway() : void{
		$player = new TestPlayer(1);
		$player->getEffects()->add(new EffectInstance(VanillaEffects::HEALTH_BOOST(), 200, 1));
		self::assertSame(28, $player->getMaxHealth());

		$this->resetPlayer($player);

		self::assertSame([20, 20.0], [$player->getMaxHealth(), $player->getHealth()]);
	}
}
