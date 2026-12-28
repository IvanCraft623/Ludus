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
 * Puts the code samples of each page of docs/features and docs/advanced in a copy of the Spleef example, in build/docs-samples/, so
 * PHPStan can check them as a reader would have them, and tools/boot-example.php can start them. The line before a sample says where it goes:
 *
 * - "**`src/examples/Spleef/Mode.php`**": a whole file.
 * - "**[`SpleefNpcCommand.php`](../../examples/spleef-full/src/...)**": part of that file, which is the one that is checked.
 * - "... `Spleef.php`:": properties and methods. Those with the name of an existing one replace it.
 * - "At the end of `onEnable()` of `Spleef.php`:", or "At the start of": lines of that method. Also "In the constructor of".
 * - "In the `switch` of `SpleefCommand.php`:": commands.
 * - "In the `JoinSettings` of `SpleefJoinFactory.php`:": calls added to that object.
 * - "At the end of `plugin.yml`:": lines of that file, in `yaml`.
 *
 * A line that starts with "If you also have [maps](maps.md)" is for those who follow both pages, so its sample is only used when they are
 * put together. Two pages that write the same method need one: otherwise, this tool fails.
 *
 * A sample in `diff` changes only some lines of the file. " // ..." separates changes in different places.
 *
 * A paragraph that starts with "Delete `$map` and `loadMap()` from `Spleef.php`" takes them out, once the samples are in.
 *
 * Usage: php tools/build-docs-samples.php [PocketMine-MP folder, with its vendor/, if Composer is not installed here]
 */

require ($argv[1] ?? dirname(__DIR__)) . "/vendor/autoload.php";

use pocketmine\utils\Filesystem;
use pocketmine\utils\Utils;
use Symfony\Component\Filesystem\Path;

/** Pages that continue others, so their samples go first. */
const PREVIOUS_PAGES = [
	"endless-teams" => ["teams-and-roles"],
	"map-editor" => ["maps"],
	"map-voting" => ["maps", "waiting-lobbies"]
];

/** Pages whose samples also have to work in the same plugin, in the order a reader would follow them. */
const COMBINED_PAGES = ["joining", "play-again-and-parties", "maps", "options", "private-games", "waiting-lobbies", "signs", "npcs", "leaderboards", "map-editor", "entities", "recipes", "saving-items", "ways-to-play", "winner-stays", "endless-teams", "combat-and-blocks", "teams-and-roles"];

const PLUGIN_FILE = "plugin.yml";

/**
 * @param array<string, string> $files         path => code
 * @param list<string>          $previousPages names of the pages whose samples are already in
 *
 * @return array<string, string>
 */
