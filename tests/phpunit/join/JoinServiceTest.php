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

use Closure;
use IvanCraft623\Ludus\arena\ArenaManager;
use IvanCraft623\Ludus\arena\phase\TestPhase;
use IvanCraft623\Ludus\arena\TestArena;
use IvanCraft623\Ludus\arena\TestBaseArena;
use IvanCraft623\Ludus\lobby\ServerLobby;
use IvanCraft623\Ludus\option\JoinPreferences;
use IvanCraft623\Ludus\option\TestMode;
use IvanCraft623\Ludus\testing\TestPlayer;
use Logger;
use PHPUnit\Framework\TestCase;
use pocketmine\player\Player;
use pocketmine\promise\PromiseResolver;
use pocketmine\world\WorldManager;
use function array_column;

final class JoinServiceTest extends TestCase{

	private ArenaManager $arenas;
	private float $now = 100.0;
	/** @var list<array{string, JoinResult|JoinRefusal}> */
	private array $results = [];
	/** @var list<string> */
	private array $sentToLobby = [];

	protected function setUp() : void{
		$this->arenas = new ArenaManager();
	}

	private function createArena(int $maxPlayers = 4, bool $joinable = true) : TestArena{
		$arena = new TestArena(null, new TestPhase("waiting", $joinable), $maxPlayers);
		$this->arenas->registerArena($arena);

		return $arena;
	}

	/**
	 * @param ?Closure(Player) : ?list<Player> $partyResolver
	 */
	private function createService(Matchmaker $matchmaker, ?Closure $partyResolver = null) : JoinService{
		$lobby = new ServerLobby($this->createStub(WorldManager::class));
		$lobby->setHandler(function(Player $player) : void{
			$this->sentToLobby[] = $player->getName();
		});

		return new JoinService(
			$this->arenas,
			$matchmaker,
			$lobby,
			(new JoinSettings(function(Player $player, JoinResult|JoinRefusal $result) : void{
				$this->results[] = [$player->getName(), $result];
			}))
				->setMaxPartySize(3)
				->setPartyResolver($partyResolver ?? static fn(Player $player) : array => [$player])
				->setPermission("game.join")
				->setFilterParser(static fn(string $filter) : JoinPreferences|JoinRefusal => $filter === "duos" ? (new JoinPreferences())->withRequired(TestMode::DUOS) : StandardRefusal::UNKNOWN_OPTION),
			$this->createStub(Logger::class),
			fn() : float => $this->now
		);
	}

	private function createLocalMatchmaker() : LocalMatchmaker{
		return new LocalMatchmaker($this->arenas, new TestArenaFactory(static fn() : JoinRefusal => StandardRefusal::ARENA_FULL), $this->createStub(Logger::class));
	}

	/**
	 * A matchmaker that always answers the same.
	 */
	private function createMatchmaker(JoinDestination $destination) : Matchmaker{
		/** @var PromiseResolver<JoinDestination|JoinRefusal> $resolver */
		$resolver = new PromiseResolver();
		$resolver->resolve($destination);
		$matchmaker = $this->createStub(Matchmaker::class);
		$matchmaker->method("findDestination")->willReturn($resolver->getPromise());

		return $matchmaker;
	}

	private function createPlayer(int $id, string $name, bool $allowed = true) : TestPlayer{
		return new TestPlayer($id, $name, ["game.join" => $allowed]);
	}

	public function testASearchEndsWhenItsTimeIsOver() : void{
		$matchmaker = new TestMatchmaker();
		$alice = $this->createPlayer(1, "Alice");
		$bob = $this->createPlayer(2, "Bob");
		$carol = $this->createPlayer(3, "Carol");
		$service = $this->createService($matchmaker, partyResolver: static fn(Player $player) : array => $player === $alice ? [$alice, $bob] : [$player]);

		$service->join($alice, timeoutSeconds: 5);
		$service->join($carol);
		$this->results = [];
		$this->now += 4.9;
		$service->expireSearches();
		self::assertTrue($service->isSearching($alice));

		$this->now += 0.1;
		$service->expireSearches();
		self::assertFalse($service->isSearching($bob));
		self::assertTrue($service->isSearching($carol));
		self::assertSame([$matchmaker->requests[0]], $matchmaker->cancelled);
		self::assertSame([["Alice", StandardRefusal::SEARCH_TIMED_OUT]], $this->results, "the group is told once");

		$matchmaker->resolvers[0]->resolve(new ArenaDestination($this->arenas, $this->createArena()));
		self::assertNull($this->arenas->getArenaByPlayer($alice), "a late answer moves nobody");

		$this->now += JoinSettings::DEFAULT_SEARCH_TIMEOUT_SECONDS;
		$service->expireSearches();
		self::assertFalse($service->isSearching($carol));
	}

