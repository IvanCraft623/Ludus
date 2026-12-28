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
use pocketmine\entity\Location;
use pocketmine\network\mcpe\NetworkSession;
use pocketmine\world\Position;
use pocketmine\world\World;
use ReflectionProperty;

final class CompassTrackerTest extends TestCase{

	public function testFindNearestIgnoresSelfAndOtherWorlds() : void{
		$world = $this->createLoadedWorld(new Position(0, 64, 0, null));
		$otherWorld = $this->createLoadedWorld(new Position(0, 64, 0, null));
		$tracker = new CompassTracker(new ArenaPlayers());

		$seeker = $this->createPlayer(1, new Location(0, 64, 0, $world, 0, 0));
		$far = $this->createPlayer(2, new Location(30, 64, 0, $world, 0, 0));
		$near = $this->createPlayer(3, new Location(5, 64, 0, $world, 0, 0));
		$elsewhere = $this->createPlayer(4, new Location(1, 64, 0, $otherWorld, 0, 0));

		self::assertSame($near, $tracker->findNearest($seeker, [$seeker, $far, $elsewhere, $near]));
		self::assertNull($tracker->findNearest($seeker, [$seeker, $elsewhere]));
	}

	public function testPointAtAndResetSyncClientWorldSpawn() : void{
		$spawn = new Position(10, 64, 10, null);
		$world = $this->createLoadedWorld($spawn);
		$players = new ArenaPlayers();
		$tracker = new CompassTracker($players);

		/** @var list<Position> $synced */
		$synced = [];
		$player = $this->createTrackingPlayer(1, new Location(0, 64, 0, $world, 0, 0), $synced);
		$target = new Position(42, 70, -15, $world);

		$tracker->reset($player);
		self::assertCount(0, $synced, "resetting an untracked player sends no packet");

		$tracker->pointAt($player, $target);
		$tracker->reset($player);
		$tracker->reset($player);

		self::assertCount(2, $synced);
		self::assertSame($target, $synced[0]);
		self::assertSame($spawn, $synced[1]);
	}

	public function testLeavingArenaAndResetAllRestoreCompasses() : void{
		$spawn = new Position(0, 64, 0, null);
		$world = $this->createLoadedWorld($spawn);
		$players = new ArenaPlayers();
		$tracker = new CompassTracker($players);

		/** @var list<Position> $leaverSynced */
		$leaverSynced = [];
		/** @var list<Position> $stayerSynced */
		$stayerSynced = [];
		$leaver = $this->createTrackingPlayer(1, new Location(0, 64, 0, $world, 0, 0), $leaverSynced);
		$stayer = $this->createTrackingPlayer(2, new Location(0, 64, 0, $world, 0, 0), $stayerSynced);
		$players->addActivePlayer($leaver);
		$players->addActivePlayer($stayer);

		$target = new Position(20, 64, 20, $world);
		$tracker->pointAt($leaver, $target);
		$tracker->pointAt($stayer, $target);

		$players->detachPlayer($leaver, static fn() => null);
		self::assertCount(2, $leaverSynced, "leaving restores the compass automatically");
		self::assertSame($spawn, $leaverSynced[1]);
		self::assertCount(1, $stayerSynced);

		$tracker->resetAll();
		self::assertCount(2, $stayerSynced);
		self::assertSame($spawn, $stayerSynced[1]);
	}

	private function createLoadedWorld(Position $spawn) : World{
		$world = self::createStub(World::class);
		$world->method("isLoaded")->willReturn(true);
		$world->method("getSpawnLocation")->willReturn($spawn);

		return $world;
	}

	private function createPlayer(int $id, Location $location) : TestPlayer{
		$player = new TestPlayer($id, "Player$id");
		(new ReflectionProperty(TestPlayer::class, "location"))->setValue($player, $location);

		return $player;
	}

	/**
	 * @param list<Position> $synced
	 */
	private function createTrackingPlayer(int $id, Location $location, array &$synced) : TestPlayer{
		$session = self::createStub(NetworkSession::class);
		$session->method("isConnected")->willReturn(true);
		$session->method("syncWorldSpawnPoint")->willReturnCallback(static function(Position $position) use (&$synced) : void{
			$synced[] = $position;
		});

		$player = $this->createPlayer($id, $location);
		(new ReflectionProperty(TestPlayer::class, "networkSession"))->setValue($player, $session);

		return $player;
	}
}
