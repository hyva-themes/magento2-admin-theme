<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Routing;

use Hyva\AdminCompatibility\Model\Grid\LayoutProbe;
use Hyva\AdminFoundation\Model\Routing\PageHooksInterface;
use Hyva\AdminFoundation\Model\Routing\PostPageCapabilityInterface;
use Magento\Backend\Block\Page;
use Magento\Backend\Block\Store\Switcher;
use Magento\Email\Controller\Adminhtml\Email\Template as EmailController;
use Magento\Email\ViewModel\Template\Preview\Form as EmailForm;
use Magento\Framework\App\Area;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\View;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Newsletter\Block\Adminhtml\Queue\Preview\Form as QueueForm;
use Magento\Newsletter\Block\Adminhtml\Template\Preview\Form as TemplateForm;
use Psr\Log\LoggerInterface;

class EmailPreviewPage implements PostPageCapabilityInterface, PageHooksInterface
{
    private const TRANSACTIONAL = 'adminhtml_email_template_preview';
    // Newsletter's Template and Queue ADMIN_RESOURCE, spelled out: Newsletter may be removed with a composer replace,
    // and reading its constants would then break transactional email previews too.
    private const ACTIONS = [
        self::TRANSACTIONAL => [EmailController::ADMIN_RESOURCE],
        'newsletter_template_preview' => ['Magento_Newsletter::template'],
        'newsletter_queue_preview' => ['Magento_Newsletter::template', 'Magento_Newsletter::queue'],
    ];

    private bool $controllerReady = false;
    private ?bool $supported = null;

    public function __construct(
        private readonly Http $request,
        private readonly AuthorizationInterface $authorization,
        private readonly Validator $formKey,
        private readonly DesignInterface $design,
        private readonly LayoutProbe $probe,
        private readonly LoggerInterface $logger
    ) {
    }

    public function beforeLoadLayout(View $view): void
    {
        if (isset(self::ACTIONS[$this->request->getFullActionName()])) {
            $this->controllerReady = true;
            $this->design->setDesignTheme($this->design->getDesignTheme(), Area::AREA_ADMINHTML);
        }
    }

    public function acceptsPostPage(Http $request): bool
    {
        return !$request->isAjax() && $this->formKey->validate($request);
    }

    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        if (!$this->controllerReady || !$request instanceof Http) {
            return false;
        }
        $action = $request->getFullActionName();
        $resources = self::ACTIONS[$action] ?? [];
        if (!$resources || array_filter($resources, fn (string $resource): bool => !$this->authorization->isAllowed($resource))) {
            return false;
        }
        if ($this->supported !== null) {
            return $this->supported;
        }

        try {
            $update = $this->probe->update($theme, 'hyva_admin_email_preview', [$action]);
            $xml = $update->asSimplexml();
            $pages = $xml->xpath('//referenceContainer[@name="root"]/block[@name="preview.page.content"]');
            $transactional = $action === self::TRANSACTIONAL;
            if (count($pages) !== 1 || count($xml->xpath('//block')) !== ($transactional ? 2 : 4)
                || $xml->xpath('//move | //uiComponent | //referenceBlock | //container') || !$this->supportsHead($xml, $transactional)
            ) {
                return $this->supported = false;
            }

            $page = $pages[0];
            if ((string) $page['class'] !== Page::class) {
                return $this->supported = false;
            }
            if ($transactional) {
                $arguments = $page->xpath('arguments/argument');
                return $this->supported = (string) $page['template'] === 'Magento_Email::preview/iframeswitcher.phtml'
                    && count($page->children()) === 1 && count($arguments) === 1
                    && (string) $arguments[0]['name'] === 'preview_form_view_model'
                    && trim((string) $arguments[0]) === EmailForm::class;
            }

            $form = $page->xpath('block[@name="preview_form"]')[0] ?? null;
            $switcher = $page->xpath('block[@name="store_switcher"]')[0] ?? null;
            $formClass = $action === 'newsletter_queue_preview' ? QueueForm::class : TemplateForm::class;

            return $this->supported = (string) $page['template'] === 'Magento_Newsletter::preview/iframeswitcher.phtml'
                && count($page->children()) === 2 && $form && $switcher
                && $this->matches($form, $formClass, '')
                && $this->matches($switcher, Switcher::class, 'Magento_Backend::store/switcher.phtml');
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot translate the Magento email preview.', ['exception' => $error]);
        }

        return $this->supported = false;
    }

    private function supportsHead(\SimpleXMLElement $xml, bool $transactional): bool
    {
        foreach ($xml->xpath('//head/*') as $node) {
            if (!$transactional || $node->getName() !== 'remove' || !in_array((string) $node['src'], [
                'css/styles-old.css', 'css/styles.css', 'jquery/jstree/themes/default/style.css',
            ], true)) {
                return false;
            }
        }

        return true;
    }

    private function matches(\SimpleXMLElement $block, string $class, string $template): bool
    {
        return (string) $block['class'] === $class && (string) $block['template'] === $template
            && count($block->children()) === 0;
    }
}
