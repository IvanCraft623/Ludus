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
use IvanCraft623\Ludus\option\TestMode;
use IvanCraft623\Ludus\testing\TestPlayer;
use PHPUnit\Framework\TestCase;

final class OptionVotesTest extends TestCase{

	public function testCountsOneVotePerPlayer() : void{
		/** @var OptionVotes<TestMode> $votes */
		$votes = new OptionVotes($players = new ArenaPlayers(), static fn(int $min, int $max) : int => $min);
		$alice = new TestPlayer(1, "Alice");
		$bob = new TestPlayer(2, "Bob");
		$charlie = new TestPlayer(3, "Charlie");
		foreach([$alice, $bob, $charlie] as $player){
			$players->addActivePlayer($player);
		}

		$votes->setVote($alice, TestMode::DUOS);
		$votes->setVote($bob, TestMode::SOLO);
		$votes->setVote($charlie, TestMode::DUOS);
		self::assertSame(TestMode::DUOS, $votes->getVote($alice));
		self::assertSame(2, $votes->getVoteCount(TestMode::DUOS));
		self::assertSame(TestMode::DUOS, $votes->selectWinner(TestMode::cases()));

		$votes->setVote($charlie, TestMode::SOLO);
		self::assertSame(TestMode::SOLO, $votes->selectWinner(TestMode::cases()));

		$votes->removeVote($bob);
		self::assertNull($votes->getVote($bob));

		$votes->clear();
		self::assertNull($votes->getVote($alice));
	}

	public function testVotesForOptionsThatCannotWinAreIgnored() : void{
		/** @var OptionVotes<TestMode> $votes */
		$votes = new OptionVotes($players = new ArenaPlayers());
		$player = new TestPlayer(1);

		$players->addActivePlayer($player);
		$votes->setVote($player, TestMode::DUOS);
		self::assertSame(TestMode::SOLO, $votes->selectWinner([TestMode::SOLO]));
	}

	public function testTheVoteOfWhoeverLeavesDoesNotCount() : void{
		$players = new ArenaPlayers();
		/** @var OptionVotes<TestMode> $votes */
		$votes = new OptionVotes($players);
		$alice = new TestPlayer(1);
		$players->addActivePlayer($alice);
		$votes->setVote($alice, TestMode::DUOS);

		$players->detachPlayer($alice, static fn() => null);
		self::assertSame(0, $votes->getVoteCount(TestMode::DUOS));

		$votes->setVote($alice, TestMode::DUOS);
		self::assertSame(0, $votes->getVoteCount(TestMode::DUOS), "their menu was still open");
	}
}
