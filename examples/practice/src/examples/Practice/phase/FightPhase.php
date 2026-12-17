<?php

declare(strict_types=1);

namespace examples\Practice\phase;

use examples\Practice\event\FightEventHandler;
use examples\Practice\PracticeArena;
use IvanCraft623\Ludus\arena\ArenaEventHandler;
use IvanCraft623\Ludus\arena\phase\ArenaPhase;
use IvanCraft623\Ludus\arena\phase\PhasePolicy;
use pocketmine\player\Player;
use pocketmine\Server;
use pocketmine\utils\TextFormat;
use pocketmine\world\sound\NoteInstrument;
use pocketmine\world\sound\NoteSound;
use function ceil;
use function max;

final class FightPhase extends PracticePhase{

	private const STATUS_INTERVAL_TICKS = 5;

	private readonly ArenaEventHandler $eventHandler;
	private int $hitsDealt = 0;
	private int $hitsTaken = 0;
	private int $combo = 0;
	private int $bestCombo = 0;
	private bool $lost = false;

	public function __construct(PracticeArena $arena){
		parent::__construct($arena);
		$this->eventHandler = new FightEventHandler($this);
	}

	public function getName() : string{
		return "fight";
	}

	public function getPolicy() : PhasePolicy{
		return new PhasePolicy(allowDamage: true);
	}

	public function getEventHandler() : ArenaEventHandler{
		return $this->eventHandler;
	}

	public function recordHitDealt() : void{
		$this->hitsDealt++;
		$this->bestCombo = max($this->bestCombo, ++$this->combo);
	}

	public function recordHitTaken() : void{
		$this->hitsTaken++;
		$this->combo = 0;
	}

	public function lose() : void{
		$this->lost = true;
	}

	public function start() : void{
		$player = $this->arena->getPlayer();

		$player?->sendTitle(TextFormat::GREEN . "Fight!", fadeIn: 0, stay: Server::TARGET_TICKS_PER_SECOND, fadeOut: 5);
		$player?->broadcastSound(new NoteSound(NoteInstrument::PLING, 24), [$player]);
		$this->arena->getBot()?->setRival($player);
		$this->arena->notifyMatchStart();
	}

	protected function update(Player $player, int $elapsedTicks) : ?ArenaPhase{
		$bot = $this->arena->getBot();
		if($this->lost || $bot === null || !$bot->isAlive()){
			return new ResultPhase($this->arena, !$this->lost, $this->hitsDealt, $this->hitsTaken, $this->bestCombo);
		}

		if($elapsedTicks % self::STATUS_INTERVAL_TICKS === 0){
			$player->sendTip(TextFormat::RED . "Bot: " . ceil($bot->getHealth() / 2) . " hearts   " . TextFormat::YELLOW . "Combo: $this->combo");
		}

		return null;
	}

	public function stop() : void{
		$this->arena->getBot()?->setRival(null);
	}
}
