# Joining

Every way to join goes through the [JoinService](../../src/IvanCraft623/Ludus/join/JoinService.php).

| Method | What it does |
|---|---|
| `join($player)` | Takes a player and their party to the fullest open match, or to a new one |
| `join($player, $preferences)` | The same, with the [options](options.md) they want |
| `joinWithFilter($player, "snow")` | The same, with [what someone wrote](options.md#from-text-to-options) |
| `joinGroup($players)` | Takes these players to the same match |
| `join($player, timeoutSeconds: 30)` | The same, waiting this long at most if there is no answer yet |
| `cancelSearch($player)` | Stops looking for a match |

There are two more for [private games and spectating](private-games.md).

Whoever asks while they are in a match stays in it until there is a place in the new one.

## Ways to join

One is enough. Add only the ones that fit your game:

| Way | Good when | How |
|---|---|---|
| **A command** | Always: it's enough for most games | [Already in the guide](../guide/5-putting-it-together.md#let-players-in) |
| **Signs** | Your lobby is a world players walk around | [Signs](signs.md) |
| **NPCs** | The same, and you want them to stand out | [NPCs](npcs.md) |
| **A menu** | You have a server selector, or players choose a mode | Call `join()` from its button |
| **On arrival** | The whole server is for this game | [One server per minigame](../advanced/scaling.md#2-one-server-per-minigame) |

## Which match they go to

The one with the most [preferred options](options.md#required-or-preferred), and then the fullest. To change the second part, give it a function. This one spreads the players. At the end of `__construct()` of `SpleefJoinFactory.php`:

```php
use IvanCraft623\Ludus\arena\Arena;
use function count;

$this->matchmaker->setRanking(static fn(Arena $arena, array $playerIds) : int => -count($arena->getPlayers())); // the emptiest first
```

## Tell players how it went

The result goes to the function you gave to [JoinSettings](../../src/IvanCraft623/Ludus/join/JoinSettings.php) as a [JoinResult](../../src/IvanCraft623/Ludus/join/JoinResult.php), or as a [StandardRefusal](../../src/IvanCraft623/Ludus/join/StandardRefusal.php) if they couldn't join. It can also take the seconds left of the cooldown. Replace the method of `JoinMessenger.php`:

```php
use function ceil;

public function sendResult(Player $player, JoinResult|JoinRefusal $result, float $remainingCooldownSeconds) : void{
	$message = match($result){
		JoinResult::JOINED => "You joined Spleef!",
		JoinResult::SPECTATING => "You are watching. Leave with /spleef leave.",
		JoinResult::ALREADY_IN_ARENA => "You are already in a game.",
		StandardRefusal::COOLDOWN => "Wait " . (int) ceil($remainingCooldownSeconds) . " seconds before joining again.",
		StandardRefusal::ARENA_FULL => "Every game is full right now.",
		StandardRefusal::SEARCH_TIMED_OUT => "No game was found in time.",
		StandardRefusal::NOT_PARTY_LEADER => "Only the leader of your party can join.",
		StandardRefusal::PARTY_TOO_LARGE => "Your party is too large for this game.",
		StandardRefusal::UNKNOWN_OPTION => "There is no map or mode with that name.",
		StandardRefusal::CODE_NOT_FOUND => "No private game has that code.",
		StandardRefusal::NOT_SPECTATABLE => "You can't watch that game.",
		default => "You cannot join right now."
	};

	$player->sendMessage($message);
}
```

Your game can have more reasons, such as a level that is too low: write an enum that implements [JoinRefusal](../../src/IvanCraft623/Ludus/join/JoinRefusal.php), and return it in `createArena()`. With [several servers](../advanced/several-servers.md), compare its `getId()`: from another server it arrives as an [UnknownRefusal](../../src/IvanCraft623/Ludus/join/network/UnknownRefusal.php).

## Settings

`JoinSettings` also decides who can join. Everything here is optional:

| Method | What it does |
|---|---|
| `setMaxPartySize()`, `setPartyResolver()` | Who can join [together](play-again-and-parties.md#parties), and how many |
| `setCooldownSeconds()` | Time between two attempts. It's 1 second if you don't change it |
| `setSearchTimeoutSeconds()` | How long they wait for a match, for example [from another server](../advanced/several-servers.md). It's 10 seconds if you don't change it, and it needs a [JoinListener](../../src/IvanCraft623/Ludus/join/JoinListener.php) |
| `setPermission()`, `setSpectatePermission()` | Who can play and who can watch |
| `setFilterParser()` | Turns [text into options](options.md#from-text-to-options) |
| `setPreferencesPreparer()` | Returns the options of every search, with something else such as the settings of each player |

---

[📚 All pages](../README.md) · Related: [Playing again and parties](play-again-and-parties.md), [Options](options.md), [Private games](private-games.md), [Signs](signs.md), [NPCs](npcs.md)
