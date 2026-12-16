<?php

declare(strict_types=1);

namespace examples\Ffa;

use IvanCraft623\Ludus\join\JoinService;
use IvanCraft623\Ludus\join\JoinSettings;
use IvanCraft623\Ludus\join\LocalMatchmaker;

/**
 * Creates what takes players into a match.
 */
final class FfaJoinFactory{

	public function __construct(private readonly Ffa $plugin){
	}

	public function createJoinService() : JoinService{
		$arenaManager = $this->plugin->getArenaManager();

		return new JoinService(
			$arenaManager,
			new LocalMatchmaker($arenaManager, new FfaArenaFactory($this->plugin), $this->plugin->getLogger()),
			$this->plugin->getLobby(),
			$this->createJoinSettings(),
			$this->plugin->getLogger()
		);
	}

	private function createJoinSettings() : JoinSettings{
		return (new JoinSettings((new JoinMessenger())->sendResult(...)))
			->setPermission(Ffa::PERMISSION_JOIN);
	}
}
