# Playing again and parties

## Play again

To let someone play again, ask for what they asked for last time. In the `switch` of `SpleefCommand.php`:

```php
case "again":
	$this->joinService->join($sender, $this->joinService->getLastPreferences($sender));
	return;
```

To do it for everyone when a match ends, wait until they have seen the results, and search for each one:

**`src/examples/Spleef/PlayAgainHandler.php`**

```php
<?php

declare(strict_types=1);

namespace examples\Spleef;

use examples\Spleef\phase\EndingPhase;
use IvanCraft623\Ludus\arena\Arena;
use IvanCraft623\Ludus\arena\ArenaManager;
use IvanCraft623\Ludus\join\JoinService;
use pocketmine\scheduler\ClosureTask;
use pocketmine\scheduler\TaskScheduler;

/**
 * Takes the players of a match that ended to another one.
 */
final class PlayAgainHandler{

	public function __construct(
		private readonly TaskScheduler $scheduler,
		private readonly ArenaManager $arenas,
		private readonly JoinService $joinService
	){
	}

	public function enable() : void{
		$this->arenas->getMatchEndHooks()->add(function(Arena $arena) : void{
			$this->scheduler->scheduleDelayedTask(new ClosureTask(fn() => $this->requeuePlayers($arena)), EndingPhase::RESULTS_TICKS);
		});
	}

	/**
	 * Nobody is left inside if the match has closed meanwhile.
	 */
	private function requeuePlayers(Arena $arena) : void{
		foreach($arena->getPlayers()->getParticipants() as $player){
			if(!$this->joinService->isSearching($player)){
				$this->joinService->join($player, $this->joinService->getLastPreferences($player), timeoutSeconds: EndingPhase::SEARCH_SECONDS);
			}
		}
	}
}
```

At the end of `onEnable()` of `Spleef.php`:

```php
(new PlayAgainHandler($this->getScheduler(), $this->arenas, $this->joinService))->enable();
```

The match stays open a second more than the search lasts, so nobody is left when it closes. In `EndingPhase.php`:

```diff
-	private const DURATION_TICKS = 100;
+	public const RESULTS_TICKS = 100;
+	public const SEARCH_SECONDS = 5;
+	private const DURATION_TICKS = self::RESULTS_TICKS + (self::SEARCH_SECONDS + 1) * Server::TARGET_TICKS_PER_SECOND;
```

- **Whoever doesn't find a match** goes to the lobby.
- **To let players turn it off**, skip them in the loop. With parties, skip those who don't lead one: their leader takes them.
- **If your game has a queue**, five seconds are too few. Leave out `timeoutSeconds`, and they keep waiting in the lobby, if it's on this server.

## Parties

Ludus works with your party system. Give `JoinSettings` a function that says who joins with a player. Change `createJoinSettings()` in `SpleefJoinFactory.php`:

```diff
-	->setPermission(Spleef::PERMISSION_JOIN);
+	->setPermission(Spleef::PERMISSION_JOIN)
+	->setPartyResolver($this->resolveParty(...));
```

And add this to `SpleefJoinFactory.php`:

```php
use pocketmine\player\Player;

/**
 * @return list<Player>
 */
private function resolveParty(Player $player) : array{
	return [$player]; // ask your party plugin here
}
```

Return `null` if the player is in a party but doesn't lead it.

A party joins together or not at all. If your game has [teams](teams-and-roles.md), `getGroups()` remembers who came with whom.

---

[📚 All pages](../README.md) · Related: [Joining](joining.md), [Teams and roles](teams-and-roles.md)
