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

namespace IvanCraft623\Ludus\arena;

use PHPUnit\Framework\TestCase;
use function str_contains;
use function strlen;

final class ArenaCodeTest extends TestCase{

	public function testAvoidsAmbiguousCharactersAndRetriesCollisions() : void{
		$calls = 0;
		$code = ArenaCode::generate(
			static function(string $candidate) use (&$calls) : bool{
				$calls++;
				return $calls === 1;
			},
			5
		);
		self::assertSame(2, $calls);
		self::assertSame(5, strlen($code));
		foreach(["0", "O", "1", "I", "L"] as $ambiguous){
			self::assertFalse(str_contains($code, $ambiguous));
		}
		self::assertSame("ABCDE", ArenaCode::normalize("  abcde "));
	}
}
