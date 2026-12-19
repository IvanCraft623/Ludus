<?php

declare(strict_types=1);

namespace examples\Maze;

use pocketmine\block\VanillaBlocks;
use pocketmine\math\Vector3;
use pocketmine\utils\AssumptionFailedError;
use pocketmine\world\ChunkManager;
use pocketmine\world\format\Chunk;
use pocketmine\world\generator\Generator;

/**
 * Builds a {@see MazeLayout}. PocketMine-MP runs it in another thread, so it only knows its seed and its options.
 */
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

	public function populateChunk(ChunkManager $world, int $chunkX, int $chunkZ) : void{
	}
}
