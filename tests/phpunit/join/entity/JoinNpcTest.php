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

namespace IvanCraft623\Ludus\join\entity;

use DateTimeZone;
use IvanCraft623\Ludus\arena\ArenaManager;
use IvanCraft623\Ludus\join\JoinAvailability;
use IvanCraft623\Ludus\join\JoinRefusal;
use IvanCraft623\Ludus\join\JoinSettings;
use IvanCraft623\Ludus\join\LocalAvailabilityProvider;
use IvanCraft623\Ludus\join\LocalMatchmaker;
use IvanCraft623\Ludus\join\StandardRefusal;
use IvanCraft623\Ludus\join\TestArenaFactory;
use IvanCraft623\Ludus\join\ThrottledAvailabilityProvider;
use IvanCraft623\Ludus\testing\TestPlayer;
use IvanCraft623\Ludus\testing\TestPlugin;
use PHPUnit\Framework\TestCase;
use pocketmine\entity\Entity;
use pocketmine\entity\EntityFactory;
use pocketmine\entity\Location;
use pocketmine\entity\Skin;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\convert\LegacySkinAdapter;
use pocketmine\network\mcpe\convert\TypeConverter;
use pocketmine\player\Player;
use pocketmine\Server;
use pocketmine\utils\MainLogger;
use pocketmine\world\World;
use function str_repeat;

final class JoinNpcTest extends TestCase{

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

	/** @var list<string> */
	private array $taps = [];

	private function createSettings(ArenaManager $arenas) : JoinEntitySettings{
		return new JoinEntitySettings(
			new ThrottledAvailabilityProvider(
				new LocalAvailabilityProvider(
					$arenas,
					new LocalMatchmaker($arenas, new TestArenaFactory(static fn() : JoinRefusal => StandardRefusal::ARENA_FULL), new \SimpleLogger()),
					new JoinSettings(static function() : void{})
				),
				$this->plugin->getScheduler(),
				2
			),
			function(Player $player, Entity&JoinEntity $entity) : void{
				$this->taps[] = $player->getName() . " " . $entity->getFilter();
			},
			static fn(?Player $viewer, JoinAvailability $availability, ?string $filter) : string => $availability->playerCount . " playing"
		);
	}

	private function createNpc(JoinEntitySettings $settings) : JoinNpc{
		return new JoinNpc(
			new Location(0, 0, 0, $this->world, 0, 0),
			new Skin("skin", str_repeat("\x11\x22\x33\xff", 64 * 64), "", "geometry.humanoid.custom", ""),
			$settings
		);
	}

	public function testSavedNpcsAreLoadedAgain() : void{
		$settings = $this->createSettings(new ArenaManager());
		JoinNpc::register("ludustest:join_npc", static fn() : JoinEntitySettings => $settings);
		$loaded = EntityFactory::getInstance()->createFromData($this->world, $this->createNpc($settings)->setFilter("snow")->saveNBT());

		self::assertInstanceOf(JoinNpc::class, $loaded);
		self::assertSame("snow", $loaded->getFilter());
	}

	public function testATapOnlyTellsTheGame() : void{
		$npc = $this->createNpc($this->createSettings(new ArenaManager()));
		$npc->setFilter("snow");
		$npc->onInteract(new TestPlayer(1, "Alice"), Vector3::zero());

		self::assertSame(["Alice snow"], $this->taps);
	}
}
