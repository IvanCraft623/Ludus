# A matchmaking service

The part that isn't a plugin when your [matches are on several servers](../../docs/advanced/several-servers.md): a small program that knows every server and finds a match for each group.

- [SocketChannel](src/examples/Network/SocketChannel.php) goes in your plugins: it connects them to the service.
- [MatchmakingService](src/examples/Network/MatchmakingService.php) is the service. [MatchFinder](src/examples/Network/MatchFinder.php) chooses the matches.

## Run it

You need [Composer](https://getcomposer.org) and the PHP that you use for PocketMine-MP, because the service uses some of its classes. From this folder:

```bash
composer install --no-dev
php matchmaker.php 10.0.0.1:19300
```

Use an address of your private network. There is no password, so nobody else must reach it: see [Keep it safe](../../docs/advanced/matchmaking-service.md#keep-it-safe).

## What it does

- Passes on to the lobbies what each game says, so their menus and signs are up to date.
- Asks the best server to hold places, and the next one if it refuses or doesn't answer in 2 seconds.
- Remembers each answer for as long as the places are held. If the answer is lost, it repeats it. If the group doesn't go, it frees the places.
- Limits how often each account can search and create matches.

It keeps nothing on disk. If it restarts, whoever was waiting is still in the search.
