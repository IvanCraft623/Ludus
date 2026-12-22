<?php

declare(strict_types=1);

namespace examples\Network;

use IvanCraft623\Ludus\join\network\ArenaStatus;
use IvanCraft623\Ludus\join\network\GameDirectory;
use IvanCraft623\Ludus\join\network\message\MatchSearch;
use IvanCraft623\Ludus\join\StandardRefusal;
use function array_column;
use function count;
use function usort;

/**
 * Chooses the matches for each group. This is what you will want to change first.
 */
final class MatchFinder{

	public function __construct(private readonly GameDirectory $directory){
	}

	/**
	 * @return list<Candidate> where a group can go, the best first
	 */
	public function findCandidates(MatchSearch $search) : array{
		$returning = [];
		$ranked = [];
		$new = [];

		foreach($this->directory->getServers($search->gameId) as $server){
			foreach($server->status->arenas as $arena){
				if(
					$search->code === null && !$search->private &&
					$arena->areReturning($search->playerIds) && $search->preferences->isMetBy($arena->properties)
				){
					$returning[] = new Candidate($server->status->server, $arena->arenaId); // they disconnected from it
				}elseif(
					!$search->private && $arena->joinable && self::canEnter($search, $arena) &&
					$arena->remainingSlots >= count($search->playerIds) && $search->preferences->isMetBy($arena->properties)
				){
					$rank = [$search->preferences->countPreferredMet($arena->properties), $arena->playerCount];
					$ranked[] = ["rank" => $rank, "candidate" => new Candidate($server->status->server, $arena->arenaId)];
				}
			}
			if($search->code === null && $server->canCreateArena($search->preferences, count($search->playerIds))){
				$new[] = ["matches" => count($server->status->arenas), "candidate" => new Candidate($server->status->server, null)];
			}
		}

		usort($ranked, static fn(array $a, array $b) : int => $b["rank"] <=> $a["rank"]);
		usort($new, static fn(array $a, array $b) : int => $a["matches"] <=> $b["matches"]);

		return [...$returning, ...array_column($ranked, "candidate"), ...array_column($new, "candidate")];
	}

	/**
	 * Returns why there is no match for a group.
	 */
	public function findRefusal(MatchSearch $search) : StandardRefusal{
		if($search->code !== null){
			return StandardRefusal::CODE_NOT_FOUND;
		}

		$servers = $this->directory->getServers($search->gameId);
		if(count($servers) === 0){
			return StandardRefusal::NO_ARENA_AVAILABLE;
		}
		foreach($servers as $server){
			if($server->announcement === null || $server->announcement->maxGroupSize >= count($search->playerIds)){
				return StandardRefusal::ARENA_FULL;
			}
		}

		return StandardRefusal::PARTY_TOO_LARGE;
	}

	private static function canEnter(MatchSearch $search, ArenaStatus $arena) : bool{
		return $search->code === null ? !$arena->private : $arena->code === $search->code;
	}
}
