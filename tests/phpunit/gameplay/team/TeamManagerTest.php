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

namespace IvanCraft623\Ludus\gameplay\team;

use IvanCraft623\Ludus\arena\ArenaPlayers;
use IvanCraft623\Ludus\testing\TestPlayer;
use PHPUnit\Framework\TestCase;
use pocketmine\player\Player;
use function array_map;
use function range;

final class TeamManagerTest extends TestCase{

	public function testAssignGroupsKeepsPartiesTogether() : void{
		$red = new Team("red", 3, "Red", "§c");
		$blue = new Team("blue", 3, "Blue", "§9");
		$players = new ArenaPlayers();
		$manager = new TeamManager($players, [$red, $blue]);
		[$p1, $p2, $p3, $p4, $p5] = $this->createPlayers(1, 5, $players);

		// Party of 3 and party of 2 should stay intact on separate teams.
		$overflow = $manager->assignGroups([
			[$p4, $p5],
			[$p1, $p2, $p3],
		]);

		self::assertSame([], $overflow);
		self::assertSame($manager->getTeamByPlayer($p1), $manager->getTeamByPlayer($p2));
		self::assertSame($manager->getTeamByPlayer($p2), $manager->getTeamByPlayer($p3));
		self::assertSame($manager->getTeamByPlayer($p4), $manager->getTeamByPlayer($p5));
		self::assertNotSame($manager->getTeamByPlayer($p1), $manager->getTeamByPlayer($p4));

		$manager->removeFromTeam($p1);
		self::assertNull($manager->getTeamByPlayer($p1));
		self::assertNotSame($manager->getTeamByPlayer($p1), $manager->getTeamByPlayer($p2));
	}

	public function testAssignGroupsReturnsOverflowWhenAllTeamsFull() : void{
		$red = new Team("red", 1, "Red", "§c");
		$players = new ArenaPlayers();
		$manager = new TeamManager($players, [$red]);
		[$p1, $p2] = $this->createPlayers(1, 2, $players);

		$overflow = $manager->assignGroups([[$p1, $p2]]);
		self::assertSame([$p2], $overflow);
		self::assertSame($red, $manager->getTeamByPlayer($p1));
		self::assertNull($manager->getTeamByPlayer($p2));
	}

	public function testWhoeverLeavesTheArenaLeavesTheirTeam() : void{
		$players = new ArenaPlayers();
		$red = new Team("red", 1, "Red", "§c");
		$manager = new TeamManager($players, [$red]);
		$alice = new TestPlayer(1, "Alice");

		$players->addActivePlayer($alice);
		$manager->setTeam($alice, $red);

		$players->moveToSpectators($alice);
		self::assertSame($red, $manager->getTeamByPlayer($alice));

		$players->detachPlayer($alice, static fn() => null);
		self::assertNull($manager->getTeamByPlayer($alice));
		self::assertFalse($manager->setTeam($alice, $red), "their menu was still open");
		self::assertSame([$alice], $manager->assignGroups([[$alice]]));
		self::assertSame(1, $manager->getRemainingSlots($red));
	}

	/**
	 * @return non-empty-list<TestPlayer>
	 */
	private function createPlayers(int $firstId, int $count, ArenaPlayers $players) : array{
		return array_map(static function(int $id) use ($players) : TestPlayer{
			$player = new TestPlayer($id);
			$players->addActivePlayer($player);

			return $player;
		}, range($firstId, $firstId + $count - 1));
	}

	/**
	 * @return non-empty-list<Team>
	 */
	private function createTeams(int $count, int $maxPlayers) : array{
		return array_map(static fn(int $index) : Team => new Team("team$index", $maxPlayers, "Team $index", "§c"), range(1, $count));
	}

