<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Model\Attention;

use Hyva\AdminShell\Model\Attention\Action\ClientEvent;
use Hyva\AdminShell\Model\Attention\Action\Link;
use Hyva\AdminShell\Model\Attention\Action\Post;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\Serialize\Serializer\Json;

/**
 * Turns an action into the element the panel renders: a link, or a button that notices.js wires up.
 */
class ActionSerializer
{
    public const RUN_ROUTE = 'hyva_admin_attention/action/run';

    public function __construct(
        private readonly UrlInterface $urlBuilder,
        private readonly Json $json
    ) {
    }

    /**
     * @return array{tag: string, label: string, style: string, newTab: bool, attributes: array<string, string>}|null
     *         Null for a target the panel does not know.
     */
    public function serialize(Action $action): ?array
    {
        $target = $action->target;
        $attributes = ['data-attention-action' => $action->id];
        $tag = 'button';
        $newTab = false;

        if ($target instanceof Link) {
            $tag = 'a';
            $attributes['href'] = $target->url !== ''
                ? $target->url
                : $this->urlBuilder->getUrl($target->route, $target->params);
            if ($target->newTab) {
                $newTab = true;
                $attributes['target'] = '_blank';
                $attributes['rel'] = 'noopener noreferrer';
            }
        } elseif ($target instanceof Post) {
            $attributes['type'] = 'button';
            $attributes['data-attention-post'] = $this->urlBuilder->getUrl(
                $target->route !== '' ? $target->route : self::RUN_ROUTE
            );
            if ($target->route !== '' && $target->params) {
                $attributes['data-attention-params'] = (string) $this->json->serialize($target->params);
            }
            if ((string) $target->confirm !== '') {
                $attributes['data-attention-confirm'] = (string) $target->confirm;
            }
        } elseif ($target instanceof ClientEvent) {
            $attributes['type'] = 'button';
            $attributes['data-attention-event'] = $target->name;
            $attributes['data-attention-payload'] = (string) $this->json->serialize((object) $target->payload);
        } else {
            return null;
        }

        return [
            'tag' => $tag,
            'label' => (string) $action->label,
            'style' => $action->style,
            'newTab' => $newTab,
            'attributes' => $attributes,
        ];
    }
}
