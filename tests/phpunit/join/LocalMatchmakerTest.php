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

namespace IvanCraft623\Ludus\join;

use IvanCraft623\Ludus\arena\Arena;
use IvanCraft623\Ludus\arena\ArenaManager;
use IvanCraft623\Ludus\arena\phase\TestPhase;
use IvanCraft623\Ludus\arena\TestArena;
use IvanCraft623\Ludus\lobby\WaitingLobbyNotFoundException;
use IvanCraft623\Ludus\option\JoinOption;
use IvanCraft623\Ludus\option\JoinPreferences;
use IvanCraft623\Ludus\option\TestMode;
use IvanCraft623\Ludus\testing\TestPlayer;
use Logger;
use PHPUnit\Framework\TestCase;
use pocketmine\world\World;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;
use function array_map;
use function count;

final class LocalMatchmakerTest extends TestCase{

	private ArenaManager $arenas;

	protected function setUp() : void{
		$this->arenas = new ArenaManager();
	}

	/**
	 * @param list<JoinOption> $options
	 */
	private function createArena(int $maxPlayers = 4, array $options = [], ?string $code = null, bool $joinable = true) : TestArena{
		$arena = self::createNewArena($maxPlayers, $options, $code, $joinable);
		$this->arenas->registerArena($arena);

		return $arena;
	}

	/**
	 * @param list<JoinOption> $options
	 */
	private static function createNewArena(int $maxPlayers = 4, array $options = [], ?string $code = null, bool $joinable = true) : TestArena{
		$arena = new TestArena(null, new TestPhase("waiting", $joinable), $maxPlayers, code: $code);
		$arena->joinOptions = $options;

		return $arena;
	}

	private function createMatchmaker(?Logger $logger = null) : LocalMatchmaker{
		return new LocalMatchmaker(
			$this->arenas,
			new TestArenaFactory(static fn(ArenaRequest $request) : Arena => $request->private
				? self::createNewArena(1, code: "ABCDE")
				: self::createNewArena(options: $request->preferences->getRequired(TestMode::class))),
			$logger ?? $this->createStub(Logger::class)
		);
	}

	private function send(LocalMatchmaker $matchmaker, JoinRequest $request) : JoinResult|JoinRefusal{
		/** @var JoinResult|JoinRefusal|null $result */
		$result = null;
		$matchmaker->findDestination($request)->onCompletion(
			static function(JoinDestination|JoinRefusal $answer) use ($request, &$result) : void{
				$result = $answer instanceof JoinRefusal ? $answer : $answer->send($request->players);
			},
			static fn() => self::fail("There is always an answer")
		);
		return $result ?? self::fail("The answer must be immediate");
	}

	public function testChoosesTheFullestArenaThatFitsTheWholeGroup() : void{
		$matchmaker = $this->createMatchmaker();
		$fuller = $this->createArena();
		$emptier = $this->createArena();
		$fuller->addPlayer(new TestPlayer(1));
		$fuller->addPlayer(new TestPlayer(2));
		$stranger = new TestPlayer(3);
		$emptier->addPlayer($stranger);

		$solo = new TestPlayer(10);
		self::assertSame(JoinResult::JOINED, $this->send($matchmaker, new JoinRequest($solo, [$solo])));
		self::assertSame($fuller, $this->arenas->getArenaByPlayer($solo));

		$party = [new TestPlayer(20), new TestPlayer(21), new TestPlayer(22)];
		self::assertSame(JoinResult::JOINED, $this->send($matchmaker, new JoinRequest($party[0], $party)));
		self::assertSame([$party, [$stranger]], $emptier->getPlayers()->getGroups());
	}

