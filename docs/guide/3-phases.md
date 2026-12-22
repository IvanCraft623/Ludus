# 3. Phases

A phase is one stage of the match. It decides what players may do, what happens every tick, and when it's time for the next. Your game can have any: [the FFA](../../examples/ffa/README.md) has only one.

| Method | What it is for |
|---|---|
| `getName()` | **Required.** A short name, such as `"waiting"` |
| `start()` | Runs once, when the phase starts |
| `onPlayerJoin()`, `onPlayerLeave()` | Someone who plays joins or leaves during the phase. `getActivePlayers()` already has whoever joined, and no longer has whoever left |
| `onSpectatorJoin()`, `onSpectatorLeave()` | The same, for someone who only watches |
| `tick()` | Runs every tick. Return another phase to move on, or `null` to stay |
| `stop()` | Runs once, when the phase ends |
| `isJoinable()` | Whether new players can come in |
| `getPolicy()` | What players may do |
| `getEventHandler()` | Which [events](4-events.md) it reacts to |

By default, [BasePhase](../../src/IvanCraft623/Ludus/arena/phase/BasePhase.php) lets nobody in, forbids everything and does nothing else.

> ⚠️ The first phase starts before anyone is inside, so its `start()` finds no players. Use `onPlayerJoin()` for them.

## What they share

Spleef has three phases. What the last two share goes in a small base class. The first one has its own.

This page shows a part of each file. Click its name to copy the complete one.

**[`src/examples/Spleef/phase/SpleefPhase.php`](../../examples/spleef/src/examples/Spleef/phase/SpleefPhase.php)**

```php
abstract class SpleefPhase extends BasePhase{

	private readonly ArenaEventHandler $eventHandler;

	public function __construct(
		protected readonly SpleefArena $arena
	){
		$this->eventHandler = $this->createEventHandler();
	}

	public function getEventHandler() : ArenaEventHandler{
		return $this->eventHandler;
	}

	// ...
	protected function createEventHandler() : ArenaEventHandler{
		return new SpleefEventHandler($this->arena);
	}
}
```

You'll write `SpleefEventHandler` on the [next page](4-events.md).

## Waiting

It waits for two players and counts down. Ludus already has a [WaitingPhase](../../src/IvanCraft623/Ludus/arena/phase/WaitingPhase.php) that does it: if someone leaves it waits again, and when the match is full it goes faster. Yours says how many players, how long, and what comes next:

**[`src/examples/Spleef/phase/WaitingPhase.php`](../../examples/spleef/src/examples/Spleef/phase/WaitingPhase.php)**

```php
/**
 * @extends LudusWaitingPhase<SpleefArena>
 */
final class WaitingPhase extends LudusWaitingPhase{

	private const COUNTDOWN_SECONDS = 15;
	private const FULL_COUNTDOWN_SECONDS = 5;
	// ...

	public function getMinPlayers() : int{
		return SpleefArena::MIN_PLAYERS;
	}

	public function getCountdownSeconds() : int{
		return self::COUNTDOWN_SECONDS;
	}

	public function getFullCountdownSeconds() : int{
		return self::FULL_COUNTDOWN_SECONDS;
	}

	protected function createNextPhase() : ArenaPhase{
		return new IngamePhase($this->arena);
	}
	// ...

	protected function onWaitingSecond() : void{
		$this->arena->getPlayers()->broadcastTip(TextFormat::GRAY . "Waiting for more players...");
	}
	// ...
}
```

Players wait on the map here, but they can also have [a lobby](../features/waiting-lobbies.md).

These are optional:

| Method | When Ludus calls it |
|---|---|
| `onWaitingSecond()` | Every second while there aren't enough players |
| `onCountdownSecond()` | Every second of the countdown |
| `onPausedSecond()` | Every second while the countdown is paused |
| `onCountdownShorten()` | The match is full, so it starts sooner |
| `onCountdownCancel()` | Too many players left, so it waits again |

An admin command can call `forceStart(5)` to start in five seconds, or `getCountdown()->setPaused()` to hold the match.

> 💡 Everything else has a single `tick()`, called 20 times a second. To do something once a second, check `$elapsedTicks % Server::TARGET_TICKS_PER_SECOND === 0`, as in [Maze's countdown](../../examples/maze/src/examples/Maze/phase/CountdownPhase.php). If the time can be paused or shortened, use a [Countdown](../../src/IvanCraft623/Ludus/gameplay/Countdown.php) and tick it there.

## Playing

This one allows breaking blocks, and ends when one player is left:

**[`src/examples/Spleef/phase/IngamePhase.php`](../../examples/spleef/src/examples/Spleef/phase/IngamePhase.php)**

```php
public function getPolicy() : PhasePolicy{
	return new PhasePolicy(allowBlockBreak: true);
}

protected function createEventHandler() : ArenaEventHandler{
	return new IngameEventHandler($this->arena);
}

public function start() : void{
	foreach($this->arena->getPlayers()->getActivePlayers() as $player){
		$player->setGamemode(GameMode::SURVIVAL);
		$player->getInventory()->setItem(0, VanillaItems::DIAMOND_SHOVEL()->setUnbreakable());
		// ...
	}

	// ...
	$this->arena->notifyMatchStart();
}

public function tick(int $elapsedTicks) : ?ArenaPhase{
	$alive = $this->arena->getPlayers()->getActivePlayers();
	if(count($alive) > 1){
		// ...
		return null;
	}

	return new EndingPhase($this->arena, array_shift($alive));
}
```

A [PhasePolicy](../../src/IvanCraft623/Ludus/arena/phase/PhasePolicy.php) covers:

- **Blocks:** breaking, placing and using them.
- **Damage:** PvP, any other damage, and hunger.
- **Items:** dropping, picking up and moving them.

> 💡 Don't teleport players when the match starts if they are already on the map: they lose track of where they are.

## Ending

It celebrates the winner for five seconds and closes the arena:

**[`src/examples/Spleef/phase/EndingPhase.php`](../../examples/spleef/src/examples/Spleef/phase/EndingPhase.php)**

```php
public function start() : void{
	$winner = $this->winner;

	foreach($this->arena->getPlayers() as $player){
		$player->sendTitle(match($winner){
			null => TextFormat::GRAY . "Nobody won",
			$player => TextFormat::GOLD . "You won!",
			default => TextFormat::YELLOW . $winner->getName() . " won!"
		});
	}
	// ...
	$this->arena->notifyMatchEnd($winner === null ? [] : [$winner]);
}

public function tick(int $elapsedTicks) : ?ArenaPhase{
	if($elapsedTicks >= self::DURATION_TICKS){
		$this->arena->close();
		return null;
	}
	// ...
}
```

## Telling other plugins

`notifyMatchStart()` and `notifyMatchEnd()` are optional. They tell [other plugins](../advanced/other-plugins.md). Between them, `$this->arena->getMatchDurationSeconds()` counts how long the match lasts.

## Changing the phase from outside

`tick()` is the usual way, also to go back to an earlier phase in a game with [rounds](../features/ways-to-play.md#rounds). From a command or an event, call `setPhase()` of the arena, for example `$this->arena->setPhase(new EndingPhase($this->arena, null))`.

---

[⬅️ The arena](2-arena.md) · [📚 All pages](../README.md) · [Events ➡️](4-events.md)
