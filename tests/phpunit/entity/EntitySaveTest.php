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

namespace IvanCraft623\Ludus\entity;

use FilesystemIterator;
use IvanCraft623\Ludus\join\entity\JoinNpc;
use IvanCraft623\Ludus\leaderboard\entity\LeaderboardText;
use IvanCraft623\Ludus\leaderboard\entity\TopPlayerNpc;
use PHPUnit\Framework\TestCase;
use pocketmine\entity\Entity;
use pocketmine\entity\NeverSavedWithChunkEntity;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use SplFileInfo;
use function class_exists;
use function dirname;
use function is_subclass_of;
use function str_replace;
use function strlen;
use function substr;

final class EntitySaveTest extends TestCase{

	/** Entities that games register with a save ID, as the docs tell them to. */
	private const SAVED_ENTITIES = [
		JoinNpc::class => true,
		LeaderboardText::class => true,
		TopPlayerNpc::class => true
	];

	/**
	 * Spawning an entity that is neither registered nor marked as never saved crashes the server.
	 */
	public function testEntitiesThatGamesDoNotRegisterAreNeverSaved() : void{
		$sourceDirectory = dirname(__DIR__, 3) . "/src/";
		$checked = 0;

		/** @var SplFileInfo $file */
		foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($sourceDirectory, FilesystemIterator::SKIP_DOTS)) as $file){
			$class = str_replace("/", "\\", substr($file->getPathname(), strlen($sourceDirectory), -strlen(".php")));
			if(!class_exists($class) || !is_subclass_of($class, Entity::class) || (new ReflectionClass($class))->isAbstract() || isset(self::SAVED_ENTITIES[$class])){
				continue;
			}

			$checked++;
			self::assertTrue(is_subclass_of($class, NeverSavedWithChunkEntity::class), "$class must implement NeverSavedWithChunkEntity");
		}

		self::assertGreaterThan(0, $checked);
	}
}
