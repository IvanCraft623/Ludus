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

use InvalidArgumentException;
use IvanCraft623\Ludus\arena\phase\ArenaPhase;
use IvanCraft623\Ludus\arena\phase\TestPhase;
use IvanCraft623\Ludus\testing\TestPlayer;
use PHPUnit\Framework\TestCase;
use pocketmine\player\Player;
use pocketmine\world\World;
use Ramsey\Uuid\Uuid;
use RuntimeException;
use function count;

final class ArenaManagerTest extends TestCase{

	public function testLifecyclePhaseTransitionsAndPreUnloadCloseHooks() : void{
		$manager = new ArenaManager();
		$waiting = new TestPhase("waiting", true);
		$ingame = new TestPhase("ingame", false);

		$world = $this->createStub(World::class);
		$arenaId = Uuid::fromString("11111111-1111-1111-1111-111111111111");
		$arena = new TestArena($arenaId, $waiting, 4, "ABCDE", $world);

		/** @var list<string> $log */
		$log = [];

		$manager->getArenaPlayerJoinHooks()->add(static function(Arena $joined, Player $player, bool $spectator) use (&$log) : void{
			$log[] = "join:{$joined->getUniqueId()->toString()}:{$player->getName()}:" . ($spectator ? "spec" : "play");
		});
		$manager->getMatchStartHooks()->add(static function(Arena $started, array $participants) use (&$log) : void{
			$log[] = "start:{$started->getUniqueId()->toString()}:" . count($participants);
		});
		$manager->getMatchEndHooks()->add(static function(Arena $ended, array $winners, array $participants, int $duration) use (&$log) : void{
			$log[] = "end:{$ended->getUniqueId()->toString()}:" . count($winners) . "/" . count($participants) . ":$duration";
		});
		$manager->getArenaCloseHooks()->add(static function(Arena $closing) use (&$log, $arena) : void{
			// Must fire BEFORE Arena::close() runs!
			$log[] = "close:{$closing->getUniqueId()->toString()}:" . ($closing->getWorld() !== null ? "world" : "noworld") . ":" . ($arena->closed ? "after" : "before");
		});

		$manager->registerArena($arena);
		self::assertSame(1, $waiting->startCount);
		self::assertSame($arena, $manager->getArena($arenaId));
		self::assertSame($arena, $manager->getArenaByCode("abcde"));
		self::assertSame($arena, $manager->getArenaByWorld($world));

		$alice = new TestPlayer(1, "Alice");
		$arena->addPlayer($alice);
		self::assertSame($arena, $manager->getArenaByPlayer($alice));
		$arena->addPlayer(new TestPlayer(2, "Bob"));
		self::assertSame(count($arena->getPlayers()), $manager->getPlayerCount());

		$waiting->nextOnTick = $ingame;
		$manager->tick();
		self::assertSame(1, $waiting->stopCount);
		self::assertSame(1, $ingame->startCount);
		self::assertSame($ingame, $arena->getPhase());

		self::assertFalse($arena->getLifecycle()->hasMatchStarted());
		$arena->getLifecycle()->notifyMatchStart();
		self::assertTrue($arena->getLifecycle()->hasMatchStarted());
		for($tick = 0; $tick < 59; $tick++){
			$manager->tick();
		}
		$arena->getLifecycle()->notifyMatchEnd([7 => $alice]);
		$arena->close();

		self::assertTrue($arena->closed);
		self::assertNull($manager->getArena($arenaId));
		self::assertNull($manager->getArenaByCode("ABCDE"));
		self::assertNull($manager->getArenaByPlayer($alice));
		self::assertSame([
			"join:11111111-1111-1111-1111-111111111111:Alice:play",
			"join:11111111-1111-1111-1111-111111111111:Bob:play",
			"start:11111111-1111-1111-1111-111111111111:2",
			"end:11111111-1111-1111-1111-111111111111:1/2:2",
			"close:11111111-1111-1111-1111-111111111111:world:before",
		], $log);
	}

	public function testFollowsPlayersWithoutBeingTold() : void{
		$manager = new ArenaManager();
		$phase = new TestPhase("waiting");
		$arena = new TestArena(null, $phase, 4);
		$early = new TestPlayer(1, "Early");
		$alice = new TestPlayer(2, "Alice");

		$arena->getPlayers()->addActivePlayer($early);
		$manager->registerArena($arena);
		$arena->getPlayers()->addActivePlayer($alice);
		self::assertSame($arena, $manager->getArenaByPlayer($early));
		self::assertSame($arena, $manager->getArenaByPlayer($alice));

		$changes = 0;
		$manager->getAvailabilityChangeHooks()->add(static function() use (&$changes) : void{
			$changes++;
		});
		$arena->getPlayers()->moveToSpectators($alice);
		self::assertGreaterThan(0, $changes);
		self::assertSame($arena, $manager->getArenaByPlayer($alice));

		$arena->getPlayers()->detachPlayer($alice, static fn() => null);
		self::assertNull($manager->getArenaByPlayer($alice));
		self::assertSame(["join:Alice:player", "leave:Alice:spectator"], $phase->playerLog);

		$arena->close();
		$arena->getPlayers()->addActivePlayer($alice);
		self::assertNull($manager->getArenaByPlayer($alice), "a closed arena is no longer followed");
	}

