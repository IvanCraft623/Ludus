<?php

declare(strict_types=1);

namespace examples\Network;

use IvanCraft623\Ludus\join\LocalMatchmaker;
use IvanCraft623\Ludus\join\network\GameDirectory;
use IvanCraft623\Ludus\join\network\message\GameAnnouncement;
use IvanCraft623\Ludus\join\network\message\MatchSearch;
use IvanCraft623\Ludus\join\network\message\PlaceRelease;
use IvanCraft623\Ludus\join\network\message\PlaceRequest;
use IvanCraft623\Ludus\join\network\message\PlaceResponse;
use IvanCraft623\Ludus\join\network\message\SearchCancellation;
use IvanCraft623\Ludus\join\network\message\SearchResult;
use IvanCraft623\Ludus\join\network\message\ServerStatus;
use IvanCraft623\Ludus\join\network\NetworkConnection;
use IvanCraft623\Ludus\join\network\ServerAddress;
use IvanCraft623\Ludus\join\StandardRefusal;
use Logger;
use Ramsey\Uuid\Uuid;
use RuntimeException;
use function array_map;
use function array_shift;
use function array_values;
use function count;
use function is_string;
use function microtime;
use function stream_select;
use function stream_set_blocking;
use function stream_socket_accept;
use function stream_socket_server;

/**
 * Tells the lobbies which games there are, and finds a match for each group.
 */
final class MatchmakingService{

	private const RESPONSE_SECONDS = 2.0;
	private const TICK_SECONDS = 1.0;
	/** Servers try to connect again every 2 seconds, and say how they are every second. */
	private const STARTUP_SECONDS = 4.0;

	/** @var array<int, ConnectedServer> */
	private array $servers = [];

	/** @var array<int, NetworkConnection> with the same keys */
	private array $connections = [];

	/** @var array<string, GroupSearch> search UUID bytes => search */
	private array $searches = [];

	/** @var array<string, GroupSearch> player UUID bytes => the last search of each one */
	private array $searchesByPlayer = [];

	private readonly GameDirectory $directory;
	private readonly MatchFinder $finder;
	private readonly RateLimiter $searchLimiter;
	private readonly RateLimiter $newMatchLimiter;
	private readonly float $readyTime;

	public function __construct(private readonly Logger $logger){
		$this->directory = new GameDirectory();
		$this->finder = new MatchFinder($this->directory);
		$this->searchLimiter = new RateLimiter(5, 10.0);
		$this->newMatchLimiter = new RateLimiter(6, 60.0);
		$this->readyTime = microtime(true) + self::STARTUP_SECONDS;
	}

	public function run(string $address) : never{
		$listener = stream_socket_server("tcp://$address");
		if($listener === false){
			throw new RuntimeException("Can't listen on $address");
		}
		stream_set_blocking($listener, false);
		$this->logger->info("Listening on $address");
		$nextTick = microtime(true);

		while(true){
			$read = [$listener, ...array_map(static fn(ConnectedServer $server) => $server->socket, array_values($this->servers))];
			$write = $except = null;
			stream_select($read, $write, $except, 0, 50000);

			$socket = @stream_socket_accept($listener, 0, $name);
			if($socket !== false){
				$this->connect(new ConnectedServer($socket, is_string($name) ? $name : "unknown"), (int) $socket);
			}
			$this->receiveMessages();
			$this->checkDeadlines();
			if(microtime(true) >= $nextTick){
				$nextTick += self::TICK_SECONDS;
				$this->directory->expireServers();
				$this->searchLimiter->forgetOldUses();
				$this->newMatchLimiter->forgetOldUses();
			}
			foreach($this->servers as $server){
				$server->flush();
			}
		}
	}

	private function receiveMessages() : void{
		foreach($this->servers as $id => $server){
			$messages = $server->read();
			if($messages === null){
				$this->disconnect($id);
				continue;
			}
			foreach($messages as $message){
				$this->connections[$id]->receive($message);
			}
		}
	}

	private function checkDeadlines() : void{
		foreach($this->searches as $search){
			if(microtime(true) < $search->deadline){
				continue;
			}

			if($search->result !== null){
				$this->forgetSearch($search);
			}else{
				$this->logger->info("{$search->server?->address} did not answer");
				$this->releasePlaces($search);
				$this->askNextServer($search);
			}
		}
	}

	private function connect(ConnectedServer $server, int $id) : void{
		$connection = new NetworkConnection($server, $this->logger);
		$passOn = function(GameAnnouncement|ServerStatus $message) use ($server) : void{
			if($server->address === null){
				$this->logger->info("$message->gameId is up on $message->server");
			}
			$server->address = $message->server;
			$server->gameIds[$message->gameId] = true;
			foreach($this->servers as $id => $other){
				if($other->address === null){
					$this->connections[$id]->send($message);
				}
			}
		};

		$connection
			->addHandler(GameAnnouncement::class, $passOn)
			->addHandler(ServerStatus::class, $passOn)
			->addHandler(MatchSearch::class, fn(MatchSearch $message) => $this->startSearch($message, $connection))
			->addHandler(SearchCancellation::class, $this->cancelSearch(...))
			->addHandler(PlaceResponse::class, $this->handlePlaceResponse(...));
		$this->directory->listen($connection);

		$this->servers[$id] = $server;
		$this->connections[$id] = $connection;
		foreach($this->directory->getGameIds() as $gameId){
			foreach($this->directory->getServers($gameId) as $game){
				if($game->announcement !== null){
					$connection->send($game->announcement);
				}
			}
		}
		$this->logger->info("$server->name connected");
	}

