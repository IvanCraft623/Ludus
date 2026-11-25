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

namespace IvanCraft623\Ludus\lobby;

use IvanCraft623\Ludus\testing\TestPlayer;
use PHPUnit\Framework\TestCase;
use pocketmine\world\Position;
use pocketmine\world\World;
use pocketmine\world\WorldManager;

final class ServerLobbyTest extends TestCase{

	private World $defaultWorld;
	private World $lobbyWorld;
	private WorldManager $worlds;

	protected function setUp() : void{
		$this->defaultWorld = $this->createWorld();
		$this->lobbyWorld = $this->createWorld();
		$this->worlds = $this->createStub(WorldManager::class);
		$this->worlds->method("getDefaultWorld")->willReturn($this->defaultWorld);
		$this->worlds->method("getWorldByName")->willReturnCallback(fn(string $name) : ?World => $name === "lobby" ? $this->lobbyWorld : null);
	}

	private function createWorld() : World{
		$world = $this->createStub(World::class);
		$world->method("isLoaded")->willReturn(true);
		$world->method("getSafeSpawn")->willReturnCallback(static fn() : Position => new Position(0, 64, 0, $world));

		return $world;
	}

	private function getDestination(ServerLobby $lobby) : ?World{
		$player = new TestPlayer(1);
		$lobby->send($player);

		return $player->teleportedTo instanceof Position ? $player->teleportedTo->getWorld() : null;
	}

	public function testGoesToTheChosenWorldOrElseTheDefaultOne() : void{
		self::assertSame($this->lobbyWorld, $this->getDestination(new ServerLobby($this->worlds, "lobby")));
		self::assertSame($this->defaultWorld, $this->getDestination(new ServerLobby($this->worlds, "missing")));
		self::assertSame($this->defaultWorld, $this->getDestination(new ServerLobby($this->worlds)));
	}
}
