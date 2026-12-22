# 4. Events

Extend [ArenaEventHandler](../../src/IvanCraft623/Ludus/arena/ArenaEventHandler.php) and write a method for each event you need, as in any PocketMine-MP `Listener`. It only runs for **this** match.

In Spleef, whoever falls while waiting goes back up:

**`src/examples/Spleef/event/SpleefEventHandler.php`**

```php
<?php

declare(strict_types=1);

namespace examples\Spleef\event;

use examples\Spleef\SpleefArena;
use IvanCraft623\Ludus\arena\ArenaEventHandler;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\player\Player;

/**
 * Used by every phase, except while playing: whoever falls goes back to a spawn.
 */
class SpleefEventHandler extends ArenaEventHandler{

	public function __construct(
		protected readonly SpleefArena $arena
	){
	}

	public function onPlayerFallIntoVoid(EntityDamageEvent $event, Player $player) : void{
		$player->teleport($this->arena->getSpawnSelector()->selectSpawn($player));
	}
}
```

While playing, whoever falls is out, and only snow can be broken:

**`src/examples/Spleef/event/IngameEventHandler.php`**

```php
<?php

declare(strict_types=1);

namespace examples\Spleef\event;

use pocketmine\block\BlockTypeIds;
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\player\Player;

final class IngameEventHandler extends SpleefEventHandler{

	public function onBlockBreak(BlockBreakEvent $event) : void{
		if($event->getBlock()->getTypeId() !== BlockTypeIds::SNOW){
			$event->cancel();
		}

		$event->setDrops([]);
	}

	public function onPlayerFallIntoVoid(EntityDamageEvent $event, Player $player) : void{
		if($this->arena->getPlayers()->isActivePlayer($player)){
			$this->arena->eliminate($player);
		}else{
			parent::onPlayerFallIntoVoid($event, $player);
		}
	}
}
```

## For a phase or for the whole match

It depends on who returns the handler from `getEventHandler()`:

| Returned by | When it runs | Use it for |
|---|---|---|
| The **phase** | Only during that phase | What changes, such as falling or breaking blocks |
| The **arena** | During the whole match | What is always the same, such as chat or an item to leave |

If both listen to the same event, the arena's handler goes first.

## Any event works

Any public method whose only parameter is an event is called when it happens, whatever its name. For example, [the FFA](../../examples/ffa/README.md) removes the arrows that hit a block:

```php
public function onProjectileHitBlock(ProjectileHitBlockEvent $event) : void{
	$event->getEntity()->flagForDespawn();
}
```

PocketMine-MP's tags work too: `@priority`, `@handleCancelled` and `@notHandler`. You only need the [ArenaListener](5-putting-it-together.md) enabled.

Ludus finds the match by the class of the event:

| Event class | It goes to |
|---|---|
| `PlayerEvent`, and any event with a `getPlayer()` method, such as `BlockBreakEvent` | The match the player is in, also as a spectator |
| `InventoryTransactionEvent` | The match of the player who moves the items |
| `EntityEvent`, such as `EntityDamageEvent` | If the entity is a player, the match they are in. If not, the match that owns its world |
| `EntityDamageByEntityEvent` | The same. If a player hits a mob, the match of that player |
| `BlockEvent`, such as `BlockGrowEvent` | The match that owns the world of the block |
| `WorldEvent`, such as `ChunkLoadEvent` | The match that owns the world |

So handlers also get the events of mobs.

### Events of other plugins

For any other event, you have to say which match it belongs to. Imagine an `AirDropLandEvent` that only knows where a box landed. In the handler of your arena or phase:

```php
public function onAirDropLand(AirDropLandEvent $event) : void{
	$this->arena->getPlayers()->broadcastMessage("A box has landed!");
}
```

And in the main class of your plugin, where you create the `ArenaListener` on the [next page](5-putting-it-together.md), before `enable()`:

```php
$listener = new ArenaListener($this, $this->arenas);
$listener->registerCustomEvent(
	AirDropLandEvent::class,
	fn(AirDropLandEvent $event) => $this->arenas->getArenaByWorld($event->getPosition()->getWorld())
);
$listener->enable();
```

The function returns the match, or `null` if the event has nothing to do with any.

## Two special methods

| Method | When it runs |
|---|---|
| `onPlayerFallIntoVoid($event, $player)` | Someone falls into the void, also spectators and when damage isn't allowed. The void doesn't hurt whoever you take out here. If you bring them back to the map and `allowDamage` is on, cancel the event too |
| `onPlayerDeath($event, $victim, $killer)` | A hit is about to kill someone who is playing. Cancel the event to avoid the death screen, as [the FFA](../../examples/ffa/README.md#dying-without-leaving) does |

## What the policy cancels

Before any handler, Ludus cancels what the phase's [policy](3-phases.md#playing) doesn't allow. Handlers don't get cancelled events, so **yours only run for what is allowed**.

| Event | Needs |
|---|---|
| `BlockBreakEvent`, `EntityTrampleFarmlandEvent` | `allowBlockBreak` |
| `BlockPlaceEvent`, `PlayerBucketEmptyEvent`, `SignChangeEvent`, `EntityFrostWalkerEvent` | `allowBlockPlace`. Also to use flint and steel, fire charges, paintings, spawn eggs and end crystals |
| `EntityDamageEvent` | `allowPvp` between players, `allowDamage` for any other damage a player takes or deals. A burning arrow only burns if it hurts. Splash potions always work, so don't give them if nobody should fight |
| `EntityItemPickupEvent` | `allowItemPickup` |
| `InventoryTransactionEvent`, `CraftItemEvent`, `PlayerItemEnchantEvent` | `allowInventoryEdit` |
| `PlayerBucketFillEvent` | `allowBucketFill` |
| `PlayerDropItemEvent` | `allowItemDrop`, which is enough to throw items |
| `PlayerExhaustEvent` | `allowHunger` |

Some events are not cancelled, because that would stop more than it should:

| Event | Without this permission |
|---|---|
| `PlayerInteractEvent` | `allowBlockInteract`: chests, doors and buttons don't react. Players can still place and break blocks, if the policy allows that. Without `allowBlockPlace`, using a block doesn't change it either: no farmland, stripped logs or lit TNT. With neither `allowBlockInteract` nor `allowBlockBreak`, punching a block is cancelled |
| `EntityPreExplodeEvent`, `EntityExplodeEvent`, `BlockExplodeEvent` | `allowBlockBreak`: the explosion breaks no blocks, but it still hurts |

- **Spectators** can't do any of this, interact with blocks, shoot or throw. Their other events do arrive, such as chatting.
- **To make an exception**, add `@handleCancelled` to your method and call `$event->uncancel()`.
- **A real death** takes the player out of the match when they respawn. That is why games cancel `onPlayerDeath()`.
- **Leaving is automatic:** whoever disconnects or teleports to a world that isn't part of the match leaves it.

### Inventory menus

With `allowInventoryEdit` off, players can't move items, but the buttons of a menu made with InvMenu still work. Your own handlers of `InventoryTransactionEvent` also get the click, unless their priority is `HIGH` or later.

A menu to take items from, such as a shared chest, does need `allowInventoryEdit`.

## Falling off the map

Use `onPlayerFallIntoVoid()`, as Spleef does. Avoid `PlayerMoveEvent` when you can: players send it many times per second.

The void starts at height **-80**, so build floating maps low.

---

[⬅️ Phases](3-phases.md) · [📚 All pages](../README.md) · [Putting it together ➡️](5-putting-it-together.md)
