# Testing your game

Ludus has fake players, so you can check your rules with [PHPUnit](https://phpunit.de) in seconds, without a server.

> ⚠️ They are only for tests, and can change in any version.

## Prepare PHPUnit

Install it with PocketMine-MP, only to develop: they don't go in your plugin.

```bash
composer require --dev phpunit/phpunit pocketmine/pocketmine-mp
```

And run your tests:

```bash
vendor/bin/phpunit --bootstrap vendor/autoload.php tests
```

## Play a match

This test plays a whole match of [Spleef](../guide/2-arena.md) and checks that the last one standing wins:

**`tests/SpleefArenaTest.php`**

```php
<?php

declare(strict_types=1);

namespace examples\Spleef;

use examples\Spleef\phase\EndingPhase;
use examples\Spleef\phase\IngamePhase;
use IvanCraft623\Ludus\arena\ArenaManager;
use IvanCraft623\Ludus\lobby\ServerLobby;
use IvanCraft623\Ludus\map\SpawnMap;
use IvanCraft623\Ludus\testing\TestPlayer;
use IvanCraft623\Ludus\world\SpawnPoint;
use PHPUnit\Framework\TestCase;
use pocketmine\Server;
use pocketmine\world\World;
use pocketmine\world\WorldManager;
use Ramsey\Uuid\Uuid;

final class SpleefArenaTest extends TestCase{

	public function testTheLastOneStandingWins() : void{
		$world = $this->createStub(World::class);
		$world->method("isLoaded")->willReturn(true);
		$arenas = new ArenaManager();
		$arena = new SpleefArena(
			Uuid::uuid4(),
			new ServerLobby($this->createStub(WorldManager::class)),
			new SpawnMap("Snow", [new SpawnPoint(4.5, 21, 4.5)]),
			$world
		);
		$arenas->registerArena($arena);
		$alice = new TestPlayer(1, "Alice");
		$bob = new TestPlayer(2, "Bob");
		$arena->addPlayer($alice);
		$arena->addPlayer($bob);

		for($tick = 0; $tick < 20 * Server::TARGET_TICKS_PER_SECOND; $tick++){ // longer than the countdown
			$arenas->tick();
		}
		self::assertInstanceOf(IngamePhase::class, $arena->getPhase());

		$arena->eliminate($bob);
		$arenas->tick();

		self::assertInstanceOf(EndingPhase::class, $arena->getPhase());
		self::assertTrue($arena->getPlayers()->isActivePlayer($alice));
	}
}
```

- `ArenaManager::tick()` advances every match by one tick.
- The world is a stub: it only says that it's loaded, and has no blocks.
- [TestPlayer](../../src/IvanCraft623/Ludus/testing/TestPlayer.php) has real inventories, health, effects and position. To check what the player sees, extend it and replace `sendTitle()` or `sendForm()`.
- If a class of yours asks for a plugin, give it a [TestPlugin](../../src/IvanCraft623/Ludus/testing/TestPlugin.php).
- To check an event, call the method of your `ArenaEventHandler` with it.

Test on a real server what depends on it or on the game client: blocks, moving, menus and commands.

---

[📚 All pages](../README.md)
