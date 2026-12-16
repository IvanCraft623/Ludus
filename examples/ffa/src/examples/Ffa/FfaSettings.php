<?php

declare(strict_types=1);

namespace examples\Ffa;

use IvanCraft623\Ludus\config\ConfigReader;
use IvanCraft623\Ludus\config\InvalidConfigException;

final readonly class FfaSettings{

	public function __construct(
		public float $spawnProtectionSeconds,
		public float $combatSeconds,
		public int $announceStreakEvery
	){
	}

	/**
	 * @param array<mixed> $data
	 * @throws InvalidConfigException
	 */
	public static function fromArray(array $data) : self{
		$reader = new ConfigReader($data);
		$settings = new self(
			$reader->readFloat("spawn-protection-seconds", min: 0.0),
			$reader->readFloat("combat-seconds", min: 0.0),
			$reader->readInt("announce-streak-every", min: 1)
		);

		$reader->assertNoUnknownKeys();

		return $settings;
	}
}
