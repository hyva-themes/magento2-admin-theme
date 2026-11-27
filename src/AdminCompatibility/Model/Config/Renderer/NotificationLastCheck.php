<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Config\Renderer;

use Hyva\AdminCompatibility\Model\Config\PreparedForm;
use Magento\Config\Block\System\Config\Form\Field\Notification;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\Stdlib\DateTime\DateTimeFormatterInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;

class NotificationLastCheck implements FieldRendererInterface
{
    public function __construct(
        private readonly CacheInterface $cache,
        private readonly TimezoneInterface $timezone,
        private readonly DateTimeFormatterInterface $formatter
    ) {
    }

    public function translate(AbstractElement $element, PreparedForm $form, array $field): ?array
    {
        if (!$element->getRenderer() instanceof Notification) {
            return null;
        }
        $timestamp = (int) $this->cache->load('admin_notifications_lastcheck');
        $format = $this->timezone->getDateTimeFormat(\IntlDateFormatter::MEDIUM);

        return array_replace($field, [
            'type' => 'display',
            'controlBlock' => 'displayValue',
            'canInherit' => false,
            'value' => $this->formatter->formatObject($this->timezone->date($timestamp), $format),
        ]);
    }
}
