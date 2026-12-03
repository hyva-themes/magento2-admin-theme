<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V3\Bridge;

use InvalidArgumentException;
use RuntimeException;

/**
 * Synchronous request/response channel to the Node side of the bridge (callbacks of JavaScript plugins and
 * content extractors). Messages are JSON lines.
 *
 *   -> {"type":"rpc","id":1,"fn":3,"args":[...]}
 *   <- {"type":"rpcResult","id":1,"result":...}   or   {"type":"rpcResult","id":1,"error":"message"}
 *
 * Reads and writes are bounded by {@see BridgeLimits} (time per request and over the bridge's life, message size, total
 * bytes, nesting depth): a stuck or runaway Node process is killed and a {@see BridgeLimitException} is thrown; no part
 * of an oversized or late reply is used.
 */
final class JsBridge
{
    private const STDERR_KEEP = 16384;

    /** @var resource */
    private $in;
    /** @var resource */
    private $out;
    /** @var resource|null the Node process's stderr (spawned bridges) */
    private $err = null;
    private int $seq = 0;
    /** @var resource|null */
    private $proc = null;
    private bool $detached = false;
    /** @var bool true once a limit was hit or the process was lost: the bridge cannot be used any more */
    private bool $dead = false;
    private BridgeLimits $limits;
    private string $buffer = '';
    private int $pos = 0;
    private int $received = 0;
    private string $errTail = '';
    /** @var bool the streams are non-blocking and can be waited on with stream_select() */
    private bool $selectable = false;
    /** @var float seconds spent waiting for Node so far */
    private float $busy = 0.0;
    /** @var float|null microtime() the current request started at */
    private ?float $began = null;

    /**
     * @param resource $in stream the replies are read from
     * @param resource $out stream the requests are written to
     */
    private function __construct($in, $out, BridgeLimits $limits)
    {
        $this->in = $in;
        $this->out = $out;
        $this->limits = $limits;
    }

    /** A bridge without a Node side: callbacks fail. Used to inspect a prepared config (class lists, variants). */
    public static function none(): self
    {
        $s = new self(fopen('php://memory', 'r'), fopen('php://memory', 'w'), BridgeLimits::defaults());
        $s->detached = true;
        return $s;
    }

    /**
     * The host process (e.g. a test runner) that started PHP talks to us on STDIN/STDOUT. There is no process of ours to
     * kill, so by default only the size and depth limits apply.
     */
    public static function stdio(?BridgeLimits $limits = null): self
    {
        return new self(STDIN, STDOUT, $limits ?? BridgeLimits::withoutTime());
    }

    /**
     * The Node binary is a program name or path that is started as an argument array (never through a shell). Only the
     * obvious mistakes are refused here: an empty or blank value, and a NUL byte (which would cut the path short).
     *
     * @throws InvalidArgumentException
     */
    public static function assertNodeBinary(string $node): void
    {
        if (trim($node) === '') {
            throw new InvalidArgumentException('The node binary must not be empty.');
        }
        if (strpos($node, "\0") !== false) {
            throw new InvalidArgumentException('The node binary must not contain a NUL byte.');
        }
    }

    /**
     * Starts `node src/node-bridges/v3/server.cjs <config>` and performs the handshake.
     *
     * @return array{0:self,1:array{resolved:array,ops:list<array>}}
     * @throws BridgeLimitException when the config takes longer than the limits allow to load
     */
    public static function spawn(string $configPath, string $node = 'node', ?BridgeLimits $limits = null): array
    {
        self::assertNodeBinary($node);
        $server = dirname(__DIR__, 3) . '/src/node-bridges/v3/server.cjs';
        return self::open([$node, $server, $configPath], dirname($configPath), $limits, $configPath);
    }

