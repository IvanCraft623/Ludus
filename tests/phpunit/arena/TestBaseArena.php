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

use Closure;
use IvanCraft623\Ludus\arena\phase\ArenaPhase;
use IvanCraft623\Ludus\lobby\ServerLobby;
use pocketmine\player\Player;
use pocketmine\world\World;
use Ramsey\Uuid\Uuid;

final class TestBaseArena extends BaseArena{

	public bool $canSpawn = true;
	public bool $resetsPlayers = false; // it needs players with a server
	public int $closeCount = 0;
	public ?World $world = null;
	/** @var ?Closure(Player) : void */
	public ?Closure $onSpawn = null;
	/** @var list<string> */
	public array $log = [];

	public function __construct(
		ServerLobby $serverLobby,
		private readonly ArenaPhase $initialPhase,
		private readonly int $maxPlayers = 4
	){
		parent::__construct(Uuid::uuid4(), $serverLobby);
		$this->getLifecycle()->getReleaseHooks()->add(function() : void{
			$this->closeCount++;
			$this->log[] = "release";
		});
	}

	protected function createInitialPhase() : ArenaPhase{
		return $this->initialPhase;
	}

	protected function spawnPlayer(Player $player) : bool{
		if($this->onSpawn !== null){
			($this->onSpawn)($player);
		}

		return $this->canSpawn;
	}

	protected function spawnSpectator(Player $player) : bool{
		return $this->onSpawn !== null && $this->spawnPlayer($player);
	}

	protected function onPlayerLeave(Player $player, bool $wasSpectator) : void{
		$this->log[] = ($wasSpectator ? "stopWatching:" : "leave:") . "{$player->getName()}:" . ($this->isClosed() ? "closed" : "open");
	}

	protected function resetLeavingPlayer(Player $player) : void{
		if($this->resetsPlayers){
			parent::resetLeavingPlayer($player);
		}
		$this->log[] = "reset:{$player->getName()}";
	}

	public function getMaxPlayers() : int{
		return $this->maxPlayers;
	}

	public function getWorld() : ?World{
		return $this->world;
	}
}
