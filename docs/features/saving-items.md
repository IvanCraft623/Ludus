# Saving items

Joining a match deletes what players carry. If they have items outside of it, such as in Survival, save them and give them back when they leave.

This class keeps the items of a player:

**`src/examples/Spleef/SavedInventory.php`**

```php
<?php

declare(strict_types=1);

namespace examples\Spleef;

use pocketmine\item\Item;
use pocketmine\player\Player;

final readonly class SavedInventory{

	/**
	 * @param array<int, Item> $items
	 * @param array<int, Item> $armor
	 * @param array<int, Item> $offHand
	 */
	private function __construct(
		private array $items,
		private array $armor,
		private array $offHand
	){
	}

	public static function fromPlayer(Player $player) : self{
		$player->removeCurrentWindow(); // what they left in a crafting table goes back to them

		return new self(
			$player->getInventory()->getContents(),
			$player->getArmorInventory()->getContents(),
			$player->getOffHandInventory()->getContents()
		);
	}

	public function giveTo(Player $player) : void{
		$player->getInventory()->setContents($this->items);
		$player->getArmorInventory()->setContents($this->armor);
		$player->getOffHandInventory()->setContents($this->offHand);
	}
}
```

They are reset for the first time when they come in, and restored when they leave. In `SpleefArena.php`:

```php
/** @var array<int, SavedInventory> entity ID => what they had outside */
private array $savedInventories = [];

public function resetPlayer(Player $player, ?GameMode $gameMode = null) : void{
	$this->savedInventories[$player->getId()] ??= SavedInventory::fromPlayer($player);
	parent::resetPlayer($player, $gameMode);
}

protected function resetLeavingPlayer(Player $player) : void{
	parent::resetLeavingPlayer($player);
	($this->savedInventories[$player->getId()] ?? null)?->giveTo($player);
	unset($this->savedInventories[$player->getId()]);
}
```

> ⚠️ They are only in memory: if the server crashes during a match, they are lost. If they are valuable, also save them in a database.

---

[📚 All pages](../README.md) · Related: [Recipes](recipes.md)
