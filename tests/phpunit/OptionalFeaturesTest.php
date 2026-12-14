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

namespace IvanCraft623\Ludus;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use pocketmine\utils\Filesystem;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use function dirname;
use function implode;
use function preg_match;
use function str_contains;
use function str_replace;

/**
 * Signs, NPCs and leaderboards are there for whoever wants them, so the rest of the library can't need them.
 */
final class OptionalFeaturesTest extends TestCase{

	private const OPTIONAL_DIRECTORIES = ["join/sign", "join/entity", "join/network", "leaderboard", "testing"];

	/** Who can't use what: joining needs arenas, and options are for both. */
	private const FORBIDDEN_USES = [
		"arena" => ["join"],
		"option" => ["arena", "join", "map"]
	];

	public function testPackagesDoNotNeedEachOther() : void{
		foreach(self::FORBIDDEN_USES as $directory => $forbidden){
			$pattern = "/^use IvanCraft623\\\\Ludus\\\\(" . implode("|", $forbidden) . ")\\\\/m";

			/** @var SplFileInfo $file */
			foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2) . "/src/IvanCraft623/Ludus/$directory", FilesystemIterator::SKIP_DOTS)) as $file){
				self::assertDoesNotMatchRegularExpression($pattern, Filesystem::fileGetContents($file->getPathname()), $file->getPathname());
			}
		}
	}

	public function testNothingElseUsesThem() : void{
		$checked = 0;

		/** @var SplFileInfo $file */
		foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2) . "/src", FilesystemIterator::SKIP_DOTS)) as $file){
			$path = $file->getPathname();
			$code = Filesystem::fileGetContents($path);

			foreach(self::OPTIONAL_DIRECTORIES as $directory){
				if(str_contains($path, "/Ludus/$directory/")){
					continue;
				}

				$checked++;
				$namespace = str_replace("/", "\\\\", $directory);
				self::assertSame(0, preg_match("/^use IvanCraft623\\\\Ludus\\\\$namespace\\\\/m", $code), "$path uses $directory, which is optional");
			}
		}

		self::assertGreaterThan(0, $checked);
	}
}
