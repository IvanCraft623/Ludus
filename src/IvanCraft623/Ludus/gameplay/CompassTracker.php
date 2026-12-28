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

namespace IvanCraft623\Ludus\gameplay;

use IvanCraft623\Ludus\arena\ArenaPlayers;
use pocketmine\player\Player;
use pocketmine\world\Position;
use WeakMap;

/**
 * Points players' compasses at a target position by syncing their client world spawn point, and restores the real spawn
 * when they leave or when reset.
 */
final class CompassTracker{

	/** @var WeakMap<Player, true> players whose client compass is currently redirected */
	private WeakMap $tracked;

	public function __construct(ArenaPlayers $players){
		$this->tracked = new WeakMap();
		$players->getPostLeaveHooks()->add(fn(Player $player, bool $wasSpectator) => $this->reset($player));
	}

	/**
	 * Finds the nearest candidate in the same world, ignoring the player themselves.
	 *
	 * @param iterable<Player> $candidates
	 */
	public function findNearest(Player $player, iterable $candidates) : ?Player{
		$position = $player->getPosition();
		$world = $position->getWorld();
		$nearest = null;
		$nearestDistance = 0.0; //squared blocks

		foreach($candidates as $candidate){
			if($candidate === $player){
				continue;
			}

			$candidatePosition = $candidate->getPosition();
			if($candidatePosition->getWorld() !== $world){
				continue;
			}

			$distance = $position->distanceSquared($candidatePosition);
			if($nearest === null || $distance < $nearestDistance){
				$nearest = $candidate;
				$nearestDistance = $distance;
			}
		}

		return $nearest;
	}

	/**
	 * Points the player's compass needle toward this position without changing the server's world spawn.
	 */
	public function pointAt(Player $player, Position $target) : void{
		$this->tracked[$player] = true;
		if($player->isConnected()){
			$player->getNetworkSession()->syncWorldSpawnPoint($target);
		}
	}

	/**
	 * Restores the player's compass to their world's real spawn point, if it was redirected.
	 */
	public function reset(Player $player) : void{
		if(!isset($this->tracked[$player])){
			return;
		}

		unset($this->tracked[$player]);
		if($player->isConnected()){
			$player->getNetworkSession()->syncWorldSpawnPoint($player->getWorld()->getSpawnLocation());
		}
	}

	/**
	 * Restores every redirected compass back to its world's real spawn point.
	 */
	public function resetAll() : void{
		$players = [];
		foreach($this->tracked as $player => $_){
			$players[] = $player;
		}

		foreach($players as $player){
			$this->reset($player);
		}
	}
}
