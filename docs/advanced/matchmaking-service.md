# Write your matchmaking service

[Several servers](several-servers.md) connects each server to a service that chooses where every group plays. Ludus doesn't include one.

## The messages

| Message | From | What the service does |
|---|---|---|
| `game_announcement` | A game, every 10 seconds | Sends it to the lobbies, for their menus. Keep the last one of each game for the lobbies that connect later |
| `server_status` | A game, every second | Saves it, and sends it to the lobbies that have signs or NPCs. A game that is silent for 5 seconds is down |
| `match_search` | Any server | Chooses a match, holds the places and answers with a `search_result` |
| `search_cancellation` | Any server | Forgets the search |
| `place_request` | The service | Sends it to a game, which answers with a `place_response`. If the `arenaId` of the answer is empty, `refusal` says why |
| `place_release` | The service | Sends it to a game if a group is no longer coming, with the `requestId` of the `place_request` |

Each one is a line of JSON. Someone wants a game of duos, preferably on Snow or Desert:

```json
{
	"version": 1,
	"message": "match_search",
	"searchId": "3f0c8c1e-6a52-4b6b-9f55-0d1c5b1f0a01",
	"gameId": "spleef",
	"playerIds": ["9b2f7f3a-8f0e-4c8e-a1a7-6a0f6a7c2b11"],
	"required": [{"type": "mode", "names": ["Duos"]}],
	"preferred": [{"type": "map", "names": ["Snow", "Desert"]}],
	"code": "",
	"private": false
}
```

What is empty can be left out, and the capitals of the options don't matter. The classes in [message](../../src/IvanCraft623/Ludus/join/network/message) say what each field is.

You can write the service in any language. In PHP, use the same classes as the servers: a [NetworkConnection](../../src/IvanCraft623/Ludus/join/network/NetworkConnection.php) for each server that connects, and one [GameDirectory](../../src/IvanCraft623/Ludus/join/network/GameDirectory.php) that listens to all of them and forgets those that are down. The [example](../../examples/network/README.md) is one, ready to run.

To add messages, register a [MessageSerializer](../../src/IvanCraft623/Ludus/join/network/codec/MessageSerializer.php) for each one.

## Choose the match

1. If the whole group is in the `returningPlayerIds` of a match, they disconnected from it: try it first, unless they wrote a code or want a private match.
2. Keep the matches with enough places and the options they require.
3. Try first those with more of the options they prefer, and then the fullest.
4. If none is left, try the servers that can create one, the least busy first.

[MatchFinder](../../examples/network/src/examples/Network/MatchFinder.php) does it.

## Hold the places

Send a `place_request` to the first server of the list. If it refuses, or doesn't answer in a second or two, ask the next one. Its `data` can have anything your game must know about the group: the game reads it with `getHeldPlaces()->getPlace()` of the match.

Answer the search only when the places are held. If no server accepts, say why: `ARENA_FULL`, `CODE_NOT_FOUND` or `PARTY_TOO_LARGE`.

A server with several games has one connection for each, all with the same address. Look for the one of the game.

**Messages can get lost**, so servers repeat a search every 5 seconds with the same `searchId`. Remember each answer while the places are held:

- If the same search arrives again, repeat the answer. A `place_request` can be repeated too, with the same `requestId`.
- If it is cancelled, or the group disconnects before the answer, send a `place_release` to the server that holds their places.

When your service has just started, ignore the searches for a few seconds, until the servers have said how they are.

Servers stop waiting after 10 seconds. If your groups wait in a queue, change it with `setSearchTimeoutSeconds()` of [JoinSettings](../features/joining.md#settings).

## Keep it safe

- **Accept messages only from your servers**, with a private network or a secret key: whoever can hold places can fill your matches with nobody.
- **One search per player.** If someone asks for something else, forget the old search and free its places.
- **Limit searches and new matches by account.** The cooldown of `JoinSettings` isn't enough: it starts again when a player reconnects.
- **Hold places for a short time.** The 15 seconds of Ludus are enough to change servers.
- **Protect the game servers too.** If a proxy checks who each player is, only the proxy should be able to connect to them.

---

[📚 All pages](../README.md) · Previous: [A lobby for all your games](network-lobby.md)
