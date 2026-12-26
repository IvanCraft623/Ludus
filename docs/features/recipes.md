# Recipes

For how a match is played and won, see [Ways to play](ways-to-play.md).

- [Libraries for the rest](#libraries-for-the-rest)
- [Scoreboard](#scoreboard)
- [Chat only for the match](#chat-only-for-the-match)
- [Chests with loot](#chests-with-loot)
- [Coming back after a disconnect](#coming-back-after-a-disconnect)

## Libraries for the rest

Ludus has no scoreboards, menus or databases on purpose. Some suggestions:

| For | Library |
|---|---|
| Scoreboards | [ScoreFactory](https://github.com/axolotl-plugin-orphanage/ScoreFactory) |
| Boss bars | [apibossbar](https://github.com/axolotl-plugin-orphanage/apibossbar) |
| Forms | [pmforms](https://github.com/dktapps-pm-pl/pmforms) or [FormAPI](https://github.com/jojoe77777/FormAPI) |
| Chest menus | [InvMenu](https://github.com/Muqsit/InvMenu) |
| Commands with typed arguments | [Commando](https://github.com/axolotl-plugin-orphanage/Commando) |
| Databases | [libasynql](https://github.com/poggit/libasynql) |

Look at the license before you add one: some are GPL, which also applies to a plugin that includes them.

## Scoreboard

Whichever library you use, your game has to do three things:

| What | Where |
|---|---|
| Show it | `spawnPlayer()` and `spawnSpectator()` of the arena |
| Update it | `tick()` of the arena, which runs in any phase. Once a second is enough: `$elapsedTicks % Server::TARGET_TICKS_PER_SECOND === 0` |
| Remove it | `onPlayerLeave()` of the arena. It runs however they leave |

Let the arena write the text, so it's the same in every phase. In `SpleefArena.php`:

```php
/**
 * @return list<string>
 */
public function getScoreboardLines(Player $player) : array{
	return [
		"Map: " . $this->map->name,
		"Players left: " . count($this->getPlayers()->getActivePlayers()),
		$this->getPlayers()->isSpectator($player) ? "You are watching" : "You are playing"
	];
}
```

Give those lines to your library for each player of `getPlayers()`.

## Chat only for the match

With an [ArenaChatListener](../../src/IvanCraft623/Ludus/arena/ArenaChatListener.php), players only read those who are in their match, and the lobby only reads the lobby. At the end of `onEnable()` of `Spleef.php`:

```php
use IvanCraft623\Ludus\arena\ArenaChatListener;

(new ArenaChatListener($this, $this->arenas, everyonePrefix: "!"))->enable();
```

Whoever starts a message with `!` writes to the whole server. Without a prefix, nobody can. The console reads everything.

## Chests with loot

Place the chests when you build the map, and fill them when the match starts. In `SpleefArena.php`:

```php
use pocketmine\block\tile\Chest;
use pocketmine\item\Item;
use pocketmine\item\VanillaItems;
use pocketmine\math\Vector3;
use function array_pad;
use function shuffle;

/**
 * @param list<Item> $loot
 */
public function fillChest(Vector3 $position, array $loot) : void{
	$chest = $this->world->getTile($position);
	if(!$chest instanceof Chest){
		return;
	}

	$inventory = $chest->getRealInventory();
	$contents = array_pad($loot, $inventory->getSize(), VanillaItems::AIR());
	shuffle($contents); // each item in a different slot
	$inventory->setContents($contents);
}
```

At the end of `start()` of `IngamePhase.php`, with the position of each chest:

```php
use pocketmine\math\Vector3;

$this->arena->fillChest(new Vector3(8, 21, 8), [
	VanillaItems::SNOWBALL()->setCount(8),
	VanillaItems::GOLDEN_APPLE()
]);
```

Players also have to be allowed to open them and take things. Replace `getPolicy()` in `IngamePhase.php`:

```php
public function getPolicy() : PhasePolicy{
	return new PhasePolicy(allowBlockBreak: true, allowBlockInteract: true, allowInventoryEdit: true);
}
```

- **To refill them**, call `fillChest()` again, for example every few minutes in `tick()`.
- **If you have several maps**, keep the positions with [each map](maps.md#describe-a-map), next to its spawns.

## Coming back after a disconnect

Whoever disconnects leaves the match, and a match that has started doesn't let anyone in. To let them return, keep their place for a while. In `IngamePhase.php`:

```php
use pocketmine\item\VanillaItems;
use pocketmine\player\GameMode;
use pocketmine\player\Player;

private const RETURN_SECONDS = 60;

public function onPlayerLeave(Player $player) : void{
	parent::onPlayerLeave($player);
	if(!$player->isOnline()){ // not if they use a command to leave
		$this->arena->getPlayers()->getHeldPlaces()->holdForReturn($player, self::RETURN_SECONDS);
	}
}

/**
 * Only those who come back can join now. Give them what everyone gets when it starts.
 */
public function onPlayerJoin(Player $player) : void{
	parent::onPlayerJoin($player);
	$player->setGamemode(GameMode::SURVIVAL);
	$player->getInventory()->setItem(0, VanillaItems::DIAMOND_SHOVEL()->setUnbreakable());
}
```

A `JoinListener` takes them to their place when they connect. At the end of `onEnable()` of `Spleef.php`:

```php
use IvanCraft623\Ludus\join\JoinListener;

(new JoinListener($this, $this->joinService))->enable();
```

- **Teams and roles** are still theirs. A team that waits for someone is not out: ask `isAlive()` of the [TeamManager](teams-and-roles.md#teams).
- **Without teams, the match doesn't wait for them.** Spleef ends when only one player is left. To wait, also count those of `getHeldPlaces()` before you end it.

---

[📚 All pages](../README.md) · Related: [Ways to play](ways-to-play.md), [Combat, blocks and kits](combat-and-blocks.md)
