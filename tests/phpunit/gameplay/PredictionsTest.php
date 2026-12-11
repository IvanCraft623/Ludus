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

use IvanCraft623\Ludus\arena\ArenaPlayers;
use IvanCraft623\Ludus\join\JoinResult;
use IvanCraft623\Ludus\testing\TestPlayer;
use PHPUnit\Framework\TestCase;

final class PredictionsTest extends TestCase{

	public function testKeepsTheLastPredictionOfWhoeverWatches() : void{
		$players = new ArenaPlayers();
		$predictions = new Predictions($players, static fn() => true);
		$alice = new TestPlayer(1, "Alice");
		$bob = new TestPlayer(2, "Bob");
		$charlie = new TestPlayer(3, "Charlie");

		$players->addActivePlayer($charlie);
		$players->addSpectator($alice);
		$players->addSpectator($bob);

		// Any enum works as the outcome.
		self::assertTrue($predictions->setPrediction($alice, JoinResult::SEARCHING));
		self::assertTrue($predictions->setPrediction($alice, JoinResult::JOINED));
		self::assertTrue($predictions->setPrediction($bob, JoinResult::JOINED));
		self::assertFalse($predictions->setPrediction($charlie, JoinResult::JOINED));

		self::assertSame(JoinResult::JOINED, $predictions->getPrediction($alice));
		self::assertNull($predictions->getPrediction($charlie));
		self::assertSame([$alice, $bob], $predictions->getPredictors(JoinResult::JOINED));

		$players->detachPlayer($alice, static fn() => null);
		self::assertNull($predictions->getPrediction($alice));
		self::assertSame([$bob], $predictions->getPredictors(JoinResult::JOINED));
	}

	public function testPredictionsMadeInTimeStayWhenTheyClose() : void{
		$players = new ArenaPlayers();
		$isOpen = true;
		$predictions = new Predictions($players, static function() use (&$isOpen) : bool{
			return $isOpen;
		});
		$alice = new TestPlayer(1, "Alice");

		$players->addSpectator($alice);
		$predictions->setPrediction($alice, JoinResult::JOINED);
		$isOpen = false;

		self::assertFalse($predictions->setPrediction($alice, JoinResult::SEARCHING));
		self::assertSame(JoinResult::JOINED, $predictions->getPrediction($alice));
	}
}
