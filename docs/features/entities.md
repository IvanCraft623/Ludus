# Mobs and other entities

Coins to collect, a boss, an item on a pedestal... They are normal PocketMine-MP entities, so **when nobody is near, they unload** with that part of the map.

| If losing it... | Then | For example |
|---|---|---|
| Would change the match | Save it, as below | Coins, a boss, a flag |
| Doesn't matter | Implement `NeverSavedWithChunkEntity` | A fireball, an effect |

A saved one comes back when someone returns. PocketMine-MP already saves its own mobs and dropped items.

## Save an entity

An arena can't be saved, so the entity finds it again by its world:

**`src/examples/Spleef/SnowGuard.php`**

```php
<?php

declare(strict_types=1);

namespace examples\Spleef;

use IvanCraft623\Ludus\arena\ArenaManager;
use pocketmine\data\SavedDataLoadingException;
use pocketmine\entity\EntityDataHelper;
use pocketmine\entity\EntityFactory;
use pocketmine\entity\Location;
use pocketmine\entity\Zombie;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\world\World;
use function count;

final class SnowGuard extends Zombie{

	public function __construct(Location $location, private readonly SpleefArena $arena, ?CompoundTag $nbt = null){
		parent::__construct($location, $nbt);
	}

	public static function register(ArenaManager $arenas) : void{
		EntityFactory::getInstance()->register(self::class, static function(World $world, CompoundTag $nbt) use ($arenas) : SnowGuard{
			$arena = $arenas->getArenaByWorld($world);
			if(!$arena instanceof SpleefArena){
				throw new SavedDataLoadingException("A snow guard can only be in a match");
			}

			return new SnowGuard(EntityDataHelper::parseLocation($nbt, $world), $arena, $nbt);
		}, ["spleef:snow_guard"]);
	}

	protected function entityBaseTick(int $tickDiff = 1) : bool{
		$this->setNameTag(count($this->arena->getPlayers()->getActivePlayers()) . " left");

		return parent::entityBaseTick($tickDiff);
	}
}
```

At the end of `onLoad()` of `Spleef.php`:

```php
SnowGuard::register($this->arenas);
```

Throw exactly `SavedDataLoadingException`: PocketMine-MP skips that entity, while any other exception can crash the server.

To add one to a match, create it and call `spawnToAll()`.

## A floating text

[FloatingTextEntity](../../src/IvanCraft623/Ludus/entity/FloatingTextEntity.php) shows a text in the air, and each player can read something different. Add this to `SpleefArena.php`:

```php
use IvanCraft623\Ludus\entity\FloatingTextEntity;
use pocketmine\entity\Location;

public function addWelcomeText(Location $location) : void{
	$text = new FloatingTextEntity($location);
	foreach($this->getPlayers()->getActivePlayers() as $player){
		$text->setNameTagForPlayer($player, "Good luck, " . $player->getName());
	}
	$text->spawnToAll();
}
```

It is never saved. For a text that has to last the whole match, save your own entity as above: extend [DynamicNameTagHuman](../../src/IvanCraft623/Ludus/entity/DynamicNameTagHuman.php), and return in `resolveNameTag()` what each player reads.

## Good to know

- **It comes back as a new object.** If you keep an entity in a variable, check `isClosed()` before using it.
- **Your own values:** write them in `saveNBT()` and read them in `initEntity()`, as in any plugin.
- **They all go away with the match.**

## Common mistakes

- **"Declaration of callable ... must be compatible":** write the name of the class after the `:` in `register()`. `self` doesn't work there.
- **"Entity ... is not registered for a save ID":** call `register()` in `onLoad()`, or make it a `NeverSavedWithChunkEntity`.

---

[📚 All pages](../README.md) · Related: [Combat, blocks and kits](combat-and-blocks.md), [Several maps](maps.md)
