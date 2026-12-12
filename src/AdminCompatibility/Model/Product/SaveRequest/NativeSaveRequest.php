<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product\SaveRequest;

use Laminas\Stdlib\Parameters;
use Magento\Framework\App\Request\Http;

/**
 * The request as the theme's product save code reads it: the native editor's request (NativeSave), while Magento's
 * controller and other modules read it as Magento's form posts it. Route, query and user parameters are the real
 * request's. Outside a native editor's save it is the real request. Only the methods the theme's save code uses are
 * answered; it is not a request of its own.
 */
class NativeSaveRequest extends Http
{
    /**
     * The parent request is not built: every method the theme's save code calls is answered below.
     *
     * @param Http $request The real request.
     * @param NativeSave $save
     */
    public function __construct(
        private readonly Http $request,
        private readonly NativeSave $save
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getPostValue($name = null, $default = null)
    {
        if (!$this->save->isActive()) {
            return $this->request->getPostValue($name, $default);
        }
        $post = $this->save->native();
        if ($name === null) {
            return $post;
        }
        return $post[$name] ?? $default;
    }

    /**
     * @inheritDoc
     */
    public function getPost($name = null, $default = null)
    {
        if (!$this->save->isActive()) {
            return $this->request->getPost($name, $default);
        }
        if ($name === null) {
            return new Parameters($this->save->native());
        }
        return $this->save->native()[$name] ?? $default;
    }

    /**
     * @inheritDoc
     */
    public function setPostValue($name, $value = null)
    {
        $this->save->set($name, $value);
        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getParam($key, $default = null)
    {
        $key = (string) $key;
        if (!$this->save->isActive() || $this->request->getUserParam($key) !== null
            || $this->request->getQueryValue($key) !== null
        ) {
            return $this->request->getParam($key, $default);
        }
        return $this->save->native()[$key] ?? $default;
    }

    /**
     * @inheritDoc
     */
    public function getParams()
    {
        if (!$this->save->isActive()) {
            return $this->request->getParams();
        }
        return $this->request->getUserParams() + (array) $this->request->getQueryValue() + $this->save->native();
    }

    /**
     * @inheritDoc
     */
    public function setParam($key, $value)
    {
        $this->request->setParam($key, $value);
        return $this;
    }

    /**
     * @inheritDoc
     */
    public function getUserParam($name, $default = null)
    {
        return $this->request->getUserParam($name, $default);
    }

    /**
     * @inheritDoc
     */
    public function getUserParams()
    {
        return $this->request->getUserParams();
    }

    /**
     * @inheritDoc
     */
    public function getQueryValue($name = null, $default = null)
    {
        return $this->request->getQueryValue($name, $default);
    }

    /**
     * @inheritDoc
     */
    public function getFullActionName($delimiter = '_')
    {
        return $this->request->getFullActionName($delimiter);
    }

    /**
     * @inheritDoc
     */
    public function isPost()
    {
        return $this->request->isPost();
    }

    /**
     * @inheritDoc
     */
    public function getFiles($name = null, $default = null)
    {
        return $this->request->getFiles($name, $default);
    }

    /**
     * @inheritDoc
     */
    public function getMethod()
    {
        return $this->request->getMethod();
    }
}
