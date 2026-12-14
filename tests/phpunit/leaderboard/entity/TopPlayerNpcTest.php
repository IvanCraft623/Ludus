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

namespace IvanCraft623\Ludus\leaderboard\entity;

use Closure;
use IvanCraft623\Ludus\leaderboard\Leaderboard;
use IvanCraft623\Ludus\leaderboard\LeaderboardEntry;
use IvanCraft623\Ludus\leaderboard\LeaderboardListener;
use IvanCraft623\Ludus\testing\TestPlayer;
use PHPUnit\Framework\TestCase;
use pocketmine\entity\Location;
use pocketmine\entity\Skin;
use pocketmine\event\player\PlayerChangeSkinEvent;
use pocketmine\network\mcpe\convert\LegacySkinAdapter;
use pocketmine\network\mcpe\convert\TypeConverter;
use pocketmine\player\Player;
use pocketmine\Server;
use pocketmine\world\World;
use function str_repeat;

final class TopPlayerNpcTest extends TestCase{

	protected function setUp() : void{
		$typeConverter = $this->createStub(TypeConverter::class);
		$typeConverter->method("getSkinAdapter")->willReturn(new LegacySkinAdapter());
		TypeConverter::setInstance($typeConverter);
	}

	protected function tearDown() : void{
		TypeConverter::reset();
	}

	private function createSkin(string $id) : Skin{
		return new Skin($id, str_repeat("\x11\x22\x33\xff", 64 * 64), "", "geometry.humanoid.custom", "");
	}

	private function changeSkin(LeaderboardListener $listener, Player $player, string $skinId) : void{
		$listener->onPlayerChangeSkin(new PlayerChangeSkinEvent($player, $this->createSkin("old"), $this->createSkin($skinId)));
	}

	public function testWearsTheNewSkinOfItsPlayerWithoutLookingForItInTheWorlds() : void{
		$alice = new TestPlayer(1, "Alice");
		$bob = new TestPlayer(2, "Bob");
		$stranger = new TestPlayer(3, "Stranger");
		$server = $this->createMock(Server::class);
		$server->expects(self::never())->method("getWorldManager");
		$world = $this->createMock(World::class);
		$world->expects(self::never())->method("getEntities");
		$world->method("isLoaded")->willReturn(true);
		$world->method("getServer")->willReturn($server);
		$leaderboard = new Leaderboard("wins", static fn(Closure $onSuccess, Closure $onFailure) => $onSuccess([
			new LeaderboardEntry($alice->getUniqueId(), "Alice", 2),
			new LeaderboardEntry($bob->getUniqueId(), "Bob", 1)
		]));
		$listener = new LeaderboardListener();
		$npc = new TopPlayerNpc(new Location(0, 0, 0, $world, 0, 0), $this->createSkin("first"), $leaderboard, static fn() : string => "");

		$listener->addLeaderboard($leaderboard);
		$leaderboard->refresh();
		$this->changeSkin($listener, $alice, "new");
		self::assertSame("new", $npc->getSkin()->getSkinId());

		$this->changeSkin($listener, $bob, "bob");
		$this->changeSkin($listener, $stranger, "stranger");
		self::assertSame("new", $npc->getSkin()->getSkinId());

		$npc->close();
		self::assertCount(0, $leaderboard->getSkinChangeHooks()->toArray());
		$this->changeSkin($listener, $alice, "newer");
		self::assertSame("new", $npc->getSkin()->getSkinId());
	}
}
