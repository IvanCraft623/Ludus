<?php

declare(strict_types=1);

namespace examples\TeamFight;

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
			JoinResult::JOINED => "You joined Team Fight!",
			JoinResult::ALREADY_IN_ARENA => "You are already in a game.",
			StandardRefusal::COOLDOWN => "Wait " . ceil($remainingCooldownSeconds) . " seconds before joining again.",
			StandardRefusal::ARENA_FULL => "Every game is full right now.",
			default => "You cannot join right now."
		};

		$player->sendMessage($message);
	}
}
