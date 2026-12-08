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

namespace IvanCraft623\Ludus\join\network;

use IvanCraft623\Ludus\arena\phase\TestPhase;
use IvanCraft623\Ludus\arena\TestArena;
use IvanCraft623\Ludus\join\HoldRequest;
use IvanCraft623\Ludus\join\JoinDestination;
use IvanCraft623\Ludus\join\JoinResult;
use IvanCraft623\Ludus\join\JoinSettings;
use IvanCraft623\Ludus\join\LocalMatchmaker;
use IvanCraft623\Ludus\join\network\message\MatchSearch;
use IvanCraft623\Ludus\join\network\message\PlaceRelease;
use IvanCraft623\Ludus\join\network\message\PlaceRequest;
use IvanCraft623\Ludus\join\network\message\PlaceResponse;
use IvanCraft623\Ludus\join\network\message\SearchCancellation;
use IvanCraft623\Ludus\join\StandardRefusal;
use IvanCraft623\Ludus\lobby\ServerLobby;
use IvanCraft623\Ludus\option\JoinPreferences;
use IvanCraft623\Ludus\option\TestMode;
use IvanCraft623\Ludus\testing\TestPlayer;
use PHPUnit\Framework\TestCase;
use pocketmine\world\WorldManager;
use Ramsey\Uuid\Uuid;
use function array_slice;
use function array_unique;
use function array_values;
use const PHP_INT_MAX;

final class NetworkTest extends TestCase{

	private TestNetwork $network;
	private TestServer $lobby;

	protected function setUp() : void{
		$this->network = new TestNetwork();
		$this->lobby = $this->addServer("lobby", 0);
	}

	private function createLobby() : ServerLobby{
		return new ServerLobby($this->createStub(WorldManager::class));
	}

	private function addServer(string $name, int $maxArenas = 2) : TestServer{
		return $this->network->addServer($name, $maxArenas, $this->createLobby());
	}

	/**
	 * Someone in the lobby asks for a match, and the service answers.
	 */
	private function search(int $playerId, JoinPreferences $preferences = new JoinPreferences(), ?string $code = null) : TestPlayer{
		$player = new TestPlayer($playerId);
		$this->lobby->joinService->join($player, $preferences, $code);
		$this->network->answer();

		return $player;
	}

	public function testAPartyGoesToTheSameMatchEvenIfTheyArriveOneByOne() : void{
		$games = $this->addServer("games");
		$leader = new TestPlayer(1);
		$member = new TestPlayer(2);
		$this->network->update();

		self::assertSame(JoinResult::SEARCHING, $this->lobby->joinService->joinGroup([$leader, $member], (new JoinPreferences())->withRequired(TestMode::DUOS)));
		$this->network->answer();
		self::assertSame([JoinResult::SEARCHING, JoinResult::TRANSFERRED], $this->lobby->results);
		self::assertSame(["games", "games"], [$leader->transferredTo, $member->transferredTo]);

		$first = $games->connect(1);
		$second = $games->connect(2);
		$arena = $games->arenas->getArenaByPlayer($first);
		self::assertSame([[$first, $second]], $arena?->getPlayers()->getGroups());
		self::assertSame(TestMode::DUOS, $arena->getJoinProperties()->getOption(TestMode::class));
		self::assertSame([TestMode::DUOS], $games->joinService->getLastPreferences($first)->getRequired(TestMode::class), "to play the same again");
	}

	public function testTwoServersCannotTakeTheSameLastPlace() : void{
		$games = $this->addServer("games", 1);
		$otherLobby = $this->addServer("lobby2", 0);
		$games->localMatchmaker->holdPlaces(new HoldRequest([(new TestPlayer(9))->getUniqueId()]));
		$games->connect(9);
		$this->network->update();

		// Both choose with the same old data, where there is one place left.
		$this->lobby->joinService->join(new TestPlayer(1));
		$otherLobby->joinService->join(new TestPlayer(2));
		$this->network->answer();

		self::assertSame([JoinResult::SEARCHING, JoinResult::TRANSFERRED], $this->lobby->results);
		self::assertSame([JoinResult::SEARCHING, StandardRefusal::ARENA_FULL], $otherLobby->results);
		$games->connect(1);
		self::assertSame([[9, 1]], $games->getPlayerIds());
	}