	public function testCooldownAndPartyLeader() : void{
		$arena = $this->createArena();
		$leader = $this->createPlayer(1, "Leader");
		$member = $this->createPlayer(2, "Member");
		$service = $this->createService($this->createLocalMatchmaker(), partyResolver: static fn(Player $player) : ?array => $player === $leader ? [$leader, $member] : null);

		self::assertSame(StandardRefusal::NOT_PARTY_LEADER, $service->join($member));
		self::assertSame(StandardRefusal::COOLDOWN, $service->join($member));
		self::assertSame(JoinResult::JOINED, $service->join($leader));
		self::assertSame([[$leader, $member]], $arena->getPlayers()->getGroups());
		$this->now += 1.0;
		self::assertSame(JoinResult::ALREADY_IN_ARENA, $service->join($leader));
	}

	public function testRefusesGroupsThatCannotPlay() : void{
		$service = $this->createService($this->createLocalMatchmaker());
		$leader = $this->createPlayer(1, "Leader");
		$guest = $this->createPlayer(2, "Guest", false);

		self::assertSame(StandardRefusal::PARTY_MEMBER_NO_PERMISSION, $service->joinGroup([$leader, $guest]));
		self::assertSame(StandardRefusal::NO_PERMISSION, $service->joinGroup([$guest, $leader]));
		$this->now += 5.0;
		self::assertSame(StandardRefusal::PARTY_TOO_LARGE, $service->joinGroup([$leader, $this->createPlayer(3, "A"), $this->createPlayer(4, "B"), $this->createPlayer(5, "C")]));
	}

	public function testPlayersStayInTheirMatchUntilThereIsAnAnswer() : void{
		$matchmaker = new TestMatchmaker();
		$service = $this->createService($matchmaker);
		$old = $this->createArena(joinable: false);
		$new = $this->createArena();
		$player = $this->createPlayer(1, "Alice");
		$old->getPlayers()->addActivePlayer($player);
		$preferences = (new JoinPreferences())->withPreferred(TestMode::DUOS);

		self::assertSame(JoinResult::SEARCHING, $service->join($player, $preferences));
		self::assertTrue($service->isSearching($player));
		self::assertSame($old, $this->arenas->getArenaByPlayer($player));

		$matchmaker->resolvers[0]->resolve(new ArenaDestination($this->arenas, $new));
		self::assertFalse($service->isSearching($player));
		self::assertSame($new, $this->arenas->getArenaByPlayer($player));
		self::assertSame($preferences, $service->getLastPreferences($player));
		self::assertSame([["Alice", JoinResult::SEARCHING], ["Alice", JoinResult::JOINED]], $this->results);
	}

	public function testANewSearchReplacesThePreviousOne() : void{
		$matchmaker = new TestMatchmaker();
		$service = $this->createService($matchmaker);
		$first = $this->createArena();
		$second = $this->createArena();
		$player = $this->createPlayer(1, "Alice");

		$service->join($player);
		$this->now += 1.0;
		$service->join($player);
		self::assertSame([$matchmaker->requests[0]], $matchmaker->cancelled);

		$matchmaker->resolvers[0]->resolve(new ArenaDestination($this->arenas, $first));
		self::assertNull($this->arenas->getArenaByPlayer($player));
		$matchmaker->resolvers[1]->resolve(new ArenaDestination($this->arenas, $second));
		self::assertSame($second, $this->arenas->getArenaByPlayer($player));
	}

