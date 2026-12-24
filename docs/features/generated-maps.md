# Generated maps

A different map every match, made by code: mazes, dungeons, islands... Ludus uses PocketMine-MP's own generators. The code here is from [Maze](../../examples/maze/README.md), a complete example.

## Decide where things go

The generator and the arena have to agree on where things are. Put that in a class that gets everything from a **seed**: the same seed always gives the same map.

**[`MazeLayout.php`](../../examples/maze/src/examples/Maze/MazeLayout.php)**

```php
public function __construct(int $seed, MazeSize $size){
	$this->cells = $size->getCells();
	$this->carve(new Random($seed));
}

// ...
public function isWall(int $x, int $z) : bool{
	return ($x % self::CELL_BLOCKS === 0 || $z % self::CELL_BLOCKS === 0) && !isset($this->openings[$x][$z]);
}
```

Use PocketMine-MP's `Random` with that seed for everything. `mt_rand()` would give another map each time.

## Build it

**[`MazeGenerator.php`](../../examples/maze/src/examples/Maze/MazeGenerator.php)**

```php
final class MazeGenerator extends Generator{

	private readonly MazeLayout $layout;

	public function __construct(int $seed, string $preset){
		parent::__construct($seed, $preset);
		$this->layout = new MazeLayout($seed, MazeSize::from($preset));
	}

	public function generateChunk(ChunkManager $world, int $chunkX, int $chunkZ) : void{
		$chunk = $world->getChunk($chunkX, $chunkZ) ?? throw new AssumptionFailedError("PocketMine-MP creates it first");
		$floor = VanillaBlocks::STONE_BRICKS()->getStateId();
		$exit = VanillaBlocks::GOLD()->getStateId();
		$wall = VanillaBlocks::MOSSY_STONE_BRICKS()->getStateId();

		for($localX = 0; $localX < Chunk::EDGE_LENGTH; $localX++){
			for($localZ = 0; $localZ < Chunk::EDGE_LENGTH; $localZ++){
				$x = $chunkX * Chunk::EDGE_LENGTH + $localX;
				$z = $chunkZ * Chunk::EDGE_LENGTH + $localZ;
				if(!$this->layout->contains($x, $z)){
					continue;
				}

				$chunk->setBlockStateId($localX, MazeLayout::FLOOR_Y, $localZ, $this->layout->isExit(new Vector3($x, 0, $z)) ? $exit : $floor);
				if($this->layout->isWall($x, $z)){
					for($y = 1; $y <= MazeLayout::WALL_HEIGHT; $y++){
						$chunk->setBlockStateId($localX, MazeLayout::FLOOR_Y + $y, $localZ, $wall);
					}
				}
			}
		}
	}
```

`generateChunk()` places the blocks of one chunk, of 16 by 16. Put your own rules where this one asks the layout what goes in each place.

It runs in another thread, so it can't use your plugin. It only knows its seed and `$preset`, a text of yours: here, the size.

## Create the world

Register the generator in `onLoad()`:

**[`Maze.php`](../../examples/maze/src/examples/Maze/Maze.php)**

```php
GeneratorManager::getInstance()->addGenerator(
	MazeGenerator::class,
	self::PREFIX,
	static fn(string $options) => MazeSize::tryFrom($options) === null ? new InvalidGeneratorOptionsException("Unknown size '$options'") : null
);
```

Then your factory calls `generateWorld()` instead of `createWorld()`. Each `WorldCreationOptions` comes with a random seed:

**[`MazeArenaFactory.php`](../../examples/maze/src/examples/Maze/MazeArenaFactory.php)**

```php
$options = WorldCreationOptions::create()
	->setGeneratorClass(MazeGenerator::class)
	->setGeneratorOptions($size->value)
	->setSpawnPosition($size->getCenter());
$world = $this->plugin->getArenaWorldManager()->generateWorld($arenaId, $options, $size->getRadiusChunks());
```

The last argument is **how many chunks to generate** around the spawn position. Beyond them there is only empty space.

The arena reads the seed from its world:

**[`MazeArena.php`](../../examples/maze/src/examples/Maze/MazeArena.php)**

```php
$this->layout = new MazeLayout($world->getSeed(), $size);
```

## Wait for the chunks

Chunks around players generate by themselves. If you place something yourself, wait for its chunk. For example, in `SpleefArena.php`:

```php
use pocketmine\block\VanillaBlocks;
use pocketmine\math\Vector3;
use pocketmine\world\format\Chunk;

public function placeChest(Vector3 $position) : void{
	$this->world->requestChunkPopulation($position->getFloorX() >> Chunk::COORD_BIT_SIZE, $position->getFloorZ() >> Chunk::COORD_BIT_SIZE, null)->onCompletion(
		fn() => $this->world->setBlock($position, VanillaBlocks::CHEST()),
		fn() => null // the match ended before
	);
}
```

## What can be changed

- **Let players choose:** the size is an [option](options.md), so `/maze large` asks for one, and they could also vote for it.
- **The same map for everyone:** call `setSeed()` with a number of your own, such as the date for a maze of the day.

## Common mistakes

- **Players appear inside a wall:** the arena and the generator use different seeds or options.
- **The map is cut:** the radius is too small. It counts chunks of 16 blocks from the spawn position, which is 256, 256 unless you change it.

---

[📚 All pages](../README.md) · Related: [Several maps](maps.md), [Options](options.md)