	public function testAServerThatDoesNotAnswerIsSkipped() : void{
		$this->addServer("broken");
		$this->addServer("games");
		$this->network->update();
		$this->network->setSilent("broken");

		self::assertSame("games", $this->search(1)->transferredTo);
	}

	public function testACancelledSearchLeavesTheQueue() : void{
		$this->addServer("games");
		$player = new TestPlayer(1);
		$this->network->update();

		$this->lobby->joinService->join($player);
		self::assertSame(1, $this->network->getQueueSize());
		$this->lobby->joinService->cancelSearch($player);
		self::assertSame(0, $this->network->getQueueSize());
	}

	public function testNobodyWaitsForeverWhenTheServiceIsDown() : void{
		$this->network->setSilent("lobby");
		$player = new TestPlayer(1);
		$this->lobby->joinService->join($player);

		$this->lobby->joinService->expireSearches();
		self::assertTrue($this->lobby->joinService->isSearching($player));
		$this->lobby->now += JoinSettings::DEFAULT_SEARCH_TIMEOUT_SECONDS;
		$this->lobby->joinService->expireSearches();
		self::assertSame([JoinResult::SEARCHING, StandardRefusal::SEARCH_TIMED_OUT], $this->lobby->results);
		self::assertFalse($this->lobby->joinService->isSearching($player));
	}

	public function testAServiceThatRestartsSoonKnowsEverythingAgain() : void{
		$this->addServer("games");
		$this->network->update();
		$this->network->restart();
		$this->search(1);
		self::assertSame([JoinResult::SEARCHING, StandardRefusal::ARENA_FULL], $this->lobby->results);

		$this->network->update();
		self::assertSame("games", $this->search(1)->transferredTo);
	}

	public function testAMatchThatStartsWhileSomeoneIsOnTheWay() : void{
		$games = $this->addServer("games");
		$this->network->update();
		$this->search(1, (new JoinPreferences())->withRequired(TestMode::DUOS));

		$arena = $games->arenas->getArenas()[0];
		self::assertInstanceOf(TestArena::class, $arena);
		$arena->setPhase(new TestPhase("ingame", false));

		// This server sends whoever connects to a match, so they look for another one with what they had asked for.
		$player = $games->connect(1, true);
		self::assertNull($games->arenas->getArenaByPlayer($player));
		$this->network->update();
		$this->network->answer();
		self::assertNull($player->transferredTo, "the new match is on the same server");
		self::assertTrue($arena->closed); // nobody else was coming
		self::assertSame(TestMode::DUOS, $games->arenas->getArenaByPlayer($player)?->getJoinProperties()->getOption(TestMode::class));
	}

	public function testRematchesGoToOtherServersWhenThisOneIsShuttingDown() : void{
		$old = $this->addServer("old");
		$new = $this->addServer("new");
		$old->localMatchmaker->holdPlaces(new HoldRequest([(new TestPlayer(1))->getUniqueId(), (new TestPlayer(2))->getUniqueId()]));
		$players = [$old->connect(1), $old->connect(2)];
		$finished = $old->arenas->getArenaByPlayer($players[0]);
		self::assertInstanceOf(TestArena::class, $finished);
		$finished->getPlayers()->moveToSpectators($players[1]);
		$finished->setPhase(new TestPhase("ending", false));

		$old->localMatchmaker->setAcceptingJoins(false);
		$this->network->update();
		foreach($finished->getPlayers()->getGroups() as $group){
			$old->joinService->joinGroup($group, $old->joinService->getLastPreferences($group[0]));
		}
		self::assertSame($finished, $old->arenas->getArenaByPlayer($players[0]));
		self::assertSame(1, $this->network->getQueueSize(), "one search for the whole group, even if one of them had died");
		$this->network->answer();

		self::assertSame(["new", "new"], [$players[0]->transferredTo, $players[1]->transferredTo]);
		$new->connect(1);
		$new->connect(2);
		self::assertSame([[1, 2]], $new->getPlayerIds());

		$finished->close();
		self::assertSame([], $old->arenas->getArenas());
	}

