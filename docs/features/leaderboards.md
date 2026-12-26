# Leaderboards

Floating text with the best players, and a podium of NPCs wearing their skins.

<!-- Screenshot: the floating text and the podium -->

## The permission for staff

Placing and removing leaderboards is for staff. Add a permission to `Spleef.php`, if you don't have it yet:

```php
public const PERMISSION_MANAGE = "spleef.manage";
```

At the end of `plugin.yml`:

```yaml
  spleef.manage:
    default: op
```

## Get the scores

Your game saves the scores, and Ludus shows them. Each leaderboard has four functions: one gets the best players, two write the text, and one says what a tap does. This one keeps the wins in a file, which is enough for one server:

**[`WinsLeaderboard.php`](../../examples/spleef-full/src/examples/SpleefFull/WinsLeaderboard.php)**

```php
public function createSettings() : LeaderboardSettings{
	return new LeaderboardSettings(
		fetchEntries: $this->fetchEntries(...),
		formatText: $this->formatText(...),
		formatTopPlayerTag: $this->formatTopPlayer(...),
		onUse: $this->removeIfStaff(...)
	);
}

// ...
private function fetchEntries(Closure $onSuccess, Closure $onFailure) : void{
	$entries = [];
	// ...
	usort($entries, static fn(LeaderboardEntry $a, LeaderboardEntry $b) : int => $b->score <=> $a->score);

	$onSuccess(array_slice($entries, 0, self::MAX_ENTRIES));
}
// ...
private function formatText(?Player $viewer, array $entries) : string{
	$text = "Most wins";

	foreach($entries as $index => $entry){
		$text .= "\n" . ($index + 1) . ". " . $entry->name . " - " . $entry->score;
	}

	return $text;
}
```

In a real game, `fetchEntries()` would ask a database.

## Create it

A [LeaderboardManager](../../src/IvanCraft623/Ludus/leaderboard/LeaderboardManager.php) loads the leaderboards and creates the texts and NPCs that show them. What you place is saved with the world, so register it before any world loads. Add this to `Spleef.php`:

```php
use IvanCraft623\Ludus\leaderboard\LeaderboardManager;
use pocketmine\scheduler\ClosureTask;
use pocketmine\Server;
use pocketmine\utils\Config;

private const LEADERBOARD_REFRESH_TICKS = 60 * Server::TARGET_TICKS_PER_SECOND;

private WinsLeaderboard $wins;
private LeaderboardManager $leaderboards;

private function createLeaderboards() : void{
	$this->wins = new WinsLeaderboard(new Config(Path::join($this->getDataFolder(), "wins.json"), Config::JSON));
	$this->leaderboards = new LeaderboardManager(
		$this,
		["wins" => $this->wins->createSettings()]
	);
	LeaderboardManager::registerEntities(self::PREFIX, fn() : LeaderboardManager => $this->leaderboards);
}

/**
 * Counts the wins of each match, and shows the new ones every minute.
 */
private function startLeaderboards() : void{
	$this->arenas->getMatchEndHooks()->add($this->wins->addWins(...));
	$this->leaderboards->enable();
	$this->getScheduler()->scheduleRepeatingTask(new ClosureTask($this->leaderboards->refresh(...)), self::LEADERBOARD_REFRESH_TICKS);
}
```

At the end of `onLoad()` of `Spleef.php`:

```php
$this->createLeaderboards();
```

At the end of `onEnable()` of `Spleef.php`:

```php
$this->startLeaderboards();
```

## Place it

Here staff place them with a command:

**[`SpleefLeaderboardCommand.php`](../../examples/spleef-full/src/examples/SpleefFull/SpleefLeaderboardCommand.php)**

```php
case "text":
	$this->leaderboards->createText($sender->getLocation())->spawnToAll();
	return;
case "podium":
	$rank = max(1, (int) ($args[1] ?? 1));
	$this->leaderboards->createTopPlayerNpc($sender->getLocation())->setRank($rank)->spawnToAll();
	return;
```

At the end of `registerCommand()` of `Spleef.php`:

```php
$this->getServer()->getCommandMap()->register(self::PREFIX, new SpleefLeaderboardCommand($this, $this->leaderboards));
```

`/spleefboard podium 2` places the NPC of the second best player. To remove a text or an NPC, tap it while sneaking.

## Skins of players who are offline

