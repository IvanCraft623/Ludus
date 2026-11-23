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

namespace IvanCraft623\Ludus\arena\phase;

use IvanCraft623\Ludus\arena\Arena;

/**
 * @extends WaitingPhase<Arena>
 */
final class TestWaitingPhase extends WaitingPhase{

	/** @var list<string> */
	public array $log = [];

	public function getMinPlayers() : int{
		return 2;
	}

	public function getCountdownSeconds() : int{
		return 5;
	}

	public function getFullCountdownSeconds() : int{
		return 2;
	}

	protected function createNextPhase() : ArenaPhase{
		return new TestPhase("ingame");
	}

	protected function onWaitingSecond() : void{
		$this->log[] = "waiting";
	}

	protected function onCountdownSecond(int $remainingSeconds) : void{
		$this->log[] = "countdown:$remainingSeconds";
	}

	protected function onPausedSecond() : void{
		$this->log[] = "paused";
	}

	protected function onCountdownShorten() : void{
		$this->log[] = "shorten";
	}

	protected function onCountdownCancel() : void{
		$this->log[] = "cancel";
	}
}
