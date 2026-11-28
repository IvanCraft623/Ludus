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

namespace IvanCraft623\Ludus\config;

use PHPUnit\Framework\TestCase;

final class ConfigReaderTest extends TestCase{

	public function testReadsEveryType() : void{
		$reader = new ConfigReader([
			"max-players" => 12,
			"cooldown" => 1.5,
			"enabled" => true,
			"language" => "en_US",
			"maps" => ["Cruise", "Library"],
			"database" => [
				"type" => "sqlite",
				"worker-limit" => 2,
			],
		]);

		self::assertSame(12, $reader->readInt("max-players", min: 2, max: 32));
		self::assertSame(1.5, $reader->readFloat("cooldown", min: 0.0));
		self::assertTrue($reader->readBool("enabled"));
		self::assertSame("en_US", $reader->readString("language"));
		self::assertSame(["Cruise", "Library"], $reader->readStringList("maps"));

		$db = $reader->readSection("database", true);
		self::assertSame("sqlite", $db->readString("type"));
		self::assertSame(2, $db->readInt("worker-limit", min: 1));
		$db->assertNoUnknownKeys();
		$reader->assertNoUnknownKeys();
	}

	public function testRejectsOutOfBoundsInt() : void{
		$reader = new ConfigReader(["min-players" => 1]);
		try{
			$reader->readInt("min-players", min: 2);
			self::fail("Expected InvalidConfigException for out-of-bounds int");
		}catch(InvalidConfigException $e){
			self::assertSame("min-players", $e->path);
		}
	}

	public function testUnknownKeysOfASectionAreFoundFromTheTop() : void{
		$reader = new ConfigReader(["database" => ["type" => "sqlite", "sqlite" => ["typo" => 2]]]);
		$reader->readSection("database")->readString("type");
		$reader->readSection("database")->readSection("sqlite");

		$this->expectException(InvalidConfigException::class);
		$this->expectExceptionMessage("unknown config key(s): database.sqlite.typo");
		$reader->assertNoUnknownKeys();
	}
}