	public function testARematchOnTheSameServerDoesNotConnectAgain() : void{
		$games = $this->addServer("games");
		$games->localMatchmaker->holdPlaces(new HoldRequest([(new TestPlayer(1))->getUniqueId()]));
		$player = $games->connect(1);
		$finished = $games->arenas->getArenaByPlayer($player);
		self::assertInstanceOf(TestArena::class, $finished);
		$finished->setPhase(new TestPhase("ending", false));

		$this->network->update();
		$games->joinService->joinGroup([$player]);
		$this->network->answer();

		self::assertNull($player->transferredTo);
		self::assertNotSame($finished, $games->arenas->getArenaByPlayer($player));
		self::assertCount(0, $games->arenas->getArenaByPlayer($player)?->getPlayers()->getHeldPlaces() ?? []);
	}

	public function testWhoeverIsInTheBestMatchStaysThereWithoutHoldingAnotherPlace() : void{
		$games = $this->addServer("games", 1);
		$games->localMatchmaker->holdPlaces(new HoldRequest([(new TestPlayer(1))->getUniqueId()]));
		$player = $games->connect(1);
		$this->network->update();

		$games->joinService->join($player);
		$this->network->answer();

		self::assertSame(JoinResult::ALREADY_IN_ARENA, $games->results[2]);
		self::assertSame(TestServer::ARENA_SIZE - 1, $games->arenas->getArenaByPlayer($player)?->getRemainingSlots());
	}

	public function testPlacesOfThoseWhoNeverArriveAreGivenBack() : void{
		$games = $this->addServer("games", 1);
		$this->network->update();
		$this->search(1);
		self::assertCount(1, $games->arenas->getArenas());

		$games->tickSeconds(LocalMatchmaker::DEFAULT_HOLD_SECONDS);
		self::assertCount(0, $games->arenas->getArenas());
		$games->connect(1);
		self::assertSame([], $games->getPlayerIds());
	}

	public function testPrivateMatchesOnAnotherServer() : void{
		$games = $this->addServer("games", 1);
		$this->network->update();
		$this->lobby->joinService->joinNewPrivateArena(new TestPlayer(1));
		$this->network->answer();
		self::assertSame("ABCDE", $games->arenas->getArenaByPlayer($games->connect(1))?->getCode());
		$this->network->update();

		$this->search(2);
		$this->search(2, code: "ZZZZZ");
		self::assertSame([StandardRefusal::ARENA_FULL, JoinResult::SEARCHING, StandardRefusal::CODE_NOT_FOUND], array_slice($this->lobby->results, 3));

		self::assertSame("games", $this->search(2, code: "abcde")->transferredTo);
		$games->connect(2);
		self::assertSame([[1, 2]], $games->getPlayerIds());
	}

	public function testAnOptionTheServerDoesNotHaveIsRefused() : void{
		$games = $this->addServer("games");
		$this->network->update();

		$this->search(1, (new JoinPreferences())->withRequired(new AnnouncedOption(TestMode::TYPE_ID, "Squads")));
		self::assertSame([JoinResult::SEARCHING, StandardRefusal::ARENA_FULL], $this->lobby->results);

		$this->search(1, (new JoinPreferences())->withRequired(new AnnouncedOption(TestMode::TYPE_ID, "Squads"), new AnnouncedOption(TestMode::TYPE_ID, "duos")));
		self::assertSame(TestMode::DUOS, $games->arenas->getArenas()[0]->getJoinProperties()->getOption(TestMode::class));
	}

	public function testALobbyCanTalkStraightToAGame() : void{
		$toGames = new TestChannel();
		$toLobby = new TestChannel();
		$lobby = new TestServer("lobby", 0, $toGames, $this->createLobby());
		$games = new TestServer("games", 1, $toLobby, $this->createLobby());
		$toGames->receiver = $games->connection->receive(...);
		$toLobby->receiver = $lobby->connection->receive(...);
		$player = new TestPlayer(1);

		self::assertSame(JoinResult::TRANSFERRED, $lobby->joinService->joinNewPrivateArena($player));
		self::assertSame("games", $player->transferredTo);
		self::assertSame(StandardRefusal::CODE_NOT_FOUND, $lobby->joinService->join(new TestPlayer(2), code: "ZZZZZ"));
		self::assertSame(JoinResult::TRANSFERRED, $lobby->joinService->join(new TestPlayer(2), code: "abcde"));
		self::assertSame(StandardRefusal::ARENA_FULL, $lobby->joinService->join(new TestPlayer(3)));
	}

