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

use IvanCraft623\Ludus\arena\phase\ArenaPhase;
use IvanCraft623\Ludus\arena\phase\TestPhase;
use IvanCraft623\Ludus\join\ArenaDestination;
use IvanCraft623\Ludus\join\JoinResult;
use IvanCraft623\Ludus\lobby\ServerLobby;
use IvanCraft623\Ludus\testing\TestPlayer;
use PHPUnit\Framework\TestCase;
use pocketmine\item\VanillaItems;
use pocketmine\player\GameMode;
use pocketmine\player\Player;
use pocketmine\Server;
use pocketmine\world\WorldManager;
use function count;

final class BaseArenaTest extends TestCase{

	/** @var list<string> */
	private array $sentToLobby = [];

	private function createArena(ArenaManager $manager, ArenaPhase $phase, int $maxPlayers = 4) : TestBaseArena{
		$arena = new TestBaseArena((new ServerLobby($this->createStub(WorldManager::class)))->setHandler(function(Player $player) : void{
			$this->sentToLobby[] = $player->getName();
		}), $phase, $maxPlayers);
		$manager->registerArena($arena);

		return $arena;
	}

	public function testPlayerWhoCannotBeSpawnedLeavesNoTrace() : void{
		$manager = new ArenaManager();
		$phase = new TestPhase("waiting");
		$arena = $this->createArena($manager, $phase);
		$alice = new TestPlayer(1, "Alice");

		$arena->canSpawn = false;

		self::assertFalse($arena->addPlayer($alice));
		self::assertCount(0, $arena->getPlayers());
		self::assertNull($manager->getArenaByPlayer($alice));
		self::assertSame([], $phase->playerLog);
		self::assertSame([], $arena->log);
	}

	public function testJoiningAndLeaving() : void{
		$manager = new ArenaManager();
		$phase = new TestPhase("waiting");
		$arena = $this->createArena($manager, $phase, 1);
		$alice = new TestPlayer(1, "Alice");
		$bob = new TestPlayer(2, "Bob");

		self::assertTrue($arena->addPlayer($alice));
		self::assertFalse($arena->addPlayer($alice));
		self::assertFalse($arena->addPlayer($bob));
		self::assertFalse($arena->addSpectator($bob));
		self::assertSame(0, $arena->getRemainingSlots());
		self::assertTrue($arena->isJoinable());
		self::assertSame($arena, $manager->getArenaByPlayer($alice));

		$arena->removePlayer($bob);
		$arena->removePlayer($alice);

		self::assertNull($manager->getArenaByPlayer($alice));
		self::assertTrue($arena->isJoinable());
		self::assertSame(["join:Alice:player", "leave:Alice:player"], $phase->playerLog);
		self::assertSame(["leave:Alice:open", "reset:Alice"], $arena->log);
		self::assertSame(["Alice"], $this->sentToLobby);
	}

	public function testHeldPlacesAreTakenUntilTheyExpire() : void{
		$manager = new ArenaManager();
		$arena = $this->createArena($manager, new TestPhase("waiting"), 2);
		$alice = new TestPlayer(1, "Alice");
		$bob = new TestPlayer(2, "Bob");
		$changes = 0;
		$manager->getAvailabilityChangeHooks()->add(static function() use (&$changes) : void{
			$changes++;
		});

		$arena->getPlayers()->getHeldPlaces()->holdPlaces([$bob->getUniqueId()], 2);
		self::assertSame(1, $changes);
		self::assertSame(1, $arena->getRemainingSlots());
		self::assertTrue($arena->addPlayer($alice));
		self::assertFalse($arena->addPlayer(new TestPlayer(3, "Carol")));

		for($tick = 0; $tick < 39; $tick++){
			$manager->tick();
		}
		self::assertSame(0, $arena->getRemainingSlots());
		$manager->tick();
		self::assertSame(1, $arena->getRemainingSlots());
	}

