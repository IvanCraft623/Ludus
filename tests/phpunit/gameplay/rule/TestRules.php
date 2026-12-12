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

use IvanCraft623\Ludus\option\TestMode;

final class TestRules extends RuleSet{

	public readonly BoolRule $friendlyFire;
	public readonly IntRule $timeLimit;
	/** @var EnumRule<TestMode> */
	public readonly EnumRule $mode;

	public function __construct(){
		$this->friendlyFire = $this->registerRule(new BoolRule("friendly-fire", false));
		$this->timeLimit = $this->registerRule(new IntRule("time-limit", 300, 60, 600, 30));
		$this->mode = $this->registerRule(new EnumRule("mode", TestMode::class, TestMode::SOLO));
	}
}
