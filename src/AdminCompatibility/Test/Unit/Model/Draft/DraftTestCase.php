<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Draft;

use Hyva\AdminCompatibility\Model\Draft\DraftStore;
use Hyva\AdminCompatibility\Model\Draft\SaveGuard;
use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\DataObject;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Message\Collection;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Message\MessageInterface;
use Magento\Framework\UrlInterface;
use PHPUnit\Framework\TestCase;

/**
 * A session, signed-in user, form key, encryptor, URL builder and message queue that drafts can be tested against,
 * and a builder that wires them into any draft class by its constructor's parameter types.
 */
abstract class DraftTestCase extends TestCase
{
    /** @var array<string, mixed> */
    protected array $stored = [];
    protected int $user = 5;
    protected string $formKeyValue = 'form-key-a';
    /** @var MessageInterface[] */
    protected array $messageItems = [];

    protected function build(string $class, array $arguments = []): object
    {
        $parameters = (new \ReflectionClass($class))->getConstructor()?->getParameters() ?? [];
        foreach ($parameters as $parameter) {
            $name = $parameter->getName();
            if (array_key_exists($name, $arguments)) {
                continue;
            }
            $type = $parameter->getType();
            $type = $type instanceof \ReflectionNamedType ? $type->getName() : null;
            $value = $type === null ? null : $this->service($type);
            if ($value !== null) {
                $arguments[$name] = $value;
            } elseif (!$parameter->isDefaultValueAvailable()) {
                $arguments[$name] = $this->createStub($type);
            }
        }

        return new $class(...$arguments);
    }

    protected function service(string $type): ?object
    {
        return match ($type) {
            DataPersistorInterface::class => $this->persistor(),
            AuthSession::class => $this->auth(),
            FormKey::class => $this->formKey(),
            EncryptorInterface::class => $this->encryptor(),
            UrlInterface::class, \Magento\Backend\Model\UrlInterface::class => $this->urls($type),
            DraftStore::class => $this->draftStore(),
            SaveGuard::class => new SaveGuard($this->allowAll(), $this->validFormKeys(), $this->messages()),
            AuthorizationInterface::class => $this->allowAll(),
            Validator::class => $this->validFormKeys(),
            ManagerInterface::class => $this->messages(),
            default => null,
        };
    }

    protected function draftStore(): DraftStore
    {
        return new DraftStore($this->persistor(), $this->auth(), $this->formKey(), $this->encryptor());
    }

    protected function persistor(): DataPersistorInterface
    {
        $test = $this;

        return new class ($test) implements DataPersistorInterface {
            public function __construct(private readonly DraftTestCase $test)
            {
            }

            // phpcs:ignore Magento2.CodeAnalysis.EmptyBlock -- Interface method.
            public function set($key, $data)
            {
                $this->test->put($key, $data);
            }

            public function get($key)
            {
                return $this->test->read($key);
            }

            public function clear($key)
            {
                $this->test->put($key, null);
            }
        };
    }

    public function put(string $key, mixed $data): void
    {
        if ($data === null) {
            unset($this->stored[$key]);
        } else {
            $this->stored[$key] = $data;
        }
    }

    public function read(string $key): mixed
    {
        return $this->stored[$key] ?? null;
    }

    protected function auth(): AuthSession
    {
        $session = $this->createStub(AuthSession::class);
        $session->method('__call')->willReturnCallback(
            fn (string $method): mixed => $method === 'getUser' ? new DataObject(['id' => $this->user]) : null
        );

        return $session;
    }

    protected function formKey(): FormKey
    {
        $formKey = $this->createStub(FormKey::class);
        $formKey->method('getFormKey')->willReturnCallback(fn (): string => $this->formKeyValue);

        return $formKey;
    }

    protected function encryptor(): EncryptorInterface
    {
        $encryptor = $this->createStub(EncryptorInterface::class);
        $encryptor->method('hash')->willReturnCallback(static fn (string $data): string => hash('sha256', $data));

        return $encryptor;
    }

    /**
     * URLs come back as "route?query" with the route parameters folded into the query, so tests can read them.
     */
    protected function urls(string $type = UrlInterface::class): object
    {
        $urls = $this->createStub($type);
        $urls->method('getUrl')->willReturnCallback(static function (?string $route = null, ?array $params = []): string {
            $params ??= [];
            $query = $params['_query'] ?? [];
            unset($params['_query'], $params['_current'], $params['_secure']);

            return (string) $route . '?' . http_build_query($params + $query);
        });

        return $urls;
    }

    protected function allowAll(): AuthorizationInterface
    {
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn(true);

        return $authorization;
    }

    protected function validFormKeys(): Validator
    {
        $validator = $this->createStub(Validator::class);
        $validator->method('validate')->willReturn(true);

        return $validator;
    }

    protected function messages(): ManagerInterface
    {
        $manager = $this->createStub(ManagerInterface::class);
        $manager->method('getMessages')->willReturnCallback(function (): Collection {
            $collection = new Collection();
            foreach ($this->messageItems as $message) {
                $collection->addMessage($message);
            }

            return $collection;
        });

        return $manager;
    }

    protected function addMessage(string $type): void
    {
        $message = $this->createStub(MessageInterface::class);
        $message->method('getType')->willReturn($type);
        $message->method('getIdentifier')->willReturn(null);
        $this->messageItems[] = $message;
    }

    /**
     * A GET or POST request with the given query (and post) values.
     */
    protected function request(array $query = [], ?array $post = null, array $params = []): Http
    {
        $request = $this->createStub(Http::class);
        $request->method('getQueryValue')->willReturnCallback(
            static fn (?string $name = null, mixed $default = null): mixed => $name === null ? $query : ($query[$name] ?? $default)
        );
        $request->method('getQuery')->willReturnCallback(
            static fn (?string $name = null, mixed $default = null): mixed => $name === null ? $query : ($query[$name] ?? $default)
        );
        $request->method('isPost')->willReturn($post !== null);
        $request->method('isGet')->willReturn($post === null);
        $request->method('isAjax')->willReturn(false);
        $request->method('getPostValue')->willReturnCallback(
            static fn (?string $name = null, mixed $default = null): mixed => $name === null ? ($post ?? []) : ($post[$name] ?? $default)
        );
        $request->method('getParam')->willReturnCallback(
            static fn (string $name, mixed $default = null): mixed => $params[$name] ?? $post[$name] ?? $query[$name] ?? $default
        );
        $request->method('getParams')->willReturn($params + ($post ?? []) + $query);

        return $request;
    }

    /**
     * The query of a URL made by urls().
     */
    protected function query(string $url): array
    {
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Test helper.
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return $query;
    }

    protected function route(string $url): string
    {
        return strstr($url, '?', true) ?: $url;
    }

    /**
     * A redirect result aimed at $url whose setUrl() moves it, readable through RedirectTarget on Mage-OS (which has
     * Redirect::getUrl()) and on Magento Open Source / Adobe Commerce (protected url property only).
     */
    protected function redirectTo(string $url): Redirect
    {
        $redirect = $this->createStub(Redirect::class);
        $target = \Closure::bind(static function (Redirect $result, ?string $value = null): string {
            if ($value !== null) {
                $result->url = $value;
            }

            return (string) $result->url;
        }, null, Redirect::class);
        $target($redirect, $url);
        if (method_exists(Redirect::class, 'getUrl')) {
            $redirect->method('getUrl')->willReturnCallback(static fn (): string => $target($redirect));
        }
        $redirect->method('setUrl')->willReturnCallback(static function (string $value) use ($target, $redirect) {
            $target($redirect, $value);

            return $redirect;
        });

        return $redirect;
    }
}
