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

final class CountdownTest extends TestCase{

	public function testStartTickAndFinish() : void{
		$countdown = new Countdown();
		self::assertFalse($countdown->tick());
		self::assertFalse($countdown->isFinished());

		$countdown->start(2);
		self::assertFalse(self::tick($countdown, 19));
		self::assertSame(2, $countdown->getRemainingSeconds());
		self::assertFalse($countdown->isOnWholeSecond());

		self::assertFalse($countdown->tick());
		self::assertSame(1, $countdown->getRemainingSeconds());
		self::assertTrue($countdown->isOnWholeSecond());

		self::assertTrue(self::tick($countdown, 25));
		self::assertTrue($countdown->isFinished());
		self::assertSame(0, $countdown->getRemainingTicks());
		self::assertFalse($countdown->tick(), "it only finishes once");
		self::assertFalse($countdown->reset()->isFinished());
	}

	public function testPausingHoldsTheRemainingTime() : void{
		$countdown = (new Countdown())->start(10)->setPaused();
		self::assertTrue($countdown->isPaused());
		self::assertFalse(self::tick($countdown, 1000));
		self::assertSame(10, $countdown->getRemainingSeconds());

		$countdown->start(5);
		self::assertFalse(self::tick($countdown, 1000));

		$countdown->setPaused(false);
		self::assertTrue(self::tick($countdown, 100));
		self::assertFalse($countdown->setPaused()->reset()->isPaused());
	}

	/**
	 * @return bool whether it finished in any of them
	 */
	private static function tick(Countdown $countdown, int $ticks) : bool{
		$finished = false;
		for($tick = 0; $tick < $ticks; $tick++){
			$finished = $countdown->tick() || $finished;
		}

		return $finished;
	}
}
