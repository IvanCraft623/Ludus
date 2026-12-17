<?php

declare(strict_types=1);

namespace examples\Practice;

use pocketmine\entity\animation\ArmSwingAnimation;
use pocketmine\entity\Human;
use pocketmine\entity\Location;
use pocketmine\entity\NeverSavedWithChunkEntity;
use pocketmine\entity\Skin;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\math\Vector3;
use pocketmine\player\Player;
use function mt_rand;

/**
 * Chases its rival, circles around them and attacks when they are close enough.
 */
final class PracticeBot extends Human implements NeverSavedWithChunkEntity{

	private const STOP_DISTANCE = 1.5;
	private const STRAFE_SPEED_FACTOR = 0.5;

	private ?Player $rival = null;
	private int $attackDelayTicks = 0;
	private int $strafeTicks = 0;
	private int $strafeDirection = 1;

	public function __construct(
		Location $location,
		Skin $skin,
		private readonly Difficulty $difficulty
	){
		parent::__construct($location, $skin);
	}

	/**
	 * The bot stands still until it has a rival.
	 */
	public function setRival(?Player $rival) : void{
		$this->rival = $rival;
		$this->scheduleUpdate();
	}

	public function getDrops() : array{
		return [];
	}

	public function getXpDropAmount() : int{
		return 0;
	}

	protected function entityBaseTick(int $tickDiff = 1) : bool{
		$hasUpdate = parent::entityBaseTick($tickDiff);
		$rival = $this->rival;
		if($rival === null || !$this->isAlive() || !$rival->isAlive() || $rival->getWorld() !== $this->getWorld()){
			return $hasUpdate;
		}

		$this->lookAt($rival->getEyePos());
		$this->moveTowards($rival, $tickDiff);

		$this->attackDelayTicks -= $tickDiff;
		if($this->attackDelayTicks <= 0 && $this->location->distance($rival->getPosition()) <= $this->difficulty->getReach()){
			$this->attackDelayTicks = $this->difficulty->getAttackDelayTicks();
			$this->hit($rival);
		}

		return true;
	}

	private function moveTowards(Player $rival, int $tickDiff) : void{
		// Right after being hit, let the knockback push the bot.
		if($this->attackTime > 0){
			return;
		}

		$offset = $rival->getPosition()->subtractVector($this->location);
		$forward = (new Vector3($offset->x, 0, $offset->z))->normalize();
		$speed = $this->difficulty->getSpeed();
		$motion = $offset->length() > self::STOP_DISTANCE ? $forward->multiply($speed) : Vector3::zero();

		if($this->difficulty->canStrafe()){
			$sideways = new Vector3(-$forward->z, 0, $forward->x);
			$motion = $motion->addVector($sideways->multiply($speed * self::STRAFE_SPEED_FACTOR * $this->nextStrafeDirection($tickDiff)));
		}

		$this->setMotion(new Vector3($motion->x, $this->motion->y, $motion->z));
		if($this->isCollidedHorizontally && $this->onGround){
			$this->jump();
		}
	}

	/**
	 * Changes sides every second or so, to be harder to hit.
	 */
	private function nextStrafeDirection(int $tickDiff) : int{
		$this->strafeTicks -= $tickDiff;
		if($this->strafeTicks <= 0){
			$this->strafeTicks = mt_rand(10, 30);
			$this->strafeDirection = -$this->strafeDirection;
		}

		return $this->strafeDirection;
	}

	private function hit(Player $rival) : void{
		$damage = $this->getInventory()->getItemInHand()->getAttackPoints();

		$this->broadcastAnimation(new ArmSwingAnimation($this));
		$rival->attack(new EntityDamageByEntityEvent($this, $rival, EntityDamageEvent::CAUSE_ENTITY_ATTACK, $damage));
	}
}
