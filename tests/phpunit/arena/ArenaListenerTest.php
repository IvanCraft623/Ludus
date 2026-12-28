<?php

/*
 *  _               _
 * | |             | |
 * | |    _   _  __| |_   _ ___
 * | |   | | | |/ _` | | | / __|
 * | |___| |_| | (_| | |_| \__ \
 * |______\__,_|\__,_|\__,_|___/
 *
 * A composable PocketMine-MP virion for building minigames.
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * @author IvanCraft623
 */

declare(strict_types=1);

namespace IvanCraft623\Ludus\arena;

use Closure;
use DateTimeZone;
use IvanCraft623\Ludus\arena\phase\PhasePolicy;
use IvanCraft623\Ludus\arena\phase\TestPhase;
use IvanCraft623\Ludus\testing\TestPlayer;
use IvanCraft623\Ludus\testing\TestPlugin;
use IvanCraft623\Ludus\world\area\CuboidArea;
use PHPUnit\Framework\TestCase;
use pocketmine\block\VanillaBlocks;
use pocketmine\entity\Entity;
use pocketmine\entity\EntitySizeInfo;
use pocketmine\entity\Living;
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\block\BlockExplodeEvent;
use pocketmine\event\block\BlockPlaceEvent;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\event\entity\EntityExplodeEvent;
use pocketmine\event\entity\EntityPreExplodeEvent;
use pocketmine\event\entity\EntityTeleportEvent;
use pocketmine\event\HandlerListManager;
use pocketmine\event\inventory\InventoryTransactionEvent;
use pocketmine\event\player\PlayerBucketEmptyEvent;
use pocketmine\event\player\PlayerBucketFillEvent;
use pocketmine\event\player\PlayerDropItemEvent;
use pocketmine\event\player\PlayerExhaustEvent;
use pocketmine\event\player\PlayerInteractEvent;
use pocketmine\event\player\PlayerJumpEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\inventory\transaction\action\DropItemAction;
use pocketmine\inventory\transaction\action\SlotChangeAction;
use pocketmine\inventory\transaction\InventoryTransaction;
use pocketmine\item\Item;
use pocketmine\item\ItemIdentifier;
use pocketmine\item\VanillaItems;
use pocketmine\math\Facing;
use pocketmine\math\Vector3;
use pocketmine\player\Player;
use pocketmine\plugin\PluginManager;
use pocketmine\Server;
use pocketmine\utils\MainLogger;
use pocketmine\world\BlockTransaction;
use pocketmine\world\Position;
use pocketmine\world\World;

final class ArenaListenerTest extends TestCase{

	protected function tearDown() : void{
		HandlerListManager::global()->unregisterAll();
	}

	public function testSpectatorsCannotHitThosePlaying() : void{
		$manager = new ArenaManager();
		$this->createListener($manager)->enable();
		$arena = new TestArena(null, new TestPhase("ingame", policy: new PhasePolicy(allowPvp: true, allowDamage: true)));
		$manager->registerArena($arena);
		$alice = new TestPlayer(1, "Alice");
		$bob = new TestPlayer(2, "Bob");
		$spectator = new TestPlayer(3, "Spectator");
		$arena->addPlayer($alice);
		$arena->addPlayer($bob);
		$arena->addSpectator($spectator);

		$hit = $this->createHit($bob, $alice);
		$hit->call();
		self::assertFalse($hit->isCancelled());

		$spectatorHit = $this->createHit($spectator, $alice);
		$spectatorHit->call();
		self::assertTrue($spectatorHit->isCancelled());
	}

