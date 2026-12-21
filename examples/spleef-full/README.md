# Spleef with more features

The Spleef of the [guide](../../docs/README.md) after following most of the feature pages.

| | Try it | Page |
|---|---|---|
| **Two maps**, Snow and Layers | `/spleef join layers` | [Several maps](../../docs/features/maps.md) |
| **Voting for the map** | `/spleef vote layers` while you wait | [Map voting](../../docs/features/map-voting.md) |
| **Modes**, classic and speed | `/spleef join speed` | [Options](../../docs/features/options.md) |
| **Playing again** | `/spleef again` | [Playing again](../../docs/features/play-again-and-parties.md) |
| **Private games** | `/spleef create`, `/spleef code <code>` | [Private games](../../docs/features/private-games.md) |
| **Spectating** | `/spleef watch <player>` | [Spectating](../../docs/features/private-games.md#spectating) |
| **A waiting lobby** | Join any match | [Waiting lobbies](../../docs/features/waiting-lobbies.md) |
| **Signs** | `[spleef]` on the first line | [Signs](../../docs/features/signs.md) |
| **NPCs** | `/spleefnpc [mode or map]` | [NPCs](../../docs/features/npcs.md) |
| **Leaderboards** | `/spleefboard text`, `/spleefboard podium 1` | [Leaderboards](../../docs/features/leaderboards.md) |
| **A map editor** | `/spleefeditor open <world>` | [Map editor](../../docs/features/map-editor.md) |

Signs, NPCs, leaderboards and the editor are for staff. To remove an NPC or a leaderboard, tap it while sneaking.

## Where to look

- [SpleefArenaFactory](src/examples/SpleefFull/SpleefArenaFactory.php): how a match gets its map, its mode, its code and its waiting lobby.
- [SpleefJoinFactory](src/examples/SpleefFull/SpleefJoinFactory.php): one function that understands both modes and maps, for the command, the signs and the NPCs.

Build it [like the others](../README.md#build-one). It has the same commands as the Spleef of the guide, so install only one of them.
