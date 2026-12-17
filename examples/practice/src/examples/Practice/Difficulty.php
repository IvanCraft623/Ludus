<?php

declare(strict_types=1);

namespace examples\Practice;

use IvanCraft623\Ludus\option\JoinOption;

/**
 * How good the bot is.
 */
enum Difficulty : string implements JoinOption{

	public const TYPE_ID = "difficulty";

	case EASY = "easy";
	case NORMAL = "normal";
	case HARD = "hard";

	public function getTypeId() : string{
		return self::TYPE_ID;
	}

	public function getName() : string{
		return $this->value;
	}

	/**
	 * Blocks the bot moves per tick. A sprinting player moves about 0.28.
	 */
	public function getSpeed() : float{
		return match($this){
			self::EASY => 0.18,
			self::NORMAL => 0.24,
			self::HARD => 0.28
		};
	}

	/**
	 * How close the bot has to be to hit, in blocks.
	 */
	public function getReach() : float{
		return match($this){
			self::EASY => 2.5,
			self::NORMAL => 2.8,
			self::HARD => 3.0
		};
	}

	public function getAttackDelayTicks() : int{
		return match($this){
			self::EASY => 25,
			self::NORMAL => 15,
			self::HARD => 10
		};
	}

	/**
	 * Whether the bot circles its rival instead of only walking straight at them.
	 */
	public function canStrafe() : bool{
		return $this !== self::EASY;
	}
}
