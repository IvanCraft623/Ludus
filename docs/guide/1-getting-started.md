# 1. Getting started

## Before you start

You need PHP 8.2 or newer, [Composer](https://getcomposer.org) and a server with PocketMine-MP 5.34 or newer.

If you have never made a plugin, start here:

- [PHP: classes and objects](https://www.php.net/manual/en/language.oop5.php)
- [How to make PocketMine-MP plugins](https://doc.pmmp.io/en/rtfd/developers/plugin-docs-index.html)
- [ExamplePlugin](https://github.com/pmmp/ExamplePlugin), a small plugin to copy from

## Try one first

Download this repository, [build Practice](../../examples/README.md#build-one), one of the example plugins, and run `/practice sword easy`.

<!-- Screenshot: a fight in Practice -->

## Install

Add the library to your plugin's `composer.json`:

```json
{
    "require": {
        "ivancraft623/ludus": "dev-main"
    },
    "autoload": {
        "psr-4": {
            "examples\\Spleef\\": "src/examples/Spleef/"
        }
    },
    "repositories": [
        {
            "type": "vcs",
            "url": "https://github.com/IvanCraft623/Ludus"
        }
    ]
}
```

In `autoload`, write the namespace and folder of your plugin. Without it, pharynx leaves your own code out.

Then run `composer update`. Ludus goes inside your plugin, not on the server. Build with [pharynx](https://github.com/SOF3/pharynx/releases), which copies the library in under a private name:

```bash
php -d phar.readonly=0 pharynx.phar -i path/to/plugin -c -p=my-plugin.phar
```

## The main ideas

| Piece | What it is |
|---|---|
| **Arena** | One match: its players, its world and its current phase. You write this class. |
| **Phase** | A stage of the match, such as waiting or playing. You write one class for each. |
| **Policy** | What players may do during a phase. Everything is forbidden unless you allow it. |
| **Event handler** | What happens when a player in the match does something. Optional. |
| **Arena manager** | Keeps every running match and knows who is in which. |
| **Template** | A map, ready to be copied for each match. |
| **Join service** and **matchmaker** | The first takes players into a match. The second chooses which one, or asks for a new one. |
| **Arena factory** | Creates a new match when none has room. You write this class. |

```mermaid
flowchart LR
    P[Command, sign<br>or NPC] --> J[Join service]
    J --> M[Matchmaker]
    M -->|a match with room| A[Arena]
    M -->|no match has room| F[Your arena factory]
    F -->|creates| A
    A --> H[Current phase]
    H --> O[Policy and<br>event handler]
```

A match goes through the phases you choose. In Spleef they are these, but an endless FFA has only one:

```mermaid
flowchart LR
    A[Player joins] --> B[Matchmaker finds<br>or creates an arena]
    B --> C[Waiting] --> D[Countdown] --> E[Playing] --> F[Ending]
    F --> G[Players go back,<br>the world is removed]
    D -. too few players .-> C
```

You write an arena, its phases, an arena factory and a way to join, such as a command. The rest is optional: the
[examples](../../examples/README.md#compare-them) show how different games can be.

## What you will build

**Spleef**: up to 4 players break the snow under each other, and the last one standing wins:

```text
plugin.yml
src/examples/Spleef/
├── Spleef.php              the plugin
├── SpleefCommand.php       /spleef join and leave
├── SpleefJoinFactory.php   what takes players into a match
├── JoinMessenger.php       tells them how it went
├── SpleefArena.php         one match
├── SpleefArenaFactory.php  creates the matches
├── event/
│   ├── SpleefEventHandler.php  falling while not playing
│   └── IngameEventHandler.php  breaking snow and losing
└── phase/
    ├── SpleefPhase.php     what the other phases share
    ├── WaitingPhase.php
    ├── IngamePhase.php
    └── EndingPhase.php
```

Create each file as you find it. The game runs at the end of [page 5](5-putting-it-together.md). The finished plugin is in [examples/spleef](../../examples/spleef).

---

[📚 All pages](../README.md) · [The arena ➡️](2-arena.md)
