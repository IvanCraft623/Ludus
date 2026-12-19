<?php

declare(strict_types=1);

namespace examples\Maze;

use examples\Maze\phase\CountdownPhase;
use IvanCraft623\Ludus\arena\BaseArena;
use IvanCraft623\Ludus\arena\phase\ArenaPhase;
use IvanCraft623\Ludus\lobby\ServerLobby;
use IvanCraft623\Ludus\option\JoinProperties;
use pocketmine\player\GameMode;
use pocketmine\player\Player;
use pocketmine\world\World;
use Ramsey\Uuid\UuidInterface;

final class MazeArena extends BaseArena{

	public const MAX_PLAYERS = 8;

	private readonly MazeLayout $layout;

	public function __construct(
		UuidInterface $uniqueId,
		ServerLobby $lobby,
		private readonly MazeSize $size,
		private readonly World $world
	){
		parent::__construct($uniqueId, $lobby);
		$this->layout = new MazeLayout($world->getSeed(), $size);
	}

	public function getLayout() : MazeLayout{
		return $this->layout;
	}

	public function getMaxPlayers() : int{
		return self::MAX_PLAYERS;
	}

	public function getJoinProperties() : JoinProperties{
		return parent::getJoinProperties()->setOption($this->size);
	}

	public function getWorld() : World{
		return $this->world;
	}

	public function teleportToStart(Player $player) : bool{
		return $player->teleport($this->layout->getStart()->toLocation($this->world));
	}

	protected function createInitialPhase() : ArenaPhase{
		return new CountdownPhase($this);
	}

	protected function spawnPlayer(Player $player) : bool{
		if(!$this->teleportToStart($player)){
			return false;
		}

		$this->resetPlayer($player, GameMode::ADVENTURE);

		return true;
	}
}