	public function testCreatesAnArenaWithTheRequiredOptions() : void{
		$matchmaker = $this->createMatchmaker();
		$this->createArena(options: [TestMode::SOLO]);
		$player = new TestPlayer(1);

		self::assertSame(JoinResult::JOINED, $this->send($matchmaker, new JoinRequest($player, [$player], (new JoinPreferences())->withRequired(TestMode::DUOS))));
		self::assertSame(TestMode::DUOS, $this->arenas->getArenaByPlayer($player)?->getJoinProperties()->getOption(TestMode::class));
	}

	public function testANewArenaWithoutTheRequiredOptionsIsClosedAndLogged() : void{
		$logger = $this->createMock(Logger::class);
		$logger->expects(self::once())->method("error")->with(self::stringContains(TestMode::DUOS->getTypeId()));
		$matchmaker = new LocalMatchmaker($this->arenas, new TestArenaFactory(static fn() : Arena => self::createNewArena()), $logger);
		$player = new TestPlayer(1);

		self::assertSame(StandardRefusal::ERROR, $this->send($matchmaker, new JoinRequest($player, [$player], (new JoinPreferences())->withRequired(TestMode::DUOS))));
		self::assertCount(0, $this->arenas->getArenas());
	}

	public function testANewPrivateArenaWithoutACodeIsClosedAndLogged() : void{
		$logger = $this->createMock(Logger::class);
		$logger->expects(self::once())->method("error")->with(self::stringContains(TestArenaFactory::class));
		$matchmaker = new LocalMatchmaker($this->arenas, new TestArenaFactory(static fn() : Arena => self::createNewArena()), $logger);
		$player = new TestPlayer(1);

		self::assertSame(StandardRefusal::ERROR, $this->send($matchmaker, new JoinRequest($player, [$player], private: true)));
		self::assertCount(0, $this->arenas->getArenas(), "nobody else can end up in a match that was meant to be private");
	}

	public function testPlayersLeaveTheirMatchToEnterAnother() : void{
		$matchmaker = $this->createMatchmaker();
		$running = $this->createArena(joinable: false);
		$waiting = $this->createArena();
		$player = new TestPlayer(1);
		$running->getPlayers()->addActivePlayer($player);

		self::assertSame(JoinResult::JOINED, $this->send($matchmaker, new JoinRequest($player, [$player])));
		self::assertCount(0, $running->getPlayers());
		self::assertSame($waiting, $this->arenas->getArenaByPlayer($player));

		// It is already the best one, even with another just as good, or when it is full.
		$this->createArena();
		self::assertSame(JoinResult::ALREADY_IN_ARENA, $this->send($matchmaker, new JoinRequest($player, [$player])));
		$waiting->addPlayer(new TestPlayer(2));
		$waiting->addPlayer(new TestPlayer(3));
		$waiting->addPlayer(new TestPlayer(4));
		self::assertSame(JoinResult::ALREADY_IN_ARENA, $this->send($matchmaker, new JoinRequest($player, [$player])));
	}

	public function testSomeoneWhoWaitsCanBringTheirParty() : void{
		$matchmaker = $this->createMatchmaker();
		$waiting = $this->createArena(2);
		$leader = new TestPlayer(1);
		$member = new TestPlayer(2);
		$waiting->addPlayer($leader);

		self::assertSame(JoinResult::JOINED, $this->send($matchmaker, new JoinRequest($leader, [$leader, $member])));
		self::assertSame([[$leader, $member]], $waiting->getPlayers()->getGroups());
	}

	public function testClosesANewArenaThatNotEveryoneCouldEnter() : void{
		$created = null;
		$matchmaker = new LocalMatchmaker($this->arenas, new TestArenaFactory(static function() use (&$created) : Arena{
			$created = self::createNewArena();
			$created->failAddAfterCount = 1;

			return $created;
		}), $this->createStub(Logger::class));
		$players = [new TestPlayer(1), new TestPlayer(2)];

		self::assertSame(StandardRefusal::ERROR, $this->send($matchmaker, new JoinRequest($players[0], $players)));
		self::assertTrue($created?->closed);
		self::assertCount(0, $this->arenas->getArenas());
	}

