<?php

declare(strict_types=1);

namespace examples\Maze;

use IvanCraft623\Ludus\join\JoinService;
use IvanCraft623\Ludus\join\JoinSettings;
use IvanCraft623\Ludus\join\LocalMatchmaker;

/**
 * Creates what takes players into a match.
 */
final class MazeJoinFactory{

	private const MAX_ARENAS = 20;

	public function __construct(private readonly Maze $plugin){
	}

	public function createJoinService() : JoinService{
		$arenaManager = $this->plugin->getArenaManager();

		return new JoinService(
			$arenaManager,
			(new LocalMatchmaker($arenaManager, new MazeArenaFactory($this->plugin), $this->plugin->getLogger()))->setMaxArenas(self::MAX_ARENAS),
			$this->plugin->getLobby(),
			$this->createJoinSettings(),
			$this->plugin->getLogger()
		);
	}

	private function createJoinSettings() : JoinSettings{
		return (new JoinSettings((new JoinMessenger())->sendResult(...)))
			->setMaxPartySize(MazeArena::MAX_PLAYERS)
			->setPermission(Maze::PERMISSION_JOIN);
	}
}