	public function testIsolatesSpectatorsAndAppliesPhasePolicyWithHandlerOverride() : void{
		$manager = new ArenaManager();
		$this->createListener($manager)->enable();
		$openPolicy = new PhasePolicy(allowDamage: true, allowItemDrop: true);
		$arena = new TestArena(null, new TestPhase("ingame", false, $openPolicy), 4);
		$manager->registerArena($arena);

		$active = new TestPlayer(1, "Active");
		$spec = new TestPlayer(2, "Spec");
		$arena->addPlayer($active);
		$arena->addSpectator($spec);

		// Spectator is always blocked even when PhasePolicy allows drops/damage.
		$specDrop = new PlayerDropItemEvent($spec, new Item(new ItemIdentifier(1), "Stone"));
		$specDrop->call();
		self::assertTrue($specDrop->isCancelled());

		$specDamage = new EntityDamageEvent($spec, EntityDamageEvent::CAUSE_FALL, 2.0);
		$specDamage->call();
		self::assertTrue($specDamage->isCancelled());

		// Active player follows PhasePolicy (damage & drops allowed, hunger cancelled).
		$activeDrop = new PlayerDropItemEvent($active, new Item(new ItemIdentifier(1), "Stone"));
		$activeDrop->call();
		self::assertFalse($activeDrop->isCancelled());

		$activeDamage = new EntityDamageEvent($active, EntityDamageEvent::CAUSE_FALL, 2.0);
		$activeDamage->call();
		self::assertFalse($activeDamage->isCancelled());

		$activeExhaust = new PlayerExhaustEvent($active, 1.0, PlayerExhaustEvent::CAUSE_SPRINTING);
		$activeExhaust->call();
		self::assertTrue($activeExhaust->isCancelled());
	}

	public function testInventoryMenusReadTheirClicksBeforeThePolicyCancelsThem() : void{
		$manager = new ArenaManager();
		// Stands for the listener of an inventory menu, which has the same priority.
		$menu = new class extends ArenaEventHandler{
			public int $clicks = 0;

			public function onInventoryTransaction(InventoryTransactionEvent $event) : void{
				$this->clicks++;
			}
		};
		$arena = new TestArena(null, new TestPhase("waiting", true, PhasePolicy::LOCKED()), 4, handler: $menu);
		$player = new TestPlayer(1, "Player");

		$this->createListener($manager)->enable();
		$manager->registerArena($arena);
		$arena->addPlayer($player);

		$event = new InventoryTransactionEvent(new InventoryTransaction($player));
		$event->call();

		self::assertSame(1, $menu->clicks);
		self::assertTrue($event->isCancelled());
	}

	public function testPlayersWhoDisconnectOrTeleportAwayLeave() : void{
		$manager = new ArenaManager();
		$this->createListener($manager)->enable();
		$arenaWorld = $this->createStub(World::class);
		$otherWorld = $this->createStub(World::class);
		$arenaWorld->method("isLoaded")->willReturn(true);
		$otherWorld->method("isLoaded")->willReturn(true);
		$arena = new TestArena(null, new TestPhase("ingame"), 4, world: $arenaWorld);
		$alice = new TestPlayer(1, "Alice");

		$manager->registerArena($arena);
		$arena->addPlayer($alice);

		(new EntityTeleportEvent($alice, new Position(0, 0, 0, $otherWorld), new Position(0, 0, 0, $arenaWorld)))->call();
		self::assertSame($arena, $manager->getArenaByPlayer($alice));
		(new EntityTeleportEvent($alice, new Position(0, 0, 0, $arenaWorld), new Position(0, 0, 0, $otherWorld)))->call();
		self::assertNull($manager->getArenaByPlayer($alice));

		$arena->addPlayer($alice);
		(new PlayerQuitEvent($alice, "", ""))->call();
		self::assertNull($manager->getArenaByPlayer($alice));
		self::assertCount(0, $arena->getPlayers());
	}

