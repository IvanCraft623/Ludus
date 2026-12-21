<?php

declare(strict_types=1);

namespace examples\SpleefFull;

use IvanCraft623\Ludus\arena\ArenaCode;
use IvanCraft623\Ludus\join\ArenaFactory;
use IvanCraft623\Ludus\join\ArenaRequest;
use IvanCraft623\Ludus\join\JoinRefusal;
use IvanCraft623\Ludus\join\StandardRefusal;
use IvanCraft623\Ludus\lobby\WaitingLobbyNotFoundException;
use IvanCraft623\Ludus\map\SpawnMap;
use Ramsey\Uuid\Uuid;
use function array_values;
use function count;

/**
 * Opens a match when no other has room.
 *
 * @implements ArenaFactory<SpleefArena>
 */
final class SpleefArenaFactory implements ArenaFactory{

	public function __construct(private readonly Spleef $plugin){
	}

	public function canCreateArena() : bool{
		return count($this->plugin->getMaps()->getMaps()) !== 0 && $this->plugin->getWaitingLobby()->getData() !== null;
	}

	public function getMaxGroupSize() : int{
		return SpleefArena::MAX_PLAYERS;
	}

	public function createArena(ArenaRequest $request) : SpleefArena|JoinRefusal{
		$maps = $request->preferences->getRequired(SpawnMap::class);
		if(count($maps) === 0){
			$maps = array_values($this->plugin->getMaps()->getMaps()); // nobody asked for one, so they vote
		}
		if(count($maps) === 0){
			return StandardRefusal::NO_ARENA_AVAILABLE;
		}

		$waitingLobby = $this->plugin->getWaitingLobby();
		$waitingLobbyData = $waitingLobby->getData() ?? throw new WaitingLobbyNotFoundException("There is no waiting lobby");
		$arenaId = Uuid::uuid4();

		return new SpleefArena(
			$arenaId,
			$this->plugin->getLobby(),
			$waitingLobbyData,
			$waitingLobby->createWorld($arenaId),
			$request->private ? $this->generateCode() : null,
			$request->preferences->getRequired(Mode::class)[0] ?? Mode::CLASSIC,
			$maps,
			$this->plugin->getLogger(),
			$this->plugin->getArenaWorldManager()
		);
	}

	private function generateCode() : string{
		$arenaManager = $this->plugin->getArenaManager();

		return ArenaCode::generate(static fn(string $code) : bool => $arenaManager->getArenaByCode($code) !== null);
	}
}
