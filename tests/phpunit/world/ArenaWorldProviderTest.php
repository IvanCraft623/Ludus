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

namespace IvanCraft623\Ludus\world;

use IvanCraft623\Ludus\world\provider\ArenaWorldData;
use IvanCraft623\Ludus\world\provider\ArenaWorldProvider;
use IvanCraft623\Ludus\world\provider\GeneratedWorldProvider;
use IvanCraft623\Ludus\world\provider\TemplateWorldProvider;
use IvanCraft623\Ludus\world\template\WorldTemplate;
use PHPUnit\Framework\TestCase;
use pocketmine\math\Vector3;
use pocketmine\nbt\tag\CompoundTag;
use pocketmine\world\format\Chunk;
use pocketmine\world\format\io\ChunkData;
use pocketmine\world\format\io\LoadedChunkData;
use pocketmine\world\format\io\WorldData;
use pocketmine\world\format\io\WorldProvider;
use pocketmine\world\generator\Flat;
use pocketmine\world\WorldCreationOptions;

final class ArenaWorldProviderTest extends TestCase{

	private const FLIGHT_CHUNKS = 5000;

	/** @var array<string, int> "x:z" => how many times the map was read */
	private array $reads = [];

	public function testEveryMatchStartsWithTheMap() : void{
		$template = $this->createTemplate(["0:0" => $this->createChunk(7)]);
		$first = new TemplateWorldProvider("/virtual/a", "Snow", $template);
		$second = new TemplateWorldProvider("/virtual/b", "Snow", $template);

		$first->saveChunk(0, 0, $this->createChunk(9), Chunk::DIRTY_FLAG_BLOCKS);

		self::assertSame(9, $this->readBlock($first, 0, 0));
		self::assertSame(7, $this->readBlock($second, 0, 0));
		self::assertSame(["0:0" => 1], $this->reads);
		self::assertSame("Snow", $first->getWorldData()->getName());
	}

	public function testChestsAndEntitiesComeBack() : void{
		$provider = new TemplateWorldProvider("/virtual/a", "Snow", $this->createTemplate(["0:0" => $this->createChunk(7)]));
		$chest = CompoundTag::create()->setString("id", "Chest");
		$hat = CompoundTag::create()->setString("id", "Hat");
		$coin = CompoundTag::create()->setString("id", "Coin");

		$provider->saveChunk(0, 0, $this->createChunk(7, [$hat, $coin], [$chest]), Chunk::DIRTY_FLAGS_NONE);

		$chunk = $this->loadChunk($provider, 0, 0);
		self::assertTrue($chunk->isPopulated());
		self::assertEquals([$hat, $coin], $chunk->getEntityNBT());
		self::assertEquals([$chest], $chunk->getTileNBT());
	}

	public function testAnEntityOfTheMapDoesNotComeBackAfterItDies() : void{
		$provider = new TemplateWorldProvider("/virtual/a", "Snow", $this->createTemplate(["0:0" => $this->createChunk(7, [CompoundTag::create()])]));

		$provider->saveChunk(0, 0, $this->createChunk(7), Chunk::DIRTY_FLAGS_NONE);

		self::assertSame([], $this->loadChunk($provider, 0, 0)->getEntityNBT());
	}

	public function testAnEntityThatWalkedAwayIsNotDuplicated() : void{
		$provider = new TemplateWorldProvider("/virtual/a", "Snow", $this->createTemplate(["0:0" => $this->createChunk(7)]));

		$provider->saveChunk(0, 0, $this->createChunk(7, [CompoundTag::create()]), Chunk::DIRTY_FLAGS_NONE);
		$provider->saveChunk(0, 0, $this->createChunk(7), Chunk::DIRTY_FLAGS_NONE);

		self::assertSame([], $this->loadChunk($provider, 0, 0)->getEntityNBT());
	}

