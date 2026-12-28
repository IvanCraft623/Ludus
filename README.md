<div align="center">
  <h1>🎮 Ludus 🧩</h1>
  <p><b>A minigame library for PocketMine-MP</b></p>
  <p>Build the fun part of your minigame. The rest is already done.</p>
</div>

<!-- Screenshot or GIF: a match of Minerware or Spleef -->

---

## 📃 What is it?

Ludus (Latin for "game") is a library for [PocketMine-MP](https://github.com/pmmp/PocketMine-MP) plugins. It runs the matches, resets the maps and gets players in and out, so you can spend your time on what makes **your** game different.

Everything else, such as signs, teams or map voting, is optional: **use only what your game needs**.

---

## ✨ What every game gets

- **Many games at once** – each with its own players and world, open only while someone plays.
- **Clear stages** – waiting, countdown, playing, ending, or any others your game has.
- **Protected by default** – nobody breaks blocks, fights or drops items unless that stage allows it.
- **Maps that are always fresh** – every match gets a clean copy.
- **Smart matchmaking** – fills the fullest game first, so matches start sooner.
- **Any language** – every message is yours to write and translate.
- **Room to grow** – start with one server and [move to many](docs/advanced/scaling.md) with the same game.

## 🧩 Add only what you want

- 👥 **Joining** – signs and NPCs with live player counts, parties, private games, and playing again.
- 🗺️ **Maps** – several maps, voting, waiting lobbies, an in-game editor, or a new map every match.
- ⚔️ **Gameplay** – spectators, balanced teams, roles, custom rules, kits and kill credit.
- 🏆 **Competition** – live leaderboards, and NPCs with the skins of your best players.
- 🧰 **Recipes** – [scoreboards, chests with loot](docs/features/recipes.md), [lives, rounds, time limits](docs/features/ways-to-play.md) and more.
- 🔌 **Other plugins** – statistics or rewards can follow your matches.

---

## 🎮 Made with Ludus

**[Minerware](https://github.com/LatamPMDevs/Minerware)** – a finished minigame, open source: quick microgames one after the other, a boss round and a podium.

---

## 📚 Documentation

The guide builds a complete Spleef game, step by step:

**[👉 Start the guide](docs/guide/1-getting-started.md)** or browse [all the pages](docs/README.md).

Prefer to start from something that works? See the [example plugins](examples/README.md).

---

## 🔖 Versions

Until 1.0, anything can change. After it, only a new major version can break your game, and that includes adding methods to an interface that you implement. What is marked `@internal` can change at any time.

---

## 📄 License

Licensed under the [GNU Lesser General Public License v3.0](LICENSE) (LGPLv3).
