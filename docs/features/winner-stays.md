# Winner stays

Two players fight and the rest wait in line. Whoever loses goes to the end.

## The line

The line is the list of spectators. Everyone joins as a player, so the phase moves them to it until it's their turn:

**`src/examples/Spleef/phase/WinnerStaysPhase.php`**

```php
<?php

declare(strict_types=1);

namespace examples\Spleef\phase;

use examples\Spleef\event\IngameEventHandler;
use IvanCraft623\Ludus\arena\ArenaEventHandler;
use IvanCraft623\Ludus\arena\phase\ArenaPhase;
use IvanCraft623\Ludus\arena\phase\PhasePolicy;
use pocketmine\player\Player;
use function count;

final class WinnerStaysPhase extends SpleefPhase{

	private const FIGHTERS = 2;

	public function getName() : string{
		return "winner stays";
	}

	public function isJoinable() : bool{
		return true;
	}

	public function getPolicy() : PhasePolicy{
		return new PhasePolicy(allowPvp: true);
	}

	protected function createEventHandler() : ArenaEventHandler{
		return new IngameEventHandler($this->arena); // whoever falls becomes a spectator
	}

	public function onPlayerJoin(Player $player) : void{
		parent::onPlayerJoin($player);
		$this->arena->sendToLine($player);
	}

	public function tick(int $elapsedTicks) : ?ArenaPhase{
		$players = $this->arena->getPlayers();
		foreach($players->getSpectators() as $player){ // the first one has waited the longest
			if(count($players->getActivePlayers()) >= self::FIGHTERS){
				break;
			}
			$this->arena->callToFight($player);
		}

		return null;
	}
}
```

These two take players in and out of the line. Add them to `SpleefArena.php`:

```php
public function sendToLine(Player $player) : void{
	if($this->getPlayers()->moveToSpectators($player)){
		$this->spawnSpectator($player);
	}
}

public function callToFight(Player $player) : void{
	if($this->spawnPlayer($player)){
		$this->getPlayers()->moveToActivePlayers($player);
	}
}
```

## Dying

Whoever dies loses, as if they fell. Add this to `IngameEventHandler.php`:

```php
public function onPlayerDeath(EntityDamageEvent $event, Player $victim, ?Player $killer) : void{
	$event->cancel(); // no death screen
	$this->arena->eliminate($victim);
}
```

## Play it

Return `new WinnerStaysPhase($this)` from `createInitialPhase()` of the arena. Those in the line count for `MAX_PLAYERS`, so raise it. The match closes when everyone leaves.

---

[📚 All pages](../README.md) · Related: [Ways to play](ways-to-play.md)
