# NPCs

NPCs that show how many people are playing, and take you to a match with a tap.

<!-- Screenshot: a join NPC -->

## The permission for staff

Placing and removing NPCs is for staff. Add a permission to `Spleef.php`, if you don't have it yet:

```php
public const PERMISSION_MANAGE = "spleef.manage";
```

At the end of `plugin.yml`:

```yaml
  spleef.manage:
    default: op
```

## Say what they do

[JoinEntitySettings](../../src/IvanCraft623/Ludus/join/entity/JoinEntitySettings.php) has where the numbers come from, what a tap does, and the text. Here, staff who are sneaking remove the NPC, and everyone else joins.

Add this to `SpleefJoinFactory.php`. [Signs](signs.md) use the same `createAvailabilityProvider()`, so leave it out if you already have it:

```php
use IvanCraft623\Ludus\join\JoinAvailability;
use IvanCraft623\Ludus\join\JoinAvailabilityProvider;
use IvanCraft623\Ludus\join\entity\JoinEntity;
use IvanCraft623\Ludus\join\entity\JoinEntitySettings;
use IvanCraft623\Ludus\join\LocalAvailabilityProvider;
use IvanCraft623\Ludus\join\ThrottledAvailabilityProvider;
use pocketmine\entity\Entity;
use pocketmine\player\Player;

public function createNpcSettings(JoinService $joinService) : JoinEntitySettings{
	return new JoinEntitySettings(
		$this->createAvailabilityProvider(),
		static function(Player $player, Entity&JoinEntity $entity) use ($joinService) : void{
			if($player->isSneaking() && $player->hasPermission(Spleef::PERMISSION_MANAGE)){
				$entity->flagForDespawn();
				return;
			}

			$joinService->joinWithFilter($player, $entity->getFilter());
		},
		static fn(?Player $viewer, JoinAvailability $availability, ?string $filter) : string => "Spleef\n" . $availability->playerCount . " playing"
	);
}

private function createAvailabilityProvider() : JoinAvailabilityProvider{
	return new ThrottledAvailabilityProvider(
		new LocalAvailabilityProvider($this->plugin->getArenaManager(), $this->matchmaker, $this->settings),
		$this->plugin->getScheduler()
	);
}
```

NPCs are saved with the world, so register them before any world loads. Add this to `Spleef.php`:

```php
use IvanCraft623\Ludus\join\entity\JoinEntitySettings;
use IvanCraft623\Ludus\join\entity\JoinNpc;

private JoinEntitySettings $npcSettings;

private function registerNpcs(SpleefJoinFactory $joinFactory) : void{
	$this->npcSettings = $joinFactory->createNpcSettings($this->joinService);
	JoinNpc::register(self::PREFIX . ":join_npc", fn() : JoinEntitySettings => $this->npcSettings);
}
```

At the end of `onLoad()` of `Spleef.php`:

```php
$this->registerNpcs($joinFactory);
```

## Place one

Here staff place them with a command:

**[`SpleefNpcCommand.php`](../../examples/spleef-full/src/examples/SpleefFull/SpleefNpcCommand.php)**

```php
public function execute(CommandSender $sender, string $commandLabel, array $args) : void{
	if(!$sender instanceof Player){
		return;
	}

	$npc = new JoinNpc($sender->getLocation(), $sender->getSkin(), $this->npcSettings);
	$npc->setFilter($args[0] ?? null);
	$npc->spawnToAll();
}
```

At the end of `registerCommand()` of `Spleef.php`:

```php
$this->getServer()->getCommandMap()->register(self::PREFIX, new SpleefNpcCommand($this, $this->npcSettings));
```

The NPC appears where you stand, with your skin. `/spleefnpc snow` places one that [asks for something](options.md#from-text-to-options), such as a map, and counts only those matches.

## What you can change

- **How staff remove them:** with a command, instead of sneaking. It calls `addRequest($player)` of an [EntityRemovalRequests](../../src/IvanCraft623/Ludus/entity/EntityRemovalRequests.php), and the tap starts with `if($requests->handleTap($player, $entity)){ return; }`. The next one they tap is removed.
- **How often it updates:** give more seconds to [ThrottledAvailabilityProvider](../../src/IvanCraft623/Ludus/join/ThrottledAvailabilityProvider.php). If you also have [signs](signs.md), create one and use it for both.

## Use another entity

Any entity can be a join NPC. Extend the one you want and add [JoinEntityTrait](../../src/IvanCraft623/Ludus/join/entity/JoinEntityTrait.php):

**`src/examples/Spleef/entity/JoinVillager.php`**

```php
<?php

declare(strict_types=1);

namespace examples\Spleef\entity;

use IvanCraft623\Ludus\join\entity\JoinEntity;
use IvanCraft623\Ludus\join\entity\JoinEntitySettings;
use IvanCraft623\Ludus\join\entity\JoinEntityTrait;
use pocketmine\entity\Location;
use pocketmine\entity\Villager;
use pocketmine\nbt\tag\CompoundTag;

final class JoinVillager extends Villager implements JoinEntity{
	use JoinEntityTrait;

	public function __construct(
		Location $location,
		private readonly JoinEntitySettings $joinSettings,
		?CompoundTag $nbt = null
	){
		parent::__construct($location, $nbt);
	}

	protected function getJoinSettings() : JoinEntitySettings{
		return $this->joinSettings;
	}
}
```

Register it with its own save ID. Add this to `Spleef.php`:

```php
use examples\Spleef\entity\JoinVillager;
use pocketmine\entity\EntityDataHelper;
use pocketmine\entity\EntityFactory;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\world\World;

private function registerVillagers() : void{
	EntityFactory::getInstance()->register(
		JoinVillager::class,
		fn(World $world, CompoundTag $nbt) : JoinVillager => new JoinVillager(EntityDataHelper::parseLocation($nbt, $world), $this->npcSettings, $nbt),
		[self::PREFIX . ":join_villager"]
	);
}
```

At the end of `onLoad()` of `Spleef.php`:

```php
$this->registerVillagers();
```

## Common mistakes

- **The server crashes when you place an NPC:** it wasn't registered in `onLoad()`. If your plugin needs its config first, add `load: STARTUP` to `plugin.yml` and register it in `onEnable()`: both run before the worlds load.
- **NPCs disappear after a restart:** the save ID, such as `spleef:join_npc`, is saved with them. Don't change it later.

---

[📚 All pages](../README.md) · Other ways to join: [Joining](joining.md#ways-to-join) · Next: [Leaderboards](leaderboards.md)