	public function testAMatchWithoutALimitOfPlayersCanBeAnnounced() : void{
		$channel = new TestChannel();
		$server = new TestServer("games", 1, $channel, $this->createLobby());
		$server->arenas->registerArena(new TestArena(null, new TestPhase("open"), PHP_INT_MAX));
		$directory = new GameDirectory();
		$connection = new NetworkConnection(new TestChannel(), new \SimpleLogger());
		$directory->listen($connection);
		$channel->receiver = $connection->receive(...);

		$server->game->sendStatus();
		$status = $directory->getServers(TestServer::GAME_ID)[0]->status->arenas[0];
		self::assertSame(2 ** 31 - 1, $status->remainingSlots, "other languages can't read bigger numbers");
	}

	public function testAPublicMatchWithACodeIsFoundWithAndWithoutIt() : void{
		$games = $this->addServer("games", 1);
		$arena = new TestArena(null, new TestPhase("waiting"), 2, "QWERT");
		$arena->private = false;
		$games->arenas->registerArena($arena);
		$this->network->update();

		self::assertSame("games", $this->search(1)->transferredTo);
		self::assertSame("games", $this->search(2, code: "qwert")->transferredTo);
		self::assertCount(2, $arena->getPlayers()->getHeldPlaces());
	}

	public function testPlacesAreFreedWhenTheGroupIsNoLongerComing() : void{
		$channel = new TestChannel();
		$server = new TestServer("games", 1, $channel, $this->createLobby());
		$service = new NetworkConnection(new TestChannel($server->connection->receive(...)), new \SimpleLogger());
		$requestId = Uuid::uuid4();
		$searchId = Uuid::uuid4();
		$playerIds = [(new TestPlayer(1))->getUniqueId()];

		$service->send(new PlaceRequest($requestId, TestServer::GAME_ID, $playerIds));
		self::assertCount(1, $server->arenas->getArenas());
		$service->send(new PlaceRelease($requestId));
		self::assertCount(0, $server->arenas->getArenas(), "it was created only for them");

		// Without a service, the lobby cancels its own search.
		$service->send(new MatchSearch($searchId, TestServer::GAME_ID, $playerIds));
		self::assertCount(1, $server->arenas->getArenas());
		$service->send(new SearchCancellation($searchId));
		self::assertCount(0, $server->arenas->getArenas());
	}

	public function testASearchSurvivesARestartOfTheService() : void{
		$this->addServer("games");
		$player = new TestPlayer(1);
		$this->lobby->joinService->join($player);
		$this->network->restart();
		$this->network->update();
		self::assertSame(0, $this->network->getQueueSize());

		$this->lobby->matchmaker->resendSearches();
		self::assertSame(0, $this->network->getQueueSize(), "it is too soon");
		$this->lobby->now += 5;
		$this->lobby->matchmaker->resendSearches();
		$this->network->answer();
		self::assertSame("games", $player->transferredTo);
	}

	public function testPlacesAreFreedIfTheGroupCannotChangeServers() : void{
		$games = $this->addServer("games");
		$this->network->update();
		$destination = $this->createStub(JoinDestination::class);
		$destination->method("send")->willReturn(StandardRefusal::ERROR);
		$addresses = [];
		$this->lobby->matchmaker->setDestinationFactory(static function(ServerAddress $server) use ($destination, &$addresses) : JoinDestination{
			$addresses[] = $server->address;
			return $destination;
		});

		$this->search(1);
		self::assertSame(["games"], $addresses);
		self::assertSame([JoinResult::SEARCHING, StandardRefusal::ERROR], $this->lobby->results);
		self::assertCount(0, $games->arenas->getArenas(), "it was created only for them");
	}

