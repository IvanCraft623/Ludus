<?php

declare(strict_types=1);

namespace examples\Ffa;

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
			JoinResult::JOINED => "Welcome to the FFA!",
			JoinResult::ALREADY_IN_ARENA => "You are already in a game.",
			StandardRefusal::COOLDOWN => "Wait a moment before joining again.",
			default => "You cannot join right now."
		};

		$player->sendMessage($message);
	}
}
