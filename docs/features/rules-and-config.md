# Rules and config

## Rules a host can change

Extend [RuleSet](../../src/IvanCraft623/Ludus/gameplay/rule/RuleSet.php) with a property for each thing that can change in a match:

**`src/examples/Spleef/SpleefRules.php`**

```php
<?php

declare(strict_types=1);

namespace examples\Spleef;

use IvanCraft623\Ludus\gameplay\rule\BoolRule;
use IvanCraft623\Ludus\gameplay\rule\EnumRule;
use IvanCraft623\Ludus\gameplay\rule\IntRule;
use IvanCraft623\Ludus\gameplay\rule\RuleSet;

final class SpleefRules extends RuleSet{

	public readonly BoolRule $snowballs;
	public readonly IntRule $countdownSeconds;
	/** @var EnumRule<Tool> */
	public readonly EnumRule $tool;

	public function __construct(){
		$this->snowballs = $this->registerRule(new BoolRule("snowballs", false));
		$this->countdownSeconds = $this->registerRule(new IntRule("countdown-seconds", 15, min: 5, max: 60, step: 5));
		$this->tool = $this->registerRule(new EnumRule("tool", Tool::class, Tool::DIAMOND));
	}
}
```

**`src/examples/Spleef/Tool.php`**

```php
<?php

declare(strict_types=1);

namespace examples\Spleef;

enum Tool{

	case WOODEN;
	case IRON;
	case DIAMOND;
}
```

Create one for each arena. Then:

- **Read or change a rule:** `$rules->countdownSeconds->getValue()` and `setValue(30)`.
- **Take them from your config:** `$rules->readValues($this->getConfig()->getAll())`. Choices are written like `tool: diamond`, and rules that aren't there keep their value.
- **Build a settings menu:** `getRules()` lists them all. An `IntRule` knows its limits and its step, and an `EnumRule` its choices.

A value that isn't allowed throws an `InvalidArgumentException`.

## Config

[ConfigReader](../../src/IvanCraft623/Ludus/config/ConfigReader.php) checks each value as it reads it, and the error names the option that is wrong. Add this to `Spleef.php`:

```php
use IvanCraft623\Ludus\config\ConfigReader;
use IvanCraft623\Ludus\config\InvalidConfigException;

private const DEFAULT_MAX_ARENAS = 10;

private function readMaxArenas() : int{
	$reader = new ConfigReader($this->getConfig()->getAll());

	try{
		$maxArenas = $reader->readInt("max-arenas", default: self::DEFAULT_MAX_ARENAS, min: 1);
		$reader->assertNoUnknownKeys();
	}catch(InvalidConfigException $e){
		$this->getLogger()->warning("Invalid config.yml: " . $e->getMessage());
		return self::DEFAULT_MAX_ARENAS;
	}

	return $maxArenas;
}
```

`assertNoUnknownKeys()` catches typos: it fails if the file, or a section you read, has an option you never read. For a section that another library reads, such as the database settings of [libasynql](https://github.com/poggit/libasynql), use `readArray()`: it gives you the section as it is. For a position, use `readVector3()`.

---

[📚 All pages](../README.md) · Related: [Combat, blocks and kits](combat-and-blocks.md)