	public function testTeammates() : void{
		[$first, $second] = $this->createTeams(2, 4);
		$players = new ArenaPlayers();
		$manager = new TeamManager($players, [$first, $second]);
		[$alice, $bob, $charlie, $dave] = $this->createPlayers(1, 4, $players);
		$manager->setTeam($alice, $first);
		$manager->setTeam($bob, $first);
		$manager->setTeam($charlie, $second);

		self::assertTrue($manager->areTeammates($alice, $bob));
		self::assertFalse($manager->areTeammates($alice, $charlie));
		self::assertFalse($manager->areTeammates($dave, new TestPlayer(5)), "they have no team");

		$players->addSpectator($bob);
		self::assertSame([$alice], $manager->getActiveMembers($first));
	}

	public function testWhoeverComesBackHasTheirTeam() : void{
		$players = new ArenaPlayers();
		$red = new Team("red", 1, "Red", "");
		$blue = new Team("blue", 1, "Blue", "");
		$teams = new TeamManager($players, [$red, $blue]);
		$alice = new TestPlayer(1);
		$bob = new TestPlayer(2);
		$players->addActivePlayer($alice);
		$teams->setTeam($alice, $red);
		$wasAlive = false;
		$players->getLeaveHooks()->add(static function(Player $player) use ($players, $teams, $red, &$wasAlive) : void{
			$players->getHeldPlaces()->holdForReturn($player, 1);
			$wasAlive = $teams->isAlive($red);
		});

		$players->detachPlayer($alice, static fn() => null);
		self::assertTrue($wasAlive, "a phase can ask while they leave");
		self::assertSame([], $red->getMembers());
		self::assertTrue($teams->isAlive($red));
		self::assertFalse($teams->isAlive($blue));
		$players->addActivePlayer($bob);
		self::assertSame(0, $teams->getRemainingSlots($red));
		self::assertFalse($teams->setTeam($bob, $red), "that place is taken");

		$returned = new TestPlayer(1);
		self::assertSame($red, $teams->getTeamByPlayer($returned), "known before they enter, to choose their spawn");
		$players->addActivePlayer($returned);
		self::assertTrue($red->hasMember($returned));

		$players->detachPlayer($returned, static fn() => null);
		for($tick = 0; $tick < 20; $tick++){
			$players->getHeldPlaces()->tick();
		}
		self::assertFalse($teams->isAlive($red), "they took too long");
		$players->addActivePlayer($returned);
		self::assertNull($teams->getTeamByPlayer($returned));
	}

	public function testThePhaseKnowsTheTeamOfWhoeverComesBack() : void{
		$players = new ArenaPlayers();
		$alice = new TestPlayer(1);
		$teamWhenJoining = null;
		/** @var ?TeamManager $manager */
		$manager = null;
		$players->getJoinHooks()->add(static function(Player $player, bool $isSpectator) use (&$manager, &$teamWhenJoining) : void{
			$teamWhenJoining = $manager?->getTeamByPlayer($player); // what tells the phase is there before the teams
		});
		$manager = new TeamManager($players, [$red = new Team("red", 1, "Red", "")]);

		$players->addActivePlayer($alice);
		$manager->setTeam($alice, $red);
		$players->getHeldPlaces()->holdForReturn($alice, 10);
		$players->detachPlayer($alice, static fn() => null);
		$players->addActivePlayer($alice);

		self::assertSame($red, $teamWhenJoining);
		self::assertSame($red, $manager->getTeamByPlayer($alice));
	}

	public function testASpectatorDoesNotGetTheirTeamBack() : void{
		$players = new ArenaPlayers();
		$alice = new TestPlayer(1);
		$teams = new TeamManager($players, [$red = new Team("red", 1, "Red", "")]);

		$players->addActivePlayer($alice);
		$teams->setTeam($alice, $red);
		$players->getHeldPlaces()->holdForReturn($alice, 10);
		$players->detachPlayer($alice, static fn() => null);

		$players->addSpectator($alice);
		self::assertFalse($red->hasMember($alice));
	}
}
