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

use DateTimeZone;
use IvanCraft623\Ludus\arena\ArenaManager;
use IvanCraft623\Ludus\testing\TestPlugin;
use IvanCraft623\Ludus\world\ArenaWorldManager;
use IvanCraft623\Ludus\world\template\WorldTemplateException;
use Logger;
use PHPUnit\Framework\TestCase;
use pocketmine\Server;
use pocketmine\utils\Filesystem;
use pocketmine\utils\MainLogger;
use pocketmine\world\format\io\WorldProviderManager;
use pocketmine\world\format\io\WorldProviderManagerEntry;
use pocketmine\world\format\io\WritableWorldProvider;
use pocketmine\world\WorldManager;
use SplFileInfo;
use Symfony\Component\Filesystem\Path;
use function dirname;
use function file_put_contents;
use function mkdir;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;

final class MapManagerTest extends TestCase{

	private const EXAMPLE_WORLD = "examples/ffa/resources/maps/Arena.zip";

	private string $directory = "";

	protected function setUp() : void{
		$this->directory = Path::join(sys_get_temp_dir(), "ludus_maps_" . uniqid("", true));
		mkdir($this->directory);
	}

	protected function tearDown() : void{
		Filesystem::recursiveUnlink($this->directory);
	}

	public function testSavesDefaultMapsWithoutReplacingThoseOfTheServer() : void{
		$manager = $this->createManager($this->createStub(Logger::class));
		$json = Path::join($this->directory, "Snow.json");
		$world = new SplFileInfo(Path::join(dirname(__DIR__, 3), self::EXAMPLE_WORLD));

		file_put_contents($json, "{}");
		$resources = ["maps/Snow.json" => new SplFileInfo($json), "maps/Snow.zip" => $world, "maps/NoWorld.json" => new SplFileInfo($json)];

		$manager->saveDefaultMaps($resources);
		self::assertFileExists($manager->getMapPath("Snow"));
		self::assertFileExists($manager->getWorldPath("Snow"));
		self::assertFileDoesNotExist($manager->getMapPath("NoWorld"));

		file_put_contents($manager->getMapPath("Snow"), "edited");
		unlink($manager->getWorldPath("Snow"));
		$manager->saveDefaultMaps($resources);
		self::assertFileExists($manager->getWorldPath("Snow"), "only what is missing is copied");
		self::assertStringEqualsFile($manager->getMapPath("Snow"), "edited");
	}

	public function testWrongMapsAreSkippedWithAWarning() : void{
		$logger = $this->createMock(Logger::class);
		$logger->expects(self::exactly(6))->method("warning");
		$manager = $this->createManager($logger);

		file_put_contents($manager->getMapPath("NotJson"), "{");
		file_put_contents($manager->getMapPath("NoName"), "{}");
		file_put_contents($manager->getMapPath("NoWorld"), '{"name": "NoWorld"}');
		file_put_contents($manager->getMapPath("BadName"), '{"name": "../Bad name"}');
		file_put_contents($manager->getMapPath("Snow2"), '{"name": "Snow"}'); // a copy that nobody renamed inside
		file_put_contents($manager->getMapPath("WrongSpawn"), '{"name": 5}');
		$manager->loadMaps();

		self::assertSame([], $manager->getMaps());
		self::assertNull($manager->getMap("NoWorld"));
		self::assertNull($manager->getRandomMap());
	}

	public function testCapitalsDoNotTellMapsApart() : void{
		$manager = $this->createManager($this->createStub(Logger::class));
		$snow = new TestMap("Snow");

		mkdir($manager->getWorldPath("Snow"));
		mkdir($manager->getWorldPath("SNOW"));
		$manager->saveMap($snow);
		self::assertSame($snow, $manager->getMap("snow"));
		self::assertNull($manager->getMap("sno"));
		self::assertSame(["Snow" => $snow], $manager->getMaps());

		$this->expectException(WorldTemplateException::class);
		$manager->saveMap(new TestMap("SNOW"));
	}

	public function testAMapWithoutItsWorldIsNotSaved() : void{
		$manager = $this->createManager($this->createStub(Logger::class));

		try{
			$manager->saveMap(new TestMap("Snow"));
			self::fail("It has no world");
		}catch(WorldTemplateException){
			self::assertFileDoesNotExist($manager->getMapPath("Snow"));
			self::assertNull($manager->getMap("Snow"));
		}
	}

	/**
	 * @return MapManager<TestMap>
	 */
	private function createManager(Logger $logger) : MapManager{
		$entry = $this->createStub(WorldProviderManagerEntry::class);
		$entry->method("isValid")->willReturn(true);
		$entry->method("fromPath")->willReturn($this->createStub(WritableWorldProvider::class));
		$providers = new WorldProviderManager();
		$providers->addProvider($entry, "test", true);
		$worldManager = $this->createStub(WorldManager::class);
		$worldManager->method("getProviderManager")->willReturn($providers);
		$server = $this->createStub(Server::class);
		$server->method("getLogger")->willReturn(new MainLogger(null, false, "Test", new DateTimeZone("UTC")));
		$server->method("getWorldManager")->willReturn($worldManager);
		$worlds = new ArenaWorldManager(TestPlugin::create($server), new ArenaManager(), "test", Path::join($this->directory, "templates"));

		return new MapManager(Path::join($this->directory, "maps"), Path::join($this->directory, "worlds"), $worlds->getTemplateManager(), $logger, TestMap::fromArray(...));
	}

	public function testANameCanBeCheckedBeforeSaving() : void{
		$manager = $this->createManager($this->createStub(Logger::class));
		$manager->validateName("Snow_2-b");

		$this->expectException(WorldTemplateException::class);
		$manager->validateName("Snow 2");
	}
}
