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

namespace IvanCraft623\Ludus\world;

use IvanCraft623\Ludus\world\template\WorldTemplateException;
use PHPUnit\Framework\TestCase;
use pocketmine\errorhandler\ErrorToExceptionHandler;
use pocketmine\utils\Filesystem;
use Symfony\Component\Filesystem\Path;
use ZipArchive;
use function file_put_contents;
use function glob;
use function is_file;
use function mkdir;
use function restore_error_handler;
use function str_repeat;
use function substr;
use function sys_get_temp_dir;
use function uniqid;

final class WorldArchiveTest extends TestCase{

	public function testSkipsLevelDbLockAndLogFiles() : void{
		$tmp = Path::join(sys_get_temp_dir(), "ludus_pack_" . uniqid("", true));
		$src = Path::join($tmp, "world");
		$db = Path::join($src, "db");
		$zip = Path::join($tmp, "nested", "map.zip");
		$out = Path::join($tmp, "out");

		mkdir($db, 0777, true);
		file_put_contents(Path::join($src, "level.dat"), "level");
		file_put_contents(Path::join($db, "CURRENT"), "current");
		file_put_contents(Path::join($db, "LOCK"), "");
		file_put_contents(Path::join($db, "LOG"), "debug");
		file_put_contents(Path::join($db, "LOG.old"), "old");

		try{
			WorldArchive::pack($src, $zip);
			WorldArchive::extract($zip, $out);

			self::assertStringEqualsFile(Path::join($out, "level.dat"), "level");
			self::assertTrue(is_file(Path::join($out, "db", "CURRENT")));
			self::assertFalse(is_file(Path::join($out, "db", "LOCK")));
			self::assertFalse(is_file(Path::join($out, "db", "LOG")));
			self::assertFalse(is_file(Path::join($out, "db", "LOG.old")));
		}finally{
			Filesystem::recursiveUnlink($tmp);
		}
	}

	public function testRefusesFilesThatWouldLandOutside() : void{
		$tmp = Path::join(sys_get_temp_dir(), "ludus_evil_" . uniqid("", true));
		$zipPath = Path::join($tmp, "evil.zip");

		mkdir($tmp);
		$zip = new ZipArchive();
		$zip->open($zipPath, ZipArchive::CREATE);
		$zip->addFromString("../escape.txt", "boom");
		$zip->close();

		try{
			$this->expectException(WorldTemplateException::class);
			WorldArchive::extract($zipPath, Path::join($tmp, "out"));
		}finally{
			Filesystem::recursiveUnlink($tmp);
		}
	}

	public function testAnyFailureIsAWorldTemplateExceptionAndLeavesNoFiles() : void{
		$tmp = Path::join(sys_get_temp_dir(), "ludus_damaged_" . uniqid("", true));
		$world = Path::join($tmp, "world");
		$zipPath = Path::join($tmp, "map.zip");
		$blocked = Path::join($tmp, "blocked.zip");
		$out = Path::join($tmp, "out");

		mkdir($world, 0777, true);
		mkdir($blocked); // a folder where the file should go
		file_put_contents(Path::join($blocked, "file"), "");
		file_put_contents(Path::join($world, "level.dat"), str_repeat("level", 100));
		WorldArchive::pack($world, $zipPath);
		$bytes = Filesystem::fileGetContents($zipPath);
		file_put_contents($zipPath, substr($bytes, 0, 40) . "damaged" . substr($bytes, 47));

		ErrorToExceptionHandler::set(); // as in a server
		try{
			foreach([
				static fn() => WorldArchive::pack($world, $blocked),
				static fn() => WorldArchive::pack($world, Path::join($zipPath, "inside", "map.zip")),
				static fn() => WorldArchive::extract($zipPath, $out),
				static fn() => WorldArchive::extract($zipPath, Path::join($zipPath, "inside"))
			] as $index => $action){
				try{
					$action();
					self::fail("Action $index can't work");
				}catch(WorldTemplateException){
					self::assertSame([], glob(Path::join($tmp, "*.tmp")), "action $index");
				}
			}
		}finally{
			restore_error_handler();
			Filesystem::recursiveUnlink($tmp);
		}
	}
}