function addSamples(array $files, string $page, array $previousPages) : array{
	$text = Filesystem::fileGetContents($page);
	$count = preg_match_all('/^([^\n]+)\n\n```(php|diff)\n(.*?)^```$/ms', $text, $samples, PREG_SET_ORDER);
	if($count !== preg_match_all('/^```(?:php|diff)$/m', $text)){
		throw new RuntimeException("$page: a sample has no line before it that says where it goes");
	}

	foreach($samples as [, $place, $language, $code]){
		if(preg_match('/^If you also have \[[^]]+\]\(([\w-]+)\.md/', $place, $match) === 1 && !isset(array_flip($previousPages)[$match[1]])){
			continue;
		}

		if(preg_match('/^\*\*\[`\w+\.php`\]\(([^)]+)\)\*\*$/', $place, $match) === 1){
			$source = Path::join(dirname($page), $match[1]);
			$parts = explode("/src/examples/SpleefFull/", $source);
			if(count($parts) !== 2){
				continue; // part of another example, which PHPStan already checks
			}
			$path = "src/examples/Spleef/" . $parts[1];
			$files[$path] = str_replace("examples\\SpleefFull", "examples\\Spleef", Filesystem::fileGetContents($source));
			continue;
		}
		if(preg_match('/^\*\*`((?:src|tests)\/[^`]+)`\*\*$/', $place, $match) === 1){
			$files[$match[1]] = $code;
			continue;
		}

		if(preg_match_all('/`(\w+\.php)`/', $place, $names) === 0){
			throw new RuntimeException("$page: \"$place\" does not say in which file the sample goes");
		}
		$name = $names[1][count($names[1]) - 1];
		$paths = array_values(array_filter(array_keys($files), static fn(string $path) : bool => basename($path) === $name));
		if(count($paths) !== 1){
			throw new RuntimeException("$page: there is no file called $name");
		}

		try{
			$files[$paths[0]] = $language === "diff" ? applyDiff($files[$paths[0]], $code) : addSample($files[$paths[0]], $place, $code);
		}catch(RuntimeException $e){
			throw new RuntimeException("$page: \"$place\": " . $e->getMessage());
		}
	}

	preg_match_all('/^At the end of `plugin\.yml`:\n\n```yaml\n(.*?)^```$/ms', $text, $settings);
	foreach($settings[1] as $lines){
		if(!str_contains($files[PLUGIN_FILE], $lines)){
			$files[PLUGIN_FILE] .= $lines;
		}
	}

	preg_match_all('/^Delete (.+) from `(\w+\.php)`/m', $text, $deletions, PREG_SET_ORDER);
	foreach($deletions as [, $members, $name]){
		foreach($files as $path => $file){
			if(basename($path) === $name){
				$files[$path] = deleteMembers($file, $members);
			}
		}
	}

	return $files;
}

/**
 * @param array<string, string> $files path => code
 *
 * @return array<string, string> path and method => code
 */
function getMethods(array $files) : array{
	$methods = [];

	foreach($files as $path => $code){
		preg_match_all('/^\t(?:public|protected|private)[^\n(=]* function (\w+)\(/m', $code, $names);
		foreach($names[1] as $name){
			if(preg_match(getMethodPattern($name), $code, $match) === 1){
				$methods["$path: $name()"] = trim($match[0]);
			}
		}
	}

	return $methods;
}

/**
 * Returns the names of the methods that a page writes for those who also follow another one.
 *
 * @return array<string, true>
 */
function getSharedMethods(string $page) : array{
	preg_match_all('/^If you also have [^\n]+\n\n```php\n(.*?)^```$/ms', Filesystem::fileGetContents($page), $samples);
	preg_match_all('/^(?:public|protected|private)[^\n(=]* function (\w+)\(/m', implode("\n", $samples[1]), $names);

	return array_fill_keys($names[1], true);
}

/**
 * Fails if a page took away what another one had written in a method, without saying how to have both.
 *
 * @param array<string, string> $guide    methods of the guide
 * @param array<string, string> $previous methods with the samples of the previous pages
 * @param array<string, string> $current  the same, with those of this page
 * @param array<string, true>   $shared   names of those that the page writes for both
 */
function checkClashes(string $page, array $guide, array $previous, array $current, array $shared) : void{
	foreach($previous as $name => $code){
		$written = array_diff(explode("\n", $code), explode("\n", $guide[$name] ?? ""));
		$lost = array_diff($written, explode("\n", $current[$name] ?? $code));
		if(count($lost) !== 0 && preg_match('/(\w+)\(\)$/', $name, $match) === 1 && !isset($shared[$match[1]])){
			throw new RuntimeException("$page: another page also writes $name, and this one deletes:\n" . implode("\n", $lost));
		}
	}
}

function deleteMembers(string $file, string $members) : string{
	preg_match_all('/`(\$?\w+)(?:\(\))?`/', $members, $names);

	foreach($names[1] as $name){
		$pattern = str_starts_with($name, '$') ? '/^\tprivate [^\n(]*' . preg_quote($name, "/") . ';\n/m' : getMethodPattern($name);
		$file = (string) preg_replace($pattern, "", $file, 1, $count);
		if($count !== 1){
			throw new RuntimeException("there is no $name to delete");
		}
	}

	return $file;
}

