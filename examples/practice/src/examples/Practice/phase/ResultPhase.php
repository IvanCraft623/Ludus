<?php

declare(strict_types=1);

namespace examples\Practice\phase;

use examples\Practice\event\ResultEventHandler;
use examples\Practice\PracticeArena;
use IvanCraft623\Ludus\arena\ArenaEventHandler;
use IvanCraft623\Ludus\arena\phase\ArenaPhase;
use IvanCraft623\Ludus\item\ItemTag;
use pocketmine\item\Item;
use pocketmine\item\VanillaItems;
use pocketmine\player\GameMode;
use pocketmine\player\Player;
use pocketmine\Server;
use pocketmine\utils\TextFormat;
use pocketmine\world\sound\NoteInstrument;
use pocketmine\world\sound\NoteSound;
use pocketmine\world\sound\XpLevelUpSound;
use function intdiv;

/**
 * Shows how the fight went and lets the player go again in the same arena.
 */
final class ResultPhase extends PracticePhase{

	private const DURATION_TICKS = 300;

	private const TAG_ACTION = "PracticeAction"; //TAG_String
	private const ACTION_REMATCH = "rematch";
	private const ACTION_LEAVE = "leave";

	private readonly ArenaEventHandler $eventHandler;
	private bool $rematch = false;

	public function __construct(
		PracticeArena $arena,
		private readonly bool $won,
		private readonly int $hitsDealt,
		private readonly int $hitsTaken,
		private readonly int $bestCombo
	){
		parent::__construct($arena);
		$this->eventHandler = new ResultEventHandler($this);
	}

	public function getName() : string{
		return "result";
	}

	public function getEventHandler() : ArenaEventHandler{
		return $this->eventHandler;
	}

	public function start() : void{
		$player = $this->arena->getPlayer();
		if($player === null){
			return;
		}

		$this->arena->removeBot();
		$this->arena->resetPlayer($player, GameMode::ADVENTURE);

		$inventory = $player->getInventory();
		$inventory->setItem(0, $this->createItem(VanillaItems::DIAMOND_SWORD(), TextFormat::RESET . TextFormat::GREEN . "Fight again", self::ACTION_REMATCH));
		$inventory->setItem(8, $this->createItem(VanillaItems::COMPASS(), TextFormat::RESET . TextFormat::RED . "Leave", self::ACTION_LEAVE));

		$title = $this->won ? TextFormat::GOLD . "You won!" : TextFormat::RED . "You lost";
		$player->sendTitle($title, TextFormat::GRAY . "Hold an item and use it to continue");
		$player->sendMessage(
			TextFormat::YELLOW . "Hits: $this->hitsDealt dealt, $this->hitsTaken taken. " .
			"Best combo: $this->bestCombo. Time: {$this->arena->getMatchDurationSeconds()} seconds."
		);
		$player->broadcastSound($this->won ? new XpLevelUpSound(30) : new NoteSound(NoteInstrument::DOUBLE_BASS, 6), [$player]);

		$this->arena->notifyMatchEnd($this->won ? [$player] : []);
	}

	public function useItem(Player $player, Item $item) : void{
		$action = ItemTag::getString($item, self::TAG_ACTION);

		if($action === self::ACTION_REMATCH){
			$this->rematch = true;
		}elseif($action === self::ACTION_LEAVE){
			$this->arena->removePlayer($player);
		}
	}

	protected function update(Player $player, int $elapsedTicks) : ?ArenaPhase{
		if($this->rematch){
			return new CountdownPhase($this->arena);
		}

		if($elapsedTicks >= self::DURATION_TICKS){
			$this->arena->removePlayer($player);
		}elseif($elapsedTicks % Server::TARGET_TICKS_PER_SECOND === 0){
			$player->sendTip(TextFormat::GRAY . "Leaving in " . intdiv(self::DURATION_TICKS - $elapsedTicks, Server::TARGET_TICKS_PER_SECOND));
		}

		return null;
	}

	private function createItem(Item $item, string $name, string $action) : Item{
		return ItemTag::setString($item->setCustomName($name), self::TAG_ACTION, $action);
	}
}
