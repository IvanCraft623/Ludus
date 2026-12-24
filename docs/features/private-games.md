# Private games and spectating

Play with friends using a short code, or watch a match without playing.

## Private games

A private match has a code, and nobody enters without it. Change the constructor in `SpleefArena.php`:

```diff
 ServerLobby $lobby,
+?string $code,
 // ...
-parent::__construct($uniqueId, $lobby);
+parent::__construct($uniqueId, $lobby, $code);
```

The factory creates it with [ArenaCode](../../src/IvanCraft623/Ludus/arena/ArenaCode.php). Change `createArena()` in `SpleefArenaFactory.php`:

```diff
 $this->plugin->getLobby(),
+$request->private ? $this->generateCode() : null,
```

And add this to `SpleefArenaFactory.php`:

```php
use IvanCraft623\Ludus\arena\ArenaCode;

private function generateCode() : string{
	$arenaManager = $this->plugin->getArenaManager();

	return ArenaCode::generate(static fn(string $code) : bool => $arenaManager->getArenaByCode($code) !== null);
}
```

Show the code to whoever creates the match. Add this to `SpleefCommand.php`:

```php
use IvanCraft623\Ludus\join\JoinResult;

private function createPrivateGame(Player $player) : void{
	if($this->joinService->joinNewPrivateArena($player) === JoinResult::JOINED){
		$player->sendMessage("Your friends can join with /spleef code " . $this->arenas->getArenaByPlayer($player)?->getCode());
	}
}
```

And in the `switch` of `SpleefCommand.php`:

```php
case "create":
	$this->createPrivateGame($sender);
	return;
case "code":
	$this->joinService->join($sender, code: $args[1] ?? "");
	return;
```

A wrong code gives `StandardRefusal::CODE_NOT_FOUND`. Capital letters don't matter.

A public match can have a code too, so friends find it. Give it one, and return `false` in `isPrivate()` of your arena.

## Spectating

`spectate()` puts someone in a public match just to watch. Your arena needs `spawnSpectator()`. To watch a friend, add this to `SpleefCommand.php`:

```php
private function watch(Player $player, ?string $targetName) : void{
	if($targetName === null){
		$player->sendMessage("Write who you want to watch: /spleef watch <player>");
		return;
	}

	$target = $player->getServer()->getPlayerByPrefix($targetName);
	$arena = $target === null ? null : $this->arenas->getArenaByPlayer($target);

	if($arena === null){
		$player->sendMessage("That player isn't in a game.");
	}else{
		$this->joinService->spectate($player, $arena);
	}
}
```

And in the `switch` of `SpleefCommand.php`:

```php
case "watch":
	$this->watch($sender, $args[1] ?? null);
	return;
```

They leave with `/spleef leave`. If the match is private, or `spawnSpectator()` returns `false`, the result is `StandardRefusal::NOT_SPECTATABLE`. Whoever was looking for a match stops looking.

## Predictions

Spectators can guess who wins, with an enum of yours for what can happen. This one asks if the match will be short:

**`src/examples/Spleef/Prediction.php`**

```php
<?php

declare(strict_types=1);

namespace examples\Spleef;

enum Prediction{

	case SHORT;
	case LONG;
}
```

[Predictions](../../src/IvanCraft623/Ludus/gameplay/Predictions.php) remembers what each one chose. Add this to `SpleefArena.php`:

```php
use IvanCraft623\Ludus\gameplay\Predictions;

private const SHORT_MATCH_SECONDS = 60;

/** @var Predictions<Prediction> */
public readonly Predictions $predictions;

public function announcePredictors() : void{
	$result = $this->getMatchDurationSeconds() < self::SHORT_MATCH_SECONDS ? Prediction::SHORT : Prediction::LONG;
	foreach($this->predictions->getPredictors($result) as $player){
		$this->getPlayers()->broadcastMessage($player->getName() . " guessed right!");
	}
}
```

In the constructor of `SpleefArena.php`, with a function that says if there is still time to choose:

```php
$this->predictions = new Predictions($this->getPlayers(), fn() : bool => $this->getMatchDurationSeconds() < self::SHORT_MATCH_SECONDS / 2);
```

In the `switch` of `SpleefCommand.php`:

```php
case "predict":
	$arena = $this->arenas->getArenaByPlayer($sender);
	$prediction = ($args[1] ?? "") === "long" ? Prediction::LONG : Prediction::SHORT;
	$isSaved = $arena instanceof SpleefArena && $arena->predictions->setPrediction($sender, $prediction);
	$sender->sendMessage($isSaved ? "Good luck!" : "You can't predict now.");
	return;
```

At the end of `start()` of `EndingPhase.php`:

```php
$this->arena->announcePredictors();
```

If your game has rounds, call `$this->predictions->clear()` when a new one starts.

---

[📚 All pages](../README.md) · Related: [Joining](joining.md)
