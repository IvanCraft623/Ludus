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

namespace IvanCraft623\Ludus\arena;

use DateTimeZone;
use IvanCraft623\Ludus\arena\phase\TestPhase;
use IvanCraft623\Ludus\testing\TestPlayer;
use IvanCraft623\Ludus\testing\TestPlugin;
use PHPUnit\Framework\TestCase;
use pocketmine\command\CommandSender;
use pocketmine\event\HandlerListManager;
use pocketmine\event\player\PlayerChatEvent;
use pocketmine\player\chat\StandardChatFormatter;
use pocketmine\player\Player;
use pocketmine\plugin\PluginManager;
use pocketmine\Server;
use pocketmine\utils\MainLogger;
use function array_values;

final class ArenaChatListenerTest extends TestCase{

	private TestPlayer $alice;
	private TestPlayer $spectator;
	private TestPlayer $carol;
	private TestPlayer $dave;
	private CommandSender $console;

	/**
	 * Alice and a spectator are in an arena, Carol in one of another game, and Dave in none.
	 */
	protected function setUp() : void{
		$arenas = new ArenaManager();
		$otherGameArenas = new ArenaManager();
		$arena = new TestArena(null, new TestPhase("ingame"));
		$otherArena = new TestArena(null, new TestPhase("ingame"));
		$arenas->registerArena($arena);
		$otherGameArenas->registerArena($otherArena);

		$this->alice = new TestPlayer(1, "Alice");
		$this->spectator = new TestPlayer(2, "Spectator");
		$this->carol = new TestPlayer(3, "Carol");
		$this->dave = new TestPlayer(4, "Dave");
		$this->console = $this->createStub(CommandSender::class);
		$arena->addPlayer($this->alice);
		$arena->addSpectator($this->spectator);
		$otherArena->addPlayer($this->carol);

		$plugin = $this->createPlugin();
		(new ArenaChatListener($plugin, $arenas, "!"))->enable();
		(new ArenaChatListener($plugin, $otherGameArenas, "!"))->enable();
	}

	protected function tearDown() : void{
		HandlerListManager::global()->unregisterAll();
	}

	public function testPlayersOnlyReadThoseInTheirArena() : void{
		self::assertSame([$this->alice, $this->spectator, $this->console], $this->write($this->alice, "hi")->getRecipients());
		self::assertSame([$this->carol, $this->console], $this->write($this->carol, "hi")->getRecipients());
		self::assertSame([$this->dave, $this->console], $this->write($this->dave, "hi")->getRecipients());
	}

	public function testAMessageWithThePrefixReachesEveryone() : void{
		$event = $this->write($this->alice, "! hi");

		self::assertSame("hi", $event->getMessage());
		self::assertSame($this->getEveryone(), $event->getRecipients());

		$event = $this->write($this->alice, "!");
		self::assertSame("!", $event->getMessage());
		self::assertSame([$this->alice, $this->spectator, $this->console], $event->getRecipients());
	}

	public function testThoseAnotherPluginRemovedDoNotComeBack() : void{
		self::assertSame([$this->alice], $this->write($this->alice, "hi", [$this->alice, $this->carol])->getRecipients());
		self::assertSame([$this->alice, $this->carol], $this->write($this->alice, "!hi", [$this->alice, $this->carol])->getRecipients());
	}

	/**
	 * @param ?list<CommandSender> $recipients
	 */
	private function write(Player $player, string $message, ?array $recipients = null) : PlayerChatEvent{
		$event = new PlayerChatEvent($player, $message, $recipients ?? $this->getEveryone(), new StandardChatFormatter());
		$event->call();
		$event->setRecipients(array_values($event->getRecipients())); // only who they are matters

		return $event;
	}

	/**
	 * @return list<CommandSender>
	 */
	private function getEveryone() : array{
		return [$this->alice, $this->spectator, $this->carol, $this->dave, $this->console];
	}

	private function createPlugin() : TestPlugin{
		$server = $this->createStub(Server::class);
		$server->method("getPluginManager")->willReturn(new PluginManager($server, null));
		$server->method("getLogger")->willReturn(new MainLogger(null, false, "Test", new DateTimeZone("UTC")));

		return TestPlugin::create($server);
	}
}
