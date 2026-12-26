# Teams and roles

A **team** is who you play with. A **role** is what you can do: the murderer, the healer, whoever is it.

[Team Fight](../../examples/teamfight/README.md) is a complete game with teams, respawns and rounds.

## Teams

[TeamManager](../../src/IvanCraft623/Ludus/gameplay/team/TeamManager.php) balances the teams, and tries to keep each party on the same one. Add this to `SpleefArena.php`:

```php
use IvanCraft623\Ludus\gameplay\team\Team;
use IvanCraft623\Ludus\gameplay\team\TeamManager;

public readonly TeamManager $teams;

public function assignTeams() : void{
	foreach($this->teams->assignGroups($this->getPlayers()->getGroups()) as $player){
		$this->removePlayer($player); // there was no room on any team
	}
}

/**
 * Whether everyone who is left is on the same team.
 */
public function isOneTeamLeft() : bool{
	$teams = 0;
	foreach($this->teams->getTeams() as $team){
		$teams += $this->teams->isAlive($team) ? 1 : 0;
	}

	return $teams <= 1;
}
```

In the constructor of `SpleefArena.php`:

```php
$this->teams = new TeamManager($this->getPlayers(), [
	new Team("red", 2, "Red", TextFormat::RED),
	new Team("blue", 2, "Blue", TextFormat::BLUE)
]);
```

At the start of `start()` of `IngamePhase.php`:

```php
$this->arena->assignTeams();
```

And the match ends when one team is left. In `IngamePhase.php`:

```diff
-if(count($alive) > 1){
+if(!$this->arena->isOneTeamLeft()){
```