function addSample(string $file, string $place, string $code) : string{
	preg_match_all('/^use [^;(]+;$/m', $code, $imports);
	$code = trim((string) preg_replace('/^use [^;(]+;\n/m', "", $code), "\n");

	$file = addImports($file, $imports[0]);

	if(str_starts_with($code, "case ")){
		return addCases($file, $code);
	}
	if(str_starts_with($code, "->")){
		preg_match('/`(\w+)` of/', $place, $class);
		return insertAfter($file, '/\(new ' . ($class[1] ?? "") . '(\((?:[^()]|(?1))*\))\)/', "\n" . indent($code, 3));
	}
	if(preg_match('/(start |end )?(?:of |In )(?:`(\w+)\(\)`|the (constructor)) of `\w+\.php`/', $place, $method) === 1){
		return addLines($file, isset($method[3]) ? "__construct" : $method[2] ?? "", $code, ($method[1] ?? "") === "start ");
	}

	return addMembers($file, $code);
}

/**
 * @param list<string> $imports
 */
function addImports(string $file, array $imports) : string{
	foreach($imports as $import){
		if(!str_contains($file, "\n$import\n")){
			$file = (string) preg_replace('/^(namespace [^;]+;\n)/m', "$1\n" . addcslashes($import, '\\$'), $file, 1);
		}
	}

	return $file;
}

/**
 * Changes the lines of a diff, wherever they are and whatever their indentation is.
 */
function applyDiff(string $file, string $diff) : string{
	preg_match_all('/^\+(use [^;(]+;)$/m', $diff, $imports);
	$file = addImports($file, $imports[1]);
	$diff = (string) preg_replace('/^\+use [^;(]+;\n(?:\n)?/m', "", $diff);

	foreach(explode(" // ...\n", $diff) as $part){
		$old = $new = [];
		foreach(explode("\n", rtrim($part, "\n")) as $line){
			$code = substr($line, 1);
			if($line === "" || $line[0] !== "+"){
				$old[] = $code;
			}
			if($line === "" || $line[0] !== "-"){
				$new[] = $code;
			}
		}

		$pattern = '/^(\t*)' . implode('\n\1', array_map(static fn(string $line) : string => preg_quote($line, "/"), $old)) . '$/m';
		if(preg_match_all($pattern, $file, $matches) !== 1){
			throw new RuntimeException("these lines must be in the file once, and they are " . count($matches[0]) . " times:\n" . implode("\n", $old));
		}
		$file = str_replace($matches[0][0] . "\n", indent(implode("\n", $new), strlen($matches[1][0])) . "\n", $file);
	}

	return $file;
}

/**
 * Matches a method, with the comment above it. The second group is its body.
 */
function getMethodPattern(string $name) : string{
	return '/^(\t\/\*\*\n(?:\t \*[^\n]*\n)+)?\t(?:abstract |final |static )*(?:public|protected|private) (?:static )?function ' . $name . '\((?:[^\n]*\)[^\n]*\{|\n(?:\t\t[^\n]*\n)*\t\)[^\n]*\{)\n(.*?)^\t\}\n/ms';
}

function addMembers(string $file, string $code) : string{
	$code = indent($code, 1) . "\n";
	preg_match_all('/^\t(?:public|protected|private)[^\n(=]* function (\w+)\(/m', $code, $methods);

	foreach($methods[1] as $name){
		$file = (string) preg_replace(getMethodPattern($name), "", $file, 1);
	}

	preg_match_all('/^\t(?:public|private) const [^\n]+\n/m', $code, $constants);
	foreach($constants[0] as $constant){
		$file = str_replace($constant, "", $file); // several pages write the same one
	}

	return (string) preg_replace('/^\}\n\z/m', "\n" . addcslashes($code, '\\$') . "}\n", $file, 1);
}

