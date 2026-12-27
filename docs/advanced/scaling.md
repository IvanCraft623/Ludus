# Scaling

Move to the next stage only when you need it. Your game stays the same: what changes is who chooses the match, the [Matchmaker](../../src/IvanCraft623/Ludus/join/Matchmaker.php).

| Stage | Good when | What you add |
|---|---|---|
| 1. [One server for everything](#1-one-server-for-everything) | You are starting, or have a few games | Nothing |
| 2. [One server per minigame](#2-one-server-per-minigame) | One game slows down the others | Joining on arrival, and transfers |
| 3. [Several servers per minigame](#3-several-servers-per-minigame) | One server can't hold all the matches | A service that chooses the server |
| 4. [Servers on demand](#4-servers-on-demand) | The number of players changes a lot during the day | A clean way to shut down |

## 1. One server for everything

The lobby and every minigame share a server. [LocalMatchmaker](../../src/IvanCraft623/Ludus/join/LocalMatchmaker.php) chooses the match.

Each plugin needs its own ID in `ArenaWorldManager`. Raise your `MAX_ARENAS` little by little, while the server stays at 20 TPS.

## 2. One server per minigame

The lobby has its own server, and so does each minigame. The simplest way is to give each one a small lobby in its default world, with its signs and NPCs: players can choose their [options](../features/options.md) there, and you don't change any code.

Or take whoever connects to a match right away. At the end of `onEnable()` of `Spleef.php`:

```php
use IvanCraft623\Ludus\join\JoinListener;

(new JoinListener($this, $this->joinService, findMatch: true))->enable();
```

Going back to the lobby now means changing servers. At the end of `onLoad()` of `Spleef.php`, with the address of your lobby:

```php
use pocketmine\player\Player;

$this->lobby->setHandler(static function(Player $player) : void{
	$player->transfer("lobby.example.com", 19132);
});
```

If your network has a proxy, ask it to move them here instead of calling `transfer()`: it's faster, and nobody is left without a server if it fails.

To let the lobby ask for a map, a mode or a whole party, do what the next stage says with [the example service](../../examples/network/README.md) and a single server.

Leaderboards in the lobby keep working if both servers use the same database.

## 3. Several servers per minigame

All of them run the same plugin with the same maps, and [a service of yours](matchmaking-service.md) chooses the server for each group. [Several servers](several-servers.md) explains it step by step.

## 4. Servers on demand

Servers are created and removed as players come and go, for example with Docker or Kubernetes. Nothing important can live on them:

- Put the plugin, the configuration and the map `.zip` files in the image.
- Keep statistics and leaderboards in a shared database.

Before removing a server, let its matches finish. Add this to `Spleef.php`:

```php
use IvanCraft623\Ludus\join\LocalMatchmaker;
use pocketmine\scheduler\ClosureTask;
use pocketmine\Server;
use function count;

private function drain(LocalMatchmaker $matchmaker) : void{
	$matchmaker->setAcceptingJoins(false);

	$this->getScheduler()->scheduleRepeatingTask(new ClosureTask(function() : void{
		if(count($this->arenas->getArenas()) === 0){
			$this->getServer()->shutdown();
		}
	}), Server::TARGET_TICKS_PER_SECOND);
}
```

Call it with `$this->network->getLocalMatchmaker()`, from [the previous stage](several-servers.md#connect-the-game). Nobody else gets in, and whoever wants to play again goes to another server.

Do it **before** the platform stops the server, and give it more time than your longest match takes.

[Endless games](../../examples/ffa/README.md) only close when everyone leaves, so close them yourself with `close()`.

---

[📚 All pages](../README.md) · Next: [Several servers](several-servers.md)
