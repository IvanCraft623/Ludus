# Ways to play

- [Lives](#lives)
- [Time limit](#time-limit)
- [Rounds](#rounds)
- [Hits that only push](#hits-that-only-push)
- [Shrinking border](#shrinking-border)
- [Tournaments](#tournaments)

There are two more with their own page: [Winner stays](winner-stays.md), where players wait in line, and [Endless teams](endless-teams.md), for a fight that never stops.

## Lives

Players come back until they lose three lives. Count them in `SpleefArena.php`:

```php
use pocketmine\block\VanillaBlocks;

private const LIVES = 3;

/** @var array<string, int> player UUID => lives they lost */
private array $lostLives = [];

/**
 * @return bool whether they have any left
 */
public function loseLife(Player $player) : bool{
	$playerId = $player->getUniqueId()->toString();
	$this->lostLives[$playerId] = ($this->lostLives[$playerId] ?? 0) + 1;

	return $this->lostLives[$playerId] < self::LIVES;
}

public function respawn(Player $player) : void{
	$spawn = $this->spawnSelector->selectSpawn($player);

	$this->world->setBlock($spawn->down(), VanillaBlocks::SNOW()); // someone may have broken it
	$player->teleport($spawn);
}
```

Then replace the method of `IngameEventHandler.php`:

```php
public function onPlayerFallIntoVoid(EntityDamageEvent $event, Player $player) : void{
	if(!$this->arena->getPlayers()->isActivePlayer($player)){
		parent::onPlayerFallIntoVoid($event, $player);
	}elseif($this->arena->loseLife($player)){
		$event->cancel(); // or the void hurts them after they come back
		$this->arena->respawn($player);
	}else{
		$this->arena->eliminate($player);
	}
}
```

If players also die in fights, do the same in `onPlayerDeath()`, as [the FFA](../../examples/ffa/README.md#dying-without-leaving) does.

To make them wait first, call `getPlayers()->setRespawning($player, true)`. They still count as playing, but nobody sees or hits them until you call it with `false`, as in [Team Fight](../../examples/teamfight/README.md).

## Time limit

Add the limit to `IngamePhase.php`:

```php
use pocketmine\Server;

private const MAX_DURATION_TICKS = 5 * 60 * Server::TARGET_TICKS_PER_SECOND; // 5 minutes
```

At the start of `tick()` of `IngamePhase.php`:

```php
if($elapsedTicks >= self::MAX_DURATION_TICKS){
	return new EndingPhase($this->arena, null);
}
```

Here nobody wins. Your game could choose whoever has more points instead: a [PlayerScores](../../src/IvanCraft623/Ludus/gameplay/PlayerScores.php) counts them, and its `getPlaces()` returns who came first, second and third. Players who are tied share a place.

## Rounds

A round is a phase like any other. To play another one, return a new object from `tick()`: `new RoundPhase($this->arena, $round + 1)`. What lasts all the match, such as the points, goes in the arena. [Team Fight](../../examples/teamfight/README.md) works like this. With teams and respawns, see [the order of each step](teams-and-roles.md#respawns-and-rounds).

For a different map each round, open the next one as [map voting](map-voting.md#vote-and-open-the-map) does, and remove the last one with `removeWorld()` once everyone has been teleported.

## Hits that only push

For sumo or tag. The policy needs `allowPvp: true`. In `IngameEventHandler.php`:

```php
use pocketmine\event\entity\EntityDamageByEntityEvent;

public function onEntityDamageByEntity(EntityDamageByEntityEvent $event) : void{
	$event->setBaseDamage(0);
	$event->setModifier(0, EntityDamageEvent::MODIFIER_CRITICAL);
}
```

Don't cancel the event, or it doesn't push either.

## Shrinking border

Hurt whoever is too far from the center, a bit closer every second. In `SpleefArena.php`:

```php
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\math\Vector2;

public function hurtOutside(Vector2 $center, float $radius) : void{
	foreach($this->getPlayers()->getActivePlayers() as $player){
		$position = $player->getPosition();
		if($center->distance(new Vector2($position->x, $position->z)) > $radius){
			$player->attack(new EntityDamageEvent($player, EntityDamageEvent::CAUSE_CUSTOM, 2.0));
			$player->sendTip(TextFormat::RED . "Go back to the center!");
		}
	}
}
```

At the start of `tick()` of `IngamePhase.php`:

```php
use pocketmine\math\Vector2;
use pocketmine\Server;
use function max;

if($elapsedTicks % Server::TARGET_TICKS_PER_SECOND === 0){
	$elapsedSeconds = $elapsedTicks / Server::TARGET_TICKS_PER_SECOND;
	$this->arena->hurtOutside(new Vector2(8, 8), max(3.0, 20.0 - $elapsedSeconds / 10)); // a block less every 10 seconds
}
```

The policy needs `allowDamage: true`. Handle `onPlayerDeath()` too, as [the FFA](../../examples/ffa/README.md#dying-without-leaving) does.

## Tournaments

The bracket is yours, and each of its matches is a group that fills one: `joinGroup([$alice, $bob])` takes both to a match where nobody else fits. Give the next round to the winners you get from [getMatchEndHooks()](../advanced/other-plugins.md#follow-the-matches).

Don't use [play again](play-again-and-parties.md#play-again) at the same time, or it takes them to other matches.

---

[📚 All pages](../README.md) · Related: [Recipes](recipes.md), [Combat, blocks and kits](combat-and-blocks.md), [Teams and roles](teams-and-roles.md)
