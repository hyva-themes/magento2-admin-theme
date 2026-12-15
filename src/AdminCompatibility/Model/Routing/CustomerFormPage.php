<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Routing;

use Hyva\AdminCompatibility\Model\Customer\Activity;
use Hyva\AdminCompatibility\Model\Customer\Addresses;
use Hyva\AdminCompatibility\Model\Customer\Form;
use Hyva\AdminCompatibility\Model\Customer\FormDraft;
use Hyva\AdminCompatibility\Model\Customer\ItemConfiguration;
use Hyva\AdminCompatibility\Model\Customer\LegacySections;
use Hyva\AdminCompatibility\Model\Grid\SourceInterface;
use Hyva\AdminFoundation\Model\Routing\ThemeRouteCapabilityInterface;
use Magento\Backend\Model\Session;
use Magento\Customer\Controller\Adminhtml\Index\Edit;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Psr\Log\LoggerInterface;

class CustomerFormPage implements ThemeRouteCapabilityInterface, SourceInterface, ArgumentInterface
{
    private bool $checked = false;
    private ?array $prepared = null;

    public function __construct(
        private readonly Form $form,
        private readonly Activity $activity,
        private readonly Addresses $addresses,
        private readonly LegacySections $sections,
        private readonly ItemConfiguration $items,
        private readonly FormDraft $drafts,
        private readonly AuthorizationInterface $authorization,
        private readonly Session $session,
        private readonly LoggerInterface $logger
    ) {
    }

    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        $id = $request->getParam('id', 0);
        $activeTab = $request->getParam('active_tab');
        $tabView = match ($activeTab) {
            'cart' => 'cart',
            'review' => Activity::REVIEWS,
            default => null,
        };
        $view = $request->getParam(Activity::VIEW, $tabView ?? 'account');
        if (!$request instanceof Http || (!is_int($id) && !is_string($id)) || !ctype_digit((string) $id)
            || !is_string($view) || !preg_match('/\A[a-z][a-z_]*\z/', $view)
            || $request->getParam('isAjax') || ($activeTab && $tabView !== $view)
            || !$this->authorization->isAllowed(Edit::ADMIN_RESOURCE)
        ) {
            return false;
        }

        if (!$this->checked) {
            $this->checked = true;
            $pending = $this->session->getCustomerFormData();
            $draft = $this->drafts->trusted($pending);
            if ($pending && $draft === null) {
                return false;
            }
            if ($draft !== null) {
                $this->session->unsCustomerFormData();
                if ($draft['id'] === (int) $id && $request->isGet()
                    && $request->getFullActionName() === ($draft['id'] ? 'customer_index_edit' : 'customer_index_new')
                    && $request->getQueryValue(FormDraft::DISCARD) === '1'
                ) {
                    $draft = null;
                }
            }
            try {
                $values = $draft !== null && $draft['id'] === (int) $id && $view === 'account'
                    ? $draft['customer'] : [];
                $scopeProof = $draft['data'][FormDraft::SCOPE_PROOF] ?? null;
                $form = $this->form->prepare((int) $id, $view, $values, $scopeProof, $theme);
                if ($form !== null) {
                    $activity = $this->prepareView($request, $theme, $form, $view);
                    $this->prepared = $activity === null ? null : $form + $activity;
                }
            } catch (NoSuchEntityException) {
                return false;
            } catch (\Throwable $error) {
                $this->logger->warning('Hyvä Admin could not prepare the customer form.', ['exception' => $error]);
            } finally {
                if ($draft !== null) {
                    $this->session->setCustomerFormData($draft['data']);
                }
            }
        }

        return $this->prepared !== null && $this->prepared['id'] === (int) $id;
    }

    private function prepareView(Http $request, ThemeInterface $theme, array $form, string $view): ?array
    {
        $id = (int) $form['id'];
        $item = $request->getParam(ItemConfiguration::ITEM);
        if ($item !== null && $request->isGet() && in_array($view, ['cart', 'wishlist'], true)) {
            $website = $view === 'cart' ? ItemConfiguration::positiveId($request->getParam('website_id')) : 0;
            return ['itemConfiguration' => $this->items->prepare(
                $view,
                $id,
                ItemConfiguration::positiveId($item),
                $website,
                $theme,
                ItemConfiguration::gridQuery($request)
            )];
        }
        return match ($view) {
            'account' => [],
            Form::OVERVIEW => $this->overview($request, $theme, $id),
            Addresses::VIEW => $this->addresses->prepare($request, $id),
            default => match (true) {
                !empty($form['tabs'][$view]['nativeSection']) => [],
                !empty($form['tabs'][$view]['legacySection'])
                    => $this->sections->prepare($request, $theme, $this->form->declaration(), $id, $view),
                default => $this->activity->prepare($request, $theme, $id, $view, $form['newsletterBlock']),
            },
        };
    }

    private function overview(Http $request, ThemeInterface $theme, int $id): ?array
    {
        $tables = $this->sections->overview($request, $theme, $this->form->declaration(), $id);

        return $tables === null ? null : ['overview' => $tables];
    }

    public function getPrepared(): ?array
    {
        return $this->prepared;
    }

    public function getGrid(): array
    {
        return $this->prepared['grid'] ?? [];
    }
}
