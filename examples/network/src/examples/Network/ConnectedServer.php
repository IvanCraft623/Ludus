<?php

declare(strict_types=1);

namespace examples\Network;

use IvanCraft623\Ludus\join\network\MessageChannel;
use IvanCraft623\Ludus\join\network\ServerAddress;
use function array_pop;
use function explode;
use function fclose;
use function feof;
use function fread;
use function fwrite;
use function stream_set_blocking;
use function strlen;
use function substr;

/**
 * A server connected to the service: the other end of a {@see SocketChannel}.
 */
final class ConnectedServer implements MessageChannel{

	private const MAX_WAITING_BYTES = 1048576;

	/** Where its players connect, or null in a lobby. */
	public ?ServerAddress $address = null;

	/** @var array<string, true> the games it has, as keys. Each plugin has its own connection */
	public array $gameIds = [];

	private string $incoming = "";
	private string $outgoing = "";

	/**
	 * @param resource $socket
	 */
	public function __construct(
		public readonly mixed $socket,
		public readonly string $name
	){
		stream_set_blocking($socket, false);
	}

	public function send(string $message) : void{
		$this->outgoing .= $message . "\n";
	}

	/**
	 * Sends what was waiting.
	 */
	public function flush() : void{
		if($this->outgoing !== ""){
			$this->outgoing = substr($this->outgoing, (int) @fwrite($this->socket, $this->outgoing));
		}
	}

	/**
	 * @return ?list<string> messages that arrived, or null if it is no longer connected
	 */
	public function read() : ?array{
		$this->incoming .= (string) @fread($this->socket, 65536);
		if(feof($this->socket) || strlen($this->incoming) > self::MAX_WAITING_BYTES || strlen($this->outgoing) > self::MAX_WAITING_BYTES){
			return null;
		}

		$messages = explode("\n", $this->incoming);
		$this->incoming = array_pop($messages);

		return $messages;
	}

	public function close() : void{
		fclose($this->socket);
	}
}
