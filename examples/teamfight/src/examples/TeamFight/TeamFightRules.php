<?php

declare(strict_types=1);

namespace examples\TeamFight;

use IvanCraft623\Ludus\gameplay\rule\BoolRule;
use IvanCraft623\Ludus\gameplay\rule\EnumRule;
use IvanCraft623\Ludus\gameplay\rule\IntRule;
use IvanCraft623\Ludus\gameplay\rule\RuleSet;

/**
 * What a server can change about the game, in config.yml.
 */
final class TeamFightRules extends RuleSet{

	public readonly BoolRule $friendlyFire;
	public readonly IntRule $roundsToWin;
	public readonly IntRule $respawns;
	/** @var EnumRule<Sword> */
	public readonly EnumRule $sword;

	public function __construct(){
		$this->friendlyFire = $this->registerRule(new BoolRule("friendly-fire", false));
		$this->roundsToWin = $this->registerRule(new IntRule("rounds-to-win", 2, min: 1, max: 5));
		$this->respawns = $this->registerRule(new IntRule("respawns", 1, min: 0, max: 10));
		$this->sword = $this->registerRule(new EnumRule("sword", Sword::class, Sword::STONE));
	}
}
