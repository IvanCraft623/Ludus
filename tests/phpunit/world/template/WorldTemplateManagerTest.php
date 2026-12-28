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

namespace IvanCraft623\Ludus\world\template;

use Closure;
use IvanCraft623\Ludus\world\WorldArchive;
use Logger;
use PHPUnit\Framework\TestCase;
use pocketmine\nbt\NoSuchTagException;
use pocketmine\utils\Filesystem;
use pocketmine\world\format\io\WorldData;
use pocketmine\world\format\io\WorldProvider;
use pocketmine\world\format\io\WorldProviderManager;
use pocketmine\world\format\io\WorldProviderManagerEntry;
use pocketmine\world\format\io\WritableWorldProvider;
use Symfony\Component\Filesystem\Path;
use function file_put_contents;
use function glob;
use function is_dir;
use function mkdir;
use function sys_get_temp_dir;
use function uniqid;

final class WorldTemplateManagerTest extends TestCase{

	public function testRejectsPathTraversalTemplateName() : void{
		$manager = $this->createManager("/tmp");

		$this->expectException(WorldTemplateException::class);
		$manager->loadTemplate("../escape", "/tmp/map.zip");
	}

	public function testRetireRespectsDeleteStorageFlag() : void{
		$state = new class{
			public bool $cleanedUp = false;
		};
		$cleanup = static function() use ($state) : void{
			$state->cleanedUp = true;
		};

		// Normal shutdown (deleteStorage = false) closes provider without deleting extracted cache.
		$shutdownTemplate = new WorldTemplate($this->createStub(WorldProvider::class), "zip:abc", $cleanup);
		$shutdownTemplate->retire(false);
		self::assertTrue($shutdownTemplate->isClosed());
		self::assertFalse($state->cleanedUp);

		// Replacement/unload (deleteStorage = true) deletes cache only after last active user releases.
		$replacedTemplate = new WorldTemplate($this->createStub(WorldProvider::class), "zip:old", $cleanup);
		$replacedTemplate->retain();
		$replacedTemplate->retire(true);
		self::assertFalse($replacedTemplate->isClosed());
		self::assertFalse($state->cleanedUp);

		$replacedTemplate->release();
		self::assertTrue($replacedTemplate->isClosed());
		self::assertTrue($state->cleanedUp);
	}

	public function testOnlyDeletesOldCopiesOfTheSameTemplate() : void{
		$directory = Path::join(sys_get_temp_dir(), "ludus_cache_" . uniqid("", true));
		$source = Path::join($directory, "source");
		$zip = Path::join($directory, "map.zip");
		$cache = Path::join($directory, "cache");
		$oldCopy = Path::join($cache, "Snow-0123456789abcdef");
		$manager = $this->createManager($cache);

		mkdir($source, 0777, true);
		mkdir($oldCopy, 0777, true);
		file_put_contents(Path::join($source, "level.dat"), "level");
		try{
			WorldArchive::pack($source, $zip);
			$manager->loadTemplate("Snow-2", $zip);
			$manager->loadTemplate("Snow", $zip);

			$copies = glob(Path::join($cache, "*"));
			self::assertNotFalse($copies);
			self::assertCount(2, $copies);
			self::assertFalse(is_dir($oldCopy));
		}finally{
			Filesystem::recursiveUnlink($directory);
		}
	}

	public function testTwoMapsWithTheSameNameAreNotMixed() : void{
		$directory = Path::join(sys_get_temp_dir(), "ludus_template_" . uniqid("", true));
		$solo = Path::join($directory, "solo");
		$teams = Path::join($directory, "teams");
		$manager = $this->createManager($directory);

		mkdir($solo, 0777, true);
		mkdir($teams, 0777, true);
		try{
			$manager->loadTemplate("Snow", $solo);
			$template = $manager->getTemplate("Snow");
			try{
				$manager->loadTemplate("Snow", $teams);
				self::fail("It would replace the other one");
			}catch(WorldTemplateException){
				self::assertSame($template, $manager->getTemplate("Snow"));
			}
		}finally{
			Filesystem::recursiveUnlink($directory);
		}
	}

	public function testAMapWithoutPartOfItsDataIsNotLoaded() : void{
		$directory = Path::join(sys_get_temp_dir(), "ludus_template_" . uniqid("", true));
		$data = $this->createStub(WorldData::class);
		$data->method("getSeed")->willThrowException(new NoSuchTagException("RandomSeed"));
		$provider = $this->createMock(WritableWorldProvider::class);
		$provider->method("getWorldData")->willReturn($data);
		$provider->expects(self::once())->method("close");
		$manager = $this->createManager("/tmp", static fn() : WritableWorldProvider => $provider);

		mkdir($directory);
		try{
			$manager->loadTemplate("Snow", $directory);
			self::fail("The first match would fail");
		}catch(WorldTemplateException){
			self::assertNull($manager->getTemplate("Snow"));
		}finally{
			Filesystem::recursiveUnlink($directory);
		}
	}

	public function testFailedFreshZipExtractCleansUpItsDirectory() : void{
		$directory = Path::join(sys_get_temp_dir(), "ludus_badzip_" . uniqid("", true));
		$source = Path::join($directory, "source");
		$zip = Path::join($directory, "map.zip");
		$cache = Path::join($directory, "cache");
		$data = $this->createStub(WorldData::class);
		$data->method("getSeed")->willThrowException(new NoSuchTagException("RandomSeed"));
		$provider = $this->createStub(WritableWorldProvider::class);
		$provider->method("getWorldData")->willReturn($data);
		$manager = $this->createManager($cache, static fn() : WritableWorldProvider => $provider);

		mkdir($source, 0777, true);
		file_put_contents(Path::join($source, "level.dat"), "level");
		try{
			WorldArchive::pack($source, $zip);
			try{
				$manager->loadTemplate("Snow", $zip);
				self::fail("Opening the world data should fail");
			}catch(WorldTemplateException){
				$copies = glob(Path::join($cache, "*"));
				self::assertSame([], $copies === false ? [] : $copies);
			}
		}finally{
			Filesystem::recursiveUnlink($directory);
		}
	}

	/**
	 * @param ?Closure(string) : WritableWorldProvider $openWorld
	 */
	private function createManager(string $directory, ?Closure $openWorld = null) : WorldTemplateManager{
		$entry = $this->createStub(WorldProviderManagerEntry::class);
		$entry->method("isValid")->willReturn(true);
		$entry->method("fromPath")->willReturnCallback($openWorld ?? fn() : WritableWorldProvider => $this->createStub(WritableWorldProvider::class));
		$providers = new WorldProviderManager();
		$providers->addProvider($entry, "test", true);

		return new WorldTemplateManager($providers, $this->createStub(Logger::class), $directory);
	}
}
