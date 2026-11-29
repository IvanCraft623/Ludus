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

namespace IvanCraft623\Ludus\map;

use IvanCraft623\Ludus\config\ConfigReader;

final class TestMap implements Map{

	public function __construct(private readonly string $name){
	}

	/**
	 * @param array<mixed> $data
	 */
	public static function fromArray(array $data) : self{
		return new self((new ConfigReader($data))->readString("name"));
	}

	public function getTypeId() : string{
		return self::TYPE_ID;
	}

	public function getName() : string{
		return $this->name;
	}

	public function toArray() : array{
		return ["name" => $this->name];
	}
}
