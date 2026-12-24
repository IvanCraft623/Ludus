# Several maps

Players can ask for a map or [vote](map-voting.md), and adding one doesn't need new code. For a different one every match, see [Generated maps](generated-maps.md).

## Describe a map

Each map is two files with the same name in `resources/maps/`: the world as `Snow.zip`, and its details as `Snow.json`. The name can only have letters, numbers, `_` and `-`:

```json
{
    "name": "Snow",
    "spawns": [
        {"x": 4.5, "y": 21, "z": 4.5},
        {"x": 11.5, "y": 21, "z": 11.5, "yaw": 180}
    ]
}
```

That's what [SpawnMap](../../src/IvanCraft623/Ludus/map/SpawnMap.php) reads. If your maps have anything else, such as chests or a height limit, copy that class to your plugin and add it. It only has to implement [Map](../../src/IvanCraft623/Ludus/map/Map.php).

## Make a map

Use a test server. This is how the snow of the guide was made:

1. Add this at the end of the `worlds:` section of `pocketmine.yml`. It's a layer of snow at height 20 with nothing below it, where its spawns are:

   ```yaml
     Snow:
       generator: flat
       preset: "2;20xair,snow_block;1"
   ```

2. In `server.properties`, write `level-name=Snow`, and start the server.
3. Go to `/tp 8 22 8` as an operator, and build whatever you like around. Only the parts of the world someone has visited are saved.
4. Stop the server, so everything is saved, and compress the folder `worlds/Snow` as `Snow.zip`.
5. Put it in your plugin as `resources/maps/Snow.zip`.

## Load them

[MapManager](../../src/IvanCraft623/Ludus/map/MapManager.php) copies the maps that come with your plugin and loads them. If one is wrong, it says so in the console and skips it. Change these lines of `Spleef.php`:

```diff
+use IvanCraft623\Ludus\map\MapManager;

-private SpawnMap $map;
+/** @var MapManager<SpawnMap> */
+private MapManager $maps;
 // ...
-$this->map = $this->createMap();
+$this->maps = $this->createMapManager();
 // ...
-$this->loadMap();
+$this->loadMaps();
```

Delete `getMap()`, `createMap()` and `loadMap()` from `Spleef.php`, and add these:

```php
/**
 * @return MapManager<SpawnMap>
 */
private function createMapManager() : MapManager{
	$path = Path::join($this->getDataFolder(), "maps");

	return new MapManager($path, $path, $this->worlds->getTemplateManager(), $this->getLogger(), SpawnMap::fromArray(...));
}

private function loadMaps() : void{
	$this->worlds->enable();
	$this->maps->saveDefaultMaps($this->getResources());
	$this->maps->loadMaps();
}

/**
 * @return MapManager<SpawnMap>
 */
public function getMaps() : MapManager{
	return $this->maps;
}
```

## Choose one for each match

If the players asked for a map, the new match must have it. Change these lines of `SpleefArenaFactory.php`:

```diff
+use IvanCraft623\Ludus\join\JoinRefusal;
+use IvanCraft623\Ludus\join\StandardRefusal;
+use IvanCraft623\Ludus\map\SpawnMap;
+use function count;

 public function canCreateArena() : bool{
-	return true;
+	return count($this->plugin->getMaps()->getMaps()) !== 0;
 }
 // ...
-public function createArena(ArenaRequest $request) : SpleefArena{
+public function createArena(ArenaRequest $request) : SpleefArena|JoinRefusal{
 // ...
-$map = $this->plugin->getMap();
+$map = $request->preferences->getRequired(SpawnMap::class)[0] ?? $this->plugin->getMaps()->getRandomMap();
+if($map === null){
+	return StandardRefusal::NO_ARENA_AVAILABLE;
+}
```

So that players can ask for a map, the match says which one it has. Add this to `SpleefArena.php`:

```php
use IvanCraft623\Ludus\option\JoinProperties;

public function getJoinProperties() : JoinProperties{
	return parent::getJoinProperties()->setOption($this->map);
}
```

## Let players ask for a map

A map is an [option](options.md), so all that's missing is to turn what they write into one. Add this to `SpleefJoinFactory.php`:

```php
use IvanCraft623\Ludus\join\JoinRefusal;
use IvanCraft623\Ludus\join\StandardRefusal;
use IvanCraft623\Ludus\option\JoinPreferences;

private function parseFilter(string $filter) : JoinPreferences|JoinRefusal{
	$map = $this->plugin->getMaps()->getMap($filter);

	return $map === null ? StandardRefusal::UNKNOWN_OPTION : (new JoinPreferences())->withRequired($map);
}
```

In the `JoinSettings` of `SpleefJoinFactory.php`:

```php
->setFilterParser($this->parseFilter(...))
```

And replace the `join` of the `switch` in `SpleefCommand.php`, so `/spleef join snow` works:

```php
case "join":
	$this->joinService->joinWithFilter($sender, $args[1] ?? null);
	return;
```

[Signs](signs.md) and [NPCs](npcs.md) use the same function.

## Good to know

- **Big maps are fine.** Chunks unload when nobody is near, and keep what the match changed. For your own entities, see [Mobs and other entities](entities.md).
- **To update a map while the server runs**, change its `.zip` and call `loadMaps()`.

## Common mistakes

- **A changed map still looks the same:** the plugin doesn't replace files the server already has. Delete the old ones from `plugin_data/Spleef/maps`.
- **"is already in use":** two servers share the folder where the maps are extracted. Give each one its own `plugin_data`.

---

[📚 All pages](../README.md) · Related: [Generated maps](generated-maps.md), [Map editor](map-editor.md), [Waiting lobbies](waiting-lobbies.md), [Options](options.md)
