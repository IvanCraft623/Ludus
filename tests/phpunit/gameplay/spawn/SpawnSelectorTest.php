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

namespace IvanCraft623\Ludus\gameplay\spawn;

use IvanCraft623\Ludus\testing\TestPlayer;
use IvanCraft623\Ludus\world\SpawnPoint;
use PHPUnit\Framework\TestCase;
use pocketmine\player\Player;
use pocketmine\world\World;

final class SpawnSelectorTest extends TestCase{

	public function testShuffledUsesEverySpawnBeforeRepeatingOne() : void{
		$selector = new ShuffledSpawnSelector($this->createWorld(), $this->createSpawns(1, 2, 3));

		self::assertEqualsCanonicalizing([1.0, 2.0, 3.0], $this->selectX($selector, 3));
		self::assertEqualsCanonicalizing([1.0, 2.0, 3.0], $this->selectX($selector, 3));
	}

	public function testEachGroupHasItsOwnSpawns() : void{
		$world = $this->createWorld();
		$even = new OrderedSpawnSelector($world, $this->createSpawns(0, 2));
		$odd = new OrderedSpawnSelector($world, $this->createSpawns(1, 3));

		self::assertSame([0.0, 1.0, 2.0, 3.0], $this->selectX(new GroupSpawnSelector(static fn(Player $player) : SpawnSelector => $player->getId() % 2 === 0 ? $even : $odd), 4));
	}

	/**
	 * @return list<float>
	 */
	private function selectX(SpawnSelector $selector, int $count) : array{
		$selected = [];
		for($i = 0; $i < $count; $i++){
			$selected[] = $selector->selectSpawn(new TestPlayer($i))->x;
		}

		return $selected;
	}

	/**
	 * @return non-empty-list<SpawnPoint>
	 */
	private function createSpawns(int $firstX, int ...$otherX) : array{
		$spawns = [new SpawnPoint($firstX, 64, 0)];
		foreach($otherX as $x){
			$spawns[] = new SpawnPoint($x, 64, 0);
		}

		return $spawns;
	}

	private function createWorld() : World{
		$world = $this->createStub(World::class);
		$world->method("isLoaded")->willReturn(true);

		return $world;
	}
}
