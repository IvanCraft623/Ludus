<?php

declare(strict_types=1);

namespace examples\SpleefFull;

use IvanCraft623\Ludus\option\JoinOption;

enum Mode : string implements JoinOption{

	public const TYPE_ID = "mode";

	case CLASSIC = "classic";
	case SPEED = "speed";

	public function getTypeId() : string{
		return self::TYPE_ID;
	}

	public function getName() : string{
		return $this->value;
	}
}
