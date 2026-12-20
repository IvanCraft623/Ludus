<?php

declare(strict_types=1);

namespace examples\SpleefFull\phase;

use examples\SpleefFull\SpleefArena;
use IvanCraft623\Ludus\arena\phase\ArenaPhase;
use pocketmine\block\utils\DyeColor;
use pocketmine\entity\Location;
use pocketmine\entity\object\FireworkRocket;
use pocketmine\item\FireworkRocketExplosion;
use pocketmine\item\FireworkRocketType;
use pocketmine\player\Player;
use pocketmine\Server;
use pocketmine\utils\TextFormat;
use pocketmine\world\sound\XpLevelUpSound;

final class EndingPhase extends SpleefPhase{

	private const DURATION_TICKS = 100;
	private const FIREWORK_INTERVAL_TICKS = 25;
	private const FIREWORK_FLIGHT_TICKS = Server::TARGET_TICKS_PER_SECOND;

	public function __construct(
		SpleefArena $arena,
		private readonly ?Player $winner
	){
		parent::__construct($arena);
	}

	public function getName() : string{
		return "ending";
	}

	public function start() : void{
		$winner = $this->winner;

		foreach($this->arena->getPlayers() as $player){
			$player->sendTitle(match($winner){
				null => TextFormat::GRAY . "Nobody won",
				$player => TextFormat::GOLD . "You won!",
				default => TextFormat::YELLOW . $winner->getName() . " won!"
			});
		}
		$this->arena->getPlayers()->broadcastSound(new XpLevelUpSound(30));

		if($winner !== null){
			// The floor is full of holes by now, so the winner celebrates in the air.
			$winner->getInventory()->clearAll();
			$winner->setAllowFlight(true);
			$winner->setFlying(true);
		}

		$this->arena->notifyMatchEnd($winner === null ? [] : [$winner]);
	}

	public function tick(int $elapsedTicks) : ?ArenaPhase{
		if($elapsedTicks >= self::DURATION_TICKS){
			$this->arena->close();
			return null;
		}

		if($elapsedTicks % self::FIREWORK_INTERVAL_TICKS === 0 && $this->winner !== null && $this->arena->getPlayers()->isActivePlayer($this->winner)){
			$this->launchFirework($this->winner->getLocation());
		}

		return null;
	}

	private function launchFirework(Location $location) : void{
		$explosion = new FireworkRocketExplosion(FireworkRocketType::LARGE_BALL, [DyeColor::LIGHT_BLUE, DyeColor::WHITE], twinkle: true);

		(new FireworkRocket($location, self::FIREWORK_FLIGHT_TICKS, [$explosion]))->spawnToAll();
	}
}
