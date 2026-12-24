# Map voting

Players choose the map while they wait. This page continues [Several maps](maps.md) and [Waiting lobbies](waiting-lobbies.md): you need both, since the map isn't known until the match starts.

If someone asked for a map to join, there is no vote.

## Give the match all the maps

Until now, `SpleefArenaFactory.php` chose the map and created its world. Now it only gives the match the maps that can win:

```diff
-$map = $request->preferences->getRequired(SpawnMap::class)[0] ?? $this->plugin->getMaps()->getRandomMap();
-if($map === null){
+$maps = $request->preferences->getRequired(SpawnMap::class);
+if(count($maps) === 0){
+	$maps = array_values($this->plugin->getMaps()->getMaps()); // nobody asked for one, so they vote
+}
+if(count($maps) === 0){
 // ...
-$world = $worlds->createWorld($arenaId, $map->name);
-try{
-	$waitingWorld = $waitingLobby->createWorld($arenaId);
-}catch(WorldException | WorldTemplateException $e){
-	$worlds->removeWorlds($arenaId);
-	throw $e;
-}
 // ...
-$waitingWorld,
+$waitingLobby->createWorld($arenaId),
 // ...
-$map,
-$world,
+$maps,
+$this->plugin->getLogger(),
```

In `SpleefArena.php`, there may be no world yet:

```diff
+use IvanCraft623\Ludus\gameplay\OptionVotes;
+use Logger;

 private SpawnSelector $spawnSelector;
+/** @var OptionVotes<SpawnMap> */
+private OptionVotes $votes;
+private SpawnMap $map; // the first one until they have voted
+private ?World $world = null;
+
+/**
+ * @param non-empty-list<SpawnMap> $maps those that players can vote for, or only the one they asked for
+ */
 // ...
-private readonly SpawnMap $map,
-private readonly World $world,
+private readonly array $maps,
+private readonly Logger $logger,
 // ...
 parent::__construct($uniqueId, $lobby);
+$this->votes = new OptionVotes($this->getPlayers());
+$this->map = $maps[0];
 // ...
-public function getWorld() : World{
+public function getWorld() : ?World{
```

## Vote and open the map

[OptionVotes](../../src/IvanCraft623/Ludus/gameplay/OptionVotes.php) counts one vote per player, forgets those who leave, and breaks ties at random.

Delete `leaveWaitingLobby()` and `getJoinProperties()` from `SpleefArena.php`, and add these:

```php
use IvanCraft623\Ludus\option\JoinProperties;
use IvanCraft623\Ludus\world\template\WorldTemplateException;
use pocketmine\world\WorldException;
use function array_map;
use function implode;
use function strcasecmp;

/**
 * Whether players can still choose the map.
 */
public function isVoting() : bool{
	return count($this->maps) > 1 && $this->world === null;
}

public function vote(Player $player, string $mapName) : void{
	if(!$this->isVoting()){
		$player->sendMessage("The map is already chosen: " . $this->map->name);
		return;
	}

	foreach($this->maps as $map){
		if(strcasecmp($map->name, $mapName) === 0){
			$this->votes->setVote($player, $map);
			$this->getPlayers()->broadcastMessage($player->getName() . " voted for $map->name. It has " . $this->votes->getVoteCount($map) . " votes.");
			return;
		}
	}

	$player->sendMessage("You can vote for: " . implode(", ", array_map(static fn(SpawnMap $map) : string => $map->name, $this->maps)));
}

/**
 * Takes everyone from the waiting lobby to the map with the most votes.
 *
 * @return bool false if its world could not be created, so the match closes
 */
public function openMap() : bool{
	$this->map = $this->votes->selectWinner($this->maps);
	try{
		$this->world = $this->worlds->createWorld($this->getUniqueId(), $this->map->name);
	}catch(WorldException | WorldTemplateException $e){
		$this->logger->logException($e);
		$this->getPlayers()->broadcastMessage(TextFormat::RED . "The map could not be opened.");
		$this->close();
		return false;
	}

	$this->spawnSelector = new ShuffledSpawnSelector($this->world, $this->map->spawns);
	foreach($this->getPlayers() as $player){
		$player->teleport($this->spawnSelector->selectSpawn($player));
	}
	$this->worlds->removeWorld($this->waitingWorld);

	return true;
}

/**
 * Whoever asks for a map can't come in until it's known which one it is.
 */
public function getJoinProperties() : JoinProperties{
	$properties = parent::getJoinProperties();

	return $this->isVoting() ? $properties : $properties->setOption($this->map);
}
```

If you also have [options](options.md), add your mode there too.

The map opens when the countdown ends. In `WaitingPhase.php`:

```diff
-protected function createNextPhase() : ArenaPhase{
-	return new IngamePhase($this->arena);
+protected function createNextPhase() : ?ArenaPhase{
+	return $this->arena->openMap() ? new IngamePhase($this->arena) : null;
 }
 // ...
 public function onPlayerJoin(Player $player) : void{
 	$this->arena->announceJoin($player);
+	if($this->arena->isVoting()){
+		$player->sendMessage("Choose the map with /spleef vote <map>");
+	}
 }
```

Everyone is already on the map when `IngamePhase.php` starts:

```diff
-$this->arena->leaveWaitingLobby();
```

## The command

In the `switch` of `SpleefCommand.php`:

```php
case "vote":
	$arena = $this->arenas->getArenaByPlayer($sender);
	if($arena instanceof SpleefArena){
		$arena->vote($sender, $args[1] ?? "");
	}
	return;
```

A menu can call the same `vote()`. Voting also works for a mode or any other [option](options.md).

---

[📚 All pages](../README.md) · Related: [Several maps](maps.md), [Waiting lobbies](waiting-lobbies.md)