	public function testReportsDeathsOnlyForDamageThatKills() : void{
		$handler = new class extends ArenaEventHandler{
			/** @var list<string> */
			public array $deaths = [];

			public function onPlayerDeath(EntityDamageEvent $event, Player $victim, ?Player $killer) : void{
				$this->deaths[] = $victim->getName() . " by " . ($killer?->getName() ?? "nobody");
			}
		};
		$manager = new ArenaManager();
		$this->createListener($manager)->enable();
		$arena = new TestArena(null, new TestPhase("ingame", policy: new PhasePolicy(allowDamage: true, allowPvp: true)), 4, handler: $handler);
		$alice = new TestPlayer(1, "Alice");
		$bob = new TestPlayer(2, "Bob");
		$outsider = new TestPlayer(3, "Outsider");
		$spectator = new TestPlayer(4, "Spectator");

		$manager->registerArena($arena);
		$arena->addPlayer($alice);
		$arena->addPlayer($bob);
		$arena->addSpectator($spectator);

		(new EntityDamageEvent($alice, EntityDamageEvent::CAUSE_FALL, 19.0))->call();
		(new EntityDamageEvent($alice, EntityDamageEvent::CAUSE_FALL, 50.0, [EntityDamageEvent::MODIFIER_TOTEM => -31.0]))->call();
		(new EntityDamageEvent($spectator, EntityDamageEvent::CAUSE_VOID, 50.0))->call();
		(new EntityDamageEvent($outsider, EntityDamageEvent::CAUSE_VOID, 50.0))->call();
		self::assertSame([], $handler->deaths);

		(new EntityDamageEvent($alice, EntityDamageEvent::CAUSE_FALL, 20.0))->call();
		$this->createHit($bob, $alice)->call();
		$this->createHit($outsider, $alice)->call();
		self::assertSame(["Alice by nobody", "Alice by Bob", "Alice by nobody"], $handler->deaths);
	}

	public function testEventsReachTheArenaAndThenItsCurrentPhase() : void{
		$manager = new ArenaManager();
		$this->createListener($manager)->enable();
		$log = [];
		$record = static function(string $name) use (&$log) : Closure{
			return static function(Player $player) use ($name, &$log) : void{
				$log[] = $name;
			};
		};
		$arena = new TestArena(null, new TestPhase("waiting", policy: new PhasePolicy(allowItemDrop: true), handler: $this->createDropHandler($record("waiting"))), handler: $this->createDropHandler($record("arena")));
		$alice = new TestPlayer(1, "Alice");
		$drop = new PlayerDropItemEvent($alice, new Item(new ItemIdentifier(1), "Stone"));

		$manager->registerArena($arena);
		$arena->addPlayer($alice);

		$drop->call();
		self::assertSame(["arena", "waiting"], $log);

		$log = [];
		$arena->setPhase(new TestPhase("ingame", policy: new PhasePolicy(allowItemDrop: true), handler: $this->createDropHandler($record("ingame"))));
		$drop->call();
		self::assertSame(["arena", "ingame"], $log);

		$log = [];
		$arena->setPhase(new TestPhase("ending", policy: new PhasePolicy(allowItemDrop: true)));
		$drop->call();
		self::assertSame(["arena"], $log);
	}

	public function testHandlersAlwaysKnowWhoFallsIntoTheVoid() : void{
		$handler = new class extends ArenaEventHandler{
			/** @var list<string> */
			public array $falls = [];
			public int $damageCount = 0;

			public function onPlayerFallIntoVoid(EntityDamageEvent $event, Player $player) : void{
				$this->falls[] = $player->getName();
			}

			public function onEntityDamage(EntityDamageEvent $event) : void{
				$this->damageCount++;
			}
		};
		$manager = new ArenaManager();
		$this->createListener($manager)->enable();
		$arena = new TestArena(null, new TestPhase("ingame", handler: $handler));
		$player = new TestPlayer(1, "Player");
		$spectator = new TestPlayer(2, "Spectator");

		$manager->registerArena($arena);
		$arena->addPlayer($player);
		$arena->addSpectator($spectator);

		foreach([$player, $spectator] as $victim){
			foreach([EntityDamageEvent::CAUSE_FALL, EntityDamageEvent::CAUSE_VOID] as $cause){
				$alreadyCancelled = new EntityDamageEvent($victim, $cause, 10.0);
				$alreadyCancelled->cancel();
				$alreadyCancelled->call();
			}
		}
		self::assertSame(["Player", "Spectator"], $handler->falls);
		self::assertSame(0, $handler->damageCount);
	}

