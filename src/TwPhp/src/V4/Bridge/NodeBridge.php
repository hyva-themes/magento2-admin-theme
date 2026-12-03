<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Bridge;

/**
 * Loads JavaScript / TypeScript plugins and configs for the PHP Tailwind CSS 4 compiler by running them in a Node.js
 * process (`src/node-bridges/v4/bridge.cjs`) that stays alive for the duration of one compile.
 *
 * - `loadModule()` has the signature of the `loadModule` option of {@see \Hyva\TwPhp\V4\Compiler}: PHP asks Node to resolve a
 *   `@plugin`/`@config` id from a base directory with Node's own rules (`createRequire(base).resolve`, `exports`
 *   conditions, ESM via `import()`, TypeScript via the project's `jiti`), and receives a *marshalled* module: plugin
 *   functions and config callbacks arrive as PHP closures (handles) that call back into Node, see {@see Wire}.
 * - While a JavaScript function runs it may call the PHP-side plugin API (`addUtilities`, `theme`, ...): the channel is
 *   re-entrant, requests nest like a call stack.
 * - The process is started lazily, killed on shutdown at the latest and bounded in message size, total bytes and time.
 *
 * SECURITY: loading a module executes JavaScript with the privileges of the PHP process, as the Tailwind CLI does. Only
 * ids from trusted stylesheets/configs may be given to it (see SECURITY.md); nothing derived from content files ever
 * reaches this class. `$allowPath` lets the caller veto a resolved path BEFORE it is executed.
 */
final class NodeBridge
{
    public const PROTOCOL = 1;
    private const MAX_NESTING = 300;

    /** @var array<int,\WeakReference> live bridges, killed on shutdown */
    private static $live = [];
    /** @var bool */
    private static $shutdownRegistered = false;

    /** @var string|null */
    private $node;
    /** @var string */
    private $cwd;
    /** @var array<string,mixed> */
    private $options;
    /** @var callable|null function(string $realPath, string $id): void, throws to refuse */
    private $allowPath;
    /** @var NodeChannel|null */
    private $channel;
    /** @var Wire */
    private $wire;
    /** @var int */
    private $seq = 0;
    /** @var int */
    private $nesting = 0;
    /** @var bool */
    private $closed = false;

    /**
     * @param array{node?:string|true|null,cwd?:string,timeout?:float|int,totalTimeout?:float|int,maxMessage?:int,maxTotal?:int,nodeArgs?:list<string>,allowPath?:callable,warn?:callable} $options
     *   `node`: path of the Node executable (default: `TWPHP_NODE`, then `node` from PATH)
     */
    public function __construct(array $options = [])
    {
        $this->options = $options;
        $this->node = self::findNode($options['node'] ?? null);
        $this->cwd = (string) ($options['cwd'] ?? getcwd());
        $this->allowPath = $options['allowPath'] ?? null;
        $this->wire = new Wire(function (string $op, array $args) {
            return $this->request($op, $args);
        });
    }

    /**
     * The Node executable to use, or null when there is none. `$node` may be a path (checked), `true`/null (search).
     *
     * @param string|bool|null $node
     */
    public static function findNode($node = null): ?string
    {
        if (is_string($node) && $node !== '') {
            return is_file($node) && is_executable($node) ? $node : null;
        }
        if ($node === false) {
            return null;
        }
        $env = getenv('TWPHP_NODE');
        if (is_string($env) && $env !== '') {
            return is_file($env) && is_executable($env) ? $env : null;
        }
        $names = DIRECTORY_SEPARATOR === '\\' ? ['node.exe'] : ['node'];
        $dirs = explode(PATH_SEPARATOR, (string) getenv('PATH'));
        if (DIRECTORY_SEPARATOR !== '\\') {
            $dirs = array_merge($dirs, ['/usr/local/bin', '/opt/homebrew/bin', '/usr/bin']);
        }
        foreach ($dirs as $dir) {
            foreach ($names as $name) {
                $candidate = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . $name;
                // SECURITY (CWE-426/CWE-427): relative PATH entries (`.`, `node_modules/.bin`) would resolve against the
                // working directory, which may be a project or upload directory; only absolute entries are searched
                if (self::isAbsolute($dir) && is_file($candidate) && is_executable($candidate)) {
                    return $candidate;
                }
            }
        }
        return null;
    }

    private static function isAbsolute(string $dir): bool
    {
        return $dir !== '' && ($dir[0] === '/' || $dir[0] === '\\' || preg_match('#^[A-Za-z]:[\\\\/]#', $dir) === 1);
    }

    /** @param string|bool|null $node */
    public static function isAvailable($node = null): bool
    {
        return self::findNode($node) !== null && is_file(self::script());
    }

    public static function script(): string
    {
        return dirname(__DIR__, 3) . '/src/node-bridges/v4/bridge.cjs';
    }

    /** Whether the Node process is currently running. */
    public function isRunning(): bool
    {
        return $this->channel !== null && $this->channel->isOpen();
    }

    /**
     * Resolves and loads a `@plugin` / `@config` module in Node.
     *
     * @return array{path:string,base:string,module:mixed}
     */
    public function loadModule(string $id, string $base, string $hint): array
    {
        $this->start();
        $resolved = $this->request('resolve', [$id, $base]);
        $path = is_array($resolved) ? ($resolved['path'] ?? null) : null;
        if (!is_string($path) || $path === '') {
            throw new NodeBridgeException("Node could not resolve '$id'.");
        }
        if ($this->allowPath !== null) {
            ($this->allowPath)($path, $id);
        }
        $loaded = $this->request('load', [$path, $hint]);
        if (!is_array($loaded) || !array_key_exists('module', $loaded)) {
            throw new NodeBridgeException("Node returned an invalid module for '$id'.");
        }
        $this->wire->beginMessage();
        return [
            'path' => $path,
            'base' => (string) ($loaded['base'] ?? dirname($path)),
            'module' => $this->wire->fromJs($loaded['module']),
        ];
    }

