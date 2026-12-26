# Combat, blocks and kits

## Kill credit

A [CombatTracker](../../src/IvanCraft623/Ludus/gameplay/CombatTracker.php) remembers who hit each player last. Add it to `SpleefArena.php`:

```php
use IvanCraft623\Ludus\gameplay\CombatTracker;

public readonly CombatTracker $combat;
```

In the constructor of `SpleefArena.php`:

```php
$this->combat = new CombatTracker($this->getPlayers(), combatSeconds: 10.0);
```

Record the hits in `IngameEventHandler.php`. For an arrow, `getDamager()` is whoever shot it:

```php
use pocketmine\event\entity\EntityDamageByEntityEvent;

public function onEntityDamage(EntityDamageEvent $event) : void{
	$victim = $event->getEntity();
	$attacker = $event instanceof EntityDamageByEntityEvent ? $event->getDamager() : null;

	if($victim instanceof Player && $attacker instanceof Player){
		$this->arena->combat->recordHit($victim, $attacker);
	}
}
```

When someone dies or falls, `getAttacker($victim)` returns who gets the kill, or `null` if nobody hit them recently. Call `forget()` when a player respawns or leaves.

Hits only arrive if the phase's [policy](../guide/3-phases.md#playing) has `allowPvp`. See [the FFA](../../examples/ffa/README.md#fair-fights).

## Blocks players placed

To let players break only what they built, use a [PlacedBlockTracker](../../src/IvanCraft623/Ludus/gameplay/PlacedBlockTracker.php). Allow placing and breaking in the policy, and add the tracker to `SpleefArena.php`:

```php
use IvanCraft623\Ludus\gameplay\PlacedBlockTracker;

public readonly PlacedBlockTracker $placedBlocks;
```

In the constructor of `SpleefArena.php`:

```php
$this->placedBlocks = new PlacedBlockTracker();
```

Then use it in `IngameEventHandler.php`, where this `onBlockBreak()` replaces the one you have:

```php
use pocketmine\event\block\BlockPlaceEvent;

public function onBlockPlace(BlockPlaceEvent $event) : void{
	foreach($event->getTransaction()->getBlocks() as [$x, $y, $z, $block]){
		$this->arena->placedBlocks->addBlock($x, $y, $z);
	}
}

public function onBlockBreak(BlockBreakEvent $event) : void{
	$position = $event->getBlock()->getPosition();
	$placedBlocks = $this->arena->placedBlocks;

	if($placedBlocks->isPlaced($position->getFloorX(), $position->getFloorY(), $position->getFloorZ())){
		$placedBlocks->removeBlock($position->getFloorX(), $position->getFloorY(), $position->getFloorZ());
	}else{
		$event->cancel();
	}
}
```

`getPositions()` returns where they all are, to remove them between rounds.

Explosions don't follow this handler: they break the map if the policy allows breaking blocks. Listen to `EntityExplodeEvent` and take the map's blocks out of its list.

## Kits

A [PlayerEquipment](../../src/IvanCraft623/Ludus/player/PlayerEquipment.php) holds items and armour that are given together. Add this to `SpleefArena.php`:

```php
use IvanCraft623\Ludus\player\PlayerEquipment;
use pocketmine\item\VanillaItems;

public function giveKit(Player $player) : void{
	(new PlayerEquipment())
		->setItem(0, VanillaItems::IRON_SWORD())
		->setItem(8, VanillaItems::ARROW()->setCount(16))
		->setArmor(VanillaItems::IRON_HELMET(), VanillaItems::IRON_BOOTS())
		->equip($player);
}
```

It leaves the other slots as they are, so call the arena's `resetPlayer()` first if the player must have nothing else.

For players to choose, make an enum like [the one of Practice](../../examples/practice/src/examples/Practice/Kit.php).

## Special items

An item that does something, such as leaving the match. [ItemTag](../../src/IvanCraft623/Ludus/item/ItemTag.php) marks it. Add this to `SpleefArena.php`:

```php
use IvanCraft623\Ludus\item\ItemTag;
use pocketmine\item\Item;

private const TAG_ITEM = "SpleefItem"; //TAG_String
private const LEAVE_ITEM = "leave";

public static function createLeaveItem() : Item{
	return ItemTag::setString(VanillaItems::COMPASS()->setCustomName("Leave"), self::TAG_ITEM, self::LEAVE_ITEM);
}

public static function isLeaveItem(Item $item) : bool{
	return ItemTag::getString($item, self::TAG_ITEM) === self::LEAVE_ITEM;
}
```

And check it in `SpleefEventHandler.php`:

```php
use pocketmine\event\player\PlayerItemUseEvent;

public function onPlayerItemUse(PlayerItemUseEvent $event) : void{
	if(SpleefArena::isLeaveItem($event->getItem())){
		$this->arena->removePlayer($event->getPlayer());
	}
}
```

---

[📚 All pages](../README.md) · Related: [Teams and roles](teams-and-roles.md), [Rules and config](rules-and-config.md)