	public function testHandlersListenToAnyEventOfTheirArena() : void{
		$log = [];
		$record = static function(string $name) use (&$log) : Closure{
			return static function(Player $player) use ($name, &$log) : void{
				$log[] = $name . " " . $player->getName();
			};
		};
		$manager = new ArenaManager();
		$arena = new TestArena(null, new TestPhase("waiting"), handler: $this->createJumpHandler($record("arena")));
		$otherArena = new TestArena(null, new TestPhase("ingame", handler: $this->createJumpHandler($record("other"))));
		$ingame = new TestPhase("ingame", policy: new PhasePolicy(allowItemDrop: true));
		$alice = new TestPlayer(1, "Alice");
		$stone = new Item(new ItemIdentifier(1), "Stone");

		// An arena that existed before the listener works too.
		$manager->registerArena($arena);
		$this->createListener($manager)->enable();
		$manager->registerArena($otherArena);
		$arena->addPlayer($alice);

		(new PlayerJumpEvent($alice))->call();
		(new PlayerJumpEvent(new TestPlayer(2, "Outsider")))->call();
		self::assertSame(["arena Alice"], $log);

		// A phase can change its handler, for example in each microgame.
		$log = [];
		$arena->setPhase($ingame);
		(new PlayerDropItemEvent($alice, $stone))->call();
		self::assertSame([], $log);
		$ingame->handler = $this->createDropHandler($record("phase"));
		$manager->tick();
		(new PlayerDropItemEvent($alice, $stone))->call();
		self::assertSame(["phase Alice"], $log);
	}

	public function testCancelledEventsOnlyArriveIfAskedFor() : void{
		$handler = new class extends ArenaEventHandler{
			/** @var list<string> */
			public array $log = [];

			/**
			 * @priority HIGH
			 */
			public function onDropLate(PlayerDropItemEvent $event) : void{
				$this->log[] = "late";
			}

			public function onDrop(PlayerDropItemEvent $event) : void{
				$this->log[] = "normal";
			}

			/**
			 * @handleCancelled
			 */
			public function onCancelledDrop(PlayerDropItemEvent $event) : void{
				$this->log[] = "cancelled";
			}

			/**
			 * @handleCancelled false
			 */
			public function onAllowedDrop(PlayerDropItemEvent $event) : void{
				$this->log[] = "allowed";
			}
		};
		$manager = new ArenaManager();
		$this->createListener($manager)->enable();
		$open = new TestPhase("ingame", policy: new PhasePolicy(allowItemDrop: true), handler: $handler);
		$arena = new TestArena(null, $open);
		$alice = new TestPlayer(1, "Alice");
		$stone = new Item(new ItemIdentifier(1), "Stone");

		$manager->registerArena($arena);
		$arena->addPlayer($alice);

		(new PlayerDropItemEvent($alice, $stone))->call();
		self::assertSame(["normal", "allowed", "cancelled", "late"], $handler->log);

		$handler->log = [];
		$arena->setPhase(new TestPhase("ending", handler: $handler));
		(new PlayerDropItemEvent($alice, $stone))->call();
		self::assertSame(["cancelled"], $handler->log);
	}

	public function testHandlersSeeDamageToAnyEntityInTheirWorld() : void{
		$handler = new class extends ArenaEventHandler{
			/** @var list<Entity> */
			public array $victims = [];

			public function onEntityDamage(EntityDamageEvent $event) : void{
				$this->victims[] = $event->getEntity();
			}
		};
		$manager = new ArenaManager();
		$this->createListener($manager)->enable();
		$world = $this->createStub(World::class);
		$mob = $this->createMob($world);
		$outsideMob = $this->createMob($this->createStub(World::class));

		$manager->registerArena(new TestArena(null, new TestPhase("ingame", policy: PhasePolicy::LOCKED(), handler: $handler), world: $world));

		$burn = new EntityDamageEvent($mob, EntityDamageEvent::CAUSE_FIRE, 1.0);
		$burn->call();
		(new EntityDamageEvent($outsideMob, EntityDamageEvent::CAUSE_FIRE, 1.0))->call();
		self::assertSame([$mob], $handler->victims);
		self::assertFalse($burn->isCancelled());
	}

