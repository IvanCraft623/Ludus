<?php

declare(strict_types=1);

namespace examples\SpleefFull\phase;

use examples\SpleefFull\event\IngameEventHandler;
use examples\SpleefFull\Mode;
use IvanCraft623\Ludus\arena\ArenaEventHandler;
use IvanCraft623\Ludus\arena\phase\ArenaPhase;
use IvanCraft623\Ludus\arena\phase\PhasePolicy;
use pocketmine\entity\effect\EffectInstance;
use pocketmine\entity\effect\VanillaEffects;
use pocketmine\item\VanillaItems;
use pocketmine\player\GameMode;
use pocketmine\Server;
use pocketmine\utils\Limits;
use pocketmine\utils\TextFormat;
use pocketmine\world\sound\NoteInstrument;
use pocketmine\world\sound\NoteSound;
use function array_shift;
use function count;

final class IngamePhase extends SpleefPhase{

	public function getName() : string{
		return "ingame";
	}

	public function getPolicy() : PhasePolicy{
		return new PhasePolicy(allowBlockBreak: true);
	}

	protected function createEventHandler() : ArenaEventHandler{
		return new IngameEventHandler($this->arena);
	}

	public function start() : void{
		foreach($this->arena->getPlayers()->getActivePlayers() as $player){
			$player->setGamemode(GameMode::SURVIVAL);
			$player->getInventory()->setItem(0, VanillaItems::DIAMOND_SHOVEL()->setUnbreakable());
			$player->getInventory()->setHeldItemIndex(0);

			if($this->arena->mode === Mode::SPEED){
				$player->getEffects()->add(new EffectInstance(VanillaEffects::SPEED(), Limits::INT32_MAX, 1, false));
			}
		}

		$this->arena->getPlayers()->broadcastTitle(TextFormat::GREEN . "Dig!");
		$this->arena->getPlayers()->broadcastSound(new NoteSound(NoteInstrument::PLING, 24));
		$this->arena->notifyMatchStart();
	}

	public function tick(int $elapsedTicks) : ?ArenaPhase{
		$alive = $this->arena->getPlayers()->getActivePlayers();
		if(count($alive) > 1){
			if($elapsedTicks % Server::TARGET_TICKS_PER_SECOND === 0){
				$this->arena->getPlayers()->broadcastTip(TextFormat::AQUA . "Players left: " . count($alive));
			}
			return null;
		}

		return new EndingPhase($this->arena, array_shift($alive));
	}
}
