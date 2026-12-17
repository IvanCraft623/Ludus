<?php

declare(strict_types=1);

namespace examples\Practice;

use IvanCraft623\Ludus\join\JoinService;
use IvanCraft623\Ludus\join\JoinSettings;
use IvanCraft623\Ludus\join\LocalMatchmaker;

/**
 * Creates what takes players into a match.
 */
final class PracticeJoinFactory{

	private const MAX_ARENAS = 30;

	public function __construct(private readonly Practice $plugin){
	}

	public function createJoinService() : JoinService{
		$arenaManager = $this->plugin->getArenaManager();

		return new JoinService(
			$arenaManager,
			(new LocalMatchmaker($arenaManager, new PracticeArenaFactory($this->plugin), $this->plugin->getLogger()))->setMaxArenas(self::MAX_ARENAS),
			$this->plugin->getLobby(),
			$this->createJoinSettings(),
			$this->plugin->getLogger()
		);
	}

	private function createJoinSettings() : JoinSettings{
		return (new JoinSettings((new JoinMessenger())->sendResult(...)))
			->setMaxPartySize(1)
			->setPermission(Practice::PERMISSION_JOIN);
	}
}
