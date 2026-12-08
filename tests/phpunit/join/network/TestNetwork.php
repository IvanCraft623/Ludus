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

use IvanCraft623\Ludus\join\network\message\MatchSearch;
use IvanCraft623\Ludus\join\network\message\PlaceRelease;
use IvanCraft623\Ludus\join\network\message\PlaceRequest;
use IvanCraft623\Ludus\join\network\message\PlaceResponse;
use IvanCraft623\Ludus\join\network\message\SearchCancellation;
use IvanCraft623\Ludus\join\network\message\SearchResult;
use IvanCraft623\Ludus\join\StandardRefusal;
use IvanCraft623\Ludus\lobby\ServerLobby;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;
use function array_map;
use function count;
use function usort;

/**
 * Several servers and the service that chooses where each group goes. Everything they tell each other is encoded.
 */
final class TestNetwork{

	/** @var array<string, TestServer> */
	private array $servers = [];

	/** @var array<string, NetworkConnection> name of the server => the side of the service */
	private array $connections = [];

	/** @var array<string, true> servers whose messages are lost */
	private array $silent = [];

	/** @var array<string, array{string, MatchSearch}> search UUID bytes => name of the server that asked, and what for */
	private array $queue = [];

	/** @var array<string, ?UuidInterface> request UUID bytes => arena where the places are */
	private array $responses = [];

	/** @var array<string, array{string, UuidInterface}> search UUID bytes => name of the server that holds the places, and the request */
	private array $answered = [];

	private GameDirectory $directory;

	public function __construct(){
		$this->directory = new GameDirectory();
	}

	public function addServer(string $name, int $maxArenas, ServerLobby $lobby) : TestServer{
		$connection = new NetworkConnection(new TestChannel(function(string $message) use ($name) : void{
			if(!isset($this->silent[$name])){
				$this->servers[$name]->connection->receive($message);
			}
		}), new \SimpleLogger());
		$connection
			->addHandler(MatchSearch::class, function(MatchSearch $search) use ($name) : void{
				$this->queue[$search->searchId->getBytes()] = [$name, $search];
			})
			->addHandler(SearchCancellation::class, function(SearchCancellation $cancellation) : void{
				$key = $cancellation->searchId->getBytes();
				if(isset($this->answered[$key])){
					[$server, $requestId] = $this->answered[$key];
					$this->connections[$server]->send(new PlaceRelease($requestId));
				}
				unset($this->queue[$key], $this->answered[$key]);
			})
			->addHandler(PlaceResponse::class, function(PlaceResponse $response) : void{
				$this->responses[$response->requestId->getBytes()] = $response->arenaId;
			});
		$this->directory->listen($connection);
		$this->connections[$name] = $connection;

		return $this->servers[$name] = new TestServer($name, $maxArenas, new TestChannel(function(string $message) use ($name) : void{
			if(!isset($this->silent[$name])){
				$this->connections[$name]->receive($message);
			}
		}), $lobby);
	}

	public function setSilent(string $name) : void{
		$this->silent[$name] = true;
	}

	/**
	 * Restarts the service, which forgets everything.
	 */
	public function restart() : void{
		$this->queue = [];
		$this->directory = new GameDirectory();
		foreach($this->connections as $connection){
			$this->directory->listen($connection);
		}
	}

	/**
	 * Every server says how it is doing. Between two of these, the service works with old data.
	 */
	public function update() : void{
		foreach($this->servers as $server){
			$server->game->sendStatus();
		}
	}

	public function getQueueSize() : int{
		return count($this->queue);
	}

	public function answer() : void{
		$queue = $this->queue;
		$this->queue = [];

		foreach($queue as [$name, $search]){
			$this->connections[$name]->send($this->findMatch($search));
		}
	}

	private function findMatch(MatchSearch $search) : SearchResult{
		foreach($this->getCandidates($search) as [$server, $arenaId]){
			$requestId = Uuid::uuid4();
			$this->connections[$server->address]->send(new PlaceRequest($requestId, $search->gameId, $search->playerIds, $search->preferences, $arenaId, $search->private));

			// The server has the last word: what the service knows may be old.
			$heldArenaId = $this->responses[$requestId->getBytes()] ?? null;
			if($heldArenaId !== null){
				$this->answered[$search->searchId->getBytes()] = [$server->address, $requestId];
				return SearchResult::found($search->searchId, $server, $heldArenaId);
			}
		}

		return SearchResult::refused($search->searchId, $search->code === null ? StandardRefusal::ARENA_FULL : StandardRefusal::CODE_NOT_FOUND);
	}

	/**
	 * @return list<array{ServerAddress, ?UuidInterface}> server and arena, the fullest first, and then the servers that can create one
	 */
	private function getCandidates(MatchSearch $search) : array{
		$open = [];
		$new = [];

		foreach($this->directory->getServers($search->gameId) as $server){
			foreach($server->status->arenas as $arena){
				if($arena->areReturning($search->playerIds)){
					return [[$server->status->server, $arena->arenaId]];
				}
				if($arena->joinable && $arena->remainingSlots >= count($search->playerIds) && ($search->code === null ? !$arena->private : $arena->code === $search->code) && $search->preferences->isMetBy($arena->properties)){
					$open[] = [$arena->playerCount, $server->status->server, $arena->arenaId];
				}
			}
			if($server->canCreateArena($search->preferences, count($search->playerIds))){
				$new[] = [$server->status->server, null];
			}
		}
		if($search->private){
			return $new;
		}
		usort($open, static fn(array $a, array $b) : int => $b[0] <=> $a[0]);

		return [...array_map(static fn(array $arena) : array => [$arena[1], $arena[2]], $open), ...($search->code === null ? $new : [])];
	}
}
