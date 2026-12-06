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

use Closure;

final class TestChannel implements MessageChannel{

	/** @var list<string> */
	public array $sent = [];

	/**
	 * @param ?Closure(string) : void $receiver what the other side does with each message
	 */
	public function __construct(public ?Closure $receiver = null){
	}

	public function send(string $message) : void{
		$this->sent[] = $message;
		if($this->receiver !== null){
			($this->receiver)($message);
		}
	}
}
