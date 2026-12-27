# A lobby for all your games

The lobby doesn't need your games, only a [channel to the service](several-servers.md#how-messages-travel) like theirs. A [GameDirectory](../../src/IvanCraft623/Ludus/join/network/GameDirectory.php) learns from their messages which ones there are, what players can ask for and how many are playing:

**`src/examples/Lobby/LobbyGames.php`**

```php
<?php

declare(strict_types=1);

namespace examples\Lobby;

use IvanCraft623\Ludus\arena\ArenaManager;
use IvanCraft623\Ludus\join\JoinListener;
use IvanCraft623\Ludus\join\JoinRefusal;
use IvanCraft623\Ludus\join\JoinResult;
use IvanCraft623\Ludus\join\StandardRefusal;
use IvanCraft623\Ludus\join\JoinService;
use IvanCraft623\Ludus\join\JoinSettings;
use IvanCraft623\Ludus\join\network\GameDirectory;
use IvanCraft623\Ludus\join\network\NetworkConnection;
use IvanCraft623\Ludus\join\network\NetworkMatchmaker;
use IvanCraft623\Ludus\join\OngoingSearches;
use IvanCraft623\Ludus\lobby\ServerLobby;
use IvanCraft623\Ludus\map\Map;
use IvanCraft623\Ludus\option\JoinPreferences;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;

final class LobbyGames{

	private readonly GameDirectory $directory;
	private readonly OngoingSearches $searches;

	/** @var array<string, JoinService> game ID => service */
	private array $joinServices = [];

	public function __construct(
		private readonly PluginBase $plugin,
		private readonly NetworkConnection $connection,
		private readonly JoinSettings $settings
	){
		$this->directory = new GameDirectory();
		$this->directory->listen($connection);
		$this->directory->enable($plugin->getScheduler());
		$this->searches = new OngoingSearches();
	}

	public function getDirectory() : GameDirectory{
		return $this->directory;
	}

	/**
	 * Takes a player and their party to a game.
	 *
	 * @param ?string $mapName null if any will do
	 */
	public function join(Player $player, string $gameId, ?string $mapName) : JoinResult|JoinRefusal{
		$preferences = new JoinPreferences();
		if($mapName !== null){
			$map = $this->directory->getOptions($gameId)->findOption(Map::TYPE_ID, $mapName);
			if($map === null){
				return StandardRefusal::UNKNOWN_OPTION;
			}
			$preferences = $preferences->withRequired($map);
		}

		return $this->getJoinService($gameId)->join($player, $preferences);
	}

	private function getJoinService(string $gameId) : JoinService{
		return $this->joinServices[$gameId] ??= $this->createJoinService($gameId);
	}

	private function createJoinService(string $gameId) : JoinService{
		$server = $this->plugin->getServer();
		$arenas = new ArenaManager(); // empty, since the matches are on other servers
		$matchmaker = new NetworkMatchmaker($gameId, $this->connection, $arenas);
		$matchmaker->enable($this->plugin->getScheduler());
		$joinService = new JoinService(
			$arenas,
			$matchmaker,
			new ServerLobby($server->getWorldManager()),
			$this->settings,
			$this->plugin->getLogger()
		);
		$joinService->setSearches($this->searches); // the same for every game, so nobody waits for two at once
		(new JoinListener($this->plugin, $joinService))->enable(); // cancels the searches of whoever disconnects

		return $joinService;
	}
}
```

Every map has the type `Map::TYPE_ID`. The others have the one your game returns in `getTypeId()`. For a menu, `getGameIds()` has the games and `getOptions()` the choices of each.

## What is left

Receive the messages of the channel in every tick, as in [the game](several-servers.md#connect-the-game).

For signs and NPCs, put a [NetworkAvailabilityProvider](../../src/IvanCraft623/Ludus/join/network/NetworkAvailabilityProvider.php) of each game in a `ThrottledAvailabilityProvider`.

---

[📚 All pages](../README.md) · Previous: [Several servers](several-servers.md) · Next: [Write your matchmaking service](matchmaking-service.md)
