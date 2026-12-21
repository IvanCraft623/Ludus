# Examples

Six complete plugins to play and to copy from. Each one brings its own map.

| Example | What it is | Try it |
|---|---|---|
| [spleef](spleef) | Rounds for 2 to 4 players. The [guide](../docs/README.md) explains it step by step | `/spleef join`, with at least two players |
| [spleef-full](spleef-full) | That Spleef with most of the feature pages: maps, modes, private games, signs, NPCs... [What it has](spleef-full/README.md) | `/spleef join speed` |
| [ffa](ffa) | An endless fight anyone can enter. [How it works](ffa/README.md) | `/ffa join` |
| [practice](practice) | A fight against a bot. [How it works](practice/README.md) | `/practice sword easy` |
| [teamfight](teamfight) | Two teams, several rounds, and wool to build with. [How it works](teamfight/README.md) | `/teamfight join`, with at least two players |
| [maze](maze) | A race through a maze that is different every time. [How it works](maze/README.md) | `/maze small` |

[network](network/README.md) isn't a plugin: it's a matchmaking service, for when the matches are on [several servers](../docs/advanced/several-servers.md).

## Compare them

| | [Spleef](spleef) | [FFA](ffa) | [Practice](practice) | [Team Fight](teamfight) | [Maze](maze) |
|---|---|---|---|---|---|
| **Map** | One, from a file | One, from a file | One, from a file | One, from a file | Generated, new every match |
| **Slots** | 4 | No limit | 1 | 8 | 8 |
| **Phases** | Waiting, countdown, playing, ending | Open | Countdown, fight, result | Waiting, rounds of three phases, ending | Countdown, race, ending |
| **Closes** | After each match | When everyone leaves | When the player leaves | After each match | After each match |
| **Optional pieces it uses** | Countdown, spectators | Kill credit, kits, config reader | Options, kits, special items | Teams, rules, countdown, spectators, respawning, coming back, placed blocks, kits | Options, countdown, generated maps |

For a finished game with languages, statistics and menus, see [Minerware](https://github.com/LatamPMDevs/Minerware).

## Build one

You need [Composer](https://getcomposer.org) and [pharynx](https://github.com/SOF3/pharynx/releases).

1. Download this repository: **Code → Download ZIP** on GitHub, or `git clone`.
2. Put `pharynx.phar` in this folder, `examples/`.
3. From this folder, build the one you want:

   ```bash
   composer install --no-dev --working-dir=spleef
   php -d phar.readonly=0 pharynx.phar -i spleef -c -p=Spleef.phar
   ```

4. Put `Spleef.phar` in your server's `plugins/` folder and restart it. The map comes inside.

The examples use the copy of Ludus in this repository. To make your own plugin from one, copy it out and change its `composer.json` as in [Getting started](../docs/guide/1-getting-started.md#install).