	public function testCancellingEndsTheSearchOfTheWholeGroup() : void{
		$matchmaker = new TestMatchmaker();
		$service = $this->createService($matchmaker);
		$arena = $this->createArena();
		$leader = $this->createPlayer(1, "Leader");
		$member = $this->createPlayer(2, "Member");

		$service->joinGroup([$leader, $member]);
		self::assertTrue($service->cancelSearch($member));
		self::assertFalse($service->cancelSearch($leader));
		$matchmaker->resolvers[0]->resolve(new ArenaDestination($this->arenas, $arena));

		self::assertCount(0, $arena->getPlayers());
		self::assertSame([["Leader", JoinResult::SEARCHING], ["Leader", StandardRefusal::SEARCH_CANCELLED]], $this->results);
	}

	public function testTheGroupIsToldWhenItsLeaderDisconnects() : void{
		$service = $this->createService(new TestMatchmaker());
		$leader = $this->createPlayer(1, "Leader");
		$member = $this->createPlayer(2, "Member");

		$service->joinGroup([$leader, $member]);
		$service->handleQuit($leader);

		self::assertFalse($service->isSearching($member));
		self::assertSame([["Leader", JoinResult::SEARCHING], ["Member", StandardRefusal::SEARCH_CANCELLED]], $this->results);
	}

	public function testAFailedAnswerLeavesPlayersWhereTheyWere() : void{
		$matchmaker = new TestMatchmaker();
		$service = $this->createService($matchmaker);
		$old = $this->createArena(joinable: false);
		$full = $this->createArena(0);
		$player = $this->createPlayer(1, "Alice");
		$old->getPlayers()->addActivePlayer($player);

		$service->join($player);
		$matchmaker->resolvers[0]->reject();
		$this->now += 1.0;
		$service->join($player);
		$matchmaker->resolvers[1]->resolve(new ArenaDestination($this->arenas, $full));

		self::assertSame($old, $this->arenas->getArenaByPlayer($player));
		self::assertSame([], $this->sentToLobby);
		self::assertSame([JoinResult::SEARCHING, StandardRefusal::ERROR, JoinResult::SEARCHING, StandardRefusal::ARENA_FULL], array_column($this->results, 1));
	}

	public function testWhoeverLeftTheirMatchAndCannotEnterGoesToTheLobby() : void{
		$service = $this->createService($this->createLocalMatchmaker());
		$old = $this->createArena(joinable: false);
		$broken = $this->createArena();
		$broken->failAddAfterCount = 0;
		$player = $this->createPlayer(1, "Alice");
		$old->getPlayers()->addActivePlayer($player);

		self::assertSame(StandardRefusal::ERROR, $service->join($player));
		self::assertSame(["Alice"], $this->sentToLobby);
	}

	public function testArrivalsWithoutAMatchGoBackToTheLobby() : void{
		$service = $this->createService($this->createLocalMatchmaker());
		$alice = $this->createPlayer(1, "Alice");
		$bob = $this->createPlayer(2, "Bob");

		$service->handleArrival($alice);
		self::assertSame([], $this->results);
		$service->handleArrival($alice, true);
		self::assertSame(["Alice"], $this->sentToLobby);

		$arena = $this->createArena();
		$service->handleArrival($bob, true);
		self::assertSame($arena, $this->arenas->getArenaByPlayer($bob));
		self::assertSame(["Alice"], $this->sentToLobby);
	}

	public function testWhoeverArrivesAfterTheirMatchStartedGoesToTheLobby() : void{
		$arena = $this->createArena(joinable: false);
		$service = $this->createService($this->createLocalMatchmaker());
		$alice = $this->createPlayer(1, "Alice");
		$arena->getPlayers()->getHeldPlaces()->holdPlaces([$alice->getUniqueId()], 15);

		$service->handleArrival($alice);

		self::assertCount(1, $this->results);
		self::assertNotSame(JoinResult::JOINED, $this->results[0][1]);
		self::assertSame(["Alice"], $this->sentToLobby);

		$service->handleArrival($this->createPlayer(2, "Bob"));
		self::assertSame(["Alice"], $this->sentToLobby, "players without a place are left alone");
	}

