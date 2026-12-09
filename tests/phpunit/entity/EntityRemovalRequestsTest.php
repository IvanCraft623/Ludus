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

namespace IvanCraft623\Ludus\entity;

use IvanCraft623\Ludus\testing\TestPlayer;
use PHPUnit\Framework\TestCase;
use pocketmine\entity\Location;
use pocketmine\player\Player;
use pocketmine\Server;
use pocketmine\world\World;

final class EntityRemovalRequestsTest extends TestCase{

	public function testOnlyTheNextTapRemovesAnEntity() : void{
		$now = 100.0;
		$told = [];
		$requests = new EntityRemovalRequests(static function(Player $player) use (&$told) : void{
			$told[] = $player->getName();
		}, static function() use (&$now) : float{
			return $now;
		});
		$alice = new TestPlayer(1, "Alice");
		$world = $this->createStub(World::class);
		$world->method("isLoaded")->willReturn(true);
		$world->method("getServer")->willReturn($this->createStub(Server::class));
		$entity = new FloatingTextEntity(new Location(0, 0, 0, $world, 0, 0));

		self::assertFalse($requests->handleTap($alice, $entity));
		$requests->addRequest($alice);
		self::assertFalse($requests->handleTap(new TestPlayer(2, "Bob"), $entity));
		self::assertFalse($entity->isFlaggedForDespawn());
		self::assertTrue($requests->handleTap($alice, $entity));
		self::assertTrue($entity->isFlaggedForDespawn());
		self::assertFalse($requests->handleTap($alice, $entity));

		$requests->addRequest($alice);
		$now += 15.1;
		self::assertFalse($requests->handleTap($alice, $entity), "it was too long ago");
		self::assertSame(["Alice"], $told);
	}
}