An NPC wears the skin of its player while they are online. For the others, Ludus asks your game, as it does with the scores. PocketMine-MP already saves a skin with the data of each player, so on one server you can read it from there. Add this to `Spleef.php`:

```php
use Closure;
use IvanCraft623\Ludus\leaderboard\LeaderboardEntry;
use pocketmine\data\SavedDataLoadingException;
use pocketmine\entity\Human;
use pocketmine\entity\InvalidSkinException;
use pocketmine\entity\Skin;

/**
 * Finds the skin PocketMine-MP saved with the data of a player.
 *
 * @param Closure(?Skin) : void $onLoaded
 */
private function loadSkin(LeaderboardEntry $entry, Closure $onLoaded) : void{
	$data = $this->getServer()->getOfflinePlayerData($entry->name);

	try{
		$skin = $data === null ? null : Human::parseSkinNBT($data);
	}catch(SavedDataLoadingException | InvalidSkinException){
		$skin = null;
	}

	$onLoaded($skin);
}
```

And change `createLeaderboards()` in `Spleef.php` to pass it:

```php
private function createLeaderboards() : void{
	$this->wins = new WinsLeaderboard(new Config(Path::join($this->getDataFolder(), "wins.json"), Config::JSON));
	$this->leaderboards = new LeaderboardManager(
		$this,
		["wins" => $this->wins->createSettings()],
		$this->loadSkin(...)
	);
	LeaderboardManager::registerEntities(self::PREFIX, fn() : LeaderboardManager => $this->leaderboards);
}
```

This needs `save-player-data: true` in `pocketmine.yml`, and a disk that is still there after a restart. Otherwise, save the skins in your database, for example with the scores of each match, and load them here. The answer can come later.

## Several leaderboards

Add more to the list in `createLeaderboards()`, each with its own name, and place one by name: `createText($location, "weekly-wins")`. Without a name, it's the first of the list.

### Weekly ones

A weekly leaderboard is another query, so nothing has to be reset. Save one row for each player and day, and add up the days since Monday. Add this to `WinsLeaderboard.php`:

```php
use DateTimeImmutable;

/**
 * The first day that counts, such as "2025-06-30".
 */
private function getWeekStart() : string{
	return (new DateTimeImmutable("monday this week"))->format("Y-m-d");
}
```

## In the waiting lobby

If each match has a [waiting lobby](waiting-lobbies.md), it can bring its own leaderboard and podium. Say where in `WaitingLobby.json`:

```json
"leaderboard": {"x": 5.5, "y": 67, "z": 0.5},
"topStands": [
    {"rank": 1, "x": 8.5, "y": 66, "z": 0.5, "yaw": 90}
]
```

And give `WaitingLobby` a function that puts them in each copy.

If you also have [waiting lobbies](waiting-lobbies.md), change `createWaitingLobby()` in `Spleef.php`:

```php
use IvanCraft623\Ludus\lobby\WaitingLobby;
use IvanCraft623\Ludus\lobby\WaitingLobbyData;
use pocketmine\entity\Location;
use pocketmine\world\World;

private function createWaitingLobby() : WaitingLobby{
	return new WaitingLobby(Path::join($this->getDataFolder(), "lobby"), $this->worlds, $this->getLogger(), $this->placeLeaderboards(...));
}

private function placeLeaderboards(World $world, WaitingLobbyData $data) : void{
	if($data->leaderboardPosition !== null){
		$this->leaderboards->createText(Location::fromObject($data->leaderboardPosition, $world))->spawnToAll();
	}
	foreach($data->topStands as $rank => $stand){
		$this->leaderboards->createTopPlayerNpc($stand->toLocation($world))->setRank($rank)->spawnToAll();
	}
}
```

## Common mistakes

- **It stopped updating:** always call `$onSuccess` or `$onFailure`, also when the query fails.
- **The podium only shows text:** nobody has that position yet, or that player is offline and your game [has no skin for them](#skins-of-players-who-are-offline).
- **The server crashes when you place it:** `registerEntities()` wasn't called in `onLoad()`, or in `onEnable()` with `load: STARTUP` in `plugin.yml`.
- **It disappears after a restart:** the first argument of `registerEntities()` is saved with it. Don't change it later.

---

[📚 All pages](../README.md) · Several servers: [Scaling](../advanced/scaling.md)