    /**
     * Starts an arbitrary bridge server (`$command` is an argument array, never a shell line) and reads its `ready` message.
     *
     * @internal use {@see spawn()}; exposed so the protocol and its limits can be tested without Node
     * @param list<string> $command
     * @return array{0:self,1:array<string,mixed>}
     */
    public static function open(array $command, ?string $cwd, ?BridgeLimits $limits = null, string $what = ''): array
    {
        $proc = @proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $cwd);
        if (!is_resource($proc)) {
            throw new NodeNotFoundException($command[0], $what, "Cannot start Node ({$command[0]}) to evaluate $what. Install Node.js or export the config to JSON/PHP.");
        }
        $self = new self($pipes[1], $pipes[0], $limits ?? BridgeLimits::defaults());
        $self->proc = $proc;
        $self->err = $pipes[2];
        if (DIRECTORY_SEPARATOR !== '\\') {
            foreach ($pipes as $p) {
                stream_set_blocking($p, false);
            }
            $self->selectable = true;
        } else {
            stream_set_blocking($pipes[2], false);
        }
        $self->begin();
        try {
            $line = $self->readLine();
        } finally {
            $self->end();
        }
        $ready = $line === null ? null : json_decode($line, true, $self->depth());
        if (!is_array($ready) || ($ready['type'] ?? '') !== 'ready') {
            if ($line !== null && $ready === null && json_last_error() === JSON_ERROR_DEPTH) {
                throw $self->abort(BridgeLimitException::DEPTH, 'A message from Node is nested deeper than ' . $self->limits->maxDepth . ' levels.');
            }
            $err = $self->stderrTail();
            $notRunnable = $line === null && self::exitedNotRunnable($proc);
            $self->kill();
            $message = 'JavaScript config could not be loaded: ' . trim((string)($ready['error'] ?? ($err !== '' ? $err : 'no response from Node')));
            throw $notRunnable ? new NodeNotFoundException($command[0], $what, $message) : new JsBridgeException($message);
        }
        return [$self, $ready];
    }

    /** @param resource $proc */
    private static function exitedNotRunnable($proc): bool
    {
        $status = @proc_get_status($proc);
        return is_array($status) && $status['running'] === false && in_array($status['exitcode'], [126, 127], true);
    }

    /**
     * Runs `node src/node-bridges/v3/export.cjs <config>` and returns the exported JSON (resolved config plus plugin output for the
     * configured values) that Config::load() reads without Node. Bounded by `totalTimeout` (the whole run) and `maxTotal`.
     */
    public static function export(string $configPath, string $node = 'node', ?BridgeLimits $limits = null): string
    {
        self::assertNodeBinary($node);
        $limits = $limits ?? BridgeLimits::defaults();
        $script = dirname(__DIR__, 3) . '/src/node-bridges/v3/export.cjs';
        $proc = @proc_open([$node, $script, $configPath], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname($configPath));
        if (!is_resource($proc)) {
            throw new NodeNotFoundException($node, $configPath, "Cannot start Node ($node) to export $configPath.");
        }
        fclose($pipes[0]);
        $kill = static function () use ($proc, $pipes): void {
            @proc_terminate($proc, 9);
            @fclose($pipes[1]);
            @fclose($pipes[2]);
            @proc_close($proc);
        };
        if (DIRECTORY_SEPARATOR === '\\') {
            $out = (string)stream_get_contents($pipes[1]);
            $err = (string)stream_get_contents($pipes[2]);
        } else {
            stream_set_blocking($pipes[1], false);
            stream_set_blocking($pipes[2], false);
            $out = '';
            $err = '';
            $deadline = $limits->totalTimeout > 0 ? microtime(true) + $limits->totalTimeout : null;
            $open = [1 => $pipes[1], 2 => $pipes[2]];
            while ($open !== []) {
                $wait = $deadline === null ? 1.0 : min(1.0, $deadline - microtime(true));
                if ($wait <= 0) {
                    $kill();
                    throw new BridgeLimitException(BridgeLimitException::LIFETIME, 'Exporting the config took longer than ' . $limits->totalTimeout . ' seconds.');
                }
                $r = array_values($open);
                $w = null;
                $e = null;
                if (@stream_select($r, $w, $e, (int)floor($wait), (int)(($wait - floor($wait)) * 1000000)) === false) {
                    continue;
                }
                foreach ($r as $s) {
                    $data = fread($s, 65536);
                    $which = $s === $pipes[1] ? 1 : 2;
                    if ($data === false || ($data === '' && feof($s))) {
                        unset($open[$which]);
                        continue;
                    }
                    if ($which === 1) {
                        $out .= $data;
                        if ($limits->maxTotal > 0 && strlen($out) > $limits->maxTotal) {
                            $kill();
                            throw new BridgeLimitException(BridgeLimitException::TOTAL, 'The exported config is larger than ' . $limits->maxTotal . ' bytes.');
                        }
                    } else {
                        $err = substr($err . $data, -self::STDERR_KEEP);
                    }
                }
            }
        }
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($proc);
        if ($exit !== 0) {
            $message = 'Exporting the config failed: ' . trim($err);
            throw in_array($exit, [126, 127], true) ? new NodeNotFoundException($node, $configPath, $message) : new JsBridgeException($message);
        }
        return $out;
    }

    /**
     * @param list<mixed> $args
     * @return mixed
     * @throws BridgeLimitException when a limit is exceeded (the process is killed)
     * @throws JsBridgeException when Node is gone
     */
    public function call(int $fn, array $args)
    {
        if ($this->detached) {
            throw new RuntimeException('JavaScript callbacks are not available here.');
        }
        if ($this->dead) {
            throw new JsBridgeException('The JavaScript bridge has been closed.');
        }
        $id = ++$this->seq;
        $msg = json_encode(['type' => 'rpc', 'id' => $id, 'fn' => $fn, 'args' => $args], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        $msg .= "\n";
        if ($this->limits->maxMessage > 0 && strlen($msg) > $this->limits->maxMessage) {
            // nothing was sent: the process is fine, only this request is refused
            throw new BridgeLimitException(BridgeLimitException::MESSAGE, 'A request for Node is larger than ' . $this->limits->maxMessage . ' bytes.');
        }
        $this->begin();
        try {
            $this->write($msg);
            while (($line = $this->readLine()) !== null) {
                $r = json_decode($line, true, $this->depth());
                if ($r === null && json_last_error() === JSON_ERROR_DEPTH) {
                    throw $this->abort(BridgeLimitException::DEPTH, 'A reply from Node is nested deeper than ' . $this->limits->maxDepth . ' levels.');
                }
                if (!is_array($r) || ($r['type'] ?? '') !== 'rpcResult' || ($r['id'] ?? null) !== $id) {
                    continue;
                }
                if (isset($r['error'])) {
                    throw new RuntimeException((string)$r['error']);
                }
                return $r['result'] ?? null;
            }
        } finally {
            $this->end();
        }
        $this->kill();
        throw new JsBridgeException('The JavaScript bridge closed unexpectedly.' . ($this->errTail !== '' ? "\nNode said: " . trim($this->errTail) : ''));
    }

    public function close(): void
    {
        $this->dead = true;
        if ($this->proc === null) {
            return;
        }
        @fclose($this->out);
        // Node exits when its input closes; a process that does not (a plugin stuck in a loop) is killed
        $until = microtime(true) + 0.5;
        while (microtime(true) < $until) {
            $st = proc_get_status($this->proc);
            if (!$st['running']) {
                break;
            }
            usleep(5000);
        }
        $this->kill();
    }

    public function __destruct()
    {
        $this->close();
    }

    // ---------------------------------------------------------------------------------------------------- internals

    private function depth(): int
    {
        return $this->limits->maxDepth > 0 ? $this->limits->maxDepth : 2147483647;
    }

    private function begin(): void
    {
        $this->began = microtime(true);
    }

    private function end(): void
    {
        if ($this->began !== null) {
            $this->busy += microtime(true) - $this->began;
            $this->began = null;
        }
    }

    /** Kills the process, releases the pipes and returns the exception to throw. */
    private function abort(string $limit, string $message): BridgeLimitException
    {
        $tail = $this->stderrTail();
        $this->kill();
        return new BridgeLimitException($limit, $message . ($tail !== '' && $limit !== BridgeLimitException::MESSAGE ? "\nNode said: " . $tail : ''));
    }

    private function kill(): void
    {
        $this->dead = true;
        $this->buffer = '';
        $this->pos = 0;
        if ($this->proc === null) {
            return;
        }
        $proc = $this->proc;
        $this->proc = null;
        @proc_terminate($proc, 9);
        foreach ([$this->out, $this->in, $this->err] as $p) {
            if (is_resource($p)) {
                @fclose($p);
            }
        }
        @proc_close($proc);
    }

    private function stderrTail(): string
    {
        if (is_resource($this->err)) {
            $data = @fread($this->err, 65536);
            if (is_string($data) && $data !== '') {
                $this->errTail = substr($this->errTail . $data, -self::STDERR_KEEP);
            }
        }
        return trim($this->errTail);
    }

    /**
     * Seconds the current request may still wait, and which limit that is; null for no limit.
     *
     * @return array{0:float,1:string}|null
     */
    private function remaining(): ?array
    {
        $best = null;
        $now = microtime(true);
        if ($this->limits->timeout > 0 && $this->began !== null) {
            $best = [$this->began + $this->limits->timeout - $now, BridgeLimitException::TIME];
        }
        if ($this->limits->totalTimeout > 0) {
            $left = $this->limits->totalTimeout - $this->busy - ($this->began !== null ? $now - $this->began : 0.0);
            if ($best === null || $left < $best[0]) {
                $best = [$left, BridgeLimitException::LIFETIME];
            }
        }
        return $best;
    }

    private function expired(string $limit): BridgeLimitException
    {
        if ($limit === BridgeLimitException::TIME) {
            return $this->abort($limit, sprintf('Node did not answer within %g seconds (a plugin or config may be stuck in a loop).', $this->limits->timeout));
        }
        return $this->abort($limit, sprintf('The Node bridge used up its time limit of %g seconds.', $this->limits->totalTimeout));
    }

    private function write(string $msg): void
    {
        $len = strlen($msg);
        $off = 0;
        while ($off < $len) {
            $n = @fwrite($this->out, $off === 0 ? $msg : substr($msg, $off));
            if ($n === false) {
                $this->kill();
                throw new JsBridgeException('Node closed its input.' . ($this->errTail !== '' ? "\nNode said: " . trim($this->errTail) : ''));
            }
            $off += $n;
            if ($n === 0 || $off < $len) {
                if (!$this->selectable) {
                    continue;
                }
                // the pipe is full (Node is not reading): wait for room, within the time limit
                $rem = $this->remaining();
                if ($rem !== null && $rem[0] <= 0) {
                    throw $this->expired($rem[1]);
                }
                $wait = $rem === null ? 1.0 : min(1.0, $rem[0]);
                $r = null;
                $w = [$this->out];
                $e = null;
                @stream_select($r, $w, $e, (int)floor($wait), (int)(($wait - floor($wait)) * 1000000));
            }
        }
        @fflush($this->out);
    }

    /**
     * The next complete line from Node, or null at end of input.
     *
     * @throws BridgeLimitException
     */
    private function readLine(): ?string
    {
        for (;;) {
            $nl = strpos($this->buffer, "\n", $this->pos);
            if ($nl !== false) {
                $line = substr($this->buffer, $this->pos, $nl - $this->pos);
                $this->pos = $nl + 1;
                if ($this->pos >= strlen($this->buffer)) {
                    $this->buffer = '';
                    $this->pos = 0;
                } elseif ($this->pos > 1048576) {
                    $this->buffer = substr($this->buffer, $this->pos);
                    $this->pos = 0;
                }
                if ($this->limits->maxMessage > 0 && strlen($line) > $this->limits->maxMessage) {
                    throw $this->abort(BridgeLimitException::MESSAGE, 'A message from Node exceeds the limit of ' . $this->limits->maxMessage . ' bytes.');
                }
                if ($line === '') {
                    continue;
                }
                return $line;
            }
            if ($this->limits->maxMessage > 0 && strlen($this->buffer) - $this->pos > $this->limits->maxMessage) {
                throw $this->abort(BridgeLimitException::MESSAGE, 'A message from Node exceeds the limit of ' . $this->limits->maxMessage . ' bytes.');
            }
            if (!$this->fill()) {
                // end of input: a last line without newline still counts
                if ($this->pos < strlen($this->buffer)) {
                    $line = substr($this->buffer, $this->pos);
                    $this->buffer = '';
                    $this->pos = 0;
                    return $line;
                }
                return null;
            }
        }
    }

    /** Reads more into the buffer; false at end of input. */
    private function fill(): bool
    {
        $rem = $this->remaining();
        if ($rem !== null && $rem[0] <= 0) {
            throw $this->expired($rem[1]);
        }
        if ($this->selectable) {
            $wait = $rem === null ? 1.0 : min($rem[0], 1.0);
            $r = [$this->in];
            if (is_resource($this->err)) {
                $r[] = $this->err;
            }
            $w = null;
            $e = null;
            $n = @stream_select($r, $w, $e, (int)floor($wait), (int)(($wait - floor($wait)) * 1000000));
            if ($n === false || $n === 0) {
                return true; // interrupted or nothing yet: the limits are checked on the next round
            }
            foreach ($r as $s) {
                if ($s === $this->err) {
                    $d = fread($s, 65536);
                    if (is_string($d) && $d !== '') {
                        $this->errTail = substr($this->errTail . $d, -self::STDERR_KEEP);
                    } elseif (feof($s)) {
                        fclose($s); // Node closed its stderr: stop polling it
                        $this->err = null;
                    }
                    continue;
                }
                $data = fread($s, 65536);
                if ($data === false || $data === '') {
                    if (feof($s)) {
                        return false;
                    }
                    continue;
                }
                $this->take($data);
            }
            return true;
        }
        $data = fread($this->in, 65536);
        if ($data === false || $data === '') {
            return false; // a blocking read returns nothing only at the end of the input
        }
        $this->take($data);
        return true;
    }

    private function take(string $data): void
    {
        $this->received += strlen($data);
        if ($this->limits->maxTotal > 0 && $this->received > $this->limits->maxTotal) {
            throw $this->abort(BridgeLimitException::TOTAL, 'Node sent more than ' . $this->limits->maxTotal . ' bytes in total.');
        }
        $this->buffer .= $data;
    }
}
