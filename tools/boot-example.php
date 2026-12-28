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

/*
 * Starts a real server with an example, waits until it is ready and stops it. It fails if anything is logged as an error.
 *
 * Usage: php -d phar.readonly=0 tools/boot-example.php <PocketMine-MP folder, with its vendor/> <example folder>
 */

use pocketmine\utils\Filesystem;
use Symfony\Component\Filesystem\Path;

const BOOT_TIMEOUT_SECONDS = 60;

/**
 * Puts the example and the library in one plugin, as pharynx does.
 */
function buildPlugin(string $example, string $file) : void{
	$phar = new Phar($file);
	$phar->buildFromDirectory($example, '#^' . preg_quote($example, "#") . '/(src|resources|plugin\.yml)#');
	$library = Path::join(dirname(__DIR__), "src");

	/** @var SplFileInfo $source */
	foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($library, FilesystemIterator::SKIP_DOTS)) as $source){
		$phar->addFile($source->getPathname(), "src/" . Path::makeRelative($source->getPathname(), $library));
	}
}

$server = isset($argv[1]) ? realpath($argv[1]) : false;
$example = isset($argv[2]) ? realpath($argv[2]) : false;
if($server === false || $example === false){
	fwrite(STDERR, "Usage: php -d phar.readonly=0 tools/boot-example.php <PocketMine-MP folder> <example folder>\n");
	exit(1);
}

require $server . "/vendor/autoload.php";

$data = Path::join(sys_get_temp_dir(), "ludus-boot-" . getmypid());
mkdir(Path::join($data, "plugins"), recursive: true);
buildPlugin($example, Path::join($data, "plugins", basename($example) . ".phar"));
$port = 20000 + getmypid() % 5000 * 2; // so several can run at once
Filesystem::safeFilePutContents(Path::join($data, "server.properties"), "server-port=$port\nserver-portv6=" . ($port + 1) . "\nenable-query=off\nlevel-type=flat\n");
Filesystem::safeFilePutContents(Path::join($data, "pocketmine.yml"), "auto-report:\n  enabled: false\nauto-updater:\n  enabled: false\n");

$process = proc_open(
	[PHP_BINARY, Path::join($server, "src", "PocketMine.php"), "--no-wizard", "--disable-ansi", "--data=$data", "--plugins=" . Path::join($data, "plugins")],
	[["pipe", "r"], ["pipe", "w"], STDERR],
	$pipes
);
if($process === false){
	fwrite(STDERR, "Can't start the server\n");
	exit(1);
}

stream_set_blocking($pipes[1], false);
$log = "";
$isReady = false;
$deadline = time() + BOOT_TIMEOUT_SECONDS;

while(proc_get_status($process)["running"] && time() < $deadline){
	$log .= stream_get_contents($pipes[1]);
	if(!$isReady && str_contains($log, "Done (")){
		$isReady = true;
		fwrite($pipes[0], "stop\n");
	}
	usleep(100_000);
}

$log .= stream_get_contents($pipes[1]);
proc_terminate($process, 9);
proc_close($process);
Filesystem::recursiveUnlink($data);

echo $log;
$isEnabled = preg_match('/Enabling .+ v[\d.]+/', $log) === 1;
$hasErrors = preg_match('/\/(ERROR|CRITICAL|EMERGENCY)\]/', $log) === 1;
exit($isReady && $isEnabled && !$hasErrors ? 0 : 1);
