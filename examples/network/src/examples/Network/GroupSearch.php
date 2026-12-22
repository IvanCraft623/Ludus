<?php

declare(strict_types=1);

namespace examples\Network;

use IvanCraft623\Ludus\join\network\message\MatchSearch;
use IvanCraft623\Ludus\join\network\message\SearchResult;
use IvanCraft623\Ludus\join\network\NetworkConnection;
use Ramsey\Uuid\UuidInterface;

/**
 * What a group asked for, and which server is being asked now.
 */
final class GroupSearch{

	/** The server asked last. It holds the places if the search was answered with a match. */
	public ?ConnectedServer $server = null;
	public ?UuidInterface $requestId = null;

	/** Null until there is an answer. */
	public ?SearchResult $result = null;

	/** Until when to wait for the server or, with an answer, to remember it. */
	public float $deadline = 0.0;

	/**
	 * @param NetworkConnection $origin     where the group is
	 * @param list<Candidate>   $candidates those not asked yet
	 */
	public function __construct(
		public readonly MatchSearch $message,
		public readonly NetworkConnection $origin,
		public array $candidates
	){
	}
}
