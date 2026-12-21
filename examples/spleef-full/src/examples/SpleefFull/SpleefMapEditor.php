<?php

declare(strict_types=1);

namespace examples\SpleefFull;

use IvanCraft623\Ludus\editor\EditorTool;
use IvanCraft623\Ludus\editor\MapEditorSession;
use IvanCraft623\Ludus\lobby\ServerLobby;
use IvanCraft623\Ludus\map\MapManager;
use IvanCraft623\Ludus\map\SpawnMap;
use IvanCraft623\Ludus\world\SpawnPoint;
use IvanCraft623\Ludus\world\template\WorldTemplateException;
use pocketmine\event\player\PlayerItemUseEvent;
use pocketmine\item\VanillaItems;
use pocketmine\player\Player;
use pocketmine\world\World;
use function count;

final class SpleefMapEditor extends MapEditorSession{

	/** @var list<SpawnPoint> */
	private array $spawns = [];

	/**
	 * @param MapManager<SpawnMap> $maps
	 */
	public function __construct(
		Player $player,
		World $world,
		ServerLobby $lobby,
		private readonly MapManager $maps
	){
		parent::__construct($player, $world, $lobby);
	}

	protected function onOpen() : void{
		$this->registerTool(new EditorTool("add_spawn", 0, VanillaItems::BLAZE_ROD()->setCustomName("Add a spawn"), $this->addSpawn(...)));
		$this->registerTool(new EditorTool("save", 8, VanillaItems::EMERALD()->setCustomName("Save the map"), $this->saveMap(...)));
	}

	private function addSpawn(PlayerItemUseEvent $event) : void{
		$player = $event->getPlayer();

		$this->spawns[] = SpawnPoint::fromLocation($player->getLocation());
		$player->sendMessage("Spawns: " . count($this->spawns));
	}

	private function saveMap(PlayerItemUseEvent $event) : void{
		$player = $event->getPlayer();
		if(count($this->spawns) === 0){
			$player->sendMessage("Add a spawn first.");
			return;
		}

		try{
			$this->closeAndSaveMap($this->maps, new SpawnMap($this->getWorld()->getFolderName(), $this->spawns));
			$player->sendMessage("The map is ready to play.");
		}catch(WorldTemplateException $e){
			$player->sendMessage("Could not save the map: " . $e->getMessage());
		}
	}
}
