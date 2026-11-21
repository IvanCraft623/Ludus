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

namespace IvanCraft623\Ludus\arena\phase;

use Closure;
use IvanCraft623\Ludus\arena\ArenaEventHandler;
use pocketmine\player\Player;

final class TestPhase implements ArenaPhase{

	public int $startCount = 0;
	public int $stopCount = 0;
	public ?ArenaPhase $nextOnTick = null;
	/** @var ?Closure() : void */
	public ?Closure $onStart = null;
	/** @var ?Closure() : void */
	public ?Closure $onStop = null;
	/** @var ?Closure() : void */
	public ?Closure $onTick = null;
	/** @var ?Closure(Player) : void */
	public ?Closure $onJoin = null;
	/** @var list<string> */
	public array $playerLog = [];

	/**
	 * @param non-empty-string $name
	 */
	public function __construct(
		private readonly string $name,
		private readonly bool $joinable = true,
		private readonly ?PhasePolicy $policy = null,
		public ?ArenaEventHandler $handler = null
	){
	}

	public function getName() : string{
		return $this->name;
	}

	public function isJoinable() : bool{
		return $this->joinable;
	}

	public function getPolicy() : PhasePolicy{
		return $this->policy ?? PhasePolicy::LOCKED();
	}

	public function getEventHandler() : ?ArenaEventHandler{
		return $this->handler;
	}

	public function start() : void{
		$this->startCount++;
		if($this->onStart !== null){
			($this->onStart)();
		}
	}

	public function onPlayerJoin(Player $player) : void{
		$this->playerLog[] = "join:{$player->getName()}:player";
		if($this->onJoin !== null){
			($this->onJoin)($player);
		}
	}

	public function onPlayerLeave(Player $player) : void{
		$this->playerLog[] = "leave:{$player->getName()}:player";
	}

	public function onSpectatorJoin(Player $player) : void{
		$this->playerLog[] = "join:{$player->getName()}:spectator";
	}

	public function onSpectatorLeave(Player $player) : void{
		$this->playerLog[] = "leave:{$player->getName()}:spectator";
	}

	public function tick(int $elapsedTicks) : ?ArenaPhase{
		if($this->onTick !== null){
			($this->onTick)();
		}
		$next = $this->nextOnTick;
		$this->nextOnTick = null;
		return $next;
	}

	public function stop() : void{
		$this->stopCount++;
		if($this->onStop !== null){
			($this->onStop)();
		}
	}
}
