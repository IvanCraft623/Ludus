# Practice

`/practice <sword|axe|fist> [easy|normal|hard]` starts a fight against a bot, and `/practice leave` ends it.

## One arena per player

`getMaxPlayers()` returns `1`, so nobody ends up in someone else's fight. [Kit](src/examples/Practice/Kit.php) and [Difficulty](src/examples/Practice/Difficulty.php) are [options](../../docs/features/options.md), so the command only has to ask for them:

```php
$this->joinService->join($sender, (new JoinPreferences())->withRequired($kit)->withRequired($difficulty));
```

No arena has room, so [PracticeArenaFactory](src/examples/Practice/PracticeArenaFactory.php) creates one with what they asked for:

```php
public function createArena(ArenaRequest $request) : PracticeArena{
	$kit = $request->preferences->getRequired(Kit::class)[0] ?? Kit::SWORD;
	$difficulty = $request->preferences->getRequired(Difficulty::class)[0] ?? Difficulty::NORMAL;
	// ...
}
```

Each fight has its own world, so give `setMaxArenas()` a limit.

## The bot

[PracticeBot](src/examples/Practice/PracticeBot.php) is a `Human` that chases its rival, circles around them and hits when close. It implements `NeverSavedWithChunkEntity`, so it doesn't have to be registered and is never saved in the world. [Difficulty](src/examples/Practice/Difficulty.php) sets its speed, reach and time between hits:

```php
protected function entityBaseTick(int $tickDiff = 1) : bool{
	$hasUpdate = parent::entityBaseTick($tickDiff);
	$rival = $this->rival;
	if($rival === null || !$this->isAlive() || !$rival->isAlive() || $rival->getWorld() !== $this->getWorld()){
		return $hasUpdate;
	}

	$this->lookAt($rival->getEyePos());
	$this->moveTowards($rival, $tickDiff);

	$this->attackDelayTicks -= $tickDiff;
	if($this->attackDelayTicks <= 0 && $this->location->distance($rival->getPosition()) <= $this->difficulty->getReach()){
		$this->attackDelayTicks = $this->difficulty->getAttackDelayTicks();
		$this->hit($rival);
	}

	return true;
}
```

## Fight again

[ResultPhase](src/examples/Practice/phase/ResultPhase.php) shows the hits and the time, and gives two items: fight again or leave. A rematch goes back to the countdown in the same arena, without making a new world.

> 💡 [CountdownPhase](src/examples/Practice/phase/CountdownPhase.php) prepares the fight in two places: `onPlayerJoin()` for the first one, because the phase starts before the player is inside, and `start()` for a rematch, when they already are.

---

[🎮 All examples](../README.md) · [📚 Documentation](../../docs/README.md)
