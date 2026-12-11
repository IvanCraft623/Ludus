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

namespace IvanCraft623\Ludus\gameplay;

use PHPUnit\Framework\TestCase;
use pocketmine\math\Vector3;

final class PlacedBlockTrackerTest extends TestCase{

	public function testRemembersWhereBlocksWerePlaced() : void{
		$blocks = new PlacedBlockTracker();
		$blocks->addBlock(-5, 300, 7);
		$blocks->addBlock(-5, 300, 7);
		$blocks->addBlock(1, -64, 2);

		self::assertSame(2, $blocks->getCount());
		self::assertEquals([new Vector3(-5, 300, 7), new Vector3(1, -64, 2)], $blocks->getPositions());

		$blocks->removeBlock(1, -64, 2);
		self::assertFalse($blocks->isPlaced(1, -64, 2));
		self::assertTrue($blocks->isPlaced(-5, 300, 7));

		$blocks->clear();
		self::assertSame(0, $blocks->getCount());
	}
}
