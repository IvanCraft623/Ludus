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

namespace IvanCraft623\Ludus\map;

use InvalidArgumentException;
use IvanCraft623\Ludus\world\SpawnPoint;
use PHPUnit\Framework\TestCase;

final class SpawnMapTest extends TestCase{

	public function testItReadsWhatItWrites() : void{
		$map = new SpawnMap("Snow", [new SpawnPoint(4.5, 21.0, 4.5), new SpawnPoint(11.5, 21.0, 11.5, 180.0)]);

		self::assertEquals($map, SpawnMap::fromArray($map->toArray()));
	}

	public function testItNeedsSpawns() : void{
		$this->expectException(InvalidArgumentException::class);
		SpawnMap::fromArray(["name" => "Snow", "spawns" => []]);
	}
}
