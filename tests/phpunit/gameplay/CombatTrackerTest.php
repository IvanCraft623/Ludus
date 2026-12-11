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
use IvanCraft623\Ludus\testing\TestPlayer;
use PHPUnit\Framework\TestCase;
use pocketmine\player\Player;

final class CombatTrackerTest extends TestCase{

	public function testCreditsTheLastAttackerForAWhile() : void{
		$now = 100.0;
		$players = new ArenaPlayers();
		$tracker = new CombatTracker($players, 10.0, static function() use (&$now) : float{
			return $now;
		});
		$alice = new TestPlayer(1, "Alice");
		$bob = new TestPlayer(2, "Bob");
		$carol = new TestPlayer(3, "Carol");
		foreach([$alice, $bob, $carol] as $player){
			$players->addActivePlayer($player);
		}

		self::assertNull($tracker->getAttacker($alice));

		$tracker->recordHit($alice, $bob);
		$tracker->recordHit($alice, $carol);
		$tracker->recordHit($alice, $alice);
		self::assertSame($carol, $tracker->getAttacker($alice));

		$now = 110.0;
		self::assertSame($carol, $tracker->getAttacker($alice));
		$now = 110.1;
		self::assertNull($tracker->getAttacker($alice));

		$tracker->recordHit($alice, $bob);
		$attackerWhileLeaving = null;
		$players->getLeaveHooks()->add(static function(Player $player, bool $wasSpectator) use ($tracker, &$attackerWhileLeaving) : void{
			$attackerWhileLeaving = $tracker->getAttacker($player);
		});
		$players->detachPlayer($alice, static fn() => null);
		self::assertSame($bob, $attackerWhileLeaving, "leaving during a fight still counts");
		self::assertNull($tracker->getAttacker($alice), "it is forgotten once they are out");

		$tracker->recordHit($carol, $bob);
		$players->detachPlayer($bob, static fn() => null);
		self::assertNull($tracker->getAttacker($carol), "the attacker has to be playing");
	}
}
