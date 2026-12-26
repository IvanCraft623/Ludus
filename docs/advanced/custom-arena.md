# Without BaseArena

[BaseArena](../../src/IvanCraft623/Ludus/arena/BaseArena.php) fits almost every game. Even one where [whoever joins waits in line](../features/winner-stays.md) can use it. You only need this page if:

- your matches already extend another class, or
- `addPlayer()`, `removePlayer()` or `close()` must work in another way. In `BaseArena` they are `final`.

Then implement [Arena](../../src/IvanCraft623/Ludus/arena/Arena.php). The rest of Ludus works the same.

## The smallest one

A match for one player, who can't be watched. Make it extend your class:

**`src/examples/Spleef/solo/SoloArena.php`**

```php
<?php

declare(strict_types=1);

namespace examples\Spleef\solo;

use IvanCraft623\Ludus\arena\Arena;
use IvanCraft623\Ludus\arena\ArenaEventHandler;
use IvanCraft623\Ludus\arena\ArenaLifecycle;
use IvanCraft623\Ludus\arena\ArenaPlayers;
use IvanCraft623\Ludus\arena\phase\ArenaPhase;
use IvanCraft623\Ludus\lobby\ServerLobby;
use IvanCraft623\Ludus\map\SpawnMap;
use IvanCraft623\Ludus\option\JoinProperties;
use IvanCraft623\Ludus\player\PlayerResetTrait;
use pocketmine\player\GameMode;
use pocketmine\player\Player;
use pocketmine\world\World;
use Ramsey\Uuid\UuidInterface;

final class SoloArena implements Arena{
	use PlayerResetTrait;

	private readonly ArenaPlayers $players;
	private readonly ArenaLifecycle $lifecycle;

	public function __construct(
		private readonly UuidInterface $uniqueId,
		private readonly ServerLobby $lobby,
		private readonly SpawnMap $map,
		private readonly World $world
	){
		$this->players = new ArenaPlayers();
		$this->lifecycle = new ArenaLifecycle(
			static fn() : ArenaPhase => new SoloPhase(), // the first phase
			fn() => $this->players->detachAll($this->sendToLobby(...)), // what to do when it closes
			$this->players->isEmpty(...) // when to close by itself
		);
	}

	public function addPlayer(Player $player) : bool{
		if(!$this->isJoinable() || $this->getRemainingSlots() === 0 || !$player->teleport($this->map->spawns[0]->toLocation($this->world))){
			return false;
		}

		$this->resetPlayer($player, GameMode::ADVENTURE);
		$this->players->addActivePlayer($player);

		return true;
	}

	public function addSpectator(Player $player) : bool{
		return false;
	}

	public function removePlayer(Player $player) : void{
		$this->players->detachPlayer($player, $this->sendToLobby(...));
	}

	public function removePlayerWithoutTeleport(Player $player) : void{
		$this->players->detachPlayer($player, $this->resetLeavingPlayer(...));
	}

	private function sendToLobby(Player $player) : void{
		$this->resetLeavingPlayer($player);
		if($player->isOnline()){
			$this->lobby->send($player);
		}
	}

	private function resetLeavingPlayer(Player $player) : void{
		$this->resetPlayer($player, $player->getServer()->getGamemode());
	}

	public function close() : void{
		$this->lifecycle->close();
	}

	public function isJoinable() : bool{
		return $this->lifecycle->isOpen() && $this->getPhase()->isJoinable();
	}

	public function getRemainingSlots() : int{
		return $this->players->isEmpty() ? 1 : 0;
	}
}
```

The rest only describe it. Add these to `SoloArena.php`:

```php
public function getUniqueId() : UuidInterface{
	return $this->uniqueId;
}

public function getWorld() : World{
	return $this->world;
}

public function getPlayers() : ArenaPlayers{
	return $this->players;
}

public function getLifecycle() : ArenaLifecycle{
	return $this->lifecycle;
}

public function getPhase() : ArenaPhase{
	return $this->lifecycle->getPhase();
}

public function getMaxPlayers() : int{
	return 1;
}

public function getCode() : ?string{
	return null;
}

public function isPrivate() : bool{
	return false;
}

public function isSpectatable() : bool{
	return false;
}

public function getJoinProperties() : JoinProperties{
	return new JoinProperties();
}

public function getEventHandler() : ?ArenaEventHandler{
	return null;
}

public function isArenaWorld(World $world) : bool{
	return $world === $this->world;
}
```

Its phases are [like any other](../guide/3-phases.md):

**`src/examples/Spleef/solo/SoloPhase.php`**

```php
<?php

declare(strict_types=1);

namespace examples\Spleef\solo;

use IvanCraft623\Ludus\arena\phase\BasePhase;

final class SoloPhase extends BasePhase{

	public function getName() : string{
		return "solo";
	}

	public function isJoinable() : bool{
		return true;
	}
}
```

## What every arena must do

- **One [ArenaPlayers](../../src/IvanCraft623/Ludus/arena/ArenaPlayers.php) and one [ArenaLifecycle](../../src/IvanCraft623/Ludus/arena/ArenaLifecycle.php).** Create them once and always return the same ones.
- **A world of its own.** Never share one with another match.
- **`isArenaWorld()` knows all its worlds**, also a waiting lobby. Whoever teleports to any other leaves the match.
- **`removePlayerWithoutTeleport()` doesn't teleport.** That player is already going somewhere else.
- **When it closes, take everyone out.** [ArenaWorldManager](../../src/IvanCraft623/Ludus/world/ArenaWorldManager.php) then removes its worlds, if they were created with its ID.

Without the third argument of `ArenaLifecycle`, the arena stays open when nobody is inside.

---

[📚 All pages](../README.md) · Related: [The arena](../guide/2-arena.md)
