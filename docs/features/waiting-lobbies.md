# Waiting lobbies

A small world where players wait, instead of waiting on the map.

## The files

Put two files in `resources/lobby/` of your plugin: `WaitingLobby.zip` with the world, and `WaitingLobby.json` with its details. To start, copy [those of the example](../../examples/spleef-full/resources/lobby). To build your own, follow [Make a map](maps.md#make-a-map).

```json
{
    "name": "Snowy island",
    "timeTicks": 6000,
    "spawns": [
        {"x": 0.5, "y": 65, "z": 0.5}
    ]
}
```

`timeTicks` is the time of day, and noon if you leave it out. It can also have a [leaderboard](leaderboards.md#in-the-waiting-lobby).

## Load it

Add this to `Spleef.php`:

```php
use IvanCraft623\Ludus\lobby\WaitingLobby;

private WaitingLobby $waitingLobby;

private function createWaitingLobby() : WaitingLobby{
	return new WaitingLobby(Path::join($this->getDataFolder(), "lobby"), $this->worlds, $this->getLogger());
}

private function loadWaitingLobby() : void{
	$this->saveResource("lobby/WaitingLobby.json"); // copies them to plugin_data the first time
	$this->saveResource("lobby/WaitingLobby.zip");
	if(!$this->waitingLobby->load()){
		$this->getLogger()->warning("There is no waiting lobby, so nobody can join");
	}
}

public function getWaitingLobby() : WaitingLobby{
	return $this->waitingLobby;
}
```

At the end of `onLoad()` of `Spleef.php`:

```php
$this->waitingLobby = $this->createWaitingLobby();
```

At the end of `onEnable()` of `Spleef.php`:

```php
$this->loadWaitingLobby();
```

Each match gets its own copy. Change `createArena()` in `SpleefArenaFactory.php`:

```diff
+use IvanCraft623\Ludus\lobby\WaitingLobbyNotFoundException;
+use IvanCraft623\Ludus\world\template\WorldTemplateException;
+use pocketmine\world\WorldException;

+$waitingLobby = $this->plugin->getWaitingLobby();
+$waitingLobbyData = $waitingLobby->getData() ?? throw new WaitingLobbyNotFoundException("There is no waiting lobby");
+$worlds = $this->plugin->getArenaWorldManager();
 $arenaId = Uuid::uuid4();
+$world = $worlds->createWorld($arenaId, $map->name);
+try{
+	$waitingWorld = $waitingLobby->createWorld($arenaId);
+}catch(WorldException | WorldTemplateException $e){
+	$worlds->removeWorlds($arenaId);
+	throw $e;
+}
+
 // ...
 $this->plugin->getLobby(),
+$waitingLobbyData,
+$waitingWorld,
 // ...
-$this->plugin->getArenaWorldManager()->createWorld($arenaId, $map->name)
+$world,
+$worlds
```

## Use it in the match

The match now has two worlds, each with its spawns, so it changes its [spawn selector](../guide/2-arena.md#where-players-appear) when it starts. Change these lines of `SpleefArena.php`:

```diff
+use IvanCraft623\Ludus\lobby\WaitingLobbyData;
+use IvanCraft623\Ludus\world\ArenaWorldManager;

 private SpawnSelector $spawnSelector;
 // ...
 ServerLobby $lobby,
+WaitingLobbyData $waitingLobby,
+private readonly World $waitingWorld,
 // ...
-private readonly World $world
+private readonly World $world,
+private readonly ArenaWorldManager $worlds
 // ...
-$this->spawnSelector = new ShuffledSpawnSelector($world, $map->spawns);
+$this->spawnSelector = new ShuffledSpawnSelector($waitingWorld, $waitingLobby->spawns);
```

And add these to `SpleefArena.php`:

```php
public function isArenaWorld(World $world) : bool{
	return $this->worlds->hasWorld($this->getUniqueId(), $world);
}

/**
 * Takes everyone from the waiting lobby to the map.
 */
public function leaveWaitingLobby() : void{
	$this->spawnSelector = new ShuffledSpawnSelector($this->world, $this->map->spawns);
	foreach($this->getPlayers() as $player){
		$player->teleport($this->spawnSelector->selectSpawn($player));
	}

	$this->worlds->removeWorld($this->waitingWorld);
}
```

Then move them when the match starts. At the start of `start()` of `IngamePhase.php`:

```php
$this->arena->leaveWaitingLobby();
```

## Common mistakes

- **Players leave the match when it starts:** a world is missing from `isArenaWorld()`.
- **Worlds pile up:** create both with the ID of the match, so they are removed when it closes.

---

[📚 All pages](../README.md) · Related: [Several maps](maps.md), [Map voting](map-voting.md)