	public function testFlyingAwayLeavesNothingInMemory() : void{
		$template = $this->createTemplate(["0:0" => $this->createChunk(7)]);
		$provider = new TemplateWorldProvider("/virtual/a", "Snow", $template);

		for($chunkX = 0; $chunkX < self::FLIGHT_CHUNKS; $chunkX++){
			$provider->saveChunk($chunkX, 0, $this->loadChunk($provider, $chunkX, 0), Chunk::DIRTY_FLAGS_NONE);
		}

		self::assertSame(0, $provider->getCopyCount());
		self::assertSame(1, $template->getLoadedChunkCount());
	}

	public function testAGeneratedWorldHasALimit() : void{
		$options = WorldCreationOptions::create()->setGeneratorClass(Flat::class)->setSeed(5)->setSpawnPosition(new Vector3(160, 70, -160));
		$provider = new GeneratedWorldProvider("/virtual/a", ArenaWorldData::fromOptions("maze", $options), 2);

		self::assertSame(5, $provider->getWorldData()->getSeed());
		foreach([[10, -10], [12, -12], [8, -8]] as [$chunkX, $chunkZ]){
			self::assertNull($provider->loadChunk($chunkX, $chunkZ), "PocketMine-MP generates it");
		}
		for($chunkX = 13; $chunkX < self::FLIGHT_CHUNKS; $chunkX++){
			self::assertSame([], $this->loadChunk($provider, $chunkX, -10)->getSubChunks());
		}

		$provider->saveChunk(10, -10, $this->createChunk(9), Chunk::DIRTY_FLAGS_ALL);
		self::assertSame(9, $this->readBlock($provider, 10, -10), "It is not generated twice");
	}

	/**
	 * @param list<CompoundTag> $entities
	 * @param list<CompoundTag> $tiles
	 */
	private function createChunk(int $blockStateId, array $entities = [], array $tiles = []) : ChunkData{
		$chunk = new Chunk([], true);
		$chunk->setBlockStateId(1, 20, 1, $blockStateId);

		return new ChunkData($chunk->getSubChunks(), true, $entities, $tiles);
	}

	private function loadChunk(ArenaWorldProvider $provider, int $chunkX, int $chunkZ) : ChunkData{
		$chunk = $provider->loadChunk($chunkX, $chunkZ);
		self::assertNotNull($chunk);

		return $chunk->getData();
	}

	private function readBlock(ArenaWorldProvider $provider, int $chunkX, int $chunkZ) : int{
		$chunk = $this->loadChunk($provider, $chunkX, $chunkZ);

		return (new Chunk($chunk->getSubChunks(), true))->getBlockStateId(1, 20, 1);
	}

	/**
	 * @param array<string, ChunkData> $chunks "x:z" => chunk
	 */
	private function createTemplate(array $chunks, string $generator = "flat") : WorldTemplate{
		$data = $this->createStub(WorldData::class);
		$data->method("getGenerator")->willReturn($generator);
		$data->method("getSpawn")->willReturn(new Vector3(0, 64, 0));
		$map = $this->createStub(WorldProvider::class);
		$map->method("getWorldData")->willReturn($data);
		$map->method("loadChunk")->willReturnCallback(function(int $chunkX, int $chunkZ) use ($chunks) : ?LoadedChunkData{
			$this->reads["$chunkX:$chunkZ"] = ($this->reads["$chunkX:$chunkZ"] ?? 0) + 1;
			$chunk = $chunks["$chunkX:$chunkZ"] ?? null;

			return $chunk === null ? null : new LoadedChunkData($chunk, false, LoadedChunkData::FIXER_FLAG_NONE);
		});

		return new WorldTemplate($map);
	}

	public function testNothingIsEverGeneratedOnAMap() : void{
		$chunk = $this->createChunk(7);
		$template = $this->createTemplate(["0:0" => new ChunkData($chunk->getSubChunks(), false, [], [])], "generator_of_another_server");
		$provider = new TemplateWorldProvider("/virtual/a", "Snow", $template);

		self::assertTrue($this->loadChunk($provider, 0, 0)->isPopulated());
		self::assertSame("flat", $provider->getWorldData()->getGenerator());
	}
}