	public function testPolicyCoversBlocksUsedBucketsAndExplosions() : void{
		$world = $this->createStub(World::class);
		$world->method("isLoaded")->willReturn(true);
		$player = new TestPlayer(1, "Player");

		foreach([true, false] as $allowed){
			$manager = new ArenaManager();
			$this->createListener($manager)->enable();
			$policy = new PhasePolicy(allowBlockBreak: $allowed, allowBlockPlace: $allowed, allowBlockInteract: $allowed, allowBucketFill: $allowed);
			$arena = new TestArena(null, new TestPhase("ingame", policy: $policy), world: $world);
			$manager->registerArena($arena);
			$arena->addPlayer($player);

			$stone = VanillaBlocks::STONE();
			$interact = new PlayerInteractEvent($player, VanillaItems::AIR(), $stone, null, Facing::UP);
			$empty = new PlayerBucketEmptyEvent($player, $stone, Facing::UP, VanillaItems::WATER_BUCKET(), VanillaItems::BUCKET());
			$fill = new PlayerBucketFillEvent($player, $stone, Facing::UP, VanillaItems::BUCKET(), VanillaItems::WATER_BUCKET());
			$preExplosion = new EntityPreExplodeEvent($this->createMob($world), 4);
			$explosion = new EntityExplodeEvent($this->createMob($world), new Position(0, 0, 0, $world), [$stone], 100.0, [$stone]);
			$interact->call();
			$empty->call();
			$fill->call();
			$preExplosion->call();
			$explosion->call();

			self::assertFalse($interact->isCancelled());
			self::assertSame($allowed, $interact->useBlock());
			self::assertSame(!$allowed, $empty->isCancelled());
			self::assertSame(!$allowed, $fill->isCancelled());
			self::assertFalse($preExplosion->isCancelled());
			self::assertSame($allowed, $preExplosion->isBlockBreaking());
			self::assertFalse($explosion->isCancelled());
			self::assertCount($allowed ? 1 : 0, $explosion->getBlockList());
			self::assertCount($allowed ? 1 : 0, $explosion->getIgnitions());
		}
	}

	private function createMob(World $world) : Entity{
		// Not a stub: like Player, an entity that was never constructed crashes in its destructor.
		return new class($world) extends Living{

			public function __construct(private readonly World $testWorld){
			}

			public function __destruct(){
			}

			public static function getNetworkTypeId() : string{
				return "test:mob";
			}

			public function getName() : string{
				return "Mob";
			}

			public function getWorld() : World{
				return $this->testWorld;
			}

			protected function getInitialSizeInfo() : EntitySizeInfo{
				return new EntitySizeInfo(1.8, 0.6);
			}
		};
	}

	/**
	 * A listener that uses the real PluginManager, so events go through PocketMine-MP as on a server.
	 */
	private function createListener(ArenaManager $manager) : ArenaListener{
		$server = $this->createStub(Server::class);
		$server->method("getPluginManager")->willReturn(new PluginManager($server, null));
		$server->method("getLogger")->willReturn(new MainLogger(null, false, "Test", new DateTimeZone("UTC")));

		return new ArenaListener(TestPlugin::create($server), $manager);
	}

	/**
	 * @param Closure(Player) : void $onJump
	 */
	private function createJumpHandler(Closure $onJump) : ArenaEventHandler{
		return new class($onJump) extends ArenaEventHandler{

			/**
			 * @param Closure(Player) : void $onJump
			 */
			public function __construct(
				private readonly Closure $onJump
			){
			}

			public function onPlayerJump(PlayerJumpEvent $event) : void{
				($this->onJump)($event->getPlayer());
			}
		};
	}

