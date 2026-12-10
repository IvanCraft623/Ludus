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
use IvanCraft623\Ludus\option\JoinPreferences;
use IvanCraft623\Ludus\option\TestMode;
use IvanCraft623\Ludus\testing\TestPlayer;
use PHPUnit\Framework\TestCase;
use pocketmine\player\Player;
use pocketmine\Server;
use function array_map;

final class RoleManagerTest extends TestCase{

	public function testWhoeverIsOutKeepsTheirRole() : void{
		$players = new ArenaPlayers();
		$roles = new RoleManager($players);
		$alice = new TestPlayer(1, "Alice");
		$bob = new TestPlayer(2, "Bob");
		$charlie = new TestPlayer(3, "Charlie");

		foreach([$alice, $bob, $charlie] as $player){
			$players->addActivePlayer($player);
		}

		// Any enum works as the role.
		$roles->setRole($alice, JoinResult::SEARCHING);
		$roles->setRole($alice, JoinResult::JOINED);
		$roles->setRole($bob, JoinResult::JOINED);
		$players->moveToSpectators($alice);

		self::assertSame(JoinResult::JOINED, $roles->getRole($alice));
		self::assertNull($roles->getRole($charlie));
		self::assertEqualsCanonicalizing([1, 2], array_map(static fn(Player $player) => $player->getId(), $roles->getPlayersWithRole(JoinResult::JOINED)));
		self::assertSame([$bob], $roles->getActivePlayersWithRole(JoinResult::JOINED));
		self::assertSame([], $roles->getPlayersWithRole(JoinResult::SEARCHING));
	}

	public function testWhoeverLeavesHasTheirRoleUntilTheyAreOut() : void{
		$players = new ArenaPlayers();
		$roles = new RoleManager($players);
		$alice = new TestPlayer(1, "Alice");
		$roleWhileLeaving = null;

		$players->addActivePlayer($alice);
		$roles->setRole($alice, JoinResult::JOINED);
		$players->getLeaveHooks()->add(static function(Player $player, bool $wasSpectator) use ($roles, &$roleWhileLeaving) : void{
			$roleWhileLeaving = $roles->getRole($player);
		});
		$players->detachPlayer($alice, static fn() => null);

		self::assertSame(JoinResult::JOINED, $roleWhileLeaving);
		self::assertSame([], $roles->getPlayersWithRole(JoinResult::JOINED));

		self::assertNull($roles->getRole($alice));
	}

	public function testWhoeverCanComeBackHasTheirRole() : void{
		$players = new ArenaPlayers();
		$heldPlaces = $players->getHeldPlaces();
		$roles = new RoleManager($players);
		$before = new TestPlayer(1);
		$after = new TestPlayer(1);

		$players->addActivePlayer($before);
		$roles->setRole($before, TestMode::DUOS);
		$heldPlaces->holdForReturn($before, 1);
		$players->detachPlayer($before, static fn() => null);
		self::assertSame(TestMode::DUOS, $roles->getRole($after));

		$players->addActivePlayer($after);
		$heldPlaces->setTakenPlace($after, [$after->getUniqueId()], new JoinPreferences()); // they came back through a search
		$heldPlaces->holdForReturn(new TestPlayer(2), 1); // something else changes
		self::assertSame(TestMode::DUOS, $roles->getRole($after));

		$heldPlaces->holdForReturn($after, 1);
		$players->detachPlayer($after, static fn() => null);
		for($tick = 0; $tick < Server::TARGET_TICKS_PER_SECOND; $tick++){
			$heldPlaces->tick();
		}
		self::assertNull($roles->getRole($after), "their place expired");
	}

	public function testClearTakesAlsoTheRoleOfWhoeverCanComeBack() : void{
		$players = new ArenaPlayers();
		$roles = new RoleManager($players);
		$alice = new TestPlayer(1);
		$bob = new TestPlayer(2);

		$players->addActivePlayer($alice);
		$players->addActivePlayer($bob);
		$roles->setRole($alice, TestMode::DUOS);
		$roles->setRole($bob, TestMode::DUOS);
		$players->getHeldPlaces()->holdForReturn($bob, 1);
		$players->detachPlayer($bob, static fn() => null);
		$roles->clear();

		self::assertNull($roles->getRole($alice));
		self::assertNull($roles->getRole($bob));

		$roles->setRole($alice, TestMode::SOLO);
		self::assertSame([$alice], $roles->getPlayersWithRole(TestMode::SOLO));
	}
}
