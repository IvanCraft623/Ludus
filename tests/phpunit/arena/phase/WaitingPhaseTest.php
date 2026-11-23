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

use IvanCraft623\Ludus\arena\TestArena;
use IvanCraft623\Ludus\testing\TestPlayer;
use PHPUnit\Framework\TestCase;
use pocketmine\Server;

final class WaitingPhaseTest extends TestCase{

	private TestArena $arena;
	private TestWaitingPhase $phase;
	private TestPlayer $alice;
	private TestPlayer $bob;

	private int $elapsedTicks = 0;

	protected function setUp() : void{
		$this->arena = new TestArena(null, new TestPhase("unused"), 3);
		$this->phase = new TestWaitingPhase($this->arena);
		$this->alice = new TestPlayer(1, "Alice");
		$this->bob = new TestPlayer(2, "Bob");
		$this->arena->addPlayer($this->alice);
	}

	/**
	 * @return array{list<string>, ?ArenaPhase} what was called, and the next phase
	 */
	private function tickSeconds(int $seconds) : array{
		$this->phase->log = [];
		$next = null;

		for($tick = 0; $tick < $seconds * Server::TARGET_TICKS_PER_SECOND && $next === null; $tick++){
			$next = $this->phase->tick($this->elapsedTicks++);
		}

		return [$this->phase->log, $next];
	}

	public function testItCountsDownOnceThereAreEnoughPlayers() : void{
		self::assertSame([["waiting", "waiting"], null], $this->tickSeconds(2));
		self::assertFalse($this->phase->isCountingDown());

		$this->arena->addPlayer($this->bob);
		[$log, $next] = $this->tickSeconds(6);

		self::assertSame(["countdown:5", "countdown:4", "countdown:3", "countdown:2", "countdown:1"], $log);
		self::assertSame("ingame", $next?->getName());
	}

	public function testItWaitsAgainWhenSomeoneLeaves() : void{
		$this->arena->addPlayer($this->bob);
		$this->tickSeconds(2);
		$this->phase->getCountdown()->setPaused();
		$this->arena->removePlayer($this->bob);

		self::assertSame([["cancel", "waiting"], null], $this->tickSeconds(2));

		$this->arena->addPlayer($this->bob);
		self::assertSame([["countdown:5"], null], $this->tickSeconds(1));
	}

	public function testAForcedStartResumesTheCountdown() : void{
		self::assertFalse($this->phase->forceStart(1));

		$this->arena->addPlayer($this->bob);
		$this->tickSeconds(1);
		$this->phase->getCountdown()->setPaused();
		self::assertSame([["paused", "paused"], null], $this->tickSeconds(2));

		self::assertTrue($this->phase->forceStart(1));
		self::assertSame("ingame", $this->tickSeconds(2)[1]?->getName());

		$this->arena->removePlayer($this->bob);
		self::assertFalse($this->phase->forceStart(1));
	}
}
