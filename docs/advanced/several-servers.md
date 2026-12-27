# Several servers for one minigame

This is the third step of [Scaling](scaling.md): all the servers run the same plugin, and a service of yours chooses the server for each group. This page connects the game. Then come [the lobby](network-lobby.md) and [the service](matchmaking-service.md). This is how a group reaches a match:

```mermaid
sequenceDiagram
    participant A as Server where they are
    participant S as Your service
    participant B as Server with the match
    A->>S: These players want duos on Snow
    S->>B: Hold places for them
    B->>S: Done
    S->>A: Send them to B
    A->>B: Players change servers
    Note over B: Each one enters the match<br>as soon as they connect
```

You only write how the messages travel.

## How messages travel

A [MessageChannel](../../src/IvanCraft623/Ludus/join/network/MessageChannel.php) sends text to the service, with whatever you use. It connects two sides: if several servers share one, for example in Redis, send each message only to whom it is for.

[SocketChannel](../../examples/network/src/examples/Network/SocketChannel.php) is one that you can copy. It has no password, so use it only in a private network:

1. Copy the folder `examples/network/src/examples/Network` to `src/examples/Network` in your plugin.
2. Add it to the `autoload` of your `composer.json`, or pharynx leaves it out:

   ```json
   "examples\\Network\\": "src/examples/Network/"
   ```

## Connect the game

This class puts together three parts:

- [NetworkConnection](../../src/IvanCraft623/Ludus/join/network/NetworkConnection.php) turns messages into text and back.
- [NetworkMatchmaker](../../src/IvanCraft623/Ludus/join/network/NetworkMatchmaker.php) asks the service for matches.
- [NetworkGame](../../src/IvanCraft623/Ludus/join/network/NetworkGame.php) tells the service about the matches of this server, and holds places in them.

**`src/examples/Spleef/SpleefNetwork.php`**

```php
<?php

declare(strict_types=1);

namespace examples\Spleef;

use examples\Network\SocketChannel;
use IvanCraft623\Ludus\join\LocalMatchmaker;
use IvanCraft623\Ludus\join\Matchmaker;
use IvanCraft623\Ludus\join\network\NetworkConnection;
use IvanCraft623\Ludus\join\network\NetworkGame;
use IvanCraft623\Ludus\join\network\NetworkMatchmaker;
use IvanCraft623\Ludus\join\network\ServerAddress;
use IvanCraft623\Ludus\option\JoinOptionList;
use pocketmine\scheduler\ClosureTask;
use pocketmine\scheduler\TaskScheduler;

final class SpleefNetwork{

	private const GAME_ID = "spleef";
	private const MAX_ARENAS = 20;

	private readonly LocalMatchmaker $localMatchmaker;
	private readonly SocketChannel $channel;
	private readonly NetworkConnection $connection;
	private readonly NetworkMatchmaker $matchmaker;
	private readonly NetworkGame $game;

	public function __construct(Spleef $plugin, string $serviceAddress, ServerAddress $server){
		$arenas = $plugin->getArenaManager();

		$this->localMatchmaker = (new LocalMatchmaker($arenas, new SpleefArenaFactory($plugin), $plugin->getLogger()))
			->setMaxArenas(self::MAX_ARENAS);
		$this->channel = new SocketChannel($serviceAddress);
		$this->connection = new NetworkConnection($this->channel, $plugin->getLogger());
		$this->matchmaker = new NetworkMatchmaker(self::GAME_ID, $this->connection, $arenas);
		$this->game = new NetworkGame(
			self::GAME_ID,
			$server,
			$this->connection,
			$arenas,
			$this->localMatchmaker,
			static fn() : JoinOptionList => new JoinOptionList([])
		);
	}

	public function getMatchmaker() : Matchmaker{
		return $this->matchmaker;
	}

	public function getLocalMatchmaker() : LocalMatchmaker{
		return $this->localMatchmaker;
	}

	public function start(TaskScheduler $scheduler) : void{
		$scheduler->scheduleRepeatingTask(new ClosureTask(function() : void{
			foreach($this->channel->poll() as $message){
				$this->connection->receive($message);
			}
		}), 1);
		$this->game->enable($scheduler);
		$this->matchmaker->enable($scheduler);
	}
}
```

If your game has [options](../features/options.md), put them in the list: `new JoinOptionList([...Mode::cases(), ...$maps->getMaps()])`. The lobby and the service learn them from there.

Then use the new matchmaker in `SpleefJoinFactory.php`:

```diff
+use IvanCraft623\Ludus\join\Matchmaker;
-private const MAX_ARENAS = 20;
 // ...
-private readonly LocalMatchmaker $matchmaker;
+private readonly Matchmaker $matchmaker;
 // ...
-$this->matchmaker = (new LocalMatchmaker($plugin->getArenaManager(), new SpleefArenaFactory($plugin), $plugin->getLogger()))
-	->setMaxArenas(self::MAX_ARENAS);
+$this->matchmaker = $plugin->getNetwork()->getMatchmaker();
```

Create the network in `Spleef.php`, before what uses it, with the address of your service and the one players use to enter this server:

```diff
+use IvanCraft623\Ludus\join\network\ServerAddress;
+$this->network = new SpleefNetwork($this, "10.0.0.1:19300", new ServerAddress("spleef1.example.com", $this->getServer()->getPort()));
 $joinFactory = new SpleefJoinFactory($this);
```

And add this to `Spleef.php`:

```php
private SpleefNetwork $network;

public function getNetwork() : SpleefNetwork{
	return $this->network;
}
```

## Let them in

`JoinListener` takes each player to their place when they connect. Add this to `Spleef.php`:

```php
use IvanCraft623\Ludus\join\JoinListener;

private function startNetwork() : void{
	$this->network->start($this->getScheduler());
	(new JoinListener($this, $this->joinService, findMatch: true))->enable();
}
```

At the end of `onEnable()` of `Spleef.php`:

```php
$this->startNetwork();
```

With `findMatch: true`, whoever arrives late or without a place gets another match. If you already have the one of [one server per minigame](scaling.md#2-one-server-per-minigame), it's the same.

Places last 15 seconds, and then they are free again. If players download a resource pack when they arrive, give `NetworkGame` a longer `holdSeconds`. Players need the same UUID on every server.

Players move with `transfer()`. If your network has a proxy, move them through it instead: write your own [JoinDestination](../../src/IvanCraft623/Ludus/join/JoinDestination.php), and give it to `setDestinationFactory()` of the `NetworkMatchmaker`. When it returns `JoinResult::TRANSFERRED`, Ludus takes them out of the match they were in.

## If your game has...

| | What to do |
|---|---|
| **Signs and NPCs** | In the `ThrottledAvailabilityProvider`, use a [NetworkAvailabilityProvider](../../src/IvanCraft623/Ludus/join/network/NetworkAvailabilityProvider.php) instead of the local one. |
| **Private games** | They work with no changes. Show the code when the player enters the match. |
| **Leaderboards** | Use the same database everywhere, also for the skins of the podium. See [Skins of players who are offline](../features/leaderboards.md#skins-of-players-who-are-offline). |

A party can only join together if all of them are on the same server.

---

[📚 All pages](../README.md) · Previous: [Scaling](scaling.md) · Next: [A lobby for all your games](network-lobby.md)