	private function disconnect(int $id) : void{
		$this->logger->info(($this->servers[$id]->address ?? "A lobby") . " disconnected");
		$connection = $this->connections[$id];
		$this->servers[$id]->close();
		unset($this->servers[$id], $this->connections[$id]);

		foreach($this->searches as $search){
			if($search->origin === $connection && $search->result === null){
				$this->releasePlaces($search);
				$this->forgetSearch($search);
			}
		}
	}

	/**
	 * Returns the last one, because a server that has just come back can have its old connection still open.
	 */
	private function findConnection(string $gameId, ServerAddress $address) : ?int{
		$found = null;
		foreach($this->servers as $id => $server){
			if(isset($server->gameIds[$gameId]) && (string) $server->address === (string) $address){
				$found = $id;
			}
		}

		return $found;
	}

	private function startSearch(MatchSearch $message, NetworkConnection $origin) : void{
		if(microtime(true) < $this->readyTime){
			return; // not every server has said how it is, and they ask again
		}

		$key = $message->searchId->getBytes();
		$known = $this->searches[$key] ?? null;
		if($known !== null){
			if($known->result !== null){
				$origin->send($known->result); // they ask again, so the answer was lost
			}
			return;
		}

		$account = $message->playerIds[0]->toString();
		if(!$this->searchLimiter->use($account)){
			$origin->send(SearchResult::refused($message->searchId, StandardRefusal::COOLDOWN));
			return;
		}

		$search = new GroupSearch($message, $origin, $this->finder->findCandidates($message));
		$this->searches[$key] = $search;
		foreach($message->playerIds as $playerId){
			$previous = $this->searchesByPlayer[$playerId->getBytes()] ?? null;
			if($previous !== null){
				$this->releasePlaces($previous);
				$this->forgetSearch($previous);
			}
			$this->searchesByPlayer[$playerId->getBytes()] = $search;
		}
		$this->logger->info("$account wants $message->gameId: " . count($search->candidates) . " places to try");
		$this->askNextServer($search);
	}

	private function askNextServer(GroupSearch $search) : void{
		$message = $search->message;

		while(($candidate = array_shift($search->candidates)) !== null){
			$id = $this->findConnection($message->gameId, $candidate->server);
			if($id === null || ($candidate->arenaId === null && !$this->newMatchLimiter->use($message->playerIds[0]->toString()))){
				continue;
			}

			$search->server = $this->servers[$id];
			$search->requestId = Uuid::uuid4();
			$search->deadline = microtime(true) + self::RESPONSE_SECONDS;
			$this->connections[$id]->send(new PlaceRequest(
				$search->requestId,
				$message->gameId,
				$message->playerIds,
				$message->preferences,
				$candidate->arenaId,
				$message->private
			));
			return;
		}

		$this->answer($search, SearchResult::refused($message->searchId, $this->finder->findRefusal($message)));
	}

	private function handlePlaceResponse(PlaceResponse $response) : void{
		foreach($this->searches as $search){
			if($search->requestId === null || $search->result !== null || !$search->requestId->equals($response->requestId)){
				continue;
			}

			$address = $search->server?->address;
			if($response->arenaId !== null && $address !== null){
				$this->answer($search, SearchResult::found($search->message->searchId, $address, $response->arenaId));
			}else{
				$this->logger->info("$address has no room: {$response->refusal?->getId()}");
				$search->requestId = null;
				$this->askNextServer($search);
			}
			return;
		}
	}

	/**
	 * The answer is remembered while the places are held, to repeat it if it is lost or free them if nobody comes.
	 */
	private function answer(GroupSearch $search, SearchResult $result) : void{
		$search->result = $result;
		$search->deadline = microtime(true) + LocalMatchmaker::DEFAULT_HOLD_SECONDS;
		$this->logger->info($result->server === null ? "Refused: {$result->refusal?->getId()}" : "Sent to $result->server, match $result->arenaId");
		$search->origin->send($result);
	}

	private function cancelSearch(SearchCancellation $message) : void{
		$search = $this->searches[$message->searchId->getBytes()] ?? null;
		if($search !== null){
			$this->releasePlaces($search);
			$this->forgetSearch($search);
		}
	}

	private function releasePlaces(GroupSearch $search) : void{
		$id = $search->server?->address === null ? null : $this->findConnection($search->message->gameId, $search->server->address);
		if($id !== null && $search->requestId !== null){
			$this->logger->info("Releasing the places in {$search->server?->address}");
			$this->connections[$id]->send(new PlaceRelease($search->requestId));
		}
		$search->requestId = null;
	}

	private function forgetSearch(GroupSearch $search) : void{
		unset($this->searches[$search->message->searchId->getBytes()]);
		foreach($search->message->playerIds as $playerId){
			if(($this->searchesByPlayer[$playerId->getBytes()] ?? null) === $search){
				unset($this->searchesByPlayer[$playerId->getBytes()]);
			}
		}
	}
}
