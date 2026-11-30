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

namespace IvanCraft623\Ludus\option;

use IvanCraft623\Ludus\map\TestMap;
use PHPUnit\Framework\TestCase;

final class JoinPreferencesTest extends TestCase{

	public function testRequiredOptions() : void{
		$snowDuos = (new JoinProperties())->setOption(new TestMap("Snow"))->setOption(TestMode::DUOS);

		self::assertTrue((new JoinPreferences())->isMetBy($snowDuos));
		self::assertTrue((new JoinPreferences())->withRequired(TestMode::SOLO, TestMode::DUOS)->isMetBy($snowDuos));
		self::assertTrue((new JoinPreferences())->withRequired(new TestMap("SNOW"))->withRequired(TestMode::DUOS)->isMetBy($snowDuos));
		self::assertFalse((new JoinPreferences())->withRequired(new TestMap("Snow"))->withRequired(TestMode::SOLO)->isMetBy($snowDuos));
	}

	public function testAnUndeclaredOptionIsNotMet() : void{
		$snow = (new JoinProperties())->setOption(new TestMap("Snow"));
		$required = (new JoinPreferences())->withRequired(TestMode::DUOS);
		$preferred = (new JoinPreferences())->withPreferred(TestMode::DUOS);

		self::assertSame([TestMode::DUOS->getTypeId()], $required->getMissingTypeIds($snow));
		self::assertTrue($preferred->isMetBy($snow));
		self::assertSame(0, $preferred->countPreferredMet($snow));
	}
}
