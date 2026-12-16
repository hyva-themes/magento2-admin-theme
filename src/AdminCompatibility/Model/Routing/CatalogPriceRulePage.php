<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Routing;

use Hyva\AdminCompatibility\Model\CatalogPriceRule\Form;
use Hyva\AdminCompatibility\Model\CatalogPriceRule\FormDraft;
use Hyva\AdminFoundation\Model\Routing\RouteCapabilityInterface;
use Hyva\AdminFoundation\Model\Value;
use Magento\Backend\Model\Session;
use Magento\CatalogRule\Controller\Adminhtml\Promo\Catalog;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Psr\Log\LoggerInterface;

class CatalogPriceRulePage implements RouteCapabilityInterface, ArgumentInterface
{
    private const DRAFT = 'catalog_rule';

    private bool $checked = false;
    private ?array $prepared = null;

    public function __construct(
        private readonly Form $form,
        private readonly AuthorizationInterface $authorization,
        private readonly Session $session,
        private readonly DataPersistorInterface $draft,
        private readonly FormDraft $formDraft,
        private readonly LoggerInterface $logger
    ) {
    }

    public function prepare(RequestInterface $request): bool
    {
        $id = $request->getParam('id');
        if (!$request instanceof Http || !$this->authorization->isAllowed(Catalog::ADMIN_RESOURCE) || $request->getParam('isAjax')
            || ($id !== null && Value::id($id) === null)
        ) {
            return false;
        }

        if (!$this->checked) {
            $this->checked = true;
            $context = $this->formDraft->enter($request, (int) $id);
            $draft = $context['owned'] ? null : $this->draft->get(self::DRAFT);
            $pageData = $context['owned'] ? null : $this->session->getPageData();
            if (($draft && !$this->matchesDraft($draft, (int) $id)) || ($pageData && $pageData !== $draft)) {
                return false;
            }
            try {
                $form = $this->form->prepare((int) $id, $context['owned'] ? $context['values'] : ($draft ?: []), $context['owned']);
                if ($form !== null) {
                    $this->prepared = $this->formDraft->decorate((int) $id, $form, $context);
                    // Values of a refused save: the form starts with unsaved changes.
                    $this->prepared['draft'] = (bool) ($context['owned'] ? $context['values'] : $draft);
                }
            } catch (NoSuchEntityException) {
                return false;
            } catch (\Throwable $error) {
                $this->logger->warning('Hyvä Admin could not prepare the catalog price rule form.', ['exception' => $error]);
            } finally {
                if ($draft && $this->prepared === null) {
                    $this->draft->set(self::DRAFT, $draft);
                }
            }
        }

        return $this->prepared !== null && $this->prepared['id'] === (int) $id;
    }

    public function getPrepared(): ?array
    {
        return $this->prepared;
    }

    private function matchesDraft(mixed $draft, int $id): bool
    {
        if (!is_array($draft)) {
            return false;
        }

        $draftId = $draft['rule_id'] ?? '';
        return (is_int($draftId) || is_string($draftId))
            && ($draftId === '' || ctype_digit((string) $draftId)) && (int) $draftId === $id;
    }
}
