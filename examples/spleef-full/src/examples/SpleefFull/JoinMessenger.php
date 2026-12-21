<?php

declare(strict_types=1);

namespace examples\SpleefFull;

use IvanCraft623\Ludus\join\JoinRefusal;
use IvanCraft623\Ludus\join\JoinResult;
use IvanCraft623\Ludus\join\StandardRefusal;
use pocketmine\player\Player;
use function ceil;

/**
 * Tells players how it went when they try to join.
 */
final class JoinMessenger{

	public function sendResult(Player $player, JoinResult|JoinRefusal $result, float $remainingCooldownSeconds) : void{
		$message = match($result){
			JoinResult::JOINED => "You joined Spleef!",
			JoinResult::SPECTATING => "You are watching. Leave with /spleef leave.",
			JoinResult::ALREADY_IN_ARENA => "You are already in a game.",
			StandardRefusal::COOLDOWN => "Wait " . (int) ceil($remainingCooldownSeconds) . " seconds before joining again.",
			StandardRefusal::ARENA_FULL => "Every game is full right now.",
			StandardRefusal::SEARCH_TIMED_OUT => "No game was found in time.",
			StandardRefusal::NOT_PARTY_LEADER => "Only the leader of your party can join.",
			StandardRefusal::PARTY_TOO_LARGE => "Your party is too large for this game.",
			StandardRefusal::UNKNOWN_OPTION => "There is no map or mode with that name.",
			StandardRefusal::CODE_NOT_FOUND => "No private game has that code.",
			StandardRefusal::NOT_SPECTATABLE => "You can't watch that game.",
			default => "You cannot join right now."
		};

		$player->sendMessage($message);
	}
}
