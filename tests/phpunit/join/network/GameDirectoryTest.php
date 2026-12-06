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

use IvanCraft623\Ludus\join\network\codec\MessageCodec;
use IvanCraft623\Ludus\join\network\message\GameAnnouncement;
use IvanCraft623\Ludus\join\network\message\Message;
use IvanCraft623\Ludus\join\network\message\ServerStatus;
use IvanCraft623\Ludus\option\TestMode;
use PHPUnit\Framework\TestCase;

final class GameDirectoryTest extends TestCase{

	private float $time = 0.0;
	private GameDirectory $directory;
	private NetworkConnection $connection;

	protected function setUp() : void{
		$this->directory = new GameDirectory(3, fn() : float => $this->time);
		$this->connection = new NetworkConnection(new TestChannel(), new \SimpleLogger());
		$this->directory->listen($this->connection);
	}

	private function passSeconds(int $seconds) : void{
		$this->time += $seconds;
		$this->directory->expireServers();
	}

	private function receive(Message $message) : void{
		$this->connection->receive((new MessageCodec())->encode($message));
	}

	public function testServersThatGoSilentAreForgotten() : void{
		$changes = 0;
		$this->directory->getChangeHooks()->add(static function() use (&$changes) : void{
			$changes++;
		});
		$this->receive(new ServerStatus("spleef", new ServerAddress("a", 1), true, []));
		$this->passSeconds(2);
		$this->receive(new ServerStatus("spleef", new ServerAddress("a", 1), true, []));
		$this->passSeconds(2);
		$this->directory->expireServers(); // calling it more often changes nothing
		self::assertCount(1, $this->directory->getServers("spleef"));

		$this->passSeconds(1);
		self::assertSame([], $this->directory->getGameIds());
		self::assertSame(3, $changes);
	}

	public function testAServerThatIsBackSoonStillHasItsOptions() : void{
		$server = new ServerAddress("a", 1);
		$this->receive(new GameAnnouncement("spleef", $server, [TestMode::SOLO]));
		$this->receive(new ServerStatus("spleef", $server, true, []));
		$this->passSeconds(3);
		self::assertSame([], $this->directory->getServers("spleef"));
		self::assertCount(0, $this->directory->getOptions("spleef")->getAll());

		$this->receive(new ServerStatus("spleef", $server, true, []));
		self::assertCount(1, $this->directory->getOptions("spleef")->getAll());
	}
}
