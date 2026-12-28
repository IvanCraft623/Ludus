# 📚 Ludus documentation

**New here?** Follow the guide. It builds Spleef, a complete minigame, from an empty folder.

1. [Getting started](guide/1-getting-started.md)
2. [The arena](guide/2-arena.md): one match, with its players and its world
3. [Phases](guide/3-phases.md): waiting, playing and ending
4. [Events](guide/4-events.md): what happens when players do something
5. [Putting it together](guide/5-putting-it-together.md): the plugin your players can join

**Everything else is optional:** open only the pages your game needs, in any order. They all continue from that Spleef, and [Spleef with more features](../examples/spleef-full/README.md) has most of them.

About the code in these pages:

- **In a diff**, add the lines with `+` and delete the ones with `-`. `// ...` means there is more code in between.
- **If the name of a file is a link**, you are seeing only a part. Open it to copy the complete file, and change its `namespace` to yours.
- **If your file already has a function or a `case` with the same name**, replace it.

## I want to...

| | Page |
|---|---|
| **Choose how players join**, or tell them how it went | [Joining](features/joining.md) |
| Let friends join together, or everyone play again | [Playing again and parties](features/play-again-and-parties.md) |
| Let them join with a tap | [Signs](features/signs.md) and [NPCs](features/npcs.md) |
| Let them choose a mode or a kit | [Options](features/options.md) |
| Have private games, or let people watch | [Private games and spectating](features/private-games.md) |
| **Have several maps**, or vote for one | [Several maps](features/maps.md) and [Map voting](features/map-voting.md) |
| Have a new map every match, such as a maze or a dungeon | [Generated maps](features/generated-maps.md) |
| Give players a place to wait | [Waiting lobbies](features/waiting-lobbies.md) |
| Set up maps inside the game | [Map editor](features/map-editor.md) |
| **Make teams**, or give each player a role | [Teams and roles](features/teams-and-roles.md) |
| Let teams fight without an end | [Endless teams](features/endless-teams.md) |
| Add mobs, coins or other entities | [Mobs and other entities](features/entities.md) |
| Know who gets a kill, protect the map or give kits | [Combat, blocks and kits](features/combat-and-blocks.md) |
| Have lives, rounds, a time limit, a border or a tournament | [Ways to play](features/ways-to-play.md) |
| Make players wait in line, and the winner stay | [Winner stays](features/winner-stays.md) |
| Have a scoreboard, a chat for each match or chests with loot | [Recipes](features/recipes.md) |
| Give players the items they had before | [Saving items](features/saving-items.md) |
| Let players return after a disconnect | [Recipes](features/recipes.md#coming-back-after-a-disconnect) |
| Know which libraries to use for menus, commands or databases | [Recipes](features/recipes.md#libraries-for-the-rest) |
| Let hosts change the rules, or read a config | [Rules and config](features/rules-and-config.md) |
| **Show the best players** | [Leaderboards](features/leaderboards.md) |
| Fix something that doesn't work | [Common problems](common-problems.md) |

## Going further

| | Page |
|---|---|
| Grow from one server to many | [Scaling](advanced/scaling.md) and [Several servers](advanced/several-servers.md) |
| Join games on other servers from a lobby | [A lobby for all your games](advanced/network-lobby.md) |
| Choose the server where each group plays | [Write your matchmaking service](advanced/matchmaking-service.md) |
| Connect with a statistics or lobby plugin | [Working with other plugins](advanced/other-plugins.md) |
| Check your rules without opening Minecraft | [Testing your game](advanced/testing.md) |
| Make a match that joins or closes in its own way | [Without BaseArena](advanced/custom-arena.md) |

## Is Ludus for my game?

- **Yes, if it has matches** whose world goes away with them: rounds, duels, dungeons, even an endless FFA.
- **No, if players keep the world**, as in Survival or SkyBlock.

If only the progress stays, such as levels earned in a dungeon, save it with the player's data.

## Example plugins

[Complete games](../examples/README.md) to build, play and copy from.