	/**
	 * @param Closure(Player) : void $onDrop
	 */
	private function createDropHandler(Closure $onDrop) : ArenaEventHandler{
		return new class($onDrop) extends ArenaEventHandler{

			/**
			 * @param Closure(Player) : void $onDrop
			 */
			public function __construct(
				private readonly Closure $onDrop
			){
			}

			public function onPlayerDropItem(PlayerDropItemEvent $event) : void{
				($this->onDrop)($event->getPlayer());
			}
		};
	}

	private function createHit(Player $damager, Player $victim) : EntityDamageByEntityEvent{
		// The real event looks the damager up in the server's worlds.
		return new class($damager, $victim) extends EntityDamageByEntityEvent{

			public function __construct(private readonly Player $attacker, Player $victim){
				parent::__construct($attacker, $victim, EntityDamageEvent::CAUSE_ENTITY_ATTACK, 20.0);
			}

			public function getDamager() : Player{
				return $this->attacker;
			}
		};
	}

	public function testAnEventReachesOnlyTheMatchWhereItHappened() : void{
		$log = [];
		$record = static function(string $name) use (&$log) : Closure{
			return static function(Player $player) use ($name, &$log) : void{
				$log[] = $name;
			};
		};
		$manager = new ArenaManager();
		$this->createListener($manager)->enable();
		$next = new TestArena(null, new TestPhase("waiting", handler: $this->createJumpHandler($record("next"))));
		$first = new TestArena(null, new TestPhase("ingame", handler: $this->createJumpHandler($record("phase"))), handler: $this->createJumpHandler(static function(Player $player) use ($manager, $next, $record) : void{
			$record("first")($player);
			$manager->getArenaByPlayer($player)?->removePlayerWithoutTeleport($player);
			$next->addPlayer($player);
		}));
		$alice = new TestPlayer(1, "Alice");

		$manager->registerArena($first);
		$manager->registerArena($next);
		$first->addPlayer($alice);
		(new PlayerJumpEvent($alice))->call();

		self::assertSame(["first"], $log);
	}

	public function testAPhaseThatStartsWithAnEventDoesNotGetIt() : void{
		$log = [];
		$record = static function(string $name) use (&$log) : Closure{
			return static function(Player $player) use ($name, &$log) : void{
				$log[] = $name;
			};
		};
		$manager = new ArenaManager();
		$this->createListener($manager)->enable();
		$ending = new TestPhase("ending", handler: $this->createJumpHandler($record("ending")));
		$arena = null;
		$arena = new TestArena(null, new TestPhase("ingame", handler: $this->createJumpHandler($record("ingame"))), handler: $this->createJumpHandler(static function() use ($ending, &$arena) : void{
			$arena?->setPhase($ending);
		}));
		$alice = new TestPlayer(1, "Alice");

		$manager->registerArena($arena);
		$arena->addPlayer($alice);
		(new PlayerJumpEvent($alice))->call();

		self::assertSame([], $log);
	}

	public function testADeathIsReportedOnce() : void{
		$manager = new ArenaManager();
		$this->createListener($manager)->enable();
		$log = [];
		$phaseHandler = $this->createDeathHandler(static function() use (&$log) : void{
			$log[] = "phase";
		});
		$arenaHandler = $this->createDeathHandler(static function(EntityDamageEvent $event) use (&$log) : void{
			$log[] = "arena";
			$event->cancel();
		});
		$arena = new TestArena(null, new TestPhase("ingame", policy: new PhasePolicy(allowDamage: true), handler: $phaseHandler), handler: $arenaHandler);
		$alice = new TestPlayer(1, "Alice");

		$manager->registerArena($arena);
		$arena->addPlayer($alice);
		(new EntityDamageEvent($alice, EntityDamageEvent::CAUSE_FALL, 50.0))->call();

		self::assertSame(["arena"], $log);
	}