	public function testCancellingTheSearchOfWhoeverCameOnlyToPlayTakesThemToTheLobby() : void{
		$service = $this->createService(new TestMatchmaker());
		$alice = $this->createPlayer(1, "Alice");
		$bob = $this->createPlayer(2, "Bob");

		$service->handleArrival($alice, true);
		self::assertTrue($service->cancelSearch($alice));
		self::assertSame(["Alice"], $this->sentToLobby);

		$service->join($bob);
		self::assertTrue($service->cancelSearch($bob));
		self::assertSame(["Alice"], $this->sentToLobby, "whoever was already in the lobby stays where they are");
	}

	public function testWhoeverDisconnectsWhileSearchingIsNotSentToTheLobby() : void{
		$service = $this->createService(new TestMatchmaker());
		$alice = $this->createPlayer(1, "Alice");

		$service->handleArrival($alice, true);
		$alice->setOnline(false);
		self::assertTrue($service->cancelSearch($alice));
		self::assertSame([], $this->sentToLobby);
	}

	public function testWatchingAnotherMatchLeavesTheCurrentOne() : void{
		$service = $this->createService($this->createLocalMatchmaker());
		$old = $this->createArena();
		$other = $this->createArena(joinable: false);
		$player = $this->createPlayer(1, "Alice");
		$old->getPlayers()->addActivePlayer($player);

		self::assertSame(JoinResult::SPECTATING, $service->spectate($player, $other));
		self::assertCount(0, $old->getPlayers());
		self::assertTrue($other->getPlayers()->contains($player));
		self::assertFalse($other->getPlayers()->isActivePlayer($player));
		self::assertSame(JoinResult::ALREADY_IN_ARENA, $service->spectate($player, $other));
		self::assertSame([], $this->sentToLobby);
	}

	public function testPrivateAndClosedMatchesCannotBeWatched() : void{
		$service = $this->createService($this->createLocalMatchmaker());
		$old = $this->createArena();
		$private = new TestArena(null, new TestPhase("ingame", false), code: "ABCD");
		$this->arenas->registerArena($private);
		$closed = $this->createArena();
		$closed->close();
		$player = $this->createPlayer(1, "Alice");
		$old->getPlayers()->addActivePlayer($player);

		self::assertSame(StandardRefusal::NOT_SPECTATABLE, $service->spectate($player, $private));
		self::assertSame(StandardRefusal::NOT_SPECTATABLE, $service->spectate($player, $closed));
		self::assertSame($old, $this->arenas->getArenaByPlayer($player));
	}

	public function testWhoeverLeftTheirMatchAndCannotWatchGoesToTheLobby() : void{
		$service = $this->createService($this->createLocalMatchmaker());
		$old = $this->createArena();
		$other = $this->createArena();
		$other->spectatable = false;
		$player = $this->createPlayer(1, "Alice");
		$old->getPlayers()->addActivePlayer($player);

		self::assertSame(StandardRefusal::NOT_SPECTATABLE, $service->spectate($player, $other));
		self::assertSame(["Alice"], $this->sentToLobby);
	}

	public function testWatchingNeedsItsPermission() : void{
		$service = new JoinService(
			$this->arenas,
			$this->createLocalMatchmaker(),
			new ServerLobby($this->createStub(WorldManager::class)),
			(new JoinSettings(static function() : void{}))->setSpectatePermission("game.spectate"),
			$this->createStub(Logger::class)
		);
		$arena = $this->createArena(joinable: false);

		self::assertSame(StandardRefusal::NO_PERMISSION, $service->spectate(new TestPlayer(1, "Alice", ["game.spectate" => false]), $arena));
		self::assertSame(JoinResult::SPECTATING, $service->spectate(new TestPlayer(2, "Bob", ["game.spectate" => true]), $arena));
	}

	public function testWhoeverSearchesOnTheirOwnTellsTheirOldGroup() : void{
		$matchmaker = new TestMatchmaker();
		$service = $this->createService($matchmaker);
		$leader = $this->createPlayer(1, "Leader");
		$member = $this->createPlayer(2, "Member");
		$other = $this->createPlayer(3, "Other");

		$service->joinGroup([$leader, $member, $other]);
		$service->joinGroup([$member]);
		self::assertFalse($service->isSearching($leader));
		self::assertTrue($service->isSearching($member));

		$service->joinGroup([$leader, $other]);
		$service->joinGroup([$leader]);
		self::assertSame([
			["Leader", JoinResult::SEARCHING],
			["Leader", StandardRefusal::SEARCH_CANCELLED],
			["Member", JoinResult::SEARCHING],
			["Leader", JoinResult::SEARCHING],
			["Other", StandardRefusal::SEARCH_CANCELLED],
			["Leader", JoinResult::SEARCHING]
		], $this->results);
	}

