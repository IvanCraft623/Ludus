# Options

Let players choose what they play: a map, a mode, a kit, or anything else your game has.

[Maps](maps.md#let-players-ask-for-a-map) already are options. This page adds a mode.

## Create an option

An option is any class that implements [JoinOption](../../src/IvanCraft623/Ludus/option/JoinOption.php), and an enum is usually enough:

**`src/examples/Spleef/Mode.php`**

```php
<?php

declare(strict_types=1);

namespace examples\Spleef;

use IvanCraft623\Ludus\option\JoinOption;

enum Mode : string implements JoinOption{

	public const TYPE_ID = "mode";

	case CLASSIC = "classic";
	case SPEED = "speed";

	public function getTypeId() : string{
		return self::TYPE_ID;
	}

	public function getName() : string{
		return $this->value;
	}
}
```

`getTypeId()` says what is chosen, the same for every mode, and `getName()` which one.

## Give each match one

Add a line to the constructor of `SpleefArena.php`:

```diff
 ServerLobby $lobby,
+public readonly Mode $mode,
```

So players can find it, add this to `SpleefArena.php`:

```php
use IvanCraft623\Ludus\option\JoinProperties;

public function getJoinProperties() : JoinProperties{
	return parent::getJoinProperties()->setOption($this->mode);
}
```

New matches get the mode someone asked for. Add a line to `createArena()` of `SpleefArenaFactory.php`, in the same place as in the constructor:

```diff
 $this->plugin->getLobby(),
+$request->preferences->getRequired(Mode::class)[0] ?? Mode::CLASSIC,
```

## From text to options

Commands, signs and NPCs only have text. This function turns it into [JoinPreferences](../../src/IvanCraft623/Ludus/option/JoinPreferences.php), which say what someone wants to play. Add this to `SpleefJoinFactory.php`:

```php
use IvanCraft623\Ludus\join\JoinRefusal;
use IvanCraft623\Ludus\join\StandardRefusal;
use IvanCraft623\Ludus\option\JoinPreferences;
use function strtolower;

private function parseFilter(string $filter) : JoinPreferences|JoinRefusal{
	$mode = Mode::tryFrom(strtolower($filter));

	return $mode === null ? StandardRefusal::UNKNOWN_OPTION : (new JoinPreferences())->withRequired($mode);
}
```

In the `JoinSettings` of `SpleefJoinFactory.php`:

```php
->setFilterParser($this->parseFilter(...))
```

And replace the `join` of the `switch` in `SpleefCommand.php`, so `/spleef join speed` works:

```php
case "join":
	$this->joinService->joinWithFilter($sender, $args[1] ?? null);
	return;
```

Now a [sign](signs.md) with `speed` on its second line only leads to that mode.

## Required or preferred

- **`withRequired()`:** they only enter a match that has it. If there is none, a new one is created.
- **`withPreferred()`:** they enter a match with it if they can, and any other if not.

Several options in one call mean **any of them**: `withRequired($snow, $desert)`. For another kind of option, call the method again: `withRequired(Mode::SPEED)->withRequired($snow)` means **both**.

From a menu you don't need any text: `join($player, (new JoinPreferences())->withRequired(Mode::SPEED))`.

## Use it in the match

Until now, both modes play the same. Make the fast one fast, at the end of `start()` of `IngamePhase.php`:

```php
use examples\Spleef\Mode;
use pocketmine\entity\effect\EffectInstance;
use pocketmine\entity\effect\VanillaEffects;
use pocketmine\utils\Limits;

if($this->arena->mode === Mode::SPEED){
	foreach($this->arena->getPlayers()->getActivePlayers() as $player){
		$player->getEffects()->add(new EffectInstance(VanillaEffects::SPEED(), Limits::INT32_MAX, 1, false)); // Speed II
	}
}
```

Leaving the match takes the effect away.

## With several maps

If you also have [maps](maps.md), each match says both. Replace `getJoinProperties()` in `SpleefArena.php`:

```php
public function getJoinProperties() : JoinProperties{
	return parent::getJoinProperties()->setOption($this->map)->setOption($this->mode);
}
```

If you also have [maps](maps.md), the text can be a mode or a map. In `SpleefJoinFactory.php`:

```php
private function parseFilter(string $filter) : JoinPreferences|JoinRefusal{
	$option = Mode::tryFrom(strtolower($filter)) ?? $this->plugin->getMaps()->getMap($filter);

	return $option === null ? StandardRefusal::UNKNOWN_OPTION : (new JoinPreferences())->withRequired($option);
}
```

## Common mistakes

- **Every search creates a new match:** the match doesn't say what it has. Check `getJoinProperties()`.
- **The console says a new arena doesn't have the required options:** `createArena()` ignored what the players asked for.

---

[📚 All pages](../README.md) · Related: [Several maps](maps.md), [Joining](joining.md)
