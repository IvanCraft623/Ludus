# Maze

`/maze [small|large]` starts a race through a maze that nobody has seen before, and `/maze leave` ends it. The first one on the gold floor wins. You can play it on your own.

## A new maze every match

There are no map files. [MazeGenerator](src/examples/Maze/MazeGenerator.php) is a normal PocketMine-MP generator, and [MazeArenaFactory](src/examples/Maze/MazeArenaFactory.php) creates a world with it for each match:

```php
$world = $this->plugin->getArenaWorldManager()->generateWorld($arenaId, $options, $size->getRadiusChunks());
```

[Generated maps](../../docs/features/generated-maps.md) explains it step by step.

## The arena knows the way

[MazeLayout](src/examples/Maze/MazeLayout.php) decides where the walls, the start and the exit are. The generator uses it to build, and the arena to know who has made it:

```php
if($this->arena->getLayout()->isExit($player->getPosition())){
	return new EndingPhase($this->arena, $player);
}
```

[RacePhase](src/examples/Maze/phase/RacePhase.php) looks four times a second, which is much cheaper than listening to every movement.

## Time to generate

[CountdownPhase](src/examples/Maze/phase/CountdownPhase.php) lasts ten seconds. Others can still join, and PocketMine-MP generates the maze meanwhile. When the race starts, everyone goes back to the start.

---

[🎮 All examples](../README.md) · [📚 Documentation](../../docs/README.md)
