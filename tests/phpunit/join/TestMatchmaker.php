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

use pocketmine\promise\Promise;
use pocketmine\promise\PromiseResolver;

/**
 * Answers when the test says so.
 */
final class TestMatchmaker implements Matchmaker{

	/** @var list<JoinRequest> */
	public array $requests = [];

	/** @var list<JoinRequest> */
	public array $cancelled = [];

	/** @var list<PromiseResolver<JoinDestination|JoinRefusal>> */
	public array $resolvers = [];

	public function findDestination(JoinRequest $request) : Promise{
		/** @var PromiseResolver<JoinDestination|JoinRefusal> $resolver */
		$resolver = new PromiseResolver();
		$this->requests[] = $request;
		$this->resolvers[] = $resolver;

		return $resolver->getPromise();
	}

	public function cancelSearch(JoinRequest $request) : void{
		$this->cancelled[] = $request;
	}
}
