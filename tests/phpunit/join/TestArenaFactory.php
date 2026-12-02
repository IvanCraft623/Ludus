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

namespace IvanCraft623\Ludus\join;

use Closure;
use IvanCraft623\Ludus\arena\Arena;
use const PHP_INT_MAX;

/**
 * @implements ArenaFactory<Arena>
 */
final class TestArenaFactory implements ArenaFactory{

	public bool $canCreateArena = true;

	/**
	 * @param Closure(ArenaRequest) : (Arena|JoinRefusal) $createArena
	 */
	public function __construct(
		private readonly Closure $createArena
	){
	}

	public function canCreateArena() : bool{
		return $this->canCreateArena;
	}

	public function getMaxGroupSize() : int{
		return PHP_INT_MAX;
	}

	public function createArena(ArenaRequest $request) : Arena|JoinRefusal{
		return ($this->createArena)($request);
	}
}