	public function testABlankCodeDoesNotFindAPublicMatch() : void{
		$matchmaker = new TestMatchmaker();
		$service = $this->createService($matchmaker);

		self::assertSame(StandardRefusal::CODE_NOT_FOUND, $service->join($this->createPlayer(1, "Alice"), code: " "));
		self::assertSame([], $matchmaker->requests);
	}

	public function testAGroupThatCanNotEnterGoesToTheLobbyOnce() : void{
		$alice = $this->createPlayer(1, "Alice");
		$bob = $this->createPlayer(2, "Bob");
		$lobby = new ServerLobby($this->createStub(WorldManager::class));
		$lobby->setHandler(function(Player $player) : void{
			$this->sentToLobby[] = $player->getName();
		});
		$old = new TestBaseArena($lobby, new TestPhase("waiting"));
		$new = new TestBaseArena($lobby, new TestPhase("waiting"));
		$new->onSpawn = static function(Player $player) use ($new, $bob) : void{
			$new->canSpawn = $player !== $bob;
		};
		$this->arenas->registerArena($old);
		$this->arenas->registerArena($new);
		$service = $this->createService($this->createMatchmaker(new ArenaDestination($this->arenas, $new)));

		$service->joinGroup([$alice, $bob]);
		self::assertSame(["Alice"], $this->sentToLobby, "Bob never moved");

		$this->sentToLobby = [];
		$old->addPlayer($alice);
		$old->addPlayer($bob);
		$service->joinGroup([$alice, $bob]);
		self::assertSame(["Alice", "Bob"], $this->sentToLobby);
		self::assertTrue($new->addPlayer($alice));
		self::assertSame([[$alice]], $new->getPlayers()->getGroups());
	}

	public function testAnEliminatedPlayerDoesNotComeBackByJoining() : void{
		$service = $this->createService($this->createLocalMatchmaker());
		$arena = $this->createArena();
		$alice = $this->createPlayer(1, "Alice");
		$service->join($alice);
		$arena->getPlayers()->moveToSpectators($alice);
		$this->now += 1.0;

		self::assertSame(JoinResult::ALREADY_IN_ARENA, $service->join($alice));
		self::assertTrue($arena->getPlayers()->isSpectator($alice));
	}

	public function testMembersOfAPartyArriveOnTheirOwn() : void{
		$matchmaker = new TestMatchmaker();
		$leader = $this->createPlayer(1, "Leader");
		$member = $this->createPlayer(2, "Member");
		$service = $this->createService($matchmaker, partyResolver: static fn(Player $player) : ?array => $player === $leader ? [$leader, $member] : null);

		$service->handleArrival($member, true);
		$service->handleArrival($leader, true);

		self::assertSame([[$member], [$leader]], array_column($matchmaker->requests, "players"));
		self::assertSame([], $this->sentToLobby);
	}

	public function testWhoeverWatchesAMatchNoLongerSearches() : void{
		$matchmaker = new TestMatchmaker();
		$service = $this->createService($matchmaker);
		$watched = $this->createArena(joinable: false);
		$player = $this->createPlayer(1, "Alice");

		$service->handleArrival($player, true);
		self::assertSame(StandardRefusal::NOT_SPECTATABLE, $service->spectate($player, new TestArena(null, new TestPhase("ingame"), code: "ABCD")));
		self::assertTrue($service->isSearching($player));
		self::assertSame(JoinResult::SPECTATING, $service->spectate($player, $watched));
		self::assertFalse($service->isSearching($player));
		self::assertSame($matchmaker->requests, $matchmaker->cancelled);
		$matchmaker->resolvers[0]->resolve(new ArenaDestination($this->arenas, $this->createArena()));

		self::assertSame($watched, $this->arenas->getArenaByPlayer($player));
		self::assertSame([JoinResult::SEARCHING, StandardRefusal::NOT_SPECTATABLE, JoinResult::SPECTATING], array_column($this->results, 1));
	}

