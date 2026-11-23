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
use IvanCraft623\Ludus\option\JoinOption;
use IvanCraft623\Ludus\option\JoinProperties;
use pocketmine\player\Player;
use pocketmine\world\World;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;
use function count;

final class TestArena implements Arena{

	private readonly UuidInterface $uniqueId;
	private readonly ArenaPlayers $players;
	private readonly ArenaLifecycle $lifecycle;
	public bool $closed = false;
	public ?int $failAddAfterCount = null;
	public bool $spectatable = true;
	public bool $private;
	/** @var list<JoinOption> */
	public array $joinOptions = [];
	/** @var ?Closure() : void */
	public ?Closure $onClose = null;

	public function __construct(
		?UuidInterface $uniqueId,
		ArenaPhase $phase,
		private readonly int $maxPlayers = 8,
		private readonly ?string $code = null,
		private ?World $world = null,
		private readonly ?ArenaEventHandler $handler = null
	){
		$this->uniqueId = $uniqueId ?? Uuid::uuid4();
		$this->private = $code !== null;
		$this->players = new ArenaPlayers();
		$this->lifecycle = new ArenaLifecycle(static fn() => $phase, $this->release(...));
	}

	public function getUniqueId() : UuidInterface{
		return $this->uniqueId;
	}

	public function getCode() : ?string{
		return $this->code;
	}

	public function isPrivate() : bool{
		return $this->private;
	}

	public function isSpectatable() : bool{
		return !$this->private;
	}

	public function getPlayers() : ArenaPlayers{
		return $this->players;
	}

	public function getLifecycle() : ArenaLifecycle{
		return $this->lifecycle;
	}

	public function getPhase() : ArenaPhase{
		return $this->lifecycle->getPhase();
	}

	public function setPhase(ArenaPhase $phase) : void{
		$this->lifecycle->setPhase($phase);
	}

	public function getMaxPlayers() : int{
		return $this->maxPlayers;
	}

	public function getRemainingSlots() : int{
		return $this->maxPlayers - count($this->players) - count($this->players->getHeldPlaces());
	}

	public function getWorld() : ?World{
		return $this->world;
	}

	public function isJoinable() : bool{
		return !$this->closed && $this->getPhase()->isJoinable();
	}

	public function getJoinProperties() : JoinProperties{
		$properties = new JoinProperties();

		foreach($this->joinOptions as $option){
			$properties->setOption($option);
		}

		return $properties;
	}

	public function addPlayer(Player $player) : bool{
		if($this->getRemainingSlots() <= 0 && !$this->players->getHeldPlaces()->isHeld($player->getUniqueId())){
			return false;
		}
		if($this->failAddAfterCount !== null && count($this->players) >= $this->failAddAfterCount){
			return false;
		}
		$this->players->addActivePlayer($player);
		return true;
	}

	public function addSpectator(Player $player) : bool{
		if(!$this->spectatable){
			return false;
		}
		$this->players->addSpectator($player);
		return true;
	}

	public function removePlayer(Player $player) : void{
		$this->removePlayerWithoutTeleport($player);
	}

	public function removePlayerWithoutTeleport(Player $player) : void{
		$this->players->detachPlayer($player, static fn() => null);
	}

	public function isArenaWorld(World $world) : bool{
		return $world === $this->world;
	}

	public function getEventHandler() : ?ArenaEventHandler{
		return $this->handler;
	}

	public function close() : void{
		$this->lifecycle->close();
	}

	private function release() : void{
		$this->closed = true;
		$this->world = null;
		$this->players->detachAll(static fn() => null);
		if($this->onClose !== null){
			($this->onClose)();
		}
	}
}
