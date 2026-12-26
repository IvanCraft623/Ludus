# Endless teams

A fight between teams that anyone can enter at any time. This page continues [Teams and roles](teams-and-roles.md).

## One phase

Whoever joins gets a team. `assignTeams()` only gives one to those who have none, so nobody changes sides:

**`src/examples/Spleef/phase/EndlessTeamsPhase.php`**

```php
<?php

declare(strict_types=1);

namespace examples\Spleef\phase;

use examples\Spleef\event\EndlessEventHandler;
use IvanCraft623\Ludus\arena\ArenaEventHandler;
use IvanCraft623\Ludus\arena\phase\PhasePolicy;
use pocketmine\player\Player;

final class EndlessTeamsPhase extends SpleefPhase{

	public function getName() : string{
		return "endless teams";
	}

	public function isJoinable() : bool{
		return true;
	}

	public function getPolicy() : PhasePolicy{
		return new PhasePolicy(allowPvp: true);
	}

	protected function createEventHandler() : ArenaEventHandler{
		return new EndlessEventHandler($this->arena);
	}

	public function onPlayerJoin(Player $player) : void{
		parent::onPlayerJoin($player);
		$this->arena->assignTeams();
	}
}
```

## Coming back

Teammates can't hurt each other, and whoever dies appears again:

**`src/examples/Spleef/event/EndlessEventHandler.php`**

```php
<?php

declare(strict_types=1);

namespace examples\Spleef\event;

use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\player\GameMode;
use pocketmine\player\Player;

final class EndlessEventHandler extends SpleefEventHandler{

	public function onEntityDamageByEntity(EntityDamageByEntityEvent $event) : void{
		$victim = $event->getEntity();
		$attacker = $event->getDamager();
		if($victim instanceof Player && $attacker instanceof Player && $this->arena->teams->areTeammates($victim, $attacker)){
			$event->cancel();
		}
	}

	public function onPlayerDeath(EntityDamageEvent $event, Player $victim, ?Player $killer) : void{
		$event->cancel(); // no death screen: they appear again right away
		$victim->teleport($this->arena->getSpawnSelector()->selectSpawn($victim));
		$this->arena->resetPlayer($victim, GameMode::ADVENTURE);
	}
}
```

## Play it

Return `new EndlessTeamsPhase($this)` from `createInitialPhase()` of the arena. The match closes when everyone leaves.

---

[📚 All pages](../README.md) · Related: [Teams and roles](teams-and-roles.md), [Ways to play](ways-to-play.md)