	public function testOnlyThoseWhoAreStillInThePartyGo() : void{
		$matchmaker = new TestMatchmaker();
		$arena = $this->createArena();
		$leader = $this->createPlayer(1, "Leader");
		$member = $this->createPlayer(2, "Member");
		$other = $this->createPlayer(3, "Other");
		/** @var ?list<Player> $party */
		$party = [$leader, $member];
		$service = $this->createService($matchmaker, partyResolver: static function() use (&$party) : ?array{
			return $party;
		});

		$service->join($leader);
		$party = [$leader, $other];
		$matchmaker->resolvers[0]->resolve(new ArenaDestination($this->arenas, $arena));
		self::assertSame([1 => $leader], $arena->getPlayers()->getActivePlayers());
		self::assertSame(["Member", StandardRefusal::SEARCH_CANCELLED], $this->results[1]);

		$this->now += 1.0;
		$service->join($leader);
		$party = null;
		$matchmaker->resolvers[1]->resolve(new ArenaDestination($this->arenas, $this->createArena()));
		self::assertSame(["Leader", StandardRefusal::NOT_PARTY_LEADER], $this->results[4]);
		self::assertSame($arena, $this->arenas->getArenaByPlayer($leader));
	}

	public function testTheMatchmakerKnowsThatNobodyWentWhereItSaid() : void{
		$matchmaker = new TestMatchmaker();
		$service = $this->createService($matchmaker);
		$player = $this->createPlayer(1, "Alice");

		$service->join($player);
		$matchmaker->resolvers[0]->resolve(StandardRefusal::ARENA_FULL);
		self::assertSame([], $matchmaker->cancelled);

		$this->now += 1.0;
		$service->join($player);
		$matchmaker->resolvers[1]->resolve(new ArenaDestination($this->arenas, $this->createArena(0)));
		self::assertSame([$matchmaker->requests[1]], $matchmaker->cancelled);
	}

	public function testATransferThatAnotherPluginCancelsIsAnError() : void{
		$service = $this->createService($this->createMatchmaker(new ServerDestination($this->arenas, "games", 19132)));
		$service->setHandlesArrivals(true);
		$alice = $this->createPlayer(1, "Alice");
		$bob = $this->createPlayer(2, "Bob");
		$alice->canBeTransferred = false;

		self::assertSame(StandardRefusal::ERROR, $service->joinGroup([$alice]));
		self::assertSame(JoinResult::TRANSFERRED, $service->joinGroup([$alice, $bob]));
	}

	public function testServicesThatShareTheirSearchesNeverSearchForTheSamePlayer() : void{
		$searches = new OngoingSearches();
		$spleefMatchmaker = new TestMatchmaker();
		$duelsMatchmaker = new TestMatchmaker();
		$spleef = $this->createService($spleefMatchmaker)->setSearches($searches);
		$duels = $this->createService($duelsMatchmaker)->setSearches($searches);
		$player = $this->createPlayer(1, "Alice");

		$spleef->join($player);
		$duels->join($player);
		self::assertSame($spleefMatchmaker->requests, $spleefMatchmaker->cancelled);

		self::assertTrue($spleef->cancelSearch($player), "either of them can cancel it");
		self::assertSame($duelsMatchmaker->requests, $duelsMatchmaker->cancelled);
		self::assertFalse($duels->isSearching($player));
	}

	public function testASecondListenerLeavesThemInTheirMatch() : void{
		$service = $this->createService($this->createLocalMatchmaker());
		$arena = $this->createArena(joinable: false);
		$player = $this->createPlayer(1, "Alice");

		foreach([[true, false], [false, true]] as $listeners){
			$arena->getPlayers()->getHeldPlaces()->holdForReturn($player, 60);
			foreach($listeners as $findMatch){
				$service->handleArrival($player, $findMatch);
			}
			self::assertSame($arena, $this->arenas->getArenaByPlayer($player));
			$arena->removePlayer($player);
		}
		self::assertSame([], $this->sentToLobby);
		self::assertSame([JoinResult::JOINED, JoinResult::JOINED], array_column($this->results, 1));
	}

