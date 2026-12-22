<?php

declare(strict_types=1);

namespace examples\Network;

use IvanCraft623\Ludus\join\network\MessageChannel;
use function array_pop;
use function explode;
use function fclose;
use function feof;
use function fread;
use function fwrite;
use function microtime;
use function stream_set_blocking;
use function stream_socket_client;
use function substr;
use const STREAM_CLIENT_ASYNC_CONNECT;

/**
 * Talks to the service over TCP, with one message per line.
 */
final class SocketChannel implements MessageChannel{

	private const RETRY_SECONDS = 2.0;

	/** @var ?resource */
	private $socket = null;

	private string $incoming = "";
	private string $outgoing = "";
	private float $nextAttempt = 0.0;

	public function __construct(private readonly string $address){
	}

	public function send(string $message) : void{
		if($this->socket !== null){
			$this->outgoing .= $message . "\n";
		}
	}

	/**
	 * Sends what was waiting. It never blocks the server.
	 *
	 * @return list<string> messages that arrived
	 */
	public function poll() : array{
		if($this->socket === null){
			$this->connect();
			return [];
		}

		if($this->outgoing !== ""){
			$this->outgoing = substr($this->outgoing, (int) @fwrite($this->socket, $this->outgoing));
		}
		while(($chunk = (string) @fread($this->socket, 65536)) !== ""){
			$this->incoming .= $chunk;
		}

		if(feof($this->socket)){
			fclose($this->socket);
			$this->socket = null;
			$this->incoming = $this->outgoing = "";
			return [];
		}

		$messages = explode("\n", $this->incoming);
		$this->incoming = array_pop($messages);

		return $messages;
	}

	private function connect() : void{
		if(microtime(true) < $this->nextAttempt){
			return;
		}

		$this->nextAttempt = microtime(true) + self::RETRY_SECONDS;
		$socket = @stream_socket_client("tcp://" . $this->address, timeout: 0, flags: STREAM_CLIENT_ASYNC_CONNECT);
		if($socket !== false){
			stream_set_blocking($socket, false);
			$this->socket = $socket;
		}
	}
}
