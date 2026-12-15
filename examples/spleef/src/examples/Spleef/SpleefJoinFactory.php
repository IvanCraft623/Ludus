<?php

declare(strict_types=1);

namespace examples\Spleef;

use IvanCraft623\Ludus\join\JoinService;
use IvanCraft623\Ludus\join\JoinSettings;
use IvanCraft623\Ludus\join\LocalMatchmaker;

/**
 * Creates what takes players into a match.
 */
final class SpleefJoinFactory{

	private const MAX_ARENAS = 20;

	private readonly LocalMatchmaker $matchmaker;
	private readonly JoinSettings $settings;

	public function __construct(private readonly Spleef $plugin){
		$this->matchmaker = (new LocalMatchmaker($plugin->getArenaManager(), new SpleefArenaFactory($plugin), $plugin->getLogger()))
			->setMaxArenas(self::MAX_ARENAS);
		$this->settings = $this->createJoinSettings();
	}

	public function createJoinService() : JoinService{
		return new JoinService(
			$this->plugin->getArenaManager(),
			$this->matchmaker,
			$this->plugin->getLobby(),
			$this->settings,
			$this->plugin->getLogger()
		);
	}

	private function createJoinSettings() : JoinSettings{
		return (new JoinSettings((new JoinMessenger())->sendResult(...)))
			->setMaxPartySize(SpleefArena::MAX_PLAYERS)
			->setPermission(Spleef::PERMISSION_JOIN);
	}
}