	/**
	 * @param Closure(EntityDamageEvent) : void $onDeath
	 */
	private function createDeathHandler(Closure $onDeath) : ArenaEventHandler{
		return new class($onDeath) extends ArenaEventHandler{
			/**
			 * @param Closure(EntityDamageEvent) : void $onDeath
			 */
			public function __construct(private readonly Closure $onDeath){
			}

			public function onPlayerDeath(EntityDamageEvent $event, Player $victim, ?Player $killer) : void{
				($this->onDeath)($event);
			}
		};
	}

	public function testTheVoidDoesNotHurtWhoeverIsEliminatedByIt() : void{
		$manager = new ArenaManager();
		$this->createListener($manager)->enable();
		$handler = new class($manager) extends ArenaEventHandler{

			public function __construct(private readonly ArenaManager $manager){
			}

			public function onPlayerFallIntoVoid(EntityDamageEvent $event, Player $player) : void{
				if($player->getName() === "Alice"){
					$this->manager->getArenaByPlayer($player)?->getPlayers()->moveToSpectators($player);
				}
			}
		};
		$arena = new TestArena(null, new TestPhase("ingame", policy: new PhasePolicy(allowDamage: true), handler: $handler));
		$manager->registerArena($arena);

		foreach([1 => "Alice", 2 => "Bob"] as $id => $name){
			$player = new TestPlayer($id, $name);
			$arena->addPlayer($player);
			$fall = new EntityDamageEvent($player, EntityDamageEvent::CAUSE_VOID, 10.0);
			$fall->call();
			self::assertSame($name === "Alice", $fall->isCancelled(), $name);
		}
	}

	public function testDroppingItemsNeedsOnlyItsOwnPermission() : void{
		foreach([true, false] as $allowed){
			$manager = new ArenaManager();
			$this->createListener($manager)->enable();
			$arena = new TestArena(null, new TestPhase("ingame", policy: new PhasePolicy(allowItemDrop: $allowed)));
			$alice = new TestPlayer(1, "Alice");
			$diamonds = VanillaItems::DIAMOND()->setCount(3);
			$left = VanillaItems::DIAMOND()->setCount(2);
			$inventory = $alice->getInventory();

			$manager->registerArena($arena);
			$arena->addPlayer($alice);

			$drop = new InventoryTransactionEvent(new InventoryTransaction($alice, [new SlotChangeAction($inventory, 0, $diamonds, $left), new DropItemAction(VanillaItems::DIAMOND())]));
			$move = new InventoryTransactionEvent(new InventoryTransaction($alice, [new SlotChangeAction($inventory, 0, $diamonds, VanillaItems::AIR()), new SlotChangeAction($inventory, 1, VanillaItems::AIR(), $diamonds)]));
			$merge = new InventoryTransactionEvent(new InventoryTransaction($alice, [new SlotChangeAction($inventory, 0, $diamonds, VanillaItems::AIR()), new SlotChangeAction($inventory, 1, $left, VanillaItems::DIAMOND()->setCount(5))]));
			$drop->call();
			$move->call();
			$merge->call();

			self::assertSame(!$allowed, $drop->isCancelled());
			self::assertTrue($move->isCancelled() && $merge->isCancelled());
			HandlerListManager::global()->unregisterAll();
		}
	}

