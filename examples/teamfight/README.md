# Team Fight

`/teamfight join` and `/teamfight leave`. Red and Blue get wool to build with, and the first team to win two rounds wins the match.

- **Respawning:** whoever dies waits three seconds with `setRespawning()`. They still count as playing, so their team isn't out, but nobody sees or hits them.
- **Out until the next round:** whoever can't respawn becomes a spectator, but stays on their team. [prepareRound()](src/examples/TeamFight/TeamFightArena.php) brings everyone back.
- **Coming back after a disconnect:** [RoundPhase](src/examples/TeamFight/phase/RoundPhase.php) keeps their place with `holdForReturn()`, and their team waits for them. A [JoinListener](../../src/IvanCraft623/Ludus/join/JoinListener.php) takes them back when they connect.
- **Two handlers:** [TeamFightEventHandler](src/examples/TeamFight/event/TeamFightEventHandler.php) belongs to the arena, because the map is protected in every phase. [FightEventHandler](src/examples/TeamFight/event/FightEventHandler.php) belongs to the fight, the only phase where someone can be out.
- **Rules:** friendly fire, rounds, respawns and sword are a [RuleSet](../../docs/features/rules-and-config.md#rules-a-host-can-change) read from [config.yml](resources/config.yml).

## Rounds

Each round is three phases: preparation, fight and result. Every phase returns the next one, and [RoundEndPhase](src/examples/TeamFight/phase/RoundEndPhase.php) decides whether there is another round:

```php
$winner = $this->arena->findWinner();

return $winner === null ? new PreparationPhase($this->arena) : new EndingPhase($this->arena, $winner);
```

What lasts the whole match, such as the scores, is in [TeamFightArena](src/examples/TeamFight/TeamFightArena.php). What belongs to one round starts again in `prepareRound()`.

---

[🎮 All examples](../README.md) · [📚 Documentation](../../docs/README.md)