	public function testArenaThatClosesItselfWhileClosingRunsHooksOnce() : void{
		$manager = new ArenaManager();
		$phase = new TestPhase("waiting");
		$arena = new TestArena(null, $phase, 4);
		$closeCount = 0;

		$arena->onClose = static fn() => $arena->close();
		$manager->getArenaCloseHooks()->add(static function() use (&$closeCount) : void{
			$closeCount++;
		});
		$manager->registerArena($arena);
		$arena->close();

		self::assertSame(1, $closeCount);
		self::assertSame(1, $phase->stopCount);
	}

	public function testPhaseThatClosesTheArenaOnItsWayOutHasNoNextPhase() : void{
		$manager = new ArenaManager();
		$phase = new TestPhase("ingame");
		$next = new TestPhase("ending");
		$arena = new TestArena(null, $phase);

		$phase->onStop = static fn() => $arena->close();
		$phase->nextOnTick = $next;
		$manager->registerArena($arena);
		$manager->tick();

		self::assertNull($manager->getArena($arena->getUniqueId()));
		self::assertSame(1, $phase->stopCount);
		self::assertSame(0, $next->startCount);
	}

	public function testAPhaseThatGoesStraightToAnotherOneIsNotAnnounced() : void{
		$manager = new ArenaManager();
		$skipped = new TestPhase("skipped");
		$last = new TestPhase("last");
		$arena = new TestArena(null, new TestPhase("waiting"));
		$entered = [];

		$skipped->onStart = static fn() => $arena->setPhase($last);
		$manager->registerArena($arena);
		$arena->getLifecycle()->getPhaseStartHooks()->add(static function(ArenaPhase $phase) use (&$entered) : void{
			$entered[] = $phase->getName();
		});
		$arena->setPhase($skipped);

		self::assertSame(["last"], $entered);
		self::assertSame($last, $arena->getPhase());
	}

	public function testAWorldBelongsToItsArenaOnlyWhileItIsOpen() : void{
		$world = $this->createStub(World::class);
		$manager = new ArenaManager();
		$arena = new TestArena(null, new TestPhase("ingame"), world: $world);
		$manager->registerArena($arena);

		self::assertSame($arena, $manager->getArenaByWorld($world));
		self::assertSame($arena, $manager->getArenaByWorld($world));
		$arena->close();
		self::assertNull($manager->getArenaByWorld($world));

		$next = new TestArena(null, new TestPhase("ingame"), world: $world);
		$manager->registerArena($next);
		self::assertSame($next, $manager->getArenaByWorld($world));
	}

	public function testAnErrorInOneArenaDoesNotLeaveTheOthersOpen() : void{
		$manager = new ArenaManager();
		$broken = new TestPhase("ingame");
		$first = new TestArena(null, $broken);
		$second = new TestArena(null, new TestPhase("ingame"));
		$alice = new TestPlayer(1, "Alice");

		$broken->onStop = static fn() => throw new RuntimeException("A bug of the game");
		$manager->registerArena($first);
		$manager->registerArena($second);
		$first->addPlayer($alice);

		try{
			$manager->closeAll();
			self::fail("The error has to be seen");
		}catch(RuntimeException){
			self::assertSame([], $manager->getArenas());
			self::assertTrue($first->closed && $second->closed);
			self::assertCount(0, $first->getPlayers());
		}
	}

	public function testNoArenaOpensAfterClosingThemAll() : void{
		$manager = new ArenaManager();
		$arena = new TestArena(null, new TestPhase("ending"));
		$next = new TestArena(null, new TestPhase("waiting"));

		$arena->onClose = static fn() => $manager->registerArena($next); // to play again
		$manager->registerArena($arena);
		$manager->closeAll();

		self::assertSame([], $manager->getArenas());
		self::assertTrue($next->closed);
	}

	public function testAClosedArenaCannotBeRegistered() : void{
		$arena = new TestArena(null, new TestPhase("waiting"));
		$arena->close();

		$this->expectException(InvalidArgumentException::class);
		(new ArenaManager())->registerArena($arena);
	}
}
