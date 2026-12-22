<?php

declare(strict_types=1);

namespace examples\Network;

use function array_filter;
use function array_keys;
use function array_values;
use function count;
use function microtime;

/**
 * Lets each account do something only a few times in a while.
 */
final class RateLimiter{

	/** @var array<string, list<float>> account => when it did it */
	private array $uses = [];

	public function __construct(
		private readonly int $maxUses,
		private readonly float $seconds
	){
	}

	/**
	 * Returns whether they can do it now.
	 */
	public function use(string $account) : bool{
		$recent = $this->findRecentUses($account);
		if(count($recent) >= $this->maxUses){
			return false;
		}

		$this->uses[$account] = [...$recent, microtime(true)];

		return true;
	}

	/**
	 * Without this, the list would only grow.
	 */
	public function forgetOldUses() : void{
		foreach(array_keys($this->uses) as $account){
			if(count($this->findRecentUses($account)) === 0){
				unset($this->uses[$account]);
			}
		}
	}

	/**
	 * @return list<float>
	 */
	private function findRecentUses(string $account) : array{
		$start = microtime(true) - $this->seconds;

		return array_values(array_filter($this->uses[$account] ?? [], static fn(float $time) : bool => $time > $start));
	}
}
