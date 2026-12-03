<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Controller\Adminhtml\Build;

use Hyva\AdminFoundation\Model\Style\Aggregate;
use Hyva\AdminFoundation\Model\Style\Builder;
use Hyva\AdminFoundation\Model\Style\ThemeSources;
use Hyva\AdminFoundation\ViewModel\Styles;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Builds the admin stylesheet for a page that has none, or only an outdated one, and returns its URL.
 *
 * Only signed-in admin users reach this action. Sign-in pages use stylesheets shipped with the package and never
 * start a build.
 */
class Index extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_Backend::admin';

    public function __construct(
        Context $context,
        private readonly Builder $builder,
        private readonly Aggregate $aggregate,
        private readonly ThemeSources $themeSources,
        private readonly Styles $styles,
        private readonly JsonFactory $jsonFactory,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    public function execute(): Json
    {
        $result = $this->jsonFactory->create()->setHeader('Cache-Control', 'no-store', true);
        $theme = (string) $this->getRequest()->getParam('theme', ThemeSources::BASE);
        $surface = $this->getRequest()->getParam('surface') === Aggregate::COMPAT ? Aggregate::COMPAT : Aggregate::NATIVE;
        try {
            // Throws unless the code names Hyva/admin or one of its registered child themes.
            $this->themeSources->getEntries($theme);
            $this->builder->ensure($theme);
            $path = $this->aggregate->getValidPath($theme, $surface) ?? $this->aggregate->getLastPath($theme, $surface);
            if ($path === null) {
                throw new LocalizedException(__('The admin stylesheet was built but cannot be read from pub/static.'));
            }

            return $result->setData(['url' => $this->styles->getUrlForPath($path)]);
        } catch (Throwable $exception) {
            $this->logger->error('Hyvä Admin styles could not be built for ' . $theme, ['exception' => $exception]);
            $message = $exception instanceof LocalizedException
                ? $exception->getMessage()
                : (string) __('The admin styles could not be built. See the exception log for details.');

            return $result->setHttpResponseCode(500)->setData(['error' => $message]);
        }
    }
}
