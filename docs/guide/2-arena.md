# 2. The arena

An arena is one match. Your class extends [BaseArena](../../src/IvanCraft623/Ludus/arena/BaseArena.php), which already handles who comes and goes, the current phase and closing.

## The map

Your game needs two things from a map: its name, and where players appear. [SpawnMap](../../src/IvanCraft623/Ludus/map/SpawnMap.php) has both. Each spawn is a [SpawnPoint](../../src/IvanCraft623/Ludus/world/SpawnPoint.php): a position without a world.

This Spleef has one map, called Snow. You can add [more](../features/maps.md) later.

## The arena

**`src/examples/Spleef/SpleefArena.php`**

```php
<?php

declare(strict_types=1);

namespace examples\Spleef;

use examples\Spleef\phase\WaitingPhase;
use IvanCraft623\Ludus\arena\BaseArena;
use IvanCraft623\Ludus\arena\phase\ArenaPhase;
use IvanCraft623\Ludus\gameplay\spawn\ShuffledSpawnSelector;
use IvanCraft623\Ludus\gameplay\spawn\SpawnSelector;
use IvanCraft623\Ludus\lobby\ServerLobby;
use IvanCraft623\Ludus\map\SpawnMap;
use pocketmine\player\GameMode;
use pocketmine\player\Player;
use pocketmine\utils\TextFormat;
use pocketmine\world\sound\NoteInstrument;
use pocketmine\world\sound\NoteSound;
use pocketmine\world\sound\PopSound;
use pocketmine\world\World;
use Ramsey\Uuid\UuidInterface;
use function count;

final class SpleefArena extends BaseArena{

	public const MIN_PLAYERS = 2;
	public const MAX_PLAYERS = 4;

	private SpawnSelector $spawnSelector;

	public function __construct(
		UuidInterface $uniqueId,
		ServerLobby $lobby,
		private readonly SpawnMap $map,
		private readonly World $world
	){
		parent::__construct($uniqueId, $lobby);
		$this->spawnSelector = new ShuffledSpawnSelector($world, $map->spawns);
	}

	public function getMaxPlayers() : int{
		return self::MAX_PLAYERS;
	}

	public function getWorld() : World{
		return $this->world;
	}

	/**
	 * Says where each player appears.
	 */
	public function getSpawnSelector() : SpawnSelector{
		return $this->spawnSelector;
	}

	public function announceJoin(Player $player) : void{
		$count = count($this->getPlayers()->getActivePlayers()) . "/" . self::MAX_PLAYERS;

		$this->getPlayers()->broadcastMessage(TextFormat::GREEN . $player->getName() . " joined " . TextFormat::GRAY . "($count)");
		$this->getPlayers()->broadcastSound(new PopSound());
	}

	public function announceLeave(Player $player) : void{
		$this->getPlayers()->broadcastMessage(TextFormat::GRAY . $player->getName() . " left");
	}

	/**
	 * Turns a player who fell into a spectator.
	 */
	public function eliminate(Player $player) : void{
		if(!$this->getPlayers()->moveToSpectators($player)){
			return;
		}

		$this->spawnSpectator($player);
		$player->sendTitle(TextFormat::RED . "You fell!", TextFormat::GRAY . "Now you are spectating");
		$remaining = count($this->getPlayers()->getActivePlayers());
		$this->getPlayers()->broadcastMessage(TextFormat::RED . $player->getName() . " fell! " . TextFormat::GRAY . "$remaining left");
		$this->getPlayers()->broadcastSound(new NoteSound(NoteInstrument::DOUBLE_BASS, 6));
	}

	/**
	 * Whether a player is already below the floor.
	 */
	public function isBelowFloor(Player $player) : bool{
		return $player->getPosition()->y < $this->map->spawns[0]->y - 1;
	}

	protected function createInitialPhase() : ArenaPhase{
		return new WaitingPhase($this);
	}

	protected function spawnPlayer(Player $player) : bool{
		if(!$player->teleport($this->spawnSelector->selectSpawn($player))){
			return false;
		}

		$this->resetPlayer($player, GameMode::ADVENTURE);

		return true;
	}

	protected function spawnSpectator(Player $player) : bool{
		if(!$player->teleport($this->spawnSelector->selectSpawn($player))){
			return false;
		}

		$this->resetPlayer($player, GameMode::SPECTATOR);

		return true;
	}
}
```

Only the first three rows are required:

| Method | What it does |
|---|---|
| `getMaxPlayers()`, `getWorld()` | Describe the match |
| `createInitialPhase()` | The phase it starts in |
| `spawnPlayer()` | Teleports a player in and gets them ready. Return `false` if they couldn't be teleported, and they won't join |
| `spawnSpectator()` | Optional. The same for spectators. Without it, nobody can spectate |
| `getEventHandler()` | Optional. An [event handler](4-events.md) for the whole match |
| `tick()` | Optional. Something to do in every phase, such as updating a scoreboard |
| `onPlayerLeave()` | Optional. Someone left, for whatever reason. It says whether they were only watching |
| `shouldCloseWhenEmpty()` | Optional. An empty arena closes by itself. Return `false` to keep it open |

Good to know:

- ⚠️ **Joining deletes what the player was carrying**, because of `resetPlayer()`. If they have items outside the match, [save them](../features/saving-items.md).
- **`resetPlayer()`** clears inventory, effects, health and hunger. Call it on the way in: `BaseArena` does it on the way out. If your game changes something else in players, override it to clear that too.
- **`removePlayer()`** sends someone to the lobby, and **`close()`** ends the match. Its worlds are then removed by themselves.

## Who is in the match

`getPlayers()` returns an [ArenaPlayers](../../src/IvanCraft623/Ludus/arena/ArenaPlayers.php) with **everyone** inside, also those who only watch:

| To get | Use |
|---|---|
| Everyone | `foreach($arena->getPlayers() as $player)`, `count($arena->getPlayers())` |
| Those who are playing | `getPlayers()->getActivePlayers()` |
| Those who are watching | `getPlayers()->getSpectators()` |
| Whether someone is playing or watching | `getPlayers()->isActivePlayer($player)`, `isSpectator($player)` |

`moveToSpectators()` turns a player into a spectator, hidden from those who play. To let everyone see each other when the match is over, call `showSpectators()`.

## Where players appear

A [SpawnSelector](../../src/IvanCraft623/Ludus/gameplay/spawn/SpawnSelector.php) chooses a spawn for each player:

| Selector | Chooses | Good for |
|---|---|---|
| [ShuffledSpawnSelector](../../src/IvanCraft623/Ludus/gameplay/spawn/ShuffledSpawnSelector.php) | At random, without repeating one until all have been used | Most games |
| [OrderedSpawnSelector](../../src/IvanCraft623/Ludus/gameplay/spawn/OrderedSpawnSelector.php) | In the order of the list | Hunger Games |
| [FarthestSpawnSelector](../../src/IvanCraft623/Ludus/gameplay/spawn/FarthestSpawnSelector.php) | The farthest from everyone else who is playing | SkyWars, FFA |
| [GroupSpawnSelector](../../src/IvanCraft623/Ludus/gameplay/spawn/GroupSpawnSelector.php) | With another selector for each team or role | [BedWars, hide and seek](../features/teams-and-roles.md#spawns-for-each-team-or-role) |

Or write your own: it's an interface with one method.

> 💡 If your game has to join, leave or close in its own way, see [Without BaseArena](../advanced/custom-arena.md).

---

[⬅️ Getting started](1-getting-started.md) · [📚 All pages](../README.md) · [Phases ➡️](3-phases.md)
