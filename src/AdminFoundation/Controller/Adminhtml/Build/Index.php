<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Controller\Adminhtml\Build;

use Hyva\AdminFoundation\Model\Style\Aggregate;
use Hyva\AdminFoundation\Model\Style\BuildInProgressException;
use Hyva\AdminFoundation\Model\Style\Builder;
use Hyva\AdminFoundation\Model\Style\ThemeSources;
use Hyva\AdminFoundation\ViewModel\Styles;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use InvalidArgumentException;
use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Builds the admin stylesheet for a page that has none, or only an outdated one, and returns its URL.
 *
 * Only signed-in admin users reach this action. Sign-in pages use stylesheets shipped with the package and never
 * start a build. While another request builds the same theme the action answers 202 with `pending`, and the page
 * asks again. Error details are returned only to admins who may see them (see Styles::canSeeBuildDetails()).
 */
class Index extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_Backend::admin';
    private const THEME_PATTERN = '~\A[\w-]{1,64}/[\w-]{1,64}\z~';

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
        $theme = $this->getRequest()->getParam('theme', ThemeSources::BASE);
        if (!$this->isThemeCode($theme)) {
            return $this->rejectTheme($result);
        }
        $surface = $this->getRequest()->getParam('surface') === Aggregate::COMPAT ? Aggregate::COMPAT : Aggregate::NATIVE;
        try {
            $this->themeSources->getEntries($theme);
        } catch (InvalidArgumentException) {
            return $this->rejectTheme($result);
        }
        try {
            $this->builder->ensure($theme);
            $path = $this->aggregate->getValidPath($theme, $surface) ?? $this->aggregate->getLastPath($theme, $surface);
            if ($path === null) {
                throw new LocalizedException(__('The admin stylesheet was built but cannot be read from pub/static.'));
            }

            return $result->setData(['url' => $this->styles->getUrlForPath($path)]);
        } catch (BuildInProgressException $exception) {
            return $result->setHttpResponseCode(202)->setData(['pending' => true, 'error' => $exception->getMessage()]);
        } catch (Throwable $exception) {
            $this->logger->error('Hyvä Admin styles could not be built', ['theme' => $theme, 'exception' => $exception]);

            return $result->setHttpResponseCode(500)->setData(['error' => $this->describe($exception)]);
        }
    }

    private function isThemeCode(mixed $theme): bool
    {
        return is_string($theme) && ($theme === ThemeSources::BASE || preg_match(self::THEME_PATTERN, $theme) === 1);
    }

    /** Only Hyva/admin and its registered child themes are built; anything else is answered without logging. */
    private function rejectTheme(Json $result): Json
    {
        return $result->setHttpResponseCode(400)
            ->setData(['error' => (string) __('Expected Hyva/admin or one of its registered child themes.')]);
    }

    private function describe(Throwable $exception): string
    {
        return $exception instanceof LocalizedException && $this->styles->canSeeBuildDetails()
            ? $exception->getMessage()
            : (string) __('The admin styles could not be built. See the exception log or run bin/magento hyva:admin:build for details.');
    }
}