	public function testAnEmptyArenaCloses() : void{
		$manager = new ArenaManager();
		$arena = $this->createArena($manager, new TestPhase("waiting"));
		$alice = new TestPlayer(1, "Alice");
		$bob = new TestPlayer(2, "Bob");
		$arena->addPlayer($alice);
		$arena->addPlayer($bob);

		$arena->removePlayer($alice);
		$arena->getPlayers()->moveToSpectators($bob);
		$manager->tick();
		self::assertFalse($arena->isClosed(), "A spectator is still inside");

		$arena->removePlayer($bob);
		self::assertFalse($arena->isClosed(), "They may still be in its world until the next tick");
		$manager->tick();
		self::assertTrue($arena->isClosed());
		self::assertSame([], $manager->getArenas());
	}

	public function testAnArenaWaitsForPlayersOnTheirWay() : void{
		$manager = new ArenaManager();
		$arena = $this->createArena($manager, new TestPhase("waiting"));
		$arena->getPlayers()->getHeldPlaces()->holdPlaces([(new TestPlayer(1, "Alice"))->getUniqueId()], 1);

		for($tick = 0; $tick < 19; $tick++){
			$manager->tick();
		}
		self::assertFalse($arena->isClosed());
		$manager->tick();
		self::assertTrue($arena->isClosed());
	}

	public function testClosingRemovesEveryoneOnce() : void{
		$manager = new ArenaManager();
		$phase = new TestPhase("waiting");
		$arena = $this->createArena($manager, $phase);
		$alice = new TestPlayer(1, "Alice");

		$arena->addPlayer($alice);
		$arena->close();
		$arena->close();

		self::assertSame(1, $arena->closeCount);
		self::assertSame(1, $phase->stopCount);
		self::assertSame(["leave:Alice:closed", "reset:Alice", "release"], $arena->log);
		self::assertSame(["join:Alice:player"], $phase->playerLog);
		self::assertFalse($arena->addPlayer($alice));
	}

	public function testClosingHappensInOrder() : void{
		$manager = new ArenaManager();
		$phase = new TestPhase("ingame");
		$arena = $this->createArena($manager, $phase);
		$alice = new TestPlayer(1, "Alice");
		$log = static function(string $step) use ($arena, $manager, $alice) : void{
			$arena->log[] = $step . ($arena->isClosed() ? ":closed" : ":open") . ($manager->getArenaByPlayer($alice) === $arena ? ":inside" : ":outside");
		};

		$arena->addPlayer($alice);
		$manager->getArenaCloseHooks()->add(static fn() => $log("hook"));
		$manager->getArenaPlayerLeaveHooks()->add(static fn() => $log("leaveHook"));
		$manager->getAvailabilityChangeHooks()->add(static fn() => $log("availability:" . count($manager->getArenas())));
		$phase->onStop = static fn() => $log("exit");
		$arena->close();

		self::assertSame([
			"hook:open:inside",
			"exit:open:inside",
			"availability:1:closed:outside",
			"leave:Alice:closed",
			"reset:Alice",
			"leaveHook:closed:outside",
			"release",
			"availability:0:closed:outside"
		], $arena->log);
	}

	public function testArenaThatNeverStartedReleasesItsWorlds() : void{
		$phase = new TestPhase("waiting");
		$arena = new TestBaseArena(new ServerLobby($this->createStub(WorldManager::class)), $phase);

		$arena->setPhase(new TestPhase("ingame"));
		$arena->close();

		self::assertSame($phase, $arena->getPhase());
		self::assertSame(["release"], $arena->log);
		self::assertSame(0, $phase->stopCount);
	}

	public function testClosedArenaStaysInItsLastPhase() : void{
		$phase = new TestPhase("waiting");
		$next = new TestPhase("ingame");
		$arena = $this->createArena(new ArenaManager(), $phase);

		$arena->close();
		$arena->setPhase($next);

		self::assertSame($phase, $arena->getPhase());
		self::assertSame(0, $next->startCount);
	}

