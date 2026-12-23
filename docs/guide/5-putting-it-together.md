# 5. Putting it together

## Create the matches

Your [ArenaFactory](../../src/IvanCraft623/Ludus/join/ArenaFactory.php) creates a match when no other has room, with its own copy of the map:

**`src/examples/Spleef/SpleefArenaFactory.php`**

```php
<?php

declare(strict_types=1);

namespace examples\Spleef;

use IvanCraft623\Ludus\join\ArenaFactory;
use IvanCraft623\Ludus\join\ArenaRequest;
use Ramsey\Uuid\Uuid;

/**
 * Opens a match when no other has room.
 *
 * @implements ArenaFactory<SpleefArena>
 */
final class SpleefArenaFactory implements ArenaFactory{

	public function __construct(private readonly Spleef $plugin){
	}

	public function canCreateArena() : bool{
		return true;
	}

	public function getMaxGroupSize() : int{
		return SpleefArena::MAX_PLAYERS;
	}

	public function createArena(ArenaRequest $request) : SpleefArena{
		$map = $this->plugin->getMap();
		$arenaId = Uuid::uuid4();

		return new SpleefArena(
			$arenaId,
			$this->plugin->getLobby(),
			$map,
			$this->plugin->getArenaWorldManager()->createWorld($arenaId, $map->name)
		);
	}
}
```

## Let players in

Three things take players into a match:

- **[LocalMatchmaker](../../src/IvanCraft623/Ludus/join/LocalMatchmaker.php)** looks for a match with room. If there is none, it asks your factory for a new one.
- **[JoinService](../../src/IvanCraft623/Ludus/join/JoinService.php)** is what you call when someone wants to play.
- **[JoinSettings](../../src/IvanCraft623/Ludus/join/JoinSettings.php)** says who can join, and which function tells them how it went.

One class creates them:

**`src/examples/Spleef/SpleefJoinFactory.php`**

```php
<?php

declare(strict_types=1);

namespace examples\Spleef;

use IvanCraft623\Ludus\join\JoinService;
use IvanCraft623\Ludus\join\JoinSettings;
use IvanCraft623\Ludus\join\LocalMatchmaker;

/**
 * Creates what takes players into a match.
 */
final class SpleefJoinFactory{

	private const MAX_ARENAS = 20;

	private readonly LocalMatchmaker $matchmaker;
	private readonly JoinSettings $settings;

	public function __construct(private readonly Spleef $plugin){
		$this->matchmaker = (new LocalMatchmaker($plugin->getArenaManager(), new SpleefArenaFactory($plugin), $plugin->getLogger()))
			->setMaxArenas(self::MAX_ARENAS);
		$this->settings = $this->createJoinSettings();
	}

	public function createJoinService() : JoinService{
		return new JoinService(
			$this->plugin->getArenaManager(),
			$this->matchmaker,
			$this->plugin->getLobby(),
			$this->settings,
			$this->plugin->getLogger()
		);
	}

	private function createJoinSettings() : JoinSettings{
		return (new JoinSettings((new JoinMessenger())->sendResult(...)))
			->setMaxPartySize(SpleefArena::MAX_PLAYERS)
			->setPermission(Spleef::PERMISSION_JOIN);
	}
}
```

The result is a [JoinResult](../../src/IvanCraft623/Ludus/join/JoinResult.php), or a [refusal](../../src/IvanCraft623/Ludus/join/StandardRefusal.php) if they couldn't join. Keep the `default`: there can be more in the future.

**`src/examples/Spleef/JoinMessenger.php`**

```php
<?php

declare(strict_types=1);

namespace examples\Spleef;

use IvanCraft623\Ludus\join\JoinRefusal;
use IvanCraft623\Ludus\join\JoinResult;
use IvanCraft623\Ludus\join\StandardRefusal;
use pocketmine\player\Player;

/**
 * Tells players how it went when they try to join.
 */
final class JoinMessenger{

	public function sendResult(Player $player, JoinResult|JoinRefusal $result) : void{
		$message = match($result){
			JoinResult::JOINED => "You joined Spleef!",
			JoinResult::ALREADY_IN_ARENA => "You are already in a game.",
			StandardRefusal::COOLDOWN => "Wait a moment before joining again.",
			StandardRefusal::ARENA_FULL => "Every game is full right now.",
			default => "You cannot join right now."
		};

		$player->sendMessage($message);
	}
}
```

And this is the command:

**`src/examples/Spleef/SpleefCommand.php`**

```php
<?php

declare(strict_types=1);

namespace examples\Spleef;

use IvanCraft623\Ludus\arena\ArenaManager;
use IvanCraft623\Ludus\join\JoinService;
use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\command\utils\InvalidCommandSyntaxException;
use pocketmine\player\Player;
use pocketmine\plugin\PluginOwned;
use pocketmine\plugin\PluginOwnedTrait;

final class SpleefCommand extends Command implements PluginOwned{
	use PluginOwnedTrait;

	public function __construct(
		Spleef $plugin,
		private readonly JoinService $joinService,
		private readonly ArenaManager $arenas
	){
		parent::__construct("spleef", "Join or leave a game of Spleef", "/spleef <join|leave>");
		$this->setPermission(Spleef::PERMISSION_JOIN);
		$this->owningPlugin = $plugin;
	}

	public function execute(CommandSender $sender, string $commandLabel, array $args) : void{
		if(!$sender instanceof Player){
			$sender->sendMessage("Only players can use this command.");
			return;
		}

		switch($args[0] ?? ""){
			case "join":
				$this->joinService->join($sender);
				return;
			case "leave":
				$this->arenas->getArenaByPlayer($sender)?->removePlayer($sender);
				return;
			default:
				throw new InvalidCommandSyntaxException();
		}
	}
}
```

