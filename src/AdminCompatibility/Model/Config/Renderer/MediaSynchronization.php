<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Config\Renderer;

use Hyva\AdminCompatibility\Model\Config\PreparedForm;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\MediaStorage\Block\System\Config\System\Storage\Media\Synchronize;
use Magento\MediaStorage\Controller\Adminhtml\System\Config\System\Storage;
use Magento\MediaStorage\Model\File\Storage as FileStorage;
use Magento\MediaStorage\Model\File\Storage\Flag;

class MediaSynchronization implements FieldRendererInterface
{
    public function __construct(private readonly AuthorizationInterface $authorization)
    {
    }

    public function translate(AbstractElement $element, PreparedForm $form, array $field): ?array
    {
        $renderer = $element->getRenderer();
        $storageId = 'system_media_storage_configuration_media_storage';
        $databaseId = 'system_media_storage_configuration_media_database';
        if (!$renderer instanceof Synchronize || !$form->getForm()->getElement($storageId)
            || !$form->getForm()->getElement($databaseId)
        ) {
            return null;
        }
        if (!$this->authorization->isAllowed(Storage::ADMIN_RESOURCE)) {
            return $field + ['visible' => false];
        }

        return array_replace($field, [
            'type' => 'action',
            'controlBlock' => 'mediaSynchronization',
            'widget' => [
                'kind' => 'mediaSynchronization',
                'storageId' => $storageId,
                'databaseId' => $databaseId,
                'databaseType' => (string) FileStorage::STORAGE_MEDIA_DATABASE,
                'runningState' => Flag::STATE_RUNNING,
                'startUrl' => $renderer->getAjaxSyncUrl(),
                'statusUrl' => $renderer->getAjaxStatusUpdateUrl(),
                'confirm' => (string) __('Synchronize media to the selected storage? This replaces the media in the destination.'),
                'running' => (string) __('Synchronizing media…'),
                'complete' => (string) __('Media is synchronized. Save Config to use the selected storage.'),
                'failure' => (string) __('The selected storage could not be verified. Try synchronizing again.'),
                'required' => (string) __('Synchronize the selected media storage before saving.'),
                'selectDatabase' => (string) __('Select a media database first.'),
            ],
        ]);
    }
}
