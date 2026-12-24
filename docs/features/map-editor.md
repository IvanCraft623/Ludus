# Map editor

Set up maps with tools in the hotbar, instead of writing coordinates by hand. This page continues [Several maps](maps.md).

## The permission for staff

The editor is for staff. Add a permission to `Spleef.php`, if you don't have it yet:

```php
public const PERMISSION_MANAGE = "spleef.manage";
```

At the end of `plugin.yml`:

```yaml
  spleef.manage:
    default: op
```

## The tools

Extend [MapEditorSession](../../src/IvanCraft623/Ludus/editor/MapEditorSession.php) and register one tool for each thing to set up. The player enters the world in creative with them:

**[`SpleefMapEditor.php`](../../examples/spleef-full/src/examples/SpleefFull/SpleefMapEditor.php)**

```php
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
	// ...
	try{
		$this->closeAndSaveMap($this->maps, new SpawnMap($this->getWorld()->getFolderName(), $this->spawns));
		$player->sendMessage("The map is ready to play.");
	// ...
}
```

## Open it

One [MapEditorManager](../../src/IvanCraft623/Ludus/editor/MapEditorManager.php) keeps track of who is editing. `/spleefeditor open Desert` opens the world `worlds/Desert`, and `/spleefeditor close` ends it:

**[`SpleefEditorCommand.php`](../../examples/spleef-full/src/examples/SpleefFull/SpleefEditorCommand.php)**

```php
$refusal = $this->editors->openSession(new SpleefMapEditor($player, $world, $this->lobby, $this->maps));
if($refusal !== null){
	$player->sendMessage(match($refusal){
		MapEditorRefusal::DEFAULT_WORLD => "$worldName is the default world of the server. Edit a copy of it.",
		MapEditorRefusal::ALREADY_EDITED => "Someone is already editing $worldName.",
		MapEditorRefusal::SPAWN_NOT_GENERATED => "The spawn of $worldName is in a place that was never generated.",
		MapEditorRefusal::TELEPORT_CANCELLED => "You can't go to $worldName now."
	});
}
```

Add this to `Spleef.php`:

```php
use IvanCraft623\Ludus\editor\MapEditorManager;

private MapEditorManager $editors;

private function enableEditor() : void{
	$this->editors->enable();
	$this->getServer()->getCommandMap()->register(self::PREFIX, new SpleefEditorCommand($this, $this->editors, $this->maps, $this->lobby));
}
```

At the end of `onLoad()` of `Spleef.php`:

```php
$this->editors = new MapEditorManager($this);
```

At the end of `onEnable()` of `Spleef.php`:

```php
$this->enableEditor();
```

At the start of `onDisable()` of `Spleef.php`:

```php
$this->editors->disable();
```

> ⚠️ **Opening the editor deletes what the player was carrying**, and closing it doesn't give it back. If they have items outside, [save them](saving-items.md).

`closeSession()` takes the player back to the lobby and unloads the world. It also happens if they disconnect, and when `closeAndSaveMap()` saves the map.

## Common mistakes

- **Signs and NPCs stay closed after you save the first map:** they don't know about it. Call `notifyAvailabilityChange()` of the [ArenaManager](../../src/IvanCraft623/Ludus/arena/ArenaManager.php).
- **Editing a map that players use:** running matches don't change. Saving replaces the map for the next ones.
- **A world with a name the map can't have:** only letters, numbers, `_` and `-`. It's checked before the editor closes, so nothing is lost.
- **Editing the default world of the server:** `openSession()` returns `MapEditorRefusal::DEFAULT_WORLD`, because closing the editor unloads its world. Work on a copy with another name.

---

[📚 All pages](../README.md) · Previous: [Several maps](maps.md)
