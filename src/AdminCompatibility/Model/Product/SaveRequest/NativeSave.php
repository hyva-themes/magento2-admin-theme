<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product\SaveRequest;

use Magento\Framework\App\Request\Http;

/**
 * The native product editor's own request during a product save.
 *
 * Magento's save controller, and every plugin and observer of other modules, reads the request as Magento's product
 * form posts it (Normaliser). The theme's save code reads and changes the editor's request through
 * NativeSaveRequest; a change it makes is normalised again for Magento.
 */
class NativeSave
{
    private ?array $native = null;
    private ?array $magento = null;
    private bool $scoped = false;
    private string $type = '';

    /**
     * Each request Magento's controller was given, with the editor's request it came from.
     *
     * @var array<int,array{0: array, 1: array}>
     */
    private array $views = [];

    /**
     * @param Http $request The request Magento's controller reads.
     * @param Normaliser $normaliser
     */
    public function __construct(
        private readonly Http $request,
        private readonly Normaliser $normaliser
    ) {
    }

    /**
     * Keep the editor's request and give Magento's controller the request as Magento's form posts it.
     *
     * @param array $native The editor's request.
     * @param array|null $magento Magento's form data for the stored product (Form::magentoSubmission).
     * @param bool $scoped Whether the save is for a store view.
     * @param string $type The product type.
     * @return void
     */
    public function start(array $native, ?array $magento, bool $scoped, string $type): void
    {
        $this->magento = $magento;
        $this->scoped = $scoped;
        $this->type = $type;
        $this->replace($native);
    }

    /**
     * Whether the current request is a save of the native product editor.
     *
     * @return bool
     */
    public function isActive(): bool
    {
        return $this->native !== null;
    }

    /**
     * The editor's request, with the changes the theme's save code made to it.
     *
     * @return array
     */
    public function native(): array
    {
        return $this->native ?? (array) $this->request->getPostValue();
    }

    /**
     * Change the editor's request (a value, or all of it), and Magento's request with it.
     *
     * @param string|array $name
     * @param mixed $value
     * @return void
     */
    public function set(string|array $name, mixed $value = null): void
    {
        if ($this->native === null) {
            $this->request->setPostValue($name, $value);
            return;
        }
        $native = $this->native;
        if (is_array($name)) {
            $native = $name;
        } else {
            $native[$name] = $value;
        }
        $this->replace($native);
    }

    /**
     * The editor's request that a request given to Magento's controller came from. Magento's controller keeps its
     * request for the form after a rejected save; the editor gets its own request back.
     *
     * @param mixed $data
     * @return array|null
     */
    public function nativeOf(mixed $data): ?array
    {
        if ($this->native === null || !is_array($data)) {
            return null;
        }
        foreach (array_reverse($this->views) as [$magento, $native]) {
            if ($magento === $data) {
                return $native;
            }
        }
        return null;
    }

    /**
     * Keep the editor's request and give Magento's controller its normalised request.
     *
     * @param array $native
     * @return void
     */
    private function replace(array $native): void
    {
        $this->native = $native;
        $magento = $this->normaliser->normalise($native, $this->magento, $this->scoped, $this->type);
        $this->views[] = [$magento, $native];
        $this->request->setPostValue($magento);
    }
}