function addLines(string $file, string $method, string $code, bool $atStart) : string{
	if(preg_match(getMethodPattern($method), $file, $match, PREG_OFFSET_CAPTURE) !== 1){
		throw new RuntimeException("there is no method called $method()");
	}

	return substr_replace($file, indent($code, 2) . "\n", $match[2][1] + ($atStart ? 0 : strlen($match[2][0])), 0);
}

function addCases(string $file, string $code) : string{
	preg_match_all('/^case [^\n]+:$/m', $code, $cases);
	foreach($cases[0] as $case){
		$file = (string) preg_replace('/^\t\t\t' . preg_quote($case, "/") . '\n(?:\t\t\t\t[^\n]*\n)+/m', "", $file, 1);
	}

	return insertAfter($file, '/switch\([^\n]*\n/', indent($code, 3) . "\n");
}

function insertAfter(string $file, string $pattern, string $code) : string{
	if(preg_match($pattern, $file, $match, PREG_OFFSET_CAPTURE) !== 1){
		throw new RuntimeException("there is nowhere to put the sample");
	}

	return substr_replace($file, $code, $match[0][1] + strlen($match[0][0]), 0);
}

function indent(string $code, int $tabs) : string{
	return (string) preg_replace('/^(?=[^\n])/m', str_repeat("\t", $tabs), $code);
}

$root = dirname(__DIR__);
$output = Path::join($root, "build", "docs-samples");
$example = Path::join($root, "examples", "spleef");
$network = Path::join($root, "examples", "network");
$spleef = [PLUGIN_FILE => Filesystem::fileGetContents(Path::join($example, PLUGIN_FILE))];

/** @var SplFileInfo $file */
foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(Path::join($example, "src"), FilesystemIterator::SKIP_DOTS)) as $file){
	$spleef[Path::makeRelative($file->getPathname(), $example)] = Filesystem::fileGetContents($file->getPathname());
}
if(is_dir($output)){
	Filesystem::recursiveUnlink($output);
}

$pages = [];
foreach(["features", "advanced"] as $directory){
	foreach(Utils::assumeNotFalse(glob(Path::join($root, "docs", $directory, "*.md"))) as $page){
		$pages[basename($page, ".md")] = $page;
	}
}

$builds = ["combined" => COMBINED_PAGES];
foreach(array_keys($pages) as $name){
	$builds[$name] = [...(PREVIOUS_PAGES[$name] ?? []), $name];
}

foreach($builds as $name => $build){
	$files = $spleef;
	$previousPages = [];
	$guide = $previous = getMethods($spleef);
	foreach($build as $page){
		$files = addSamples($files, $pages[$page], $previousPages);
		$current = getMethods($files);
		if(!isset(PREVIOUS_PAGES[$page])){ // it changes those pages on purpose
			checkClashes($page, $guide, $previous, $current, getSharedMethods($pages[$page]));
		}
		$previous = $current;
		$previousPages[] = $page;
	}

	// A namespace for each page, so PHPStan can check all of them at once.
	$namespace = str_replace("-", "", ucwords($name, "-"));
	foreach($files as $path => $code){
		$target = Path::join($output, $name, str_replace("examples/Spleef/", "examples/$namespace/", $path));
		if(!is_dir(dirname($target))){
			mkdir(dirname($target), 0777, true);
		}
		Filesystem::safeFilePutContents($target, (string) preg_replace('/examples\\\\Spleef(?=[\\\\;])/', "examples\\$namespace", $code));
	}

	// The maps and the waiting lobby that the pages tell to add.
	Filesystem::recursiveCopy(Path::join($root, "examples", "spleef-full", "resources"), Path::join($output, $name, "resources"));
	if(str_contains(implode("\n", $files), "use examples\\Network\\")){
		Filesystem::recursiveCopy(Path::join($network, "src", "examples", "Network"), Path::join($output, $name, "src", "examples", "Network"));
	}
}

echo "Built the samples of " . count($pages) . " pages, and " . count(COMBINED_PAGES) . " of them together\n";
