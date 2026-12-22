<?php

declare(strict_types=1);

namespace examples\Network;

use IvanCraft623\Ludus\join\network\ServerAddress;
use Ramsey\Uuid\UuidInterface;

/**
 * A place where a group could play.
 */
final readonly class Candidate{

	/**
	 * @param ?UuidInterface $arenaId null to create a match there
	 */
	public function __construct(
		public ServerAddress $server,
		public ?UuidInterface $arenaId
	){
	}
}