	public function testWhoeverLeavesTakesNothingFromTheMatch() : void{
		$server = $this->createStub(Server::class);
		$server->method("getGamemode")->willReturn(GameMode::SURVIVAL);
		$arena = $this->createArena(new ArenaManager(), new TestPhase("ingame"));
		$player = new TestPlayer(1, server: $server);
		$arena->resetsPlayers = true;
		$arena->addPlayer($player);
		$player->setGamemode(GameMode::CREATIVE);
		$player->getInventory()->addItem(VanillaItems::DIAMOND_SWORD());

		$arena->removePlayer($player);

		self::assertSame([], $player->getInventory()->getContents());
		self::assertSame(GameMode::SURVIVAL, $player->getGamemode());
	}

	public function testPartyIsUndoneWhenOneMemberCannotJoin() : void{
		$manager = new ArenaManager();
		$arena = $this->createArena($manager, new TestPhase("waiting"));
		$alice = new TestPlayer(1, "Alice");
		$bob = new TestPlayer(2, "Bob");

		$arena->getPlayers()->getJoinHooks()->add(static function() use ($arena) : void{
			$arena->canSpawn = false;
		});

		self::assertNotSame(JoinResult::JOINED, (new ArenaDestination($manager, $arena))->send([$alice, $bob]));
		self::assertSame(0, count($arena->getPlayers()->getActivePlayers()));
		self::assertNull($manager->getArenaByPlayer($alice));
		self::assertNull($manager->getArenaByPlayer($bob));
	}

	public function testAnArenaThatClosesWhileSomeoneLeavesRestoresThemFirst() : void{
		$manager = new ArenaManager();
		$arena = $this->createArena($manager, new TestPhase("ingame"));
		$alice = new TestPlayer(1, "Alice");
		$bob = new TestPlayer(2, "Bob");
		$arena->addPlayer($alice);
		$arena->addPlayer($bob);

		$arena->getPlayers()->getLeaveHooks()->add(static fn() => $arena->close()); // the match ends without enough players
		$arena->removePlayer($alice);

		self::assertSame(["leave:Bob:closed", "reset:Bob", "leave:Alice:closed", "reset:Alice", "release"], $arena->log);
	}

	public function testNobodyJoinsAnArenaThatIsAboutToClose() : void{
		$manager = new ArenaManager();
		$arena = $this->createArena($manager, new TestPhase("waiting"));
		$isJoinable = null;

		$manager->getArenaCloseHooks()->add(static function() use ($arena, &$isJoinable) : void{
			$isJoinable = $arena->isJoinable();
		});
		$arena->close();

		self::assertFalse($isJoinable);
	}

	public function testWhoeverDisconnectedCanComeBackToAMatchThatHasStarted() : void{
		$arena = $this->createArena(new ArenaManager(), new TestPhase("ingame", false), 1);
		$alice = new TestPlayer(1, "Alice");

		self::assertFalse($arena->addPlayer($alice));
		$arena->getPlayers()->getHeldPlaces()->holdForReturn($alice, 30);
		self::assertFalse($arena->addPlayer(new TestPlayer(2, "Bob")));
		self::assertTrue($arena->addPlayer($alice));
		self::assertCount(0, $arena->getPlayers()->getHeldPlaces());
	}

	public function testNobodyComesBackToAMatchThatIsOver() : void{
		$arena = $this->createArena(new ArenaManager(), new TestPhase("ingame", false), 1);
		$alice = new TestPlayer(1, "Alice");
		$arena->getPlayers()->getHeldPlaces()->holdForReturn($alice, 30);
		$arena->close();
		self::assertFalse($arena->addPlayer($alice));
	}

