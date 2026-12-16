# FFA

Players come in at any time, fight, die and appear again.

## One arena, only while someone plays

Nothing is open until the first player joins. Then [FfaArenaFactory](src/examples/Ffa/FfaArenaFactory.php) creates the arena, and the matchmaker sends everyone else there:

```php
public function isJoinable() : bool{
	return true;
}
```

[OpenPhase](src/examples/Ffa/OpenPhase.php) is always joinable and never returns another phase, and `getMaxPlayers()` returns `PHP_INT_MAX`, so there is never a second arena. When the last player leaves, `BaseArena` closes it, and the next one gets a clean map.

## Dying without leaving

[FfaEventHandler](src/examples/Ffa/FfaEventHandler.php) cancels the deadly hit, so there is no death screen, and the arena starts a new life for the victim:

```php
public function onPlayerDeath(EntityDamageEvent $event, Player $victim, ?Player $killer) : void{
	$event->cancel(); // no death screen: they appear again right away
	$this->arena->kill($victim);
}
```

```php
public function kill(Player $victim) : void{
	$killer = $this->combat->getAttacker($victim);
	$reason = "";

	if($killer === null){
		$this->getPlayers()->broadcastMessage(TextFormat::GRAY . $victim->getName() . " died");
	}else{
		// Before the reward, which heals the killer.
		$reason = TextFormat::GRAY . $killer->getName() . " had " . $this->formatHealth($killer) . TextFormat::GRAY . " left";
		$this->rewardKill($killer, $victim);
	}

	$this->world->addParticle($victim->getPosition()->add(0, 1, 0), new BlockBreakParticle(VanillaBlocks::REDSTONE()));
	$victim->teleport($this->spawnSelector->selectSpawn($victim));
	$this->startLife($victim);

	$victim->sendTitle(TextFormat::RED . "You died", $reason, 0, 30, 10);
	$victim->broadcastSound(new EndermanTeleportSound(), [$victim]);
}
```

Falling into the void is a death too, so `onPlayerFallIntoVoid()` calls the same `kill()`.

## Fair fights

- **Safe spawns:** a [FarthestSpawnSelector](../../src/IvanCraft623/Ludus/gameplay/spawn/FarthestSpawnSelector.php) picks the spawn farthest from everyone else.
- **Spawn protection:** a new life can't be hurt for a few seconds. Attacking ends it. Each life is a [Fighter](src/examples/Ffa/Fighter.php).
- **Kill credit:** a [CombatTracker](../../docs/features/combat-and-blocks.md#kill-credit) remembers who hit each player last. Falling, or leaving in the middle of a fight, gives that attacker the kill:

```php
protected function onPlayerLeave(Player $player, bool $wasSpectator) : void{
	$killer = $this->combat->getAttacker($player);

	unset($this->fighters[$player->getId()]);
	if($killer !== null && !$this->isClosed()){
		$this->rewardKill($killer, $player);
	}
}
```

Times and streak messages are in [config.yml](resources/config.yml), and the spawns in [Arena.json](resources/maps/Arena.json).

> 💡 If your FFA lets players build and it's never empty, call `close()` on the arena from time to time. The next player opens a clean one.

---

[🎮 All examples](../README.md) · [📚 Documentation](../../docs/README.md)
