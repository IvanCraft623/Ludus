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

namespace IvanCraft623\Ludus\lobby;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use pocketmine\math\Vector3;

final class WaitingLobbyDataTest extends TestCase{

	public function testParsesNamedLeaderboards() : void{
		$data = WaitingLobbyData::fromArray([
			"name" => "WaitingLobby",
			"spawns" => [
				["x" => 1, "y" => 2, "z" => 3]
			],
			"leaderboards" => [
				"wins:all-time" => ["x" => 58, "y" => 9, "z" => 65],
				"wins:weekly" => ["x" => 59, "y" => 9, "z" => 58]
			]
		]);

		self::assertNull($data->leaderboardPosition);
		self::assertEquals([
			"wins:all-time" => new Vector3(58, 9, 65),
			"wins:weekly" => new Vector3(59, 9, 58)
		], $data->leaderboards);
	}

	public function testRejectsInvalidNamedLeaderboardEntry() : void{
		$this->expectException(InvalidArgumentException::class);

		WaitingLobbyData::fromArray([
			"name" => "WaitingLobby",
			"spawns" => [
				["x" => 1, "y" => 2, "z" => 3]
			],
			"leaderboards" => [
				["x" => 58, "y" => 9, "z" => 65]
			]
		]);
	}
}
