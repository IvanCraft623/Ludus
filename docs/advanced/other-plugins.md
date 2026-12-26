# Working with other plugins

## Follow the matches

`ArenaManager` has hooks for what happens in your matches:

| Hook | When | Arguments |
|---|---|---|
| `getMatchStartHooks()` | The arena calls `notifyMatchStart()` | arena, participants |
| `getMatchEndHooks()` | The arena calls `notifyMatchEnd()`, or closes during a match, without winners | arena, winners, participants, seconds |
| `getArenaCloseHooks()` | An arena is about to close, with everyone still inside | arena |
| `getArenaReleaseHooks()` | It is closed and nobody is inside, so you can remove what you created for it | arena |
| `getArenaPlayerJoinHooks()` | Someone comes in | arena, player, is spectator |
| `getArenaPlayerLeaveHooks()` | Someone leaves | arena, player, was spectator |
| `getAvailabilityChangeHooks()` | Players or open matches change | nothing |

The participants are those who came to play and are still inside, also after being eliminated.

For example, to reward the winners, add this to `Spleef.php`:

```php
use IvanCraft623\Ludus\arena\Arena;
use pocketmine\player\Player;

/**
 * @param list<Player> $winners
 * @param list<Player> $participants
 */
private function onMatchEnd(Arena $arena, array $winners, array $participants, int $durationSeconds) : void{
	foreach($winners as $winner){
		$winner->sendMessage("You won in $durationSeconds seconds!");
	}
}
```

At the end of `onLoad()` of `Spleef.php`:

```php
$this->arenas->getMatchEndHooks()->add($this->onMatchEnd(...));
```

> ⚠️ **Never share Ludus's own classes with another plugin.** pharynx gives each plugin a private copy, so your `Arena` is not the same class as theirs. To tell another plugin what happens, call an event of your own from these hooks. In it, and in the rest of your API, pass only PocketMine-MP classes, text and numbers: the name of a map instead of a `Map`.

## Use your lobby plugin

By default, players leaving a match go to the server's default world. To send them somewhere else, change what the `ServerLobby` does.

At the end of `onLoad()` of `Spleef.php`:

```php
use pocketmine\player\Player;

$this->lobby->setHandler(static function(Player $player) : void{
	$player->getServer()->dispatchCommand($player, "lobby");
});
```

To send them to another server, see [Scaling](scaling.md).

---

[📚 All pages](../README.md) · Related: [Scaling](scaling.md)
