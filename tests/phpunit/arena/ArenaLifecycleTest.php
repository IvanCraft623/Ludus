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
use LogicException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ArenaLifecycleTest extends TestCase{

	private function createArena(ArenaManager $manager, TestPhase $phase) : TestArena{
		$arena = new TestArena(null, $phase);
		$manager->registerArena($arena);

		return $arena;
	}

	public function testAPhaseThatHasEndedDoesNotChooseTheNextOne() : void{
		$manager = new ArenaManager();
		$fight = new TestPhase("fight");
		$ending = new TestPhase("ending");
		$late = new TestPhase("late");
		$arena = $this->createArena($manager, $fight);

		$fight->nextOnTick = $late;
		$fight->onTick = static fn() => $arena->setPhase($ending);
		$manager->tick();

		self::assertSame($ending, $arena->getPhase());
		self::assertSame([1, 0, 0], [$ending->startCount, $ending->stopCount, $late->startCount]);
	}

	public function testNobodyHearsAboutAPhaseThatIsAlreadyOver() : void{
		$manager = new ArenaManager();
		$arena = $this->createArena($manager, new TestPhase("waiting"));
		$ingame = new TestPhase("ingame");
		$ending = new TestPhase("ending");
		$started = [];
		$arena->getLifecycle()->getPhaseStartHooks()->add(static function(ArenaPhase $phase) use ($arena, $ingame, $ending) : void{
			if($phase === $ingame){
				$arena->setPhase($ending);
			}
		});
		$arena->getLifecycle()->getPhaseStartHooks()->add(static function(ArenaPhase $phase) use (&$started) : void{
			$started[] = $phase;
		});

		$arena->setPhase($ingame);
		self::assertSame([$ending], $started);
	}

	public function testClosingWhileThePhaseChanges() : void{
		$waiting = new TestPhase("waiting");
		$ingame = new TestPhase("ingame");
		$arena = $this->createArena(new ArenaManager(), $waiting);

		$arena->getLifecycle()->getPhaseChangeHooks()->add(static fn() => $arena->close());
		$arena->setPhase($ingame);

		self::assertTrue($arena->closed);
		self::assertSame([1, 0, 0], [$waiting->stopCount, $ingame->startCount, $ingame->stopCount]);
	}

	public function testThePhaseCannotChangeWhileItIsChanging() : void{
		$arena = $this->createArena(new ArenaManager(), new TestPhase("waiting"));
		$arena->getLifecycle()->getPhaseChangeHooks()->add(static fn() => $arena->setPhase(new TestPhase("other")));

		$this->expectException(LogicException::class);
		$arena->setPhase(new TestPhase("ingame"));
	}

	public function testAMatchEndsOnce() : void{
		$lifecycle = (new TestArena(null, new TestPhase("ingame")))->getLifecycle();
		$endCount = 0;
		$lifecycle->getMatchEndHooks()->add(static function(array $winners, int $durationSeconds) use (&$endCount) : void{
			$endCount++;
		});

		$lifecycle->notifyMatchStart();
		self::assertFalse($lifecycle->isMatchOver());
		$lifecycle->notifyMatchEnd([]);
		self::assertTrue($lifecycle->isMatchOver());
		try{
			$lifecycle->notifyMatchEnd([]);
			self::fail("The match had already ended");
		}catch(LogicException){
			self::assertSame(1, $endCount);
		}

		$lifecycle->notifyMatchStart();
		$this->expectException(LogicException::class);
		$lifecycle->notifyMatchStart();
	}

	public function testClosingEndsTheMatchWithoutWinners() : void{
		$arena = $this->createArena(new ArenaManager(), new TestPhase("ingame"));
		$ends = [];
		$arena->getLifecycle()->getMatchEndHooks()->add(static function(array $winners) use (&$ends) : void{
			$ends[] = $winners;
		});

		$arena->getLifecycle()->notifyMatchStart();
		$arena->close();

		self::assertSame([[]], $ends);
	}

	public function testTicksAreThoseOfTheCurrentPhase() : void{
		$manager = new ArenaManager();
		$waiting = new TestPhase("waiting");
		$arena = $this->createArena($manager, $waiting);
		$log = [];
		$arena->getLifecycle()->getTickHooks()->add(static function(int $elapsedTicks) use ($arena, &$log) : void{
			$log[] = $arena->getPhase()->getName() . ":$elapsedTicks";
		});

		for($tick = 0; $tick < 2; $tick++){
			$manager->tick();
		}
		$waiting->nextOnTick = new TestPhase("ingame");
		for($tick = 0; $tick < 3; $tick++){
			$manager->tick();
		}

		self::assertSame(["waiting:0", "waiting:1", "ingame:0", "ingame:1"], $log);
	}

	public function testNobodyHearsATickOfAPhaseThatIsOver() : void{
		$manager = new ArenaManager();
		$waiting = new TestPhase("waiting");
		$arena = $this->createArena($manager, $waiting);
		$count = 0;
		$arena->getLifecycle()->getTickHooks()->add(static function() use ($arena, &$count) : void{
			$count++;
			$arena->close();
		});
		$arena->getLifecycle()->getTickHooks()->add(static function() use (&$count) : void{
			$count++;
		});

		$waiting->nextOnTick = new TestPhase("ingame");
		$manager->tick();
		self::assertSame(0, $count);

		$manager->tick();
		self::assertSame(1, $count);
	}

	public function testAnErrorDuringPhaseChangeDoesNotLockTheLifecycle() : void{
		$manager = new ArenaManager();
		$waiting = new TestPhase("waiting");
		$arena = $this->createArena($manager, $waiting);
		$shouldThrow = true;

		$arena->getLifecycle()->getPhaseChangeHooks()->add(static function() use (&$shouldThrow) : void{
			if($shouldThrow){
				$shouldThrow = false;
				throw new RuntimeException("boom");
			}
		});

		try{
			$arena->setPhase(new TestPhase("ingame"));
			self::fail("The hook threw");
		}catch(RuntimeException){
		}

		self::assertTrue($arena->getLifecycle()->isPhaseRunning());
		$arena->setPhase(new TestPhase("ingame"));
		self::assertSame("ingame", $arena->getPhase()->getName());
	}
}