	public function testALockedPhaseLeavesNoWayToChangeTheMap() : void{
		$world = $this->createStub(World::class);
		$world->method("isLoaded")->willReturn(true);
		$alice = new TestPlayer(1, "Alice");
		$stone = clone VanillaBlocks::STONE();
		$stone->position($world, 0, 0, 0);
		$placedItems = [VanillaItems::FLINT_AND_STEEL(), VanillaItems::FIRE_CHARGE(), VanillaItems::PAINTING(), VanillaItems::ZOMBIE_SPAWN_EGG(), VanillaItems::END_CRYSTAL()];

		foreach([true, false] as $allowed){
			$manager = new ArenaManager();
			$this->createListener($manager)->enable();
			$arena = new TestArena(null, new TestPhase("ingame", policy: new PhasePolicy(allowBlockBreak: $allowed, allowBlockPlace: $allowed)), world: $world);
			$manager->registerArena($arena);
			$arena->addPlayer($alice);

			$punch = new PlayerInteractEvent($alice, VanillaItems::AIR(), $stone, null, Facing::UP, PlayerInteractEvent::LEFT_CLICK_BLOCK);
			$punch->call();
			self::assertSame(!$allowed, $punch->isCancelled());

			foreach($placedItems as $item){
				$click = new PlayerInteractEvent($alice, $item, $stone, null, Facing::UP);
				$click->call();
				self::assertSame($allowed, $click->useItem(), $item->getName());
			}
			$bucket = new PlayerInteractEvent($alice, VanillaItems::BUCKET(), $stone, null, Facing::UP);
			$bucket->call();
			self::assertTrue($bucket->useItem(), "buckets have their own event");

			$explosion = new BlockExplodeEvent($stone, new Position(0, 0, 0, $world), [$stone], 100.0, [$stone]);
			$explosion->call();
			self::assertCount($allowed ? 1 : 0, $explosion->getAffectedBlocks());
			self::assertCount($allowed ? 1 : 0, $explosion->getIgnitions());
			HandlerListManager::global()->unregisterAll();
		}
	}

	public function testPlayableAreaRejectsActionsOutsideItsBounds() : void{
		$world = $this->createStub(World::class);
		$world->method("isLoaded")->willReturn(true);
		$area = CuboidArea::fromBlocks(new Vector3(0, 64, 0), new Vector3(10, 70, 10));
		$policy = new PhasePolicy(allowBlockBreak: true, allowBlockPlace: true, allowBlockInteract: true, playableArea: $area);
		$manager = new ArenaManager();
		$this->createListener($manager)->enable();
		$arena = new TestArena(null, new TestPhase("ingame", policy: $policy), world: $world);
		$alice = new TestPlayer(1, "Alice");
		$manager->registerArena($arena);
		$arena->addPlayer($alice);

		$inside = clone VanillaBlocks::STONE();
		$inside->position($world, 5, 64, 5);
		$outside = clone VanillaBlocks::STONE();
		$outside->position($world, 11, 64, 5);

		$breakIn = new BlockBreakEvent($alice, $inside, VanillaItems::AIR());
		$breakOut = new BlockBreakEvent($alice, $outside, VanillaItems::AIR());
		$breakIn->call();
		$breakOut->call();
		self::assertFalse($breakIn->isCancelled());
		self::assertTrue($breakOut->isCancelled());

		$txCross = new BlockTransaction($world);
		$txCross->addBlockAt(5, 64, 5, VanillaBlocks::STONE());
		$txCross->addBlockAt(11, 64, 5, VanillaBlocks::STONE());
		$placeCross = new BlockPlaceEvent($alice, $txCross, $inside, VanillaItems::AIR());
		$placeCross->call();
		self::assertTrue($placeCross->isCancelled());

		$clickIn = new PlayerInteractEvent($alice, VanillaItems::AIR(), $inside, null, Facing::UP);
		$clickOut = new PlayerInteractEvent($alice, VanillaItems::AIR(), $outside, null, Facing::UP);
		$clickIn->call();
		$clickOut->call();
		self::assertFalse($clickIn->isCancelled());
		self::assertTrue($clickOut->isCancelled());

		$explosion = new BlockExplodeEvent($inside, new Position(5, 64, 5, $world), [$inside, $outside], 100.0, [$inside, $outside]);
		$explosion->call();
		self::assertSame([$inside], $explosion->getAffectedBlocks());
		self::assertSame([$inside], $explosion->getIgnitions());
	}
}
