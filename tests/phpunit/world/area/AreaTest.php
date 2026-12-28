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

namespace IvanCraft623\Ludus\world\area;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use pocketmine\math\Vector3;

final class AreaTest extends TestCase{

	public function testCuboidFromBlocksIncludesBothCorners() : void{
		$area = CuboidArea::fromBlocks(new Vector3(10, 64, 10), new Vector3(0, 64, 0));

		self::assertTrue($area->containsBlock(new Vector3(0, 64, 0)));
		self::assertTrue($area->containsBlock(new Vector3(10, 64, 10)));
		self::assertTrue($area->contains(new Vector3(10.9, 64.9, 10.9)));

		self::assertFalse($area->containsBlock(new Vector3(-1, 64, 0)));
		self::assertFalse($area->containsBlock(new Vector3(11, 64, 10)));
		self::assertFalse($area->containsBlock(new Vector3(5, 65, 5)));
		self::assertFalse($area->contains(new Vector3(11.0, 64.5, 5.0)));
	}

	public function testCylinderChecksRadiusAndVerticalBounds() : void{
		$area = new CylinderArea(new Vector3(12, 0, 12), 5.0, 64.0, 70.0);

		self::assertTrue($area->contains(new Vector3(12, 64.0, 17.0)));
		self::assertTrue($area->contains(new Vector3(15.0, 69.9, 16.0))); // 3-4-5 triangle
		self::assertFalse($area->contains(new Vector3(16.0, 65.0, 16.0))); // sqrt(32) > 5
		self::assertFalse($area->contains(new Vector3(12, 63.9, 12)));
		self::assertFalse($area->contains(new Vector3(12, 70.0, 12)));

		self::assertTrue($area->containsBlock(new Vector3(16, 64, 12))); // center at 16.5 => dx = 4.5
		self::assertFalse($area->containsBlock(new Vector3(17, 64, 12))); // center at 17.5 => dx = 5.5
	}

	public function testSphereChecks3DDistance() : void{
		$area = new SphereArea(new Vector3(0, 10, 0), 3.0);

		self::assertTrue($area->contains(new Vector3(0, 13.0, 0)));
		self::assertTrue($area->contains(new Vector3(2.0, 12.0, 1.0))); // 4 + 4 + 1 = 9
		self::assertFalse($area->contains(new Vector3(2.0, 12.0, 2.0))); // 4 + 4 + 4 = 12
	}

	public function testCompositeAreaSupportsPositiveAndNegativeRegions() : void{
		$platform = CuboidArea::fromBlocks(new Vector3(0, 64, 0), new Vector3(10, 70, 10));
		$bridge = CuboidArea::fromBlocks(new Vector3(11, 64, 4), new Vector3(15, 66, 6));
		$pillar = CuboidArea::fromBlocks(new Vector3(4, 64, 4), new Vector3(6, 70, 6));
		$area = (new CompositeArea())
			->include($platform, $bridge)
			->exclude($pillar);

		self::assertTrue($area->containsBlock(new Vector3(0, 64, 0)));
		self::assertTrue($area->containsBlock(new Vector3(13, 65, 5)));
		self::assertFalse($area->containsBlock(new Vector3(5, 66, 5)), "excluded pillar");
		self::assertFalse($area->containsBlock(new Vector3(13, 67, 5)), "above bridge");
	}

	public function testRejectsInvalidDimensions() : void{
		foreach([
			static fn() => new CylinderArea(new Vector3(0, 0, 0), 0.0, 0.0, 10.0),
			static fn() => new CylinderArea(new Vector3(0, 0, 0), 5.0, 10.0, 10.0),
			static fn() => new SphereArea(new Vector3(0, 0, 0), -1.0)
		] as $create){
			try{
				$create();
				self::fail("Invalid dimensions must throw");
			}catch(InvalidArgumentException){
				$this->addToAssertionCount(1);
			}
		}
	}
}
