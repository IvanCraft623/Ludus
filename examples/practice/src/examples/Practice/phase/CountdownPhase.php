<?php

declare(strict_types=1);

namespace examples\Practice\phase;

use IvanCraft623\Ludus\arena\phase\ArenaPhase;
use pocketmine\player\Player;
use pocketmine\Server;
use pocketmine\utils\TextFormat;
use pocketmine\world\sound\NoteInstrument;
use pocketmine\world\sound\NoteSound;
use function intdiv;

final class CountdownPhase extends PracticePhase{

	private const DURATION_SECONDS = 3;

	public function getName() : string{
		return "countdown";
	}

	public function isJoinable() : bool{
		return true;
	}

	public function start() : void{
		// On a rematch, the player is already inside.
		$player = $this->arena->getPlayer();
		if($player !== null){
			$this->prepare($player);
		}
	}

	public function onPlayerJoin(Player $player) : void{
		$this->prepare($player);
	}

	protected function update(Player $player, int $elapsedTicks) : ?ArenaPhase{
		if($elapsedTicks >= self::DURATION_SECONDS * Server::TARGET_TICKS_PER_SECOND){
			$player->setNoClientPredictions(false);
			return new FightPhase($this->arena);
		}

		if($elapsedTicks % Server::TARGET_TICKS_PER_SECOND === 0){
			$remainingSeconds = self::DURATION_SECONDS - intdiv($elapsedTicks, Server::TARGET_TICKS_PER_SECOND);

			$player->sendTitle(TextFormat::YELLOW . $remainingSeconds, fadeIn: 0, stay: Server::TARGET_TICKS_PER_SECOND, fadeOut: 5);
			$player->broadcastSound(new NoteSound(NoteInstrument::PLING, 12), [$player]);
		}

		return null;
	}

	private function prepare(Player $player) : void{
		$this->arena->prepareFight($player);
		$player->setNoClientPredictions();
	}
}
