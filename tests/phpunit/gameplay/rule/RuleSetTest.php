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

namespace IvanCraft623\Ludus\gameplay\rule;

use InvalidArgumentException;
use IvanCraft623\Ludus\option\TestMode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RuleSetTest extends TestCase{

	public function testReadsAConfig() : void{
		$rules = new TestRules();

		$rules->readValues(["friendly-fire" => true, "mode" => "Duos", "something-else" => 5]);
		self::assertTrue($rules->friendlyFire->getValue());
		self::assertSame(300, $rules->timeLimit->getValue());
		self::assertSame(TestMode::DUOS, $rules->mode->getValue());
	}

	/**
	 * @return array<string, array{array<string, mixed>}>
	 */
	public static function getInvalidConfigs() : array{
		return [
			"text for on or off" => [["friendly-fire" => "yes"]],
			"text for a number" => [["time-limit" => "300"]],
			"a number over the limit" => [["time-limit" => 601]],
			"an unknown choice" => [["mode" => "chaos"]],
			"a number for a choice" => [["mode" => 1]],
			"nothing written" => [["time-limit" => null]]
		];
	}

	/**
	 * @param array<string, mixed> $rawValues
	 */
	#[DataProvider("getInvalidConfigs")]
	public function testRejectsInvalidConfigs(array $rawValues) : void{
		$this->expectException(InvalidArgumentException::class);
		(new TestRules())->readValues($rawValues);
	}

	public function testAWrongConfigChangesNothing() : void{
		$rules = new TestRules();

		try{
			$rules->readValues(["friendly-fire" => true, "mode" => "chaos"]);
			self::fail("There is no such mode");
		}catch(InvalidArgumentException){
			self::assertFalse($rules->friendlyFire->getValue());
		}
	}
}
