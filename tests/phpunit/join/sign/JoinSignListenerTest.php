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

namespace IvanCraft623\Ludus\join\sign;

use DateTimeZone;
use IvanCraft623\Ludus\join\JoinAvailability;
use IvanCraft623\Ludus\join\JoinAvailabilityProvider;
use IvanCraft623\Ludus\testing\TestPlayer;
use IvanCraft623\Ludus\testing\TestPlugin;
use PHPUnit\Framework\TestCase;
use pocketmine\block\BaseSign;
use pocketmine\block\utils\SignText;
use pocketmine\block\VanillaBlocks;
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\block\SignChangeEvent;
use pocketmine\event\player\PlayerInteractEvent;
use pocketmine\item\VanillaItems;
use pocketmine\math\Facing;
use pocketmine\player\Player;
use pocketmine\Server;
use pocketmine\utils\MainLogger;
use pocketmine\world\World;
use pocketmine\world\WorldManager;

final class JoinSignListenerTest extends TestCase{

	private BaseSign $sign;
	private TestPlugin $plugin;
	/** @var list<string> */
	private array $taps = [];
	private JoinSignListener $listener;
	private int $players = 0;
	private int $blockUpdates = 0;
	private int $denied = 0;

	protected function setUp() : void{
		$this->sign = VanillaBlocks::OAK_SIGN();

		$world = $this->createStub(World::class);
		$world->method("isLoaded")->willReturn(true);
		$world->method("getFolderName")->willReturn("lobby");
		$world->method("isChunkLoaded")->willReturn(true);
		$world->method("getBlockAt")->willReturn($this->sign);
		$world->method("setBlockAt")->willReturnCallback(function() : void{
			$this->blockUpdates++;
		});
		$this->sign->position($world, 1, 2, 3);

		$worldManager = $this->createStub(WorldManager::class);
		$worldManager->method("getWorldByName")->willReturn($world);
		$server = $this->createStub(Server::class);
		$server->method("getLogger")->willReturn(new MainLogger(null, false, "Test", new DateTimeZone("UTC")));
		$server->method("getWorldManager")->willReturn($worldManager);

		$availabilityProvider = $this->createStub(JoinAvailabilityProvider::class);
		$availabilityProvider->method("getAvailability")->willReturnCallback(fn() : JoinAvailability => new JoinAvailability($this->players, true));

		$this->plugin = TestPlugin::create($server);
		$this->listener = new JoinSignListener(
			$this->plugin,
			$availabilityProvider,
			new JoinSignSettings(
				marker: "[game]",
				createPermission: "sign.create",
				removePermission: "sign.remove",
				formatLines: static fn(JoinAvailability $availability) : array => ["Open", $availability->playerCount . " playing"],
				onUse: function(Player $player, ?string $filter) : void{
					$this->taps[] = $player->getName() . " " . $filter;
				},
				onNoPermission: function() : void{
					$this->denied++;
				}
			)
		);
	}

	private function write(TestPlayer $player) : SignChangeEvent{
		$text = new SignText(["[game]", "duos", "", ""]);
		$event = new SignChangeEvent($this->sign, $player, $text);

		$this->listener->onSignChange($event);
		if(!$event->isCancelled()){
			$this->sign->setFaceText(true, $text);
			$this->plugin->getScheduler()->mainThreadHeartbeat(1);
		}

		return $event;
	}

	public function testANewSignShowsTheMatchesAndOnlyChangesWhenTheyDo() : void{
		$this->write(new TestPlayer(1, "Admin", ["sign.create" => true]));
		self::assertCount(1, $this->listener->getSigns());
		self::assertSame(["[game]", "duos", "Open", "0 playing"], $this->sign->getFaceText(true)->getLines());

		$this->listener->refresh();
		self::assertSame(1, $this->blockUpdates);

		$this->players = 3;
		$this->listener->refresh();
		self::assertSame(["[game]", "duos", "Open", "3 playing"], $this->sign->getFaceText(true)->getLines());
		self::assertSame(2, $this->blockUpdates);
	}

	public function testPlacingAndRemovingNeedPermission() : void{
		$player = new TestPlayer(1, "Player", ["sign.create" => false, "sign.remove" => false]);
		self::assertTrue($this->write($player)->isCancelled());
		self::assertCount(0, $this->listener->getSigns());

		$this->write(new TestPlayer(2, "Admin", ["sign.create" => true]));
		$break = new BlockBreakEvent($player, $this->sign, VanillaItems::AIR());
		$this->listener->onBlockBreak($break);
		self::assertTrue($break->isCancelled());
		self::assertSame(2, $this->denied);
	}

	public function testTappingTellsTheGameWhatTheSignAsksFor() : void{
		$this->write(new TestPlayer(1, "Admin", ["sign.create" => true]));
		$tap = new PlayerInteractEvent(new TestPlayer(2, "Player"), VanillaItems::AIR(), $this->sign, null, Facing::UP, PlayerInteractEvent::RIGHT_CLICK_BLOCK);
		$this->listener->onPlayerInteract($tap);

		self::assertTrue($tap->isCancelled());
		self::assertSame(["Player duos"], $this->taps);
	}
}