	public function testPrivateArenas() : void{
		$matchmaker = $this->createMatchmaker();
		$alice = new TestPlayer(1);
		$bob = new TestPlayer(2);

		self::assertSame(StandardRefusal::PARTY_TOO_LARGE, $this->send($matchmaker, new JoinRequest($alice, [$alice, $bob], private: true)));
		self::assertCount(0, $this->arenas->getArenas());
		self::assertSame(JoinResult::JOINED, $this->send($matchmaker, new JoinRequest($alice, [$alice], private: true)));
		self::assertSame(StandardRefusal::ARENA_FULL, $this->send($matchmaker, new JoinRequest($bob, [$bob], code: "abcde")));
		self::assertSame(StandardRefusal::CODE_NOT_FOUND, $this->send($matchmaker, new JoinRequest($bob, [$bob], code: "ZZZZZ")));

		// Nobody ends up in a private arena without its code.
		self::assertSame(JoinResult::JOINED, $this->send($matchmaker, new JoinRequest($bob, [$bob])));
		self::assertNull($this->arenas->getArenaByPlayer($bob)?->getCode());
	}

	public function testTellsWhyThereIsNoArena() : void{
		$player = new TestPlayer(1);
		$request = new JoinRequest($player, [$player]);
		$logger = $this->createStub(Logger::class);

		$full = new LocalMatchmaker($this->arenas, new TestArenaFactory(static fn() : JoinRefusal => StandardRefusal::NO_ARENA_AVAILABLE), $logger);
		self::assertSame(StandardRefusal::NO_ARENA_AVAILABLE, $this->send($full, $request));

		$noLobby = new LocalMatchmaker($this->arenas, new TestArenaFactory(static fn() : Arena => throw new WaitingLobbyNotFoundException("no lobby")), $logger);
		self::assertSame(StandardRefusal::NO_WAITING_LOBBY, $this->send($noLobby, $request));

		$draining = $this->createMatchmaker()->setAcceptingJoins(false);
		self::assertFalse($draining->isAcceptingJoins());
		self::assertSame(StandardRefusal::NOT_ACCEPTING_JOINS, $this->send($draining, $request));
		self::assertSame(StandardRefusal::NOT_ACCEPTING_JOINS, $draining->holdPlaces(new HoldRequest([$player->getUniqueId()])));
	}

	public function testANewArenaClosesIfNobodyArrives() : void{
		$matchmaker = $this->createMatchmaker();
		$open = $this->createArena(1);
		$group = [(new TestPlayer(1))->getUniqueId(), (new TestPlayer(2))->getUniqueId()];

		$arena = $matchmaker->holdPlaces(new HoldRequest($group, seconds: 1));
		self::assertInstanceOf(TestArena::class, $arena);
		self::assertNotSame($open, $arena);
		self::assertSame(StandardRefusal::ARENA_FULL, $matchmaker->holdPlaces(new HoldRequest($group, arenaId: $open->getUniqueId())));

		for($tick = 0; $tick < 20; $tick++){
			$this->arenas->tick();
		}
		self::assertTrue($arena->closed);
		self::assertSame([$open], $this->arenas->getArenas());
	}

	public function testAPlayerHoldsOnePlaceAtATime() : void{
		$matchmaker = $this->createMatchmaker();
		$group = array_map(static fn(int $id) : UuidInterface => (new TestPlayer($id))->getUniqueId(), [1, 2, 3, 4]);

		// Their own places don't make the arena look full.
		$arena = $matchmaker->holdPlaces(new HoldRequest($group));
		self::assertInstanceOf(TestArena::class, $arena);
		self::assertSame($arena, $matchmaker->holdPlaces(new HoldRequest($group)));
		self::assertSame($arena, $matchmaker->holdPlaces(new HoldRequest($group, arenaId: $arena->getUniqueId())));
		self::assertCount(4, $arena->getPlayers()->getHeldPlaces());

		$duos = $matchmaker->holdPlaces(new HoldRequest($group, (new JoinPreferences())->withRequired(TestMode::DUOS)));
		self::assertTrue($arena->closed);
		self::assertSame([$duos], $this->arenas->getArenas());
	}

