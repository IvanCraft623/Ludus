<?php

declare(strict_types=1);

namespace examples\Practice;

use IvanCraft623\Ludus\join\JoinRefusal;
use IvanCraft623\Ludus\join\JoinResult;
use IvanCraft623\Ludus\join\StandardRefusal;
use pocketmine\player\Player;

/**
 * Tells players how it went when they try to join.
 */
final class JoinMessenger{

	public function sendResult(Player $player, JoinResult|JoinRefusal $result) : void{
		$message = match($result){
			JoinResult::JOINED => "Get ready!",
			JoinResult::ALREADY_IN_ARENA => "You are already in a game.",
			StandardRefusal::COOLDOWN => "Wait a moment before starting another fight.",
			StandardRefusal::ARENA_FULL => "Every arena is busy right now.",
			StandardRefusal::PARTY_TOO_LARGE => "Practice is for one player. Leave your party first.",
			default => "You cannot practice right now."
		};

		$player->sendMessage($message);
	}
}
