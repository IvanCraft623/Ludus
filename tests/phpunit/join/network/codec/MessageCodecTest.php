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

namespace IvanCraft623\Ludus\join\network\codec;

use IvanCraft623\Ludus\join\network\AnnouncedOption;
use IvanCraft623\Ludus\join\network\ArenaStatus;
use IvanCraft623\Ludus\join\network\message\GameAnnouncement;
use IvanCraft623\Ludus\join\network\message\MatchSearch;
use IvanCraft623\Ludus\join\network\message\Message;
use IvanCraft623\Ludus\join\network\message\PlaceRelease;
use IvanCraft623\Ludus\join\network\message\PlaceRequest;
use IvanCraft623\Ludus\join\network\message\PlaceResponse;
use IvanCraft623\Ludus\join\network\message\SearchCancellation;
use IvanCraft623\Ludus\join\network\message\SearchResult;
use IvanCraft623\Ludus\join\network\message\ServerStatus;
use IvanCraft623\Ludus\join\network\NetworkConnection;
use IvanCraft623\Ludus\join\network\ServerAddress;
use IvanCraft623\Ludus\join\network\TestChannel;
use IvanCraft623\Ludus\join\network\UnknownRefusal;
use IvanCraft623\Ludus\join\StandardRefusal;
use IvanCraft623\Ludus\map\Map;
use IvanCraft623\Ludus\option\JoinPreferences;
use IvanCraft623\Ludus\option\JoinProperties;
use IvanCraft623\Ludus\option\TestMode;
use Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;
use function array_fill;
use function implode;

final class MessageCodecTest extends TestCase{

	private const UUID = "3f0c8c1e-6a52-4b6b-9f55-0d1c5b1f0a01";

	/**
	 * @return iterable<string, array{Message}>
	 */
	public static function messageProvider() : iterable{
		$id = Uuid::fromString(self::UUID);
		$server = new ServerAddress("play.example.com", 19133);
		$snow = new AnnouncedOption(Map::TYPE_ID, "Snow");
		$desert = new AnnouncedOption(Map::TYPE_ID, "Desert");
		$duos = new AnnouncedOption(TestMode::TYPE_ID, "Duos");
		$preferences = (new JoinPreferences())->withRequired($snow, $desert)->withPreferred($duos);

		yield "announcement" => [new GameAnnouncement("spleef", $server, [$snow, $duos], 4)];
		yield "status" => [new ServerStatus("spleef", $server, true, [
			new ArenaStatus($id, 3, 1, true, (new JoinProperties())->setOption($snow)->setOption($duos)),
			new ArenaStatus($id, 0, 4, false, new JoinProperties(), "ABCDE", returningPlayerIds: [$id])
		])];
		yield "search" => [new MatchSearch($id, "spleef", [$id, $id], $preferences)];
		yield "search by code" => [new MatchSearch($id, "spleef", [$id], code: "ABCDE")];
		yield "search for a private match" => [new MatchSearch($id, "spleef", [$id], private: true)];
		yield "cancellation" => [new SearchCancellation($id)];
		yield "match found" => [SearchResult::found($id, $server, $id)];
		yield "match refused" => [SearchResult::refused($id, StandardRefusal::ARENA_FULL)];
		yield "places in a match" => [new PlaceRequest($id, "spleef", [$id], $preferences, $id)];
		yield "places in a new match" => [new PlaceRequest($id, "spleef", [$id], private: true, data: ["level" => "7"])];
		yield "places held" => [PlaceResponse::held($id, $id)];
		yield "places refused" => [PlaceResponse::refused($id, StandardRefusal::PARTY_TOO_LARGE)];
		yield "places released" => [new PlaceRelease($id)];
	}

	#[DataProvider("messageProvider")]
	public function testMessagesArriveAsTheyWere(Message $message) : void{
		$codec = new MessageCodec();

		self::assertEquals($message, $codec->decode($codec->encode($message)));
	}

	/**
	 * @return iterable<string, array{string, string}>
	 */
	public static function invalidProvider() : iterable{
		$id = self::UUID;

		yield "not JSON" => ["{", "Invalid JSON"];
		yield "not an object" => ["1", "Expected a JSON object"];
		yield "no version" => ["{}", MessageFields::VERSION];
		yield "another version" => ['{"version":99,"message":"search_cancellation"}', "Version 99 is not supported"];
		yield "unknown message" => ['{"version":1,"message":"hello"}', "Unknown message \"hello\""];
		yield "invalid UUID" => ['{"version":1,"message":"search_cancellation","searchId":"1"}', "search_cancellation: searchId has an invalid UUID"];
		yield "missing field" => ['{"version":1,"message":"place_response"}', "requestId must be a string"];
		yield "invalid port" => ['{"version":1,"message":"search_result","searchId":"' . $id . '","address":"play.example.com","port":70000,"arenaId":"' . $id . '"}', "port"];
		yield "no players" => ['{"version":1,"message":"match_search","searchId":"' . $id . '","gameId":"a","playerIds":[]}', "playerIds is empty"];
		yield "too many players" => ['{"version":1,"message":"match_search","searchId":"' . $id . '","gameId":"a","playerIds":["' . implode('","', array_fill(0, MessageReader::MAX_LIST_SIZE + 1, $id)) . '"]}', "has more than"];
		yield "no answer" => ['{"version":1,"message":"search_result","searchId":"' . $id . '","address":"","port":0,"arenaId":"","refusal":""}', "neither a match"];
		yield "no place and no reason" => ['{"version":1,"message":"place_response","requestId":"' . $id . '"}', "neither an arena"];
	}

	#[DataProvider("invalidProvider")]
	public function testInvalidMessagesAreRejected(string $contents, string $error) : void{
		$this->expectException(MessageDecodeException::class);
		$this->expectExceptionMessage($error);
		(new MessageCodec())->decode($contents);
	}

	public function testWhatIsEmptyCanBeLeftOut() : void{
		$codec = new MessageCodec();
		$id = Uuid::fromString(self::UUID);

		self::assertEquals(new MatchSearch($id, "spleef", [$id]), $codec->decode('{"version":1,"message":"match_search","searchId":"' . self::UUID . '","gameId":"spleef","playerIds":["' . self::UUID . '"]}'));
		self::assertEquals(new PlaceRequest($id, "spleef", [$id]), $codec->decode('{"version":1,"message":"place_request","requestId":"' . self::UUID . '","gameId":"spleef","playerIds":["' . self::UUID . '"],"arenaId":null}'));
		self::assertEquals(new GameAnnouncement("spleef", new ServerAddress("a", 1), []), $codec->decode('{"version":1,"message":"game_announcement","gameId":"spleef","address":"a","port":1,"options":[]}'));
	}

	public function testTheRefusalOfAGameArrivesWithItsId() : void{
		$codec = new MessageCodec();
		$message = SearchResult::refused(Uuid::fromString(self::UUID), new UnknownRefusal("maze.no_key"));

		self::assertEquals($message, $codec->decode($codec->encode($message)));
	}

	public function testTextThatIsNotValidDoesNotStopTheServer() : void{
		$codec = new MessageCodec();
		$message = $codec->decode($codec->encode(new MatchSearch(Uuid::fromString(self::UUID), "spleef", [Uuid::fromString(self::UUID)], code: "\xff")));

		self::assertInstanceOf(MatchSearch::class, $message);
	}

	public function testAnInvalidMessageIsLoggedAndIgnored() : void{
		$logger = $this->createMock(Logger::class);
		$logger->expects(self::once())->method("warning");

		(new NetworkConnection(new TestChannel(), $logger))->receive("hello");
	}
}
