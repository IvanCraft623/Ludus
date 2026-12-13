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

namespace IvanCraft623\Ludus\editor;

use IvanCraft623\Ludus\item\ItemTag;
use IvanCraft623\Ludus\map\Map;
use IvanCraft623\Ludus\map\MapManager;
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\player\PlayerItemUseEvent;
use pocketmine\item\Item;
use pocketmine\item\VanillaItems;

final class TestEditorSession extends MapEditorSession{

	public int $uses = 0;
	public int $blockBreaks = 0;

	protected function onOpen() : void{
		$this->registerTool(new EditorTool(
			"spawn",
			0,
			VanillaItems::STICK(),
			function(PlayerItemUseEvent $event) : void{
				$this->uses++;
			},
			function(BlockBreakEvent $event) : void{
				$this->blockBreaks++;
			}
		));
	}

	/**
	 * @template TMap of Map
	 *
	 * @param MapManager<TMap> $maps
	 * @param TMap             $map
	 */
	public function save(MapManager $maps, Map $map) : void{
		$this->closeAndSaveMap($maps, $map);
	}

	public static function createToolItem() : Item{
		return ItemTag::setString(VanillaItems::STICK(), self::TAG_TOOL_ID, "spawn");
	}
}
