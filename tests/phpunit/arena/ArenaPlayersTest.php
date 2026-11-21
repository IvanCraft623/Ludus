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

use IvanCraft623\Ludus\testing\TestPlayer;
use PHPUnit\Framework\TestCase;
use pocketmine\player\Player;

final class ArenaPlayersTest extends TestCase{

	public function testPlayersDoNotSeeSpectators() : void{
		$players = new ArenaPlayers();
		$alice = new TestPlayer(10, "Alice");
		$bob = new TestPlayer(20, "Bob");
		$spec = new TestPlayer(30, "Spec");

		$players->addActivePlayer($alice);
		$players->addActivePlayer($bob);
		$players->addSpectator($spec);

		// Active players hide spectators; spectators see everyone.
		self::assertTrue($alice->isHiding($spec));
		self::assertTrue($bob->isHiding($spec));
		self::assertFalse($spec->isHiding($alice));
		self::assertFalse($spec->isHiding($bob));

		// Moving Bob to spectators hides Bob from Alice and reveals Spec to Bob.
		self::assertTrue($players->moveToSpectators($bob));
		self::assertTrue($players->isSpectator($bob));
		self::assertFalse($players->isActivePlayer($bob));
		self::assertTrue($alice->isHiding($bob));
		self::assertFalse($bob->isHiding($spec));
		self::assertFalse($spec->isHiding($bob));

		// Removing Spec restores visibility for Alice.
		self::assertTrue($players->detachPlayer($spec, static fn() => null));
		self::assertFalse($alice->isHiding($spec));

		// Clear restores visibility for remaining pairs.
		$players->detachAll(static fn() => null);
		self::assertFalse($alice->isHiding($bob));
		self::assertCount(0, $players);
	}

	public function testTracksPartyGroupsAndRemovesDepartedMembers() : void{
		$players = new ArenaPlayers();
		$p1 = new TestPlayer(1, "P1");
		$p2 = new TestPlayer(2, "P2");
		$solo = new TestPlayer(3, "Solo");

		$players->addActivePlayer($p1);
		$players->addActivePlayer($p2);
		$players->addActivePlayer($solo);
		$players->addGroup([$p1, $p2]);

		self::assertSame([[$p1, $p2], [$solo]], $players->getGroups());

		// Whoever dies stays in their group, but someone who only watches is in none.
		$players->moveToSpectators($p1);
		$players->moveToSpectators($solo);
		$players->addSpectator(new TestPlayer(4, "Watcher"));
		self::assertSame([[$p1, $p2], [$solo]], $players->getGroups());

		$players->detachPlayer($p1, static fn() => null);
		self::assertSame([[$p2], [$solo]], $players->getGroups());
	}

	public function testTellsWhoJoinsLeavesAndChangesRole() : void{
		$players = new ArenaPlayers();
		$alice = new TestPlayer(1, "Alice");
		/** @var list<string> $log */
		$log = [];

		foreach(["join" => $players->getJoinHooks(), "leave" => $players->getLeaveHooks(), "role" => $players->getSpectatorChangeHooks()] as $name => $hooks){
			$hooks->add(static function(Player $player, bool $spectator) use (&$log, $name) : void{
				$log[] = "$name:" . ($spectator ? "spectator" : "player");
			});
		}

		self::assertFalse($players->moveToSpectators($alice));
		self::assertFalse($players->detachPlayer($alice, static fn() => null));
		$players->addActivePlayer($alice);
		$players->addActivePlayer($alice);
		self::assertTrue($players->moveToSpectators($alice));
		$players->addActivePlayer($alice);
		self::assertTrue($players->detachPlayer($alice, static fn() => null));
		$players->addSpectator($alice);
		$players->detachAll(static fn() => null);

		self::assertSame(["join:player", "role:spectator", "role:player", "leave:player", "join:spectator", "leave:spectator"], $log);
		self::assertCount(0, $players);
	}

	public function testNobodySeesWhoeverIsRespawning() : void{
		$players = new ArenaPlayers();
		[$alice, $bob, $carol, $dave] = [new TestPlayer(1), new TestPlayer(2), new TestPlayer(3), new TestPlayer(4)];
		$players->addActivePlayer($alice);
		$players->addActivePlayer($bob);
		$players->addSpectator($carol);

		$players->setRespawning($alice, true);
		$players->addActivePlayer($dave); // someone who comes while they are respawning
		self::assertTrue($players->isActivePlayer($alice));
		self::assertTrue($players->isRespawning($alice));
		self::assertSame([true, true, true], [$bob->isHiding($alice), $carol->isHiding($alice), $dave->isHiding($alice)]);
		self::assertSame([false, true, false], [$alice->isHiding($bob), $alice->isHiding($carol), $alice->isHiding($dave)]);

		$players->setRespawning($alice, false);
		self::assertFalse($players->isRespawning($alice));
		self::assertSame([false, false, false], [$bob->isHiding($alice), $carol->isHiding($alice), $dave->isHiding($alice)]);
	}

	public function testWhoeverLeavesOrIsEliminatedIsNoLongerRespawning() : void{
		$players = new ArenaPlayers();
		[$alice, $bob, $carol] = [new TestPlayer(1), new TestPlayer(2), new TestPlayer(3)];
		$players->addActivePlayer($alice);
		$players->addActivePlayer($bob);
		$players->setRespawning($alice, true);
		$players->setRespawning($bob, true);
		$players->setRespawning($carol, true);
		self::assertFalse($players->isRespawning($carol), "they are not here");

		$players->detachPlayer($alice, static fn() => null);
		self::assertFalse($players->isRespawning($alice));
		self::assertSame([false, false], [$alice->isHiding($bob), $bob->isHiding($alice)]);

		$players->moveToSpectators($bob);
		self::assertFalse($players->isRespawning($bob));
	}
}
