<?php

declare(strict_types=1);

namespace examples\Maze;

use IvanCraft623\Ludus\world\SpawnPoint;
use pocketmine\math\Vector3;
use pocketmine\utils\Random;
use function abs;
use function array_pop;
use function count;
use function intdiv;

/**
 * Where the walls, the start and the exit of a maze are. The same seed always gives the same maze, so the generator and
 * the arena agree without telling each other anything.
 */
final class MazeLayout{

	/** A corridor of three blocks and a wall. */
	public const CELL_BLOCKS = 4;
	public const FLOOR_Y = 64;
	public const WALL_HEIGHT = 4;

	private const START_YAW = 315.0;

	private readonly int $cells;

	/** @var array<int, array<int, true>> x => z => there is no wall in this block */
	private array $openings = [];

	public function __construct(int $seed, MazeSize $size){
		$this->cells = $size->getCells();
		$this->carve(new Random($seed));
	}

	public function contains(int $x, int $z) : bool{
		$last = $this->cells * self::CELL_BLOCKS;

		return $x >= 0 && $z >= 0 && $x <= $last && $z <= $last;
	}

	public function isWall(int $x, int $z) : bool{
		return ($x % self::CELL_BLOCKS === 0 || $z % self::CELL_BLOCKS === 0) && !isset($this->openings[$x][$z]);
	}

	public function isExit(Vector3 $position) : bool{
		$exit = $this->getCellCenter($this->cells - 1);

		return abs($position->getFloorX() - $exit) <= 1 && abs($position->getFloorZ() - $exit) <= 1;
	}

	public function getStart() : SpawnPoint{
		$start = $this->getCellCenter(0) + 0.5;

		return new SpawnPoint($start, self::FLOOR_Y + 1.0, $start, self::START_YAW);
	}

	private function getCellCenter(int $cell) : int{
		return $cell * self::CELL_BLOCKS + intdiv(self::CELL_BLOCKS, 2);
	}

	/**
	 * Walks to a random cell nobody has visited, opening the wall in between, and goes back when there is none left.
	 * That way, every cell can be reached.
	 */
	private function carve(Random $random) : void{
		$visited = [0 => [0 => true]];
		$path = [[0, 0]];

		while(count($path) !== 0){
			[$x, $z] = $path[count($path) - 1];
			$neighbors = [];
			foreach([[1, 0], [-1, 0], [0, 1], [0, -1]] as [$offsetX, $offsetZ]){
				$nextX = $x + $offsetX;
				$nextZ = $z + $offsetZ;
				if($nextX >= 0 && $nextZ >= 0 && $nextX < $this->cells && $nextZ < $this->cells && !isset($visited[$nextX][$nextZ])){
					$neighbors[] = [$offsetX, $offsetZ];
				}
			}

			if(count($neighbors) === 0){
				array_pop($path);
				continue;
			}

			[$offsetX, $offsetZ] = $neighbors[$random->nextBoundedInt(count($neighbors))];
			$this->openWall($x, $z, $offsetX, $offsetZ);
			$visited[$x + $offsetX][$z + $offsetZ] = true;
			$path[] = [$x + $offsetX, $z + $offsetZ];
		}
	}

	private function openWall(int $x, int $z, int $offsetX, int $offsetZ) : void{
		$wallX = $this->getCellCenter($x) + $offsetX * 2;
		$wallZ = $this->getCellCenter($z) + $offsetZ * 2;

		for($i = -1; $i <= 1; $i++){
			$this->openings[$wallX + $i * abs($offsetZ)][$wallZ + $i * abs($offsetX)] = true;
		}
	}
}