## The plugin

The main class creates the pieces and starts them:

**`src/examples/Spleef/Spleef.php`**

```php
<?php

declare(strict_types=1);

namespace examples\Spleef;

use IvanCraft623\Ludus\arena\ArenaListener;
use IvanCraft623\Ludus\arena\ArenaManager;
use IvanCraft623\Ludus\join\JoinService;
use IvanCraft623\Ludus\lobby\ServerLobby;
use IvanCraft623\Ludus\map\SpawnMap;
use IvanCraft623\Ludus\world\ArenaWorldManager;
use IvanCraft623\Ludus\world\SpawnPoint;
use IvanCraft623\Ludus\world\template\WorldTemplateException;
use pocketmine\plugin\DisablePluginException;
use pocketmine\plugin\PluginBase;
use Symfony\Component\Filesystem\Path;

final class Spleef extends PluginBase{

	public const PERMISSION_JOIN = "spleef.join";

	private const PREFIX = "spleef"; //of its worlds and commands

	private ArenaManager $arenas;
	private ArenaWorldManager $worlds;
	private ServerLobby $lobby;
	private SpawnMap $map;
	private JoinService $joinService;

	protected function onLoad() : void{
		$this->arenas = new ArenaManager();
		$this->lobby = new ServerLobby($this->getServer()->getWorldManager());
		$this->worlds = new ArenaWorldManager($this, $this->arenas, self::PREFIX, Path::join($this->getDataFolder(), "templates"));
		$this->map = $this->createMap();
		$joinFactory = new SpleefJoinFactory($this);
		$this->joinService = $joinFactory->createJoinService();
	}

	protected function onEnable() : void{
		$this->loadMap();
		$this->registerCommand();
		(new ArenaListener($this, $this->arenas))->enable();
	}

	protected function onDisable() : void{
		$this->arenas->closeAll();
		$this->worlds->disable();
	}

	private function createMap() : SpawnMap{
		return new SpawnMap("Snow", [
			new SpawnPoint(4.5, 21.0, 4.5),
			new SpawnPoint(11.5, 21.0, 4.5),
			new SpawnPoint(4.5, 21.0, 11.5),
			new SpawnPoint(11.5, 21.0, 11.5)
		]);
	}

	private function loadMap() : void{
		$mapFile = "maps/Snow.zip";
		$this->saveResource($mapFile);
		$this->worlds->enable();

		try{
			$this->worlds->getTemplateManager()->loadTemplate($this->map->name, Path::join($this->getDataFolder(), $mapFile));
		}catch(WorldTemplateException $e){
			$this->getLogger()->critical("Could not load the map: " . $e->getMessage());
			throw new DisablePluginException();
		}
	}

	private function registerCommand() : void{
		$this->getServer()->getCommandMap()->register(self::PREFIX, new SpleefCommand($this, $this->joinService, $this->arenas));
	}

	public function getArenaManager() : ArenaManager{
		return $this->arenas;
	}

	public function getArenaWorldManager() : ArenaWorldManager{
		return $this->worlds;
	}

	public function getLobby() : ServerLobby{
		return $this->lobby;
	}

	public function getMap() : SpawnMap{
		return $this->map;
	}
}
```

**`plugin.yml`**

```yaml
name: Spleef
main: examples\Spleef\Spleef
version: 1.0.0
api: 5.34.0

permissions:
  spleef.join:
    default: true
```

- **[ArenaWorldManager](../../src/IvanCraft623/Ludus/world/ArenaWorldManager.php)** makes a copy of the map for each match and removes it when the match closes, and its [WorldTemplateManager](../../src/IvanCraft623/Ludus/world/template/WorldTemplateManager.php) loads the `.zip` they are copied from. The second argument is an ID that no other plugin on the server may use.
- **[ArenaListener](../../src/IvanCraft623/Ludus/arena/ArenaListener.php)** makes phases advance and delivers each player's events to their match. Enable it once.

Don't forget `closeAll()` when the plugin is disabled.

> 💡 If you use PHPStan, write `@var ArenaManager<SpleefArena>` on the property, and it knows that `getArenaByPlayer()` returns a `SpleefArena`.

## Add the map

Copy [Snow.zip](../../examples/spleef/resources/maps/Snow.zip), the map of the finished plugin, to `resources/maps/Snow.zip` in yours.

To build your own, see [Make a map](../features/maps.md#make-a-map).

## Play

Build the plugin, start the server and run `/spleef join` with two players. This is what should happen:

1. The first player appears on the snow and waits.
2. When the second one joins, a countdown of 15 seconds starts.
3. Both get a shovel and can break the snow.
4. Whoever falls watches the other win. Five seconds later, both are back in the lobby.

Something else happened? See [Common problems](../common-problems.md).

You now have a complete minigame. 🎉 Next, [choose what to add](../README.md#i-want-to).

---

[⬅️ Events](4-events.md) · [📚 All pages](../README.md) · [Joining ➡️](../features/joining.md)