	public function testANewArenaClosesIfTheOnlyOneExpectedCannotEnter() : void{
		$matchmaker = $this->createMatchmaker();
		$player = new TestPlayer(1);
		$arena = $matchmaker->holdPlaces(new HoldRequest([$player->getUniqueId()]));
		self::assertInstanceOf(TestArena::class, $arena);
		$arena->failAddAfterCount = 0;

		self::assertSame(StandardRefusal::ERROR, (new ArenaDestination($this->arenas, $arena))->send([$player]));
		self::assertTrue($arena->closed);
	}

	public function testANewArenaWaitsForTheRestOfTheGroup() : void{
		$matchmaker = $this->createMatchmaker();
		$first = new TestPlayer(1);
		$second = new TestPlayer(2);
		$arena = $matchmaker->holdPlaces(new HoldRequest([$first->getUniqueId(), $second->getUniqueId()]));
		self::assertInstanceOf(TestArena::class, $arena);

		$arena->failAddAfterCount = 0;
		(new ArenaDestination($this->arenas, $arena))->send([$first]);
		self::assertFalse($arena->closed);

		$arena->failAddAfterCount = null;
		self::assertSame(JoinResult::JOINED, (new ArenaDestination($this->arenas, $arena))->send([$second]));
	}

	public function testAnArenaWhereSomeoneArrivedIsNotClosedLater() : void{
		$player = new TestPlayer(1);
		$arena = $this->createMatchmaker()->holdPlaces(new HoldRequest([$player->getUniqueId()]));
		self::assertInstanceOf(TestArena::class, $arena);
		(new ArenaDestination($this->arenas, $arena))->send([$player]);
		$arena->removePlayer($player);

		$other = (new TestPlayer(2))->getUniqueId();
		$arena->getPlayers()->getHeldPlaces()->holdPlaces([$other], 15);
		$arena->getPlayers()->getHeldPlaces()->releasePlaces([$other]);
		self::assertFalse($arena->closed, "an endless match can be empty");
	}

	public function testAFailedJoinDoesNotSplitTheGroupsInside() : void{
		$alice = new TestPlayer(1);
		$bob = new TestPlayer(2);
		$arena = $this->createArena(3);
		$arena->getPlayers()->addGroup([$alice, $bob]);
		$arena->addPlayer($alice);
		$arena->addPlayer($bob);
		$destination = new ArenaDestination($this->arenas, $arena);

		self::assertSame(StandardRefusal::ARENA_FULL, $destination->send([$alice, new TestPlayer(3), new TestPlayer(4)]));
		self::assertSame([[$alice, $bob]], $arena->getPlayers()->getGroups());
		$arena->failAddAfterCount = 2;
		self::assertSame(StandardRefusal::ERROR, $destination->send([$alice, new TestPlayer(3)]));
		self::assertSame([[$alice, $bob]], $arena->getPlayers()->getGroups());
	}

	public function testALateReleaseDoesNotFreeANewerPlace() : void{
		$matchmaker = $this->createMatchmaker();
		$playerIds = [(new TestPlayer(1))->getUniqueId()];
		$first = Uuid::uuid4();
		$second = Uuid::uuid4();
		$arena = $this->createArena();
		$heldPlaces = $arena->getPlayers()->getHeldPlaces();

		$matchmaker->holdPlaces(new HoldRequest($playerIds, requestId: $first));
		$matchmaker->holdPlaces(new HoldRequest($playerIds, requestId: $second));
		$matchmaker->releasePlaces($first);
		self::assertCount(1, $heldPlaces);
		$matchmaker->releasePlaces($second);
		self::assertCount(0, $heldPlaces);
	}