To stop friendly fire, let players fight in the [policy](../guide/3-phases.md#playing), with `allowPvp: true`, and add this to `IngameEventHandler.php`:

```php
use pocketmine\event\entity\EntityDamageByEntityEvent;

public function onEntityDamage(EntityDamageEvent $event) : void{
	$victim = $event->getEntity();
	$attacker = $event instanceof EntityDamageByEntityEvent ? $event->getDamager() : null;

	if($victim instanceof Player && $attacker instanceof Player && $this->arena->teams->areTeammates($victim, $attacker)){
		$event->cancel();
	}
}
```

If you also have [kill credit](combat-and-blocks.md#kill-credit), only the hits of rivals count. In `IngameEventHandler.php`:

```php
public function onEntityDamage(EntityDamageEvent $event) : void{
	$victim = $event->getEntity();
	$attacker = $event instanceof EntityDamageByEntityEvent ? $event->getDamager() : null;
	if(!$victim instanceof Player || !$attacker instanceof Player){
		return;
	}

	if($this->arena->teams->areTeammates($victim, $attacker)){
		$event->cancel();
	}else{
		$this->arena->combat->recordHit($victim, $attacker);
	}
}
```

Whoever dies is out, as if they fell. Add this to `IngameEventHandler.php`:

```php
public function onPlayerDeath(EntityDamageEvent $event, Player $victim, ?Player $killer) : void{
	$event->cancel(); // no death screen
	$this->arena->eliminate($victim);
}
```

- A player who becomes a spectator stays in their team, and so does one who [disconnects and comes back](recipes.md#coming-back-after-a-disconnect).
- A party is split if it doesn't fit in a team. If everyone came in one, split it yourself, or they can all be on the same team.
- To choose a player's team yourself, use `setTeam()` before `assignGroups()`. Their party follows them if there is room.
- With many teams, such as duos, create them without any in the constructor, and call `registerTeam()` in `assignTeams()` only for those you need. Otherwise, everyone would get their own.

For a game that never ends, see [Endless teams](endless-teams.md).

### The whole team wins

Also those who are already out. Change these lines of `EndingPhase.php`:

```diff
 public function start() : void{
 	$winner = $this->winner;
+	$team = $winner === null ? null : $this->arena->teams->getTeamByPlayer($winner);
 // ...
-		$player->sendTitle(match($winner){
-			null => TextFormat::GRAY . "Nobody won",
-			$player => TextFormat::GOLD . "You won!",
-			default => TextFormat::YELLOW . $winner->getName() . " won!"
+		$player->sendTitle(match(true){
+			$team === null => TextFormat::GRAY . "Nobody won",
+			$team->hasMember($player) => TextFormat::GOLD . "Your team won!",
+			default => $team->getColorPrefix() . $team->getDisplayName() . " won!"
 		});
 // ...
-	$this->arena->notifyMatchEnd($winner === null ? [] : [$winner]);
+	$this->arena->notifyMatchEnd($team === null ? [] : $team->getMembers());
```

### Respawns and rounds

The order matters. [TeamFightArena](../../examples/teamfight/src/examples/TeamFight/TeamFightArena.php) does it like this:

1. **When the match starts,** `assignGroups()` first. Only then does `getTeamByPlayer($player)` know their team, and `getSpawn()` of the team where they appear.
2. **When someone dies,** `setRespawning($player, true)` if they come back in this round, or `moveToSpectators($player)` if they are out. `isAlive($team)` also counts those who are respawning.
3. **When they come back,** `setRespawning($player, false)`, and then teleport them and give them their kit.
4. **When a round starts,** go through `getMembers()` of each team: `moveToActivePlayers($player)` for those who were out, and the same as in step 3 for everyone.

## Roles

The roles are an enum of yours:

**`src/examples/Spleef/Role.php`**

```php
<?php

declare(strict_types=1);

namespace examples\Spleef;

enum Role{

	case DIGGER;
	case GUARD;
}
```

A [RoleManager](../../src/IvanCraft623/Ludus/gameplay/RoleManager.php) remembers who has which one. Add it to `SpleefArena.php`:

```php
use IvanCraft623\Ludus\gameplay\RoleManager;

/** @var RoleManager<Role> */
public readonly RoleManager $roles;
```

In the constructor of `SpleefArena.php`:

```php
$this->roles = new RoleManager($this->getPlayers());
```

| Method | What it does |
|---|---|
| `setRole($player, Role::GUARD)` | Gives a role |
| `getRole($player)` | Their role, or `null` if they have none |
| `getPlayersWithRole(Role::GUARD)` | Everyone with that role, also those who are out |
| `getActivePlayersWithRole(Role::GUARD)` | Only those still playing |
| `clear()` | Takes everyone's role, for example before giving new ones in the next round |

Whoever leaves loses their role after your `onPlayerLeave()`, unless [they can come back](recipes.md#coming-back-after-a-disconnect).

## Spawns for each team or role

Give each role its own spawns with a [GroupSpawnSelector](../../src/IvanCraft623/Ludus/gameplay/spawn/GroupSpawnSelector.php). Add this to `SpleefArena.php`:

```php
use IvanCraft623\Ludus\gameplay\spawn\GroupSpawnSelector;
use IvanCraft623\Ludus\world\SpawnPoint;

/**
 * @param non-empty-list<SpawnPoint> $diggerSpawns
 * @param non-empty-list<SpawnPoint> $guardSpawns
 */
private function createRoleSpawnSelector(array $diggerSpawns, array $guardSpawns) : SpawnSelector{
	$diggers = new ShuffledSpawnSelector($this->world, $diggerSpawns);
	$guards = new ShuffledSpawnSelector($this->world, $guardSpawns);

	return new GroupSpawnSelector(fn(Player $player) => $this->roles->getRole($player) === Role::GUARD ? $guards : $diggers);
}
```

Set it as the `$spawnSelector` of the arena once everyone has a role. Create the selectors outside the function, as here: each one remembers which spawns it has already used. For teams, ask the `TeamManager` instead.

---

[📚 All pages](../README.md) · Related: [Combat, blocks and kits](combat-and-blocks.md)
