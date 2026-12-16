<?php

declare(strict_types=1);

namespace examples\Ffa;

use IvanCraft623\Ludus\arena\ArenaEventHandler;
use IvanCraft623\Ludus\arena\BaseArena;
use IvanCraft623\Ludus\arena\phase\ArenaPhase;
use IvanCraft623\Ludus\gameplay\CombatTracker;
use IvanCraft623\Ludus\gameplay\spawn\FarthestSpawnSelector;
use IvanCraft623\Ludus\gameplay\spawn\SpawnSelector;
use IvanCraft623\Ludus\lobby\ServerLobby;
use IvanCraft623\Ludus\map\SpawnMap;
use IvanCraft623\Ludus\player\PlayerEquipment;
use pocketmine\block\VanillaBlocks;
use pocketmine\item\VanillaItems;
use pocketmine\player\GameMode;
use pocketmine\player\Player;
use pocketmine\Server;
use pocketmine\utils\TextFormat;
use pocketmine\world\particle\BlockBreakParticle;
use pocketmine\world\sound\EndermanTeleportSound;
use pocketmine\world\sound\NoteInstrument;
use pocketmine\world\sound\NoteSound;
use pocketmine\world\sound\XpLevelUpSound;
use pocketmine\world\World;
use Ramsey\Uuid\UuidInterface;
use function ceil;
use function microtime;
use const PHP_INT_MAX;

final class FfaArena extends BaseArena{

	private readonly ArenaEventHandler $eventHandler;
	private readonly CombatTracker $combat;
	private readonly SpawnSelector $spawnSelector;
	/** @var array<int, Fighter> player entity ID => fighter */
	private array $fighters = [];

	public function __construct(
		UuidInterface $uniqueId,
		ServerLobby $lobby,
		SpawnMap $map,
		private readonly FfaSettings $settings,
		private readonly World $world
	){
		parent::__construct($uniqueId, $lobby);
		$this->eventHandler = new FfaEventHandler($this);
		$this->combat = new CombatTracker($this->getPlayers(), $settings->combatSeconds);
		$this->spawnSelector = new FarthestSpawnSelector($this->getPlayers(), $world, $map->spawns);
	}

	public function getMaxPlayers() : int{
		return PHP_INT_MAX;
	}

	public function getWorld() : World{
		return $this->world;
	}

	public function getEventHandler() : ArenaEventHandler{
		return $this->eventHandler;
	}

	public function getSpawnSelector() : SpawnSelector{
		return $this->spawnSelector;
	}

	public function isProtected(Player $player) : bool{
		return ($this->fighters[$player->getId()] ?? null)?->isProtected() ?? false;
	}

	/**
	 * Remembers who hit whom. Attacking also ends the attacker's own protection.
	 */
	public function recordHit(Player $victim, Player $attacker) : void{
		$this->combat->recordHit($victim, $attacker);
		($this->fighters[$attacker->getId()] ?? null)?->endProtection();
	}

	/**
	 * Gives the kill to whoever hit the victim last, even if it was a fall, and starts a new life for the victim.
	 */
	public function kill(Player $victim) : void{
		$killer = $this->combat->getAttacker($victim);
		$reason = "";

		if($killer === null){
			$this->getPlayers()->broadcastMessage(TextFormat::GRAY . $victim->getName() . " died");
		}else{
			// Before the reward, which heals the killer.
			$reason = TextFormat::GRAY . $killer->getName() . " had " . $this->formatHealth($killer) . TextFormat::GRAY . " left";
			$this->rewardKill($killer, $victim);
		}

		$this->world->addParticle($victim->getPosition()->add(0, 1, 0), new BlockBreakParticle(VanillaBlocks::REDSTONE()));
		$victim->teleport($this->spawnSelector->selectSpawn($victim));
		$this->startLife($victim);

		$victim->sendTitle(TextFormat::RED . "You died", $reason, 0, 30, 10);
		$victim->broadcastSound(new EndermanTeleportSound(), [$victim]);
	}

	/**
	 * Shows each player how long they are protected, or their streak.
	 */
	public function showStatus() : void{
		foreach($this->getPlayers()->getActivePlayers() as $player){
			$fighter = $this->fighters[$player->getId()] ?? null;
			if($fighter === null){
				continue;
			}

			$player->sendTip($fighter->isProtected() ?
				TextFormat::AQUA . "Protected for " . $fighter->getProtectionSeconds() . "s" :
				TextFormat::YELLOW . "Streak: " . $fighter->getStreak()
			);
		}
	}

	protected function createInitialPhase() : ArenaPhase{
		return new OpenPhase($this);
	}

	protected function spawnPlayer(Player $player) : bool{
		if(!$player->teleport($this->spawnSelector->selectSpawn($player))){
			return false;
		}

		$this->startLife($player);

		return true;
	}

	protected function spawnSpectator(Player $player) : bool{
		if(!$player->teleport($this->spawnSelector->selectSpawn($player))){
			return false;
		}

		$this->resetPlayer($player, GameMode::SPECTATOR);

		return true;
	}

	/**
	 * Leaving in the middle of a fight gives the kill to the attacker.
	 */
	protected function onPlayerLeave(Player $player, bool $wasSpectator) : void{
		$killer = $this->combat->getAttacker($player);

		unset($this->fighters[$player->getId()]);
		if($killer !== null && !$this->isClosed()){
			$this->rewardKill($killer, $player);
		}
	}

	private function startLife(Player $player) : void{
		$this->combat->forget($player);
		$this->fighters[$player->getId()] = new Fighter(microtime(true) + $this->settings->spawnProtectionSeconds);

		$this->resetPlayer($player, GameMode::ADVENTURE);
		$this->giveKit($player);
	}

	private function giveKit(Player $player) : void{
		(new PlayerEquipment())
			->setItem(0, VanillaItems::IRON_SWORD())
			->setItem(1, VanillaItems::BOW())
			->setItem(2, VanillaItems::GOLDEN_APPLE())
			->setItem(8, VanillaItems::ARROW()->setCount(16))
			->setArmor(VanillaItems::IRON_HELMET(), VanillaItems::IRON_CHESTPLATE(), VanillaItems::IRON_LEGGINGS(), VanillaItems::IRON_BOOTS())
			->equip($player);
	}

	private function rewardKill(Player $killer, Player $victim) : void{
		$streak = ($this->fighters[$killer->getId()] ?? null)?->addKill() ?? 0;

		$killer->setHealth($killer->getMaxHealth());
		$killer->getInventory()->addItem(VanillaItems::GOLDEN_APPLE(), VanillaItems::ARROW()->setCount(4));

		$killer->broadcastSound(new NoteSound(NoteInstrument::PLING, 24), [$killer]);
		$killer->sendTitle(" ", TextFormat::GREEN . "You killed " . $victim->getName(), 0, Server::TARGET_TICKS_PER_SECOND, 5);

		$this->getPlayers()->broadcastMessage(TextFormat::YELLOW . $killer->getName() . TextFormat::GRAY . " killed " . TextFormat::YELLOW . $victim->getName());
		if($streak > 0 && $streak % $this->settings->announceStreakEvery === 0){
			$this->getPlayers()->broadcastMessage(TextFormat::GOLD . $killer->getName() . " is on a streak of $streak kills!");
			foreach($this->getPlayers() as $player){
				$player->broadcastSound(new XpLevelUpSound(30), [$player]);
			}
		}
	}

	private function formatHealth(Player $player) : string{
		return TextFormat::RED . ceil($player->getHealth() / 2) . " hearts";
	}
}
