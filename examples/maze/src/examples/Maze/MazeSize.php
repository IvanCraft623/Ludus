<?php

declare(strict_types=1);

namespace examples\Maze;

use IvanCraft623\Ludus\option\JoinOption;
use pocketmine\math\Vector3;
use function intdiv;

/**
 * How big a maze is. Players choose it, and the generator gets it as its options.
 */
enum MazeSize : string implements JoinOption{

	public const TYPE_ID = "size";

	case SMALL = "small";
	case LARGE = "large";

	public function getTypeId() : string{
		return self::TYPE_ID;
	}

	public function getName() : string{
		return $this->value;
	}

	/**
	 * How many cells each side has.
	 */
	public function getCells() : int{
		return match($this){
			self::SMALL => 8,
			self::LARGE => 20
		};
	}

	public function getCenter() : Vector3{
		$center = intdiv($this->getCells() * MazeLayout::CELL_BLOCKS, 2);

		return new Vector3($center, MazeLayout::FLOOR_Y + 1, $center);
	}

	/**
	 * How many chunks around the center the maze takes.
	 */
	public function getRadiusChunks() : int{
		return intdiv($this->getCells() * MazeLayout::CELL_BLOCKS, 32) + 1;
	}
}
