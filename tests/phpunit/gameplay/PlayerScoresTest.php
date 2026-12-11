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

use IvanCraft623\Ludus\testing\TestPlayer;
use PHPUnit\Framework\TestCase;
use pocketmine\player\Player;
use function array_keys;
use function array_map;

final class PlayerScoresTest extends TestCase{

	public function testScoresAddUpUntilThePlayerLeaves() : void{
		$scores = new PlayerScores();
		$alice = new TestPlayer(1);
		$bob = new TestPlayer(2);
		$charlie = new TestPlayer(3);

		$scores->setScore($alice, 0);
		$scores->addScore($bob, 3)->addScore($bob, 4);
		$scores->addScore($charlie);

		self::assertSame([2 => 7, 3 => 1, 1 => 0], $scores->getOrderedScores());

		$scores->removePlayer($bob);
		self::assertSame(0, $scores->getScore($bob));
		self::assertSame([3 => 1, 1 => 0], $scores->getOrderedScores());
	}

	public function testPlayersWithTheSameScoreShareAPlace() : void{
		$scores = new PlayerScores();
		$players = [];

		foreach([1 => 5, 2 => 9, 3 => 2, 4 => 9, 5 => 0] as $id => $score){
			$players[$id] = new TestPlayer($id);
			$scores->setScore($players[$id], $score);
		}
		$players[6] = new TestPlayer(6); // without a score

		self::assertSame([1 => [2, 4], 2 => [1], 3 => [3]], $this->getIds($scores->getPlaces($players, 3)));
		self::assertCount(4, $scores->getPlaces($players, 10));

		unset($players[2], $players[4]);
		self::assertSame([1 => [1]], $this->getIds($scores->getPlaces($players, 1)), "only those given are compared");
		self::assertSame([], (new PlayerScores())->getPlaces($players, 3));
	}

	/**
	 * @param array<int, non-empty-array<int, Player>> $places
	 *
	 * @return array<int, non-empty-list<int>>
	 */
	private function getIds(array $places) : array{
		return array_map(array_keys(...), $places);
	}
}
