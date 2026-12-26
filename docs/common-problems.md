# Common problems

| What happens | What to check |
|---|---|
| The server says **"Main class not found"** | Your `composer.json` needs [autoload](guide/1-getting-started.md#install), or pharynx leaves your code out. |
| **Phases never advance**, or players can break everything | Call `enable()` on an [ArenaListener](guide/5-putting-it-together.md#the-plugin) in `onEnable()`. |
| **My event handler never runs** | Its method must be public, and its only parameter the event, with its type. The phase's policy may also be [cancelling it](guide/4-events.md#what-the-policy-cancels). |
| **Players take long to be out when they fall** | The void is far below. Build the map [lower](guide/4-events.md#falling-off-the-map). |
| **Players can't break, fight or drop anything** | Phases forbid everything by default. Allow it in the phase's [policy](guide/3-phases.md#playing). |
| **The first player isn't ready** when they join | The first phase's `start()` runs before anyone is inside. Use `onPlayerJoin()`. |
| **Nobody can join** | The phase's `isJoinable()` must return `true`, and `BasePhase` returns `false`. If you use a [waiting lobby](features/waiting-lobbies.md#the-files), its two files must be in place. |
| **Nobody can spectate** | Write `spawnSpectator()` in your arena. |
| **Players leave the match by themselves** | They teleported to a world that isn't part of it. If your match uses more than one, add them to `isArenaWorld()`, as with a [waiting lobby](features/waiting-lobbies.md). |
| **Someone who disconnected can't come back** | A match that has started lets nobody in. See [Recipes](features/recipes.md#coming-back-after-a-disconnect). |
| **Chests don't open**, or players can't take anything | The phase needs `allowBlockInteract` and `allowInventoryEdit`. See [Recipes](features/recipes.md#chests-with-loot). |
| **My new map doesn't appear** | `saveResource()` doesn't replace files. Delete the old `.zip` from `plugin_data/<Plugin>/maps` and restart. |
| **My mob or NPC disappears** in the middle of the match | Nobody was near and its chunk unloaded. See [Mobs and other entities](features/entities.md). |
| **"Cannot set a block in un-generated terrain"** | The chunk isn't ready yet. See [Generated maps](features/generated-maps.md#wait-for-the-chunks). |
| **"Generator class ... is not registered"** | Register it in `onLoad()`. See [Generated maps](features/generated-maps.md#create-the-world). |
| **"Cannot use non-existing permission"** | Every permission your commands and signs use must be in [plugin.yml](guide/5-putting-it-together.md#the-plugin), such as [the one for staff](features/signs.md#the-permission-for-staff). |
| **The server crashes when I place an NPC** or a leaderboard | Register it in `onLoad()`. See [NPCs](features/npcs.md#common-mistakes) and [Leaderboards](features/leaderboards.md#common-mistakes). |
| **Players change servers but don't enter their match** | Register a `JoinListener` on every server. See [Several servers](advanced/several-servers.md#let-them-in). |
| **Searches between servers end with `SEARCH_TIMED_OUT`** | The service didn't answer. Check that it is running, and that you pass what the channel receives to `NetworkConnection::receive()`. |
| **Another plugin can't use my arena** | Each plugin has its own copy of Ludus. See [Working with other plugins](advanced/other-plugins.md). |

---

[📚 All pages](README.md)
