<?php

declare(strict_types=1);

namespace examples\Ffa;

use function ceil;
use function max;
use function microtime;

/**
 * One life of a player: it is replaced by a new one every time they die.
 */
final class Fighter{

	private int $streak = 0;

	public function __construct(
		private float $protectedUntil
	){
	}

	public function addKill() : int{
		return ++$this->streak;
	}

	public function getStreak() : int{
		return $this->streak;
	}

	public function isProtected() : bool{
		return microtime(true) < $this->protectedUntil;
	}

	public function getProtectionSeconds() : int{
		return (int) ceil(max(0.0, $this->protectedUntil - microtime(true)));
	}

	public function endProtection() : void{
		$this->protectedUntil = 0.0;
	}
}
