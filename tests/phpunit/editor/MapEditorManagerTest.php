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

namespace IvanCraft623\Ludus\editor;

use DateTimeZone;
use IvanCraft623\Ludus\lobby\ServerLobby;
use IvanCraft623\Ludus\testing\TestPlayer;
use IvanCraft623\Ludus\testing\TestPlugin;
use PHPUnit\Framework\TestCase;
use pocketmine\block\VanillaBlocks;
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\block\BlockPlaceEvent;
use pocketmine\event\player\PlayerDropItemEvent;
use pocketmine\event\player\PlayerInteractEvent;
use pocketmine\event\player\PlayerItemUseEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\item\VanillaItems;
use pocketmine\math\Facing;
use pocketmine\math\Vector3;
use pocketmine\player\GameMode;
use pocketmine\player\Player;
use pocketmine\Server;
use pocketmine\utils\MainLogger;
use pocketmine\world\BlockTransaction;
use pocketmine\world\World;
use pocketmine\world\WorldManager;

final class MapEditorManagerTest extends TestCase{

	private function createPlugin() : TestPlugin{
		$server = $this->createStub(Server::class);
		$server->method("getLogger")->willReturn(new MainLogger(null, false, "Test", new DateTimeZone("UTC")));

		return TestPlugin::create($server);
	}

	private function createEditor() : TestPlayer{
		$server = $this->createStub(Server::class);
		$server->method("getGamemode")->willReturn(GameMode::SURVIVAL);

		return new TestPlayer(1, server: $server);
	}

	private function createSession(Player $player) : TestEditorSession{
		return new TestEditorSession($player, $this->createStub(World::class), (new ServerLobby($this->createStub(WorldManager::class)))->setHandler(static function() : void{}));
	}

	public function testToolsOnlyWorkForWhoeverIsEditing() : void{
		$manager = new MapEditorManager($this->createPlugin());
		$editor = $this->createEditor();
		$session = $this->createSession($editor);
		$manager->openSession($session);
		$tool = TestEditorSession::createToolItem();

		$use = new PlayerItemUseEvent($editor, $tool, Vector3::zero());
		$break = new BlockBreakEvent($editor, VanillaBlocks::STONE(), $tool);
		$drop = new PlayerDropItemEvent($editor, $tool);
		$world = $this->createStub(World::class);
		$world->method("isLoaded")->willReturn(true);
		$against = VanillaBlocks::STONE();
		$against->position($world, 0, 0, 0);
		$place = new BlockPlaceEvent($editor, new BlockTransaction($world), $against, $tool);
		$tap = new PlayerInteractEvent($editor, $tool, $against, null, Facing::UP);
		$manager->onPlayerInteract($tap);
		self::assertTrue($tap->isCancelled(), "an axe or a hoe would change the block");
		$manager->onPlayerItemUse($use);
		$manager->onBlockPlace($place);
		$manager->onBlockBreak($break);
		$manager->onPlayerDropItem($drop);
		self::assertSame([1, 1], [$session->uses, $session->blockBreaks]);
		self::assertTrue($use->isCancelled() && $break->isCancelled() && $place->isCancelled() && $drop->isCancelled());

		$otherUse = new PlayerItemUseEvent(new TestPlayer(2, "Other"), $tool, Vector3::zero());
		$normalBreak = new BlockBreakEvent($editor, VanillaBlocks::STONE(), VanillaItems::STICK());
		$manager->onPlayerItemUse($otherUse);
		$manager->onBlockBreak($normalBreak);
		self::assertSame([1, 1], [$session->uses, $session->blockBreaks]);
		self::assertFalse($otherUse->isCancelled() || $normalBreak->isCancelled());
	}

	public function testAPlayerHasOneSessionUntilTheyLeave() : void{
		$manager = new MapEditorManager($this->createPlugin());
		$editor = $this->createEditor();
		$first = $this->createSession($editor);
		$second = $this->createSession($editor);

		$manager->openSession($first);
		$manager->openSession($second);
		self::assertTrue($first->isClosed());
		self::assertSame($second, $manager->getSession($editor));

		self::assertCount(1, $editor->getInventory()->getContents());
		$manager->onPlayerQuit(new PlayerQuitEvent($editor, "", ""));
		self::assertSame([], $editor->getInventory()->getContents(), "they don't come back with the tools");
		self::assertTrue($second->isClosed());
		self::assertNull($manager->getSession($editor));
		self::assertFalse($manager->closeSession($editor));
	}

	public function testNobodyKeepsTheToolsWhenTheServerStops() : void{
		$manager = new MapEditorManager($this->createPlugin());
		$editor = $this->createEditor();
		$session = $this->createSession($editor);

		$manager->openSession($session);
		$manager->disable();

		self::assertTrue($session->isClosed());
		self::assertSame([], $editor->getInventory()->getContents());
	}

	public function testClosingASessionAlsoForgetsIt() : void{
		$manager = new MapEditorManager($this->createPlugin());
		$editor = $this->createEditor();
		$session = $this->createSession($editor);

		$manager->openSession($session);
		$session->close();
		self::assertNull($manager->getSession($editor));
	}
}
