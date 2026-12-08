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

use IvanCraft623\Ludus\arena\Arena;
use IvanCraft623\Ludus\arena\ArenaManager;
use IvanCraft623\Ludus\arena\phase\TestPhase;
use IvanCraft623\Ludus\arena\TestArena;
use IvanCraft623\Ludus\join\ArenaFactory;
use IvanCraft623\Ludus\join\ArenaRequest;
use IvanCraft623\Ludus\join\JoinRefusal;
use IvanCraft623\Ludus\join\JoinResult;
use IvanCraft623\Ludus\join\JoinService;
use IvanCraft623\Ludus\join\JoinSettings;
use IvanCraft623\Ludus\join\LocalMatchmaker;
use IvanCraft623\Ludus\lobby\ServerLobby;
use IvanCraft623\Ludus\option\JoinOptionList;
use IvanCraft623\Ludus\option\TestMode;
use IvanCraft623\Ludus\testing\TestPlayer;
use pocketmine\player\Player;
use function array_keys;
use function array_map;

/**
 * A server of a game. With no arenas, it is a lobby.
 */
final class TestServer implements ArenaFactory{

	public const GAME_ID = "test";
	public const ARENA_SIZE = 2;

	public readonly ArenaManager $arenas;
	public readonly LocalMatchmaker $localMatchmaker;
	public readonly NetworkConnection $connection;
	public readonly NetworkMatchmaker $matchmaker;
	public readonly NetworkGame $game;
	public readonly JoinService $joinService;
	/** @var list<JoinResult|JoinRefusal> */
	public array $results = [];
	/** @var list<int> entity IDs of the players sent back to the lobby */
	public array $sentToLobby = [];
	public float $now = 0.0; //seconds

	public function __construct(
		public readonly string $name,
		int $maxArenas,
		MessageChannel $channel,
		ServerLobby $lobby
	){
		$logger = new \SimpleLogger();
		$this->arenas = new ArenaManager();
		$this->localMatchmaker = (new LocalMatchmaker($this->arenas, $this, $logger))->setMaxArenas($maxArenas);
		$this->connection = new NetworkConnection($channel, $logger);
		$this->matchmaker = new NetworkMatchmaker(self::GAME_ID, $this->connection, $this->arenas, fn() : float => $this->now);
		$this->game = new NetworkGame(
			self::GAME_ID,
			new ServerAddress($name, 19132),
			$this->connection,
			$this->arenas,
			$this->localMatchmaker,
			static fn() : JoinOptionList => new JoinOptionList(TestMode::cases()),
			clock: fn() : float => $this->now
		);
		$this->joinService = new JoinService(
			$this->arenas,
			$this->matchmaker,
			$lobby->setHandler(function(Player $player) : void{
				$this->sentToLobby[] = $player->getId();
			}),
			(new JoinSettings(function(Player $player, JoinResult|JoinRefusal $result) : void{
				$this->results[] = $result;
			}))->setCooldownSeconds(0.0),
			$logger,
			fn() : float => $this->now
		);
		$this->joinService->setHandlesArrivals(true); // see connect()
	}

	public function canCreateArena() : bool{
		return true;
	}

	public function getMaxGroupSize() : int{
		return self::ARENA_SIZE;
	}

	public function createArena(ArenaRequest $request) : Arena{
		$arena = new TestArena(null, new TestPhase("waiting"), self::ARENA_SIZE, $request->private ? "ABCDE" : null);
		$arena->joinOptions = $request->preferences->getRequired(TestMode::class);

		return $arena;
	}

	/**
	 * A transferred player connects as another object with the same account.
	 */
	public function connect(int $playerId, bool $findMatch = false) : TestPlayer{
		$player = new TestPlayer($playerId);
		$this->joinService->handleArrival($player, $findMatch);

		return $player;
	}

	public function tickSeconds(int $seconds) : void{
		for($tick = 0; $tick < $seconds * 20; $tick++){
			$this->arenas->tick();
		}
	}

	/**
	 * @return list<list<int>> entity IDs of the players of each arena
	 */
	public function getPlayerIds() : array{
		return array_map(static fn(Arena $arena) : array => array_keys($arena->getPlayers()->getActivePlayers()), $this->arenas->getArenas());
	}
}
