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

use examples\Network\Candidate;
use examples\Network\MatchFinder;
use IvanCraft623\Ludus\join\network\message\MatchSearch;
use IvanCraft623\Ludus\join\network\message\ServerStatus;
use IvanCraft623\Ludus\option\JoinProperties;
use IvanCraft623\Ludus\testing\SilentLogger;
use PHPUnit\Framework\TestCase;
use Ramsey\Uuid\Uuid;
use function array_map;
use function dirname;

/**
 * The service of examples/network, which is the one most networks will start from.
 */
final class ExampleMatchFinderTest extends TestCase{

	private const GAME_ID = "spleef";

	public static function setUpBeforeClass() : void{
		$example = dirname(__DIR__, 4) . "/examples/network/src/examples/Network";
		require_once "$example/Candidate.php";
		require_once "$example/MatchFinder.php";
	}

	public function testWhoeverCanReturnGoesFirstToTheirMatch() : void{
		$alice = Uuid::uuid4();
		$theirs = Uuid::uuid4();
		$open = Uuid::uuid4();
		$private = Uuid::uuid4();
		$finder = $this->createFinder([
			new ArenaStatus($open, 3, 5, true, new JoinProperties()),
			new ArenaStatus($private, 1, 5, true, new JoinProperties(), "ABCDE", true),
			new ArenaStatus($theirs, 1, 0, false, new JoinProperties(), returningPlayerIds: [$alice])
		]);

		self::assertSame([(string) $theirs, (string) $open, null], $this->findArenaIds($finder, new MatchSearch(Uuid::uuid4(), self::GAME_ID, [$alice])));
		self::assertSame([(string) $private], $this->findArenaIds($finder, new MatchSearch(Uuid::uuid4(), self::GAME_ID, [$alice], code: "ABCDE")));
		self::assertSame([null], $this->findArenaIds($finder, new MatchSearch(Uuid::uuid4(), self::GAME_ID, [$alice], private: true)));
	}

	/**
	 * @param list<ArenaStatus> $arenas
	 */
	private function createFinder(array $arenas) : MatchFinder{
		$directory = new GameDirectory();
		$game = new NetworkConnection($this->createStub(MessageChannel::class), new SilentLogger());
		$directory->listen($game);
		$channel = new class implements MessageChannel{
			public string $sent = "";

			public function send(string $message) : void{
				$this->sent = $message;
			}
		};
		(new NetworkConnection($channel, new SilentLogger()))->send(new ServerStatus(self::GAME_ID, new ServerAddress("spleef1.example.com", 19132), true, $arenas));
		$game->receive($channel->sent);

		return new MatchFinder($directory);
	}

	/**
	 * @return list<?string> null for a new match
	 */
	private function findArenaIds(MatchFinder $finder, MatchSearch $search) : array{
		return array_map(static fn(Candidate $candidate) : ?string => $candidate->arenaId?->toString(), $finder->findCandidates($search));
	}
}
