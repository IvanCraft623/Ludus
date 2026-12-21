<?php

declare(strict_types=1);

namespace examples\SpleefFull;

use Closure;
use IvanCraft623\Ludus\arena\Arena;
use IvanCraft623\Ludus\leaderboard\entity\LeaderboardEntity;
use IvanCraft623\Ludus\leaderboard\LeaderboardEntry;
use IvanCraft623\Ludus\leaderboard\LeaderboardSettings;
use pocketmine\player\Player;
use pocketmine\utils\Config;
use Ramsey\Uuid\Uuid;
use function array_slice;
use function is_array;
use function is_int;
use function is_string;
use function usort;

/**
 * Counts who wins each match, and shows who has won the most.
 */
final class WinsLeaderboard{

	private const MAX_ENTRIES = 10;
	private const KEY_NAME = "name";
	private const KEY_WINS = "wins";

	/**
	 * @param Config $wins UUID => name and wins. A file is enough for one server: with more, use a database
	 */
	public function __construct(private readonly Config $wins){
	}

	public function createSettings() : LeaderboardSettings{
		return new LeaderboardSettings(
			fetchEntries: $this->fetchEntries(...),
			formatText: $this->formatText(...),
			formatTopPlayerTag: $this->formatTopPlayer(...),
			onUse: $this->removeIfStaff(...)
		);
	}

	/**
	 * @param list<Player> $winners
	 */
	public function addWins(Arena $arena, array $winners) : void{
		foreach($winners as $winner){
			$playerId = $winner->getUniqueId()->toString();
			$score = $this->readEntry($playerId, $this->wins->get($playerId))->score ?? 0;
			$this->wins->set($playerId, [self::KEY_NAME => $winner->getName(), self::KEY_WINS => $score + 1]);
		}
		$this->wins->save();
	}

	private function readEntry(string $playerId, mixed $data) : ?LeaderboardEntry{
		if(!is_array($data)){
			return null;
		}

		$name = $data[self::KEY_NAME] ?? null;
		$score = $data[self::KEY_WINS] ?? null;

		return is_string($name) && is_int($score) ? new LeaderboardEntry(Uuid::fromString($playerId), $name, $score) : null;
	}

	/**
	 * @param Closure(list<LeaderboardEntry>) : void $onSuccess
	 * @param Closure() : void                       $onFailure
	 */
	private function fetchEntries(Closure $onSuccess, Closure $onFailure) : void{
		$entries = [];
		foreach($this->wins->getAll() as $playerId => $data){
			$entry = $this->readEntry((string) $playerId, $data);
			if($entry !== null){
				$entries[] = $entry;
			}
		}
		usort($entries, static fn(LeaderboardEntry $a, LeaderboardEntry $b) : int => $b->score <=> $a->score);

		$onSuccess(array_slice($entries, 0, self::MAX_ENTRIES));
	}

	/**
	 * @param list<LeaderboardEntry> $entries
	 */
	private function formatText(?Player $viewer, array $entries) : string{
		$text = "Most wins";

		foreach($entries as $index => $entry){
			$text .= "\n" . ($index + 1) . ". " . $entry->name . " - " . $entry->score;
		}

		return $text;
	}

	private function formatTopPlayer(?Player $viewer, int $rank, ?LeaderboardEntry $entry) : string{
		return "#$rank " . ($entry->name ?? "Nobody yet");
	}

	private function removeIfStaff(Player $player, LeaderboardEntity $entity) : void{
		if($player->isSneaking() && $player->hasPermission(Spleef::PERMISSION_MANAGE)){
			$entity->flagForDespawn();
		}
	}
}
