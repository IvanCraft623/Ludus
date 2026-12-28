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
use Symfony\Component\Filesystem\Path;
use function count;
use function dirname;
use function explode;
use function preg_match_all;
use function preg_replace;
use function str_contains;
use function trim;
use const PREG_SET_ORDER;

final class DocsTest extends TestCase{

	public function testGuideShowsEveryFileOfTheSpleefExample() : void{
		$root = dirname(__DIR__, 2);
		$example = Path::join($root, "examples", "spleef");
		$shownPaths = [];

		foreach($this->findPages("docs/guide") as $page){
			preg_match_all('/^\*\*`([^`]+)`\*\*\n\n```\w+\n(.*?)^```/ms', $this->read($page), $files, PREG_SET_ORDER);

			foreach($files as [, $path, $code]){
				self::assertSame($this->read(Path::join($example, $path)), $code, "$page: $path");
				$shownPaths[] = $path;
			}

			preg_match_all('/^\*\*\[`([^`]+)`\]\(/m', $this->read($page), $linkedPaths);
			$shownPaths = [...$shownPaths, ...$linkedPaths[1]];
		}

		$paths = ["plugin.yml"];
		/** @var SplFileInfo $file */
		foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(Path::join($example, "src"), FilesystemIterator::SKIP_DOTS)) as $file){
			$paths[] = Path::makeRelative($file->getPathname(), $example);
		}
		self::assertEqualsCanonicalizing($paths, $shownPaths);
	}

	public function testPagesShowTheCodeOfTheFilesTheyLink() : void{
		$count = 0;

		foreach($this->findPages("docs") as $page){
			preg_match_all('/^\*\*\[`[^`]+`\]\(([^)]+)\)\*\*\n\n```php\n(.*?)^```/ms', $this->read($page), $excerpts, PREG_SET_ORDER);

			foreach($excerpts as [, $path, $excerpt]){
				$this->assertIsExcerpt($excerpt, $this->read(Path::join(dirname($page), $path)), "$page: $path");
				$count++;
			}
		}
		self::assertGreaterThan(0, $count);
	}

	public function testExampleReadmesShowTheirOwnCode() : void{
		$root = dirname(__DIR__, 2);

		foreach(["ffa", "practice", "teamfight", "maze"] as $example){
			$code = "";
			/** @var SplFileInfo $file */
			foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(Path::join($root, "examples", $example, "src"), FilesystemIterator::SKIP_DOTS)) as $file){
				$code .= $this->read($file->getPathname());
			}

			preg_match_all('/^```php\n(.*?)^```/ms', $this->read(Path::join($root, "examples", $example, "README.md")), $excerpts);
			self::assertNotSame(0, count($excerpts[1]), "$example shows no code");
			foreach($excerpts[1] as $excerpt){
				$this->assertIsExcerpt($excerpt, $code, $example);
			}
		}
	}

	/**
	 * "// ..." stands for code that was left out, and the indentation doesn't matter.
	 */
	private function assertIsExcerpt(string $excerpt, string $code, string $message) : void{
		foreach(explode("// ...\n", (string) preg_replace('/^\t+/m', "", $excerpt)) as $part){
			self::assertStringContainsString(trim($part, "\n"), (string) preg_replace('/^\t+/m', "", $code), $message);
		}
	}

	/**
	 * @return list<string> paths of the pages in a folder and those inside it
	 */
	private function findPages(string $directory) : array{
		$pages = [];
		$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(Path::join(dirname(__DIR__, 2), $directory), FilesystemIterator::SKIP_DOTS));

		/** @var SplFileInfo $file */
		foreach($files as $file){
			if($file->getExtension() === "md" && !str_contains($file->getPathname(), "/vendor/")){
				$pages[] = $file->getPathname();
			}
		}

		return $pages;
	}

	private function read(string $path) : string{
		return Filesystem::fileGetContents($path);
	}
}