	public function testWhoeverReconnectsKeepsTheirPartyAndWhatTheyAskedFor() : void{
		$alice = $this->createPlayer(1, "Alice");
		$bob = $this->createPlayer(2, "Bob");
		$arena = $this->createArena();
		$arena->joinOptions = [TestMode::DUOS];
		$service = $this->createService($this->createLocalMatchmaker(), partyResolver: static fn() : array => [$alice, $bob]);
		$arena->getPlayers()->getLeaveHooks()->add(static fn(Player $player) => $arena->getPlayers()->getHeldPlaces()->holdForReturn($player, 60));

		$service->join($alice, (new JoinPreferences())->withRequired(TestMode::DUOS));
		$arena->removePlayer($alice);
		$arena->removePlayer($bob);
		$service->handleArrival($newBob = $this->createPlayer(2, "Bob"));
		$service->handleArrival($newAlice = $this->createPlayer(1, "Alice"));

		self::assertSame([[$newBob, $newAlice]], $arena->getPlayers()->getGroups());
		self::assertSame([TestMode::DUOS], $service->getLastPreferences($newAlice)->getRequired(TestMode::class));
	}

	public function testAPlaceIsFreedWhenItsPlayerIsRefused() : void{
		$service = $this->createService($this->createLocalMatchmaker());
		$arena = $this->createArena(joinable: false);
		$player = $this->createPlayer(1, "Alice");
		$arena->getPlayers()->getHeldPlaces()->holdPlaces([$player->getUniqueId()], 15);

		$service->handleArrival($player);
		self::assertSame([["Alice", StandardRefusal::ARENA_NOT_JOINABLE]], $this->results);
		self::assertSame(["Alice"], $this->sentToLobby);
		self::assertCount(0, $arena->getPlayers()->getHeldPlaces());
	}

	public function testNobodyIsSentAfterTheyDisconnect() : void{
		$matchmaker = new TestMatchmaker();
		$service = $this->createService($matchmaker);
		$arena = $this->createArena();
		$alice = $this->createPlayer(1, "Alice");
		$bob = $this->createPlayer(2, "Bob");

		$service->joinGroup([$alice, $bob]);
		$alice->setOnline(false);
		$matchmaker->resolvers[0]->resolve(new ArenaDestination($this->arenas, $arena));
		self::assertCount(0, $arena->getPlayers());
		self::assertSame($matchmaker->requests, $matchmaker->cancelled);
		self::assertSame([["Alice", JoinResult::SEARCHING], ["Bob", StandardRefusal::SEARCH_CANCELLED]], $this->results);

		$service->joinGroup([$bob]);
		$bob->setOnline(false);
		$matchmaker->resolvers[1]->resolve(new ArenaDestination($this->arenas, $arena));
		self::assertCount(3, $this->results, "nobody is left to tell");
	}

	public function testWhoeverGoesToAnotherServerHasLeftTheirMatch() : void{
		$service = $this->createService($this->createMatchmaker(new ServerDestination($this->arenas, "games", 19132)));
		$service->setHandlesArrivals(true);
		$arena = $this->createArena();
		$alice = $this->createPlayer(1, "Alice");
		$bob = $this->createPlayer(2, "Bob");
		$bob->canBeTransferred = false;
		$wereOnline = [];
		$arena->getPlayers()->getLeaveHooks()->add(static function(Player $player) use (&$wereOnline) : void{
			$wereOnline[] = $player->isOnline();
		});
		$arena->addPlayer($alice);
		$arena->addPlayer($bob);

		self::assertSame(JoinResult::TRANSFERRED, $service->joinGroup([$alice, $bob]));
		self::assertSame([true, true], $wereOnline, "or the match would think that they disconnected");
		self::assertSame(["Bob"], $this->sentToLobby);
	}

	public function testAProxyCanTakeAMomentToMoveThem() : void{
		$destination = $this->createStub(JoinDestination::class);
		$destination->method("send")->willReturn(JoinResult::TRANSFERRED);
		$service = $this->createService($this->createMatchmaker($destination));
		$arena = $this->createArena();
		$player = $this->createPlayer(1, "Alice");
		$arena->addPlayer($player);

		$service->joinGroup([$player]);
		$arena->close();
		self::assertSame([], $this->sentToLobby);
		self::assertCount(0, $arena->getPlayers());
	}
}
