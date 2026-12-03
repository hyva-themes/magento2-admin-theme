<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Bridge;

/**
 * The Node process and its JSON-lines stdio: started with `proc_open` and an argument array (never a shell), reads are
 * bounded (message size, total bytes, time per wait, total time), a stalled or runaway process is killed, and whatever it
 * prints on stderr is kept (the last 16 KiB) for error messages.
 *
 * Not part of the public API: use {@see NodeBridge}.
 */
final class NodeChannel
{
    private const STDERR_KEEP = 16384;

    /** @var resource|null */
    private $proc;
    /** @var resource */
    private $stdin;
    /** @var resource */
    private $stdout;
    /** @var resource */
    private $stderr;
    /** @var string */
    private $buffer = '';
    /** @var int read offset into $buffer */
    private $pos = 0;
    /** @var string */
    private $errTail = '';
    /** @var int */
    private $received = 0;
    /** @var int */
    private $strays = 0;
    /** @var float seconds a single wait may take */
    private $timeout;
    /** @var float absolute time (microtime) the whole session must end by */
    private $deadline;
    /** @var int */
    private $maxMessage;
    /** @var int */
    private $maxTotal;
    /** @var bool */
    private $windows;

    /**
     * @param list<string> $command executable and arguments
     * @param array<string,string> $env extra environment variables
     * @param array{timeout?:float,totalTimeout?:float,maxMessage?:int,maxTotal?:int} $limits
     */
    public function __construct(array $command, ?string $cwd, array $env, array $limits)
    {
        $this->timeout = (float) ($limits['timeout'] ?? 30.0);
        $this->deadline = microtime(true) + (float) ($limits['totalTimeout'] ?? 300.0);
        $this->maxMessage = (int) ($limits['maxMessage'] ?? 67108864);
        $this->maxTotal = (int) ($limits['maxTotal'] ?? 536870912);
        $this->windows = DIRECTORY_SEPARATOR === '\\';

        $environment = array_merge(self::currentEnvironment(), $env);
        $proc = @proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $cwd, $environment);
        if (!is_resource($proc)) {
            throw new NodeUnavailableException('Cannot start Node.js (' . $command[0] . ').');
        }
        $this->proc = $proc;
        [$this->stdin, $this->stdout, $this->stderr] = $pipes;
        if (!$this->windows) {
            stream_set_blocking($this->stdout, false);
        }
        stream_set_blocking($this->stderr, false);
    }

    /** @return array<string,string> */
    private static function currentEnvironment(): array
    {
        $env = getenv();
        return is_array($env) ? array_map('strval', $env) : [];
    }

    /** @param array<string,mixed> $message */
    public function send(array $message): void
    {
        $json = json_encode($message, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        if ($json === false) {
            throw new NodeBridgeException('Cannot encode a message for Node: ' . json_last_error_msg());
        }
        $json .= "\n";
        if (strlen($json) > $this->maxMessage) {
            throw new NodeBridgeException('A message for Node is too large (' . strlen($json) . ' bytes).');
        }
        if ($this->proc === null) {
            throw new NodeBridgeException('The Node bridge has been closed.');
        }
        $len = strlen($json);
        $off = 0;
        while ($off < $len) {
            $n = @fwrite($this->stdin, $off === 0 ? $json : substr($json, $off));
            if ($n === false || $n === 0) {
                throw $this->died('Node closed its input');
            }
            $off += $n;
        }
        @fflush($this->stdin);
    }

    /**
     * Blocks until a complete message arrived.
     *
     * @return array<string,mixed>
     */
    public function receive(): array
    {
        if ($this->proc === null) {
            throw new NodeBridgeException('The Node bridge has been closed.');
        }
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
                if ($line === '') {
                    continue;
                }
                if (strncmp($line, '{"t":', 5) !== 0) {
                    // something wrote to the protocol stream directly (a native addon, a child process)
                    if (++$this->strays > 100) {
                        $this->kill();
                        throw new NodeBridgeException('Node wrote unexpected data to the protocol stream.');
                    }
                    $this->addStderr(substr($line, 0, 1000) . "\n");
                    continue;
                }
                $msg = json_decode($line, true, 512);
                if (!is_array($msg)) {
                    $this->kill();
                    throw new NodeBridgeException('Invalid message from Node (' . json_last_error_msg() . ').');
                }
                return $msg;
            }
            if (strlen($this->buffer) - $this->pos > $this->maxMessage) {
                $this->kill();
                throw new NodeBridgeException('A message from Node exceeds the limit of ' . $this->maxMessage . ' bytes.');
            }
            $this->fill();
        }
    }

    private function fill(): void
    {
        $left = $this->deadline - microtime(true);
        if ($left <= 0) {
            $this->kill();
            throw new NodeBridgeException('The Node bridge exceeded its total time limit.');
        }
        if ($this->windows) {
            // no stream_select on Windows pipes: block (no timeout)
            $data = fread($this->stdout, 65536);
            $this->take($data === false ? '' : $data);
            return;
        }
        $wait = min($this->timeout, $left);
        $r = [$this->stdout, $this->stderr];
        $w = null;
        $e = null;
        $n = @stream_select($r, $w, $e, (int) floor($wait), (int) (($wait - floor($wait)) * 1000000));
        if ($n === false) {
            return; // interrupted by a signal: retry
        }
        if ($n === 0) {
            $this->kill();
            throw new NodeBridgeException(sprintf('Node did not answer within %g seconds (a plugin or config may be stuck in a loop).%s', $this->timeout, $this->stderrSuffix()));
        }
        foreach ($r as $stream) {
            $data = fread($stream, 65536);
            if ($stream === $this->stderr) {
                $this->addStderr($data === false ? '' : $data);
            } else {
                $this->take($data === false ? '' : $data);
            }
        }
    }

    private function take(string $data): void
    {
        if ($data === '') {
            if (feof($this->stdout)) {
                throw $this->died('Node exited unexpectedly');
            }
            return;
        }
        $this->received += strlen($data);
        if ($this->received > $this->maxTotal) {
            $this->kill();
            throw new NodeBridgeException('Node sent more than ' . $this->maxTotal . ' bytes in total.');
        }
        $this->buffer .= $data;
    }

    private function addStderr(string $data): void
    {
        if ($data === '') {
            return;
        }
        $this->errTail .= $data;
        if (strlen($this->errTail) > self::STDERR_KEEP) {
            $this->errTail = substr($this->errTail, -self::STDERR_KEEP);
        }
    }

    public function stderrTail(): string
    {
        // pick up what is still in the pipe
        if (is_resource($this->stderr)) {
            $data = @fread($this->stderr, 65536);
            if (is_string($data)) {
                $this->addStderr($data);
            }
        }
        return trim($this->errTail);
    }

    private function stderrSuffix(): string
    {
        $t = $this->stderrTail();
        return $t === '' ? '' : "\nNode said: " . $t;
    }

    private function died(string $what): NodeBridgeException
    {
        $code = null;
        if (is_resource($this->proc)) {
            usleep(20000);
            $st = proc_get_status($this->proc);
            $code = $st['running'] ? null : $st['exitcode'];
        }
        $suffix = $this->stderrSuffix();
        $this->kill();
        return new NodeBridgeException($what . ($code !== null && $code >= 0 ? " (exit code $code)" : '') . '.' . $suffix);
    }

    public function isOpen(): bool
    {
        return $this->proc !== null;
    }

    /** Kills the process immediately and releases the pipes. */
    public function kill(): void
    {
        if ($this->proc === null) {
            return;
        }
        $proc = $this->proc;
        $this->proc = null;
        @proc_terminate($proc, 9);
        foreach ([$this->stdin, $this->stdout, $this->stderr] as $p) {
            if (is_resource($p)) {
                @fclose($p);
            }
        }
        @proc_close($proc);
    }

    /** Lets Node finish (its stdin is closed) and kills it if it does not exit within a moment. */
    public function close(): void
    {
        if ($this->proc === null) {
            return;
        }
        if (is_resource($this->stdin)) {
            @fclose($this->stdin);
        }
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
}