	public function testANewArenaThatNobodyCanEnterIsClosedAndLogged() : void{
		$logger = $this->createMock(Logger::class);
		$logger->expects(self::once())->method("error")->with(self::stringContains("isJoinable"));
		$arena = self::createNewArena(joinable: false);
		$matchmaker = new LocalMatchmaker($this->arenas, new TestArenaFactory(static fn() : Arena => $arena), $logger);

		self::assertSame(StandardRefusal::ERROR, $this->send($matchmaker, new JoinRequest(new TestPlayer(1))));
		self::assertTrue($arena->closed);
	}

	public function testMatchesThatAreOverDoNotCountForTheLimit() : void{
		$world = $this->createStub(World::class);
		$matchmaker = (new LocalMatchmaker($this->arenas, new TestArenaFactory(static fn() : Arena => new TestArena(null, new TestPhase("waiting"), 1, world: $world)), $this->createStub(Logger::class)))->setMaxArenas(1);
		$this->send($matchmaker, new JoinRequest($alice = new TestPlayer(1)));
		$first = $this->arenas->getArenaByPlayer($alice) ?? self::fail("Alice must be inside");
		$first->getLifecycle()->notifyMatchStart();

		self::assertFalse($matchmaker->canCreateArena());
		self::assertSame(StandardRefusal::ARENA_FULL, $this->send($matchmaker, new JoinRequest($bob = new TestPlayer(2))));
		$first->getLifecycle()->notifyMatchEnd([]);
		self::assertTrue($matchmaker->canCreateArena());
		self::assertSame(JoinResult::JOINED, $this->send($matchmaker, new JoinRequest($bob)));
		self::assertCount(2, $this->arenas->getArenas());
	}

	public function testAFactoryCanSayThatNoMatchIsPossible() : void{
		$factory = new TestArenaFactory(static fn() : Arena => self::createNewArena());
		$factory->canCreateArena = false;
		$matchmaker = new LocalMatchmaker($this->arenas, $factory, $this->createStub(Logger::class));

		self::assertFalse($matchmaker->canCreateArena());
		self::assertSame(StandardRefusal::NO_ARENA_AVAILABLE, $this->send($matchmaker, new JoinRequest(new TestPlayer(1))));
	}

	public function testAGameCanRankItsMatches() : void{
		$solo = $this->createArena(options: [TestMode::SOLO]);
		$fuller = $this->createArena(options: [TestMode::DUOS]);
		$emptier = $this->createArena(options: [TestMode::DUOS]);
		$fuller->addPlayer(new TestPlayer(1));
		$player = new TestPlayer(2);
		$matchmaker = $this->createMatchmaker()->setRanking(static function(Arena $arena, array $playerIds) use ($player) : int{
			self::assertEquals([$player->getUniqueId()], $playerIds);
			return -count($arena->getPlayers());
		});
		$preferences = (new JoinPreferences())->withPreferred(TestMode::DUOS);

		self::assertSame($emptier, $matchmaker->holdPlaces(new HoldRequest([$player->getUniqueId()], $preferences)));
		$this->send($matchmaker, new JoinRequest($player, preferences: $preferences));
		self::assertSame($emptier, $this->arenas->getArenaByPlayer($player));
		self::assertCount(0, $solo->getPlayers(), "what they prefer goes first");
	}

	public function testWhoeverWatchedTheMatchStaysWithTheirParty() : void{
		$arena = $this->createArena();
		$leader = new TestPlayer(1);
		$watching = new TestPlayer(2);
		$member = new TestPlayer(3);
		$arena->addSpectator($watching);

		self::assertSame(JoinResult::JOINED, (new ArenaDestination($this->arenas, $arena))->send([$leader, $watching, $member]));
		self::assertCount(1, $arena->getPlayers()->getGroups());
	}
}