	public function testARepeatedRequestDoesNotHoldMorePlaces() : void{
		$channel = new TestChannel();
		$server = new TestServer("games", 2, $channel, $this->createLobby());
		/** @var list<?string> $arenaIds */
		$arenaIds = [];
		$service = new NetworkConnection(new TestChannel($server->connection->receive(...)), new \SimpleLogger());
		$service->addHandler(PlaceResponse::class, static function(PlaceResponse $response) use (&$arenaIds) : void{
			$arenaIds[] = $response->arenaId?->toString();
		});
		$channel->receiver = $service->receive(...);
		$request = new PlaceRequest(Uuid::uuid4(), TestServer::GAME_ID, [(new TestPlayer(1))->getUniqueId()], private: true);

		$service->send($request);
		$service->send($request);
		$player = $server->connect(1);
		$service->send($request);

		$arena = $server->arenas->getArenaByPlayer($player);
		self::assertSame([$arena?->getUniqueId()->toString()], array_values(array_unique($arenaIds)));
		self::assertCount(3, $arenaIds);
		self::assertCount(1, $server->arenas->getArenas());
		self::assertCount(0, $arena?->getPlayers()->getHeldPlaces() ?? []);
	}

	public function testATooBigGroupDoesNotCreateAMatch() : void{
		$channel = new TestChannel();
		$server = new TestServer("games", 1, $channel, $this->createLobby());
		$responses = [];
		$service = new NetworkConnection(new TestChannel($server->connection->receive(...)), new \SimpleLogger());
		$service->addHandler(PlaceResponse::class, static function(PlaceResponse $response) use (&$responses) : void{
			$responses[] = $response->refusal;
		});
		$directory = new GameDirectory();
		$directory->listen($service);
		$channel->receiver = $service->receive(...);
		$playerIds = [];
		for($id = 1; $id <= TestServer::ARENA_SIZE + 1; $id++){
			$playerIds[] = (new TestPlayer($id))->getUniqueId();
		}

		$service->send(new PlaceRequest(Uuid::uuid4(), TestServer::GAME_ID, $playerIds));
		self::assertSame([StandardRefusal::PARTY_TOO_LARGE], $responses);

		$server->game->sendStatus();
		$game = $directory->getServers(TestServer::GAME_ID)[0];
		self::assertTrue($game->canCreateArena(new JoinPreferences(), TestServer::ARENA_SIZE));
		self::assertFalse($game->canCreateArena(new JoinPreferences(), TestServer::ARENA_SIZE + 1), "so the service does not ask it");
	}

	public function testWhoeverDisconnectedGoesBackToTheirMatch() : void{
		$games = $this->addServer("games");
		$this->network->update();
		$this->search(1);
		$player = $games->connect(1);
		$arena = $games->arenas->getArenaByPlayer($player);
		self::assertInstanceOf(TestArena::class, $arena);
		$arena->setPhase(new TestPhase("ingame", false));
		$arena->getPlayers()->getHeldPlaces()->holdForReturn($player, 30);
		$arena->removePlayerWithoutTeleport($player);
		$this->network->update();

		self::assertSame("games", $this->search(2)->transferredTo);
		self::assertCount(2, $games->arenas->getArenas(), "nobody else can enter");
		$this->search(1);
		$returned = $games->connect(1);
		self::assertSame($arena, $games->arenas->getArenaByPlayer($returned));
	}

	public function testACancelledSearchDoesNotTakeAwayThePlaceOfWhoeverDisconnected() : void{
		$games = $this->addServer("games");
		$player = new TestPlayer(1);
		$arena = new TestArena(null, new TestPhase("ingame", false));
		$games->arenas->registerArena($arena);
		$arena->getPlayers()->getHeldPlaces()->holdForReturn($player, 1);
		$requestId = Uuid::uuid4();

		self::assertSame($arena, $games->localMatchmaker->holdPlaces(new HoldRequest([$player->getUniqueId()], seconds: 5, requestId: $requestId)));
		$games->localMatchmaker->releasePlaces($requestId);
		$games->tickSeconds(4);
		self::assertTrue($arena->getPlayers()->getHeldPlaces()->isReturning($player->getUniqueId()), "with time to arrive");
		$games->tickSeconds(1);
		self::assertFalse($arena->getPlayers()->getHeldPlaces()->isReturning($player->getUniqueId()));
	}
}