    private function start(): void
    {
        if ($this->closed) {
            throw new NodeBridgeException('The Node bridge has been closed.');
        }
        if ($this->channel !== null) {
            return;
        }
        if ($this->node === null) {
            throw new NodeUnavailableException(self::unavailableMessage());
        }
        if (!is_file(self::script())) {
            throw new NodeUnavailableException('The bridge script ' . self::script() . ' is missing.');
        }
        $command = array_merge([$this->node], $this->options['nodeArgs'] ?? [], [self::script()]);
        $channel = new NodeChannel($command, is_dir($this->cwd) ? $this->cwd : null, ['NODE_NO_WARNINGS' => '1'], [
            'timeout' => (float) ($this->options['timeout'] ?? 30),
            'totalTimeout' => (float) ($this->options['totalTimeout'] ?? 300),
            'maxMessage' => (int) ($this->options['maxMessage'] ?? 67108864),
            'maxTotal' => (int) ($this->options['maxTotal'] ?? 536870912),
        ]);
        $this->channel = $channel;
        self::$live[spl_object_id($this)] = \WeakReference::create($this);
        if (!self::$shutdownRegistered) {
            self::$shutdownRegistered = true;
            register_shutdown_function(static function (): void {
                foreach (self::$live as $ref) {
                    $bridge = $ref->get();
                    if ($bridge !== null) {
                        $bridge->kill();
                    }
                }
            });
        }

        try {
            $hello = $channel->receive();
        } catch (NodeBridgeException $e) {
            $this->kill();
            throw new NodeUnavailableException('Node.js could not be started: ' . $e->getMessage() . ' (Node >= 20 is required)', 0, $e);
        }
        if (($hello['t'] ?? null) !== 'hello' || ($hello['protocol'] ?? null) !== self::PROTOCOL) {
            $this->kill();
            throw new NodeBridgeException('Unexpected greeting from the Node bridge.');
        }
    }

    public static function unavailableMessage(): string
    {
        return 'Node.js was not found, but this stylesheet needs it to load a JavaScript/TypeScript plugin or config. '
            . 'Install Node.js >= 20 (or set TWPHP_NODE / the `node` option to its path), or avoid JavaScript: '
            . 'write the plugin as a PHP file returning a plugin callable (`@plugin "./plugin.php"`), register native PHP plugins with '
            . 'the `plugins` option (e.g. Hyva\\TwPhp\\TailwindPlugins\\Typography), or use a JSON config.';
    }

    /**
     * Sends a request and waits for the response, serving requests from Node that arrive meanwhile.
     *
     * @param array<int,mixed> $args
     * @return mixed
     */
    private function request(string $op, array $args)
    {
        if ($this->channel === null || !$this->channel->isOpen()) {
            throw new NodeBridgeException('The Node bridge is not running (it only lives for the duration of one compile).');
        }
        $id = ++$this->seq;
        $this->channel->send(['t' => 'req', 'id' => $id, 'op' => $op, 'args' => $args]);
        for (;;) {
            $m = $this->channel->receive();
            $t = $m['t'] ?? null;
            if ($t === 'res') {
                if (($m['id'] ?? null) !== $id) {
                    throw new NodeBridgeException('Out-of-order response from Node.');
                }
                if (array_key_exists('error', $m)) {
                    throw new JsException((string) $m['error'], (string) ($m['name'] ?? 'Error'));
                }
                $result = $m['result'] ?? null;
                $this->wire->beginMessage();
                return $result;
            }
            if ($t === 'req') {
                $this->serve($m);
                continue;
            }
            throw new NodeBridgeException('Unexpected message from Node.');
        }
    }

    /** @param array<string,mixed> $m a request from Node */
    private function serve(array $m): void
    {
        $id = $m['id'] ?? null;
        try {
            if (++$this->nesting > self::MAX_NESTING) {
                throw new NodeBridgeException('JavaScript and PHP callbacks are nested too deeply.');
            }
            $op = $m['op'] ?? null;
            $args = isset($m['args']) && is_array($m['args']) ? $m['args'] : [];
            if ($op === 'call') {
                if (!isset($args[0]) || !is_int($args[0])) {
                    throw new \Exception('Invalid call from JavaScript.');
                }
                $result = $this->wire->invoke($args[0], isset($args[1]) && is_array($args[1]) ? array_values($args[1]) : []);
            } else {
                throw new \Exception('Unknown operation from JavaScript.');
            }
            $reply = ['t' => 'res', 'id' => $id, 'result' => $result];
        } catch (NodeBridgeException $e) {
            // infrastructure failure: do not hand it to the JavaScript code to swallow
            $this->kill();
            throw $e;
        } catch (\Throwable $e) {
            $reply = ['t' => 'res', 'id' => $id, 'error' => $e->getMessage(), 'name' => (new \ReflectionClass($e))->getShortName()];
        } finally {
            $this->nesting--;
        }
        $this->channel->send($reply);
    }

    /** Kills the process at once. */
    public function kill(): void
    {
        $this->closed = true;
        if ($this->channel !== null) {
            $this->channel->kill();
        }
        $key = spl_object_id($this);
        unset(self::$live[$key]);
    }

    /** Ends the Node process (gracefully, then forcibly). The bridge cannot be used afterwards. */
    public function close(): void
    {
        $this->closed = true;
        if ($this->channel !== null) {
            $this->channel->close();
        }
        $key = spl_object_id($this);
        unset(self::$live[$key]);
    }

    public function __destruct()
    {
        $this->close();
    }
}
