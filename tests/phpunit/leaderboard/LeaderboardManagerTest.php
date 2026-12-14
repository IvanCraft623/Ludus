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

namespace IvanCraft623\Ludus\leaderboard;

use Closure;
use DateTimeZone;
use IvanCraft623\Ludus\leaderboard\entity\LeaderboardText;
use IvanCraft623\Ludus\leaderboard\entity\TopPlayerNpc;
use IvanCraft623\Ludus\testing\TestPlugin;
use PHPUnit\Framework\TestCase;
use pocketmine\entity\EntityFactory;
use pocketmine\entity\Location;
use pocketmine\network\mcpe\convert\LegacySkinAdapter;
use pocketmine\network\mcpe\convert\TypeConverter;
use pocketmine\player\Player;
use pocketmine\Server;
use pocketmine\utils\MainLogger;
use pocketmine\world\World;
use Ramsey\Uuid\Uuid;
use function count;

final class LeaderboardManagerTest extends TestCase{

	private TestPlugin $plugin;
	private World $world;

	protected function setUp() : void{
		$server = $this->createStub(Server::class);
		$server->method("getLogger")->willReturn(new MainLogger(null, false, "Test", new DateTimeZone("UTC")));
		$world = $this->createStub(World::class);
		$world->method("isLoaded")->willReturn(true);
		$world->method("getServer")->willReturn($server);

		$typeConverter = $this->createStub(TypeConverter::class);
		$typeConverter->method("getSkinAdapter")->willReturn(new LegacySkinAdapter());
		TypeConverter::setInstance($typeConverter);

		$this->plugin = TestPlugin::create($server);
		$this->world = $world;
	}

	protected function tearDown() : void{
		TypeConverter::reset();
	}

	/**
	 * @param non-empty-list<string> $names
	 */
	private function createManager(array $names = ["wins", "kills"]) : LeaderboardManager{
		$settings = [];
		foreach($names as $name){
			$settings[$name] = new LeaderboardSettings(
				fetchEntries: static function(Closure $onSuccess, Closure $onFailure) : void{
					$onSuccess([new LeaderboardEntry(Uuid::fromString("815e76d4-6248-3c27-9dc5-e49230a5dec4"), "Alex", 12)]);
				},
				formatText: static fn(?Player $viewer, array $entries) : string => $name . " " . count($entries),
				formatTopPlayerTag: static fn(?Player $viewer, int $rank, ?LeaderboardEntry $entry) : string => "$name #$rank " . ($entry->name ?? "nobody")
			);
		}

		return new LeaderboardManager($this->plugin, $settings);
	}

	private function createLocation() : Location{
		return new Location(0, 0, 0, $this->world, 0, 0);
	}

	public function testSavedEntitiesAreLoadedAgain() : void{
		$manager = $this->createManager();
		LeaderboardManager::registerEntities("ludustest", static function() use (&$manager) : LeaderboardManager{
			return $manager;
		});
		$text = $manager->createText($this->createLocation(), "kills")->saveNBT();
		$npc = $manager->createTopPlayerNpc($this->createLocation(), "kills")->setRank(3)->saveNBT();
		$manager = $this->createManager();

		$loadedText = EntityFactory::getInstance()->createFromData($this->world, $text);
		self::assertInstanceOf(LeaderboardText::class, $loadedText);
		self::assertSame("kills", $loadedText->getLeaderboard()->getName());

		$loadedNpc = EntityFactory::getInstance()->createFromData($this->world, $npc);
		self::assertInstanceOf(TopPlayerNpc::class, $loadedNpc);
		self::assertSame("kills #3 nobody", $loadedNpc->getNameTag());
	}

	public function testEntitiesOfARemovedLeaderboardShowTheFirstOne() : void{
		$manager = $this->createManager();
		LeaderboardManager::registerEntities("ludustest", static function() use (&$manager) : LeaderboardManager{
			return $manager;
		});
		$text = $manager->createText($this->createLocation(), "kills")->saveNBT();
		$manager = $this->createManager(["wins"]);
		$loaded = EntityFactory::getInstance()->createFromData($this->world, $text);

		self::assertInstanceOf(LeaderboardText::class, $loaded);
		self::assertSame("wins", $loaded->getLeaderboard()->getName());

		// It comes back if the game has that leaderboard again.
		$manager = $this->createManager();
		$loaded = EntityFactory::getInstance()->createFromData($this->world, $loaded->saveNBT());
		self::assertInstanceOf(LeaderboardText::class, $loaded);
		self::assertSame("kills", $loaded->getLeaderboard()->getName());
	}
}