	public function testWhoeverDisconnectsWhileTheySpawnIsNotInside() : void{
		$manager = new ArenaManager();
		$arena = $this->createArena($manager, new TestPhase("waiting"));
		$alice = new TestPlayer(1, "Alice");
		$bob = new TestPlayer(2, "Bob");
		$arena->onSpawn = static function() use ($alice, $bob) : void{
			$alice->setOnline(false);
			$bob->setOnline(false);
		};

		self::assertFalse($arena->addPlayer($alice));
		self::assertFalse($arena->addSpectator($bob));
		$manager->tick();
		self::assertTrue($arena->isClosed());
	}

	public function testAnArenaThatClosesWhileSomeoneSpawnsSendsThemBack() : void{
		$arena = $this->createArena(new ArenaManager(), new TestPhase("waiting"));
		$arena->onSpawn = static fn() => $arena->close();

		self::assertFalse($arena->addPlayer(new TestPlayer(1, "Alice")));
		self::assertCount(0, $arena->getPlayers());
		self::assertSame(["release", "reset:Alice"], $arena->log);
		self::assertSame(["Alice"], $this->sentToLobby);
	}

	public function testALeaveHookCanTakeThemToAnotherArena() : void{
		$manager = new ArenaManager();
		$first = $this->createArena($manager, new TestPhase("ending"));
		$next = $this->createArena($manager, new TestPhase("waiting"));
		$alice = new TestPlayer(1, "Alice");

		$first->addPlayer($alice);
		$manager->getArenaPlayerLeaveHooks()->add(function() use ($first, $next, $alice) : void{
			self::assertSame(["leave:Alice:open", "reset:Alice"], $first->log);
			self::assertSame(["Alice"], $this->sentToLobby);
			$next->addPlayer($alice);
		});
		$first->removePlayer($alice);

		self::assertSame($next, $manager->getArenaByPlayer($alice));
		self::assertCount(1, $this->sentToLobby);
	}

	public function testAPhaseThatHasStoppedIsNotToldWhoLeaves() : void{
		$waiting = new TestPhase("waiting");
		$ingame = new TestPhase("ingame");
		$arena = $this->createArena(new ArenaManager(), $waiting);
		$alice = new TestPlayer(1, "Alice");

		$arena->addPlayer($alice);
		$arena->getLifecycle()->getPhaseChangeHooks()->add(static fn() => $arena->removePlayer($alice)); // no room on the map
		$arena->setPhase($ingame);

		self::assertSame(["join:Alice:player"], $waiting->playerLog);
		self::assertSame([], $ingame->playerLog);
		self::assertSame(["leave:Alice:open", "reset:Alice"], $arena->log);
	}

	public function testWhoeverIsTakenOutAsTheyJoinIsNotInside() : void{
		$manager = new ArenaManager();
		$phase = new TestPhase("waiting");
		$arena = $this->createArena($manager, $phase);
		$log = [];

		$phase->onJoin = static fn(Player $player) => $arena->removePlayer($player);
		$manager->getArenaPlayerJoinHooks()->add(static function() use (&$log) : void{
			$log[] = "join";
		});
		$manager->getArenaPlayerLeaveHooks()->add(static function() use (&$log) : void{
			$log[] = "leave";
		});

		self::assertFalse($arena->addPlayer(new TestPlayer(1, "Alice")));
		self::assertSame(["join", "leave"], $log);
	}

	public function testWhoeverWaitsForTheNextRoundKeepsTheirPlace() : void{
		$arena = $this->createArena(new ArenaManager(), new TestPhase("round"), 2);
		$alice = new TestPlayer(1);
		$arena->addPlayer($alice);
		$arena->addPlayer(new TestPlayer(2));
		$arena->getPlayers()->moveToSpectators($alice);

		self::assertFalse($arena->addPlayer(new TestPlayer(3)));
		self::assertTrue($arena->getPlayers()->moveToActivePlayers($alice));
		self::assertFalse($arena->getPlayers()->moveToActivePlayers($alice));
		self::assertCount(2, $arena->getPlayers()->getActivePlayers());
	}
}
