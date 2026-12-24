# Signs

Signs that show how many people are playing, and take you to a match with a tap.

<!-- Screenshot: a join sign -->

## The permission for staff

Placing and breaking signs is for staff. Add a permission to `Spleef.php`, if you don't have it yet:

```php
public const PERMISSION_MANAGE = "spleef.manage";
```

At the end of `plugin.yml`:

```yaml
  spleef.manage:
    default: op
```

## Create them

[JoinSignListener](../../src/IvanCraft623/Ludus/join/sign/JoinSignListener.php) looks after the signs, and [JoinSignSettings](../../src/IvanCraft623/Ludus/join/sign/JoinSignSettings.php) says what they show and do. The numbers come from an availability provider.

Add this to `SpleefJoinFactory.php`. [NPCs](npcs.md) use the same `createAvailabilityProvider()`, so leave it out if you already have it:

```php
use IvanCraft623\Ludus\join\JoinAvailability;
use IvanCraft623\Ludus\join\JoinAvailabilityProvider;
use IvanCraft623\Ludus\join\LocalAvailabilityProvider;
use IvanCraft623\Ludus\join\sign\JoinSignListener;
use IvanCraft623\Ludus\join\sign\JoinSignSettings;
use IvanCraft623\Ludus\join\ThrottledAvailabilityProvider;

public function createJoinSigns(JoinService $joinService) : JoinSignListener{
	return new JoinSignListener($this->plugin, $this->createAvailabilityProvider(), new JoinSignSettings(
		marker: "[spleef]",
		createPermission: Spleef::PERMISSION_MANAGE,
		removePermission: Spleef::PERMISSION_MANAGE,
		formatLines: static fn(JoinAvailability $availability) : array => [
			$availability->joinable ? "Tap to join" : "Full",
			$availability->playerCount . " playing"
		],
		onUse: $joinService->joinWithFilter(...)
	));
}

private function createAvailabilityProvider() : JoinAvailabilityProvider{
	return new ThrottledAvailabilityProvider(
		new LocalAvailabilityProvider($this->plugin->getArenaManager(), $this->matchmaker, $this->settings),
		$this->plugin->getScheduler()
	);
}
```

Add this to `Spleef.php`:

```php
use IvanCraft623\Ludus\join\sign\JoinSignListener;

private JoinSignListener $joinSigns;
```

At the end of `onLoad()` of `Spleef.php`:

```php
$this->joinSigns = $joinFactory->createJoinSigns($this->joinService);
```

At the end of `onEnable()` of `Spleef.php`:

```php
$this->joinSigns->enable();
```

At the start of `onDisable()` of `Spleef.php`:

```php
$this->joinSigns->disable();
```

## Place one

Write `[spleef]` on the first line. Leave the second one empty, or write [what to ask for](options.md#from-text-to-options), such as a map. The other two update by themselves, and count only the matches it asks for.

## What you can change

- **What a tap does:** `onUse` can also open a menu.
- **The message without permission:** give `onNoPermission` a function that sends it.
- **How often they update:** [ThrottledAvailabilityProvider](../../src/IvanCraft623/Ludus/join/ThrottledAvailabilityProvider.php) waits one second between two changes. With many players, give it more.

## Common mistakes

- **Writing the sign does nothing:** you need the `spleef.manage` permission, and `enable()` must be called.
- **A sign says "Full" and it isn't:** its second line asks for something the filter parser doesn't know.

---

[📚 All pages](../README.md) · Other ways to join: [Joining](joining.md#ways-to-join) · Next: [Leaderboards](leaderboards.md)
