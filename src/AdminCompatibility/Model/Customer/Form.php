<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Customer;

use Magento\Backend\Model\UrlInterface;
use Magento\Customer\Block\Adminhtml\Edit\Tab\Newsletter;
use Magento\Customer\Block\Adminhtml\Edit\Tab\View as ViewTab;
use Magento\Customer\Block\Adminhtml\Edit\Tab\View\PersonalInfo;
use Magento\Customer\Controller\Adminhtml\Index\Cart;
use Magento\Customer\Controller\Adminhtml\Index\Wishlist;
use Magento\Customer\Ui\Component\Form\AddressFieldset;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\View\Element\UiComponent\ContextFactory;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Framework\View\Layout\Data\StructureFactory;
use Magento\Framework\View\LayoutFactory;
use Magento\LoginAsCustomerAdminUi\Ui\Customer\Component\Control\LoginAsCustomerButton;
use Magento\Paypal\Block\Adminhtml\Customer\Edit\Tab\Agreement;
use Magento\Review\Block\Adminhtml\ReviewTab;
use Magento\Ui\Component\Form\Fieldset;
use Magento\Ui\Component\HtmlContent;
use Magento\Ui\Config\DataFactory;
use Magento\Sales\Block\Adminhtml\CustomerOrdersTab;
use Magento\Sales\Block\Adminhtml\ShoppingCartsTab;
use Magento\Sales\Controller\Adminhtml\Order\View;
use Magento\Wishlist\Block\Adminhtml\WishlistTab;

class Form
{
    public const OVERVIEW = 'overview';

    private const FORM_NAMESPACE = 'customer_form';
    private const TABS = [
        'customer_form_data_source', 'customer', 'address', 'customer_edit_tab_view_content',
        'orders_content', 'cart_content', 'newsletter_content', 'customer_edit_tab_agreements_content',
        'reviews_content', 'wishlist_content', 'store_credit',
    ];

    public function __construct(
        private readonly LayoutFactory $layouts,
        private readonly StructureFactory $structures,
        private readonly ContextFactory $contexts,
        private readonly UiComponentFactory $components,
        private readonly DataFactory $uiConfig,
        private readonly UrlInterface $url,
        private readonly ResolverInterface $locale,
        private readonly FormFields $fields,
        private readonly AuthorizationInterface $authorization,
        private readonly FormActions $actions,
        private readonly FormDraft $drafts,
        private readonly array $nativeSections = [],
        private readonly ?LegacySections $legacySections = null
    ) {
    }

    public function declaration(): array
    {
        return $this->uiConfig->create(['componentName' => self::FORM_NAMESPACE])->get(self::FORM_NAMESPACE);
    }

    public function prepare(
        int $id,
        string $view = 'account',
        array $draft = [],
        mixed $scopeProof = null,
        ?ThemeInterface $theme = null
    ): ?array {
        $namespace = self::FORM_NAMESPACE;
        $declaration = $this->declaration();
        if (!$this->supportsDeclaration($declaration)) {
            return null;
        }
        $legacyContents = $this->legacySections?->contents() ?? [];
        $legacy = array_intersect($legacyContents, array_keys($declaration['children'] ?? []));
        $legacyTabs = !$legacy ? [] : ($theme ? $this->legacySections->tabs($declaration, $theme, $id) : null);
        $carried = !$legacy ? [] : ($theme ? $this->legacySections->carried(
            $declaration,
            $theme,
            $id,
            $this->legacySections->section($view) ? $view : null
        ) : null);
        if ($legacyTabs === null || $carried === null) {
            return null;
        }

        $context = $this->contexts->create(['namespace' => $namespace, 'pageLayout' => $this->layouts->create()]);
        $form = $this->components->create($namespace, null, [
            'context' => $context,
            'structure' => $this->structures->create(),
        ]);
        $provider = $context->getDataProvider();
        $providerConfig = $provider->getConfigData();
        $saveUrl = $this->url->getUrl('customer/index/save');
        $validateUrl = $this->url->getUrl('customer/index/validate');
        if (($providerConfig['submit_url'] ?? null) !== $saveUrl || ($providerConfig['validate_url'] ?? null) !== $validateUrl
            || $provider->getRequestFieldName() !== 'id' || $provider->getPrimaryFieldName() !== 'entity_id'
        ) {
            return null;
        }

        $source = $form->getDataSourceData()['data'] ?? [];
        $customer = $source['customer'] ?? [];
        $creating = $id === 0;
        if ((int) ($source['customer_id'] ?? 0) !== $id || (int) ($customer['entity_id'] ?? 0) !== $id
            || (!$creating && (!is_string($customer['firstname'] ?? null) || !is_string($customer['lastname'] ?? null)
                || !empty($customer['confirmation']) || (int) ($customer['website_id'] ?? 0) < 1))
        ) {
            return null;
        }

        $account = null;
        foreach ($form->getChildComponents() as $child) {
            if (!in_array($child->getName(), self::TABS, true) && !isset($this->nativeSections[$child->getName()])
                && !in_array($child->getName(), $legacyContents, true)
            ) {
                return null;
            }
            if ($child instanceof Fieldset && $child->getName() === 'customer') {
                $account = $child;
            }
        }
        $translated = $account ? $this->fields->prepare(
            $account,
            $customer,
            $creating,
            $draft,
            $view === 'account',
            $scopeProof,
            $this->url->getUrl(AttachmentField::UPLOAD_ROUTE, ['_secure' => true])
        ) : null;
        if ($translated === null) {
            return null;
        }
        $actions = $this->actions->prepare($declaration['arguments']['data']['buttons'], $id);
        if ($actions === null || (in_array($view, ['account', 'newsletter'], true) && !isset($actions['save']))) {
            return null;
        }
        $tabs = [];
        $newsletter = null;
        if ($id) {
            $orders = $this->tab($declaration, 'orders', CustomerOrdersTab::class, View::ADMIN_RESOURCE);
            $newsletter = $this->tab($declaration, 'newsletter', Newsletter::class, 'Magento_Newsletter::subscriber');
            $cart = $this->authorization->isAllowed(Cart::ADMIN_RESOURCE)
                && $this->tab($declaration, 'cart', ShoppingCartsTab::class, 'Magento_Cart::manage');
            $wishlist = $this->authorization->isAllowed(Wishlist::ADMIN_RESOURCE)
                && $this->tab($declaration, 'wishlist', WishlistTab::class, '');
            $reviewResource = Activity::RESOURCES[Activity::REVIEWS];
            $reviews = $this->authorization->isAllowed($reviewResource)
                && $this->tab($declaration, 'reviews', ReviewTab::class, $reviewResource);
            $agreements = $this->authorization->isAllowed(Activity::RESOURCES[Activity::AGREEMENTS])
                && $this->tab($declaration, 'customer_edit_tab_agreements', Agreement::class, '');
            $edit = 'customer/index/edit';
            $params = ['id' => $id];
            $overview = $this->overviewLabel($declaration);
            if ($overview !== null) {
                $tabs[self::OVERVIEW] = [
                    'label' => $overview, 'url' => $this->url->getUrl($edit, $params + [Activity::VIEW => self::OVERVIEW]),
                ];
            }
            $tabs['account'] = ['label' => __('Account'), 'url' => $this->url->getUrl($edit, $params)];
            foreach ([
                Addresses::VIEW => [$form->getComponent('address') instanceof AddressFieldset, __('Addresses')],
                'orders' => [$orders, __('Orders')],
                Activity::AGREEMENTS => [$agreements, __('Billing Agreements')],
                'cart' => [$cart, __('Shopping Cart')],
                'wishlist' => [$wishlist, __('Wish List')],
                'newsletter' => [$newsletter, __('Newsletter')],
                Activity::REVIEWS => [$reviews, __('Product Reviews')],
            ] as $name => [$available, $label]) {
                if ($available) {
                    $tabs[$name] = ['label' => $label, 'url' => $this->url->getUrl($edit, $params + [Activity::VIEW => $name])];
                }
            }
            foreach ($legacyTabs as $name => $tab) {
                $entry = [$name => [
                    'label' => $tab['label'],
                    'url' => $this->url->getUrl($edit, $params + [Activity::VIEW => $name]),
                    'legacySection' => true,
                ]];
                $position = $tab['after'] !== '' ? array_search($tab['after'], array_keys($tabs), true) : false;
                $tabs = $position === false ? $tabs + $entry
                    : array_slice($tabs, 0, $position + 1, true) + $entry + array_slice($tabs, $position + 1, null, true);
            }
            foreach ($this->nativeSections as $name => $section) {
                if ($form->getComponent($name) instanceof Fieldset && $this->authorization->isAllowed($section['resource'])) {
                    $tabs[$name] = [
                        'label' => __($section['label']),
                        'url' => $this->url->getUrl($edit, $params + [Activity::VIEW => $name]),
                        'nativeSection' => true,
                    ];
                }
            }
        }
        if ($view !== 'account' && !isset($tabs[$view])) {
            return null;
        }
        $legacyView = !empty($tabs[$view]['legacySection']);
        if ($view === 'account') {
            $translated['hidden'][FormDraft::PROOF] = $this->drafts->proof($id);
        } elseif ($view === 'newsletter' || $legacyView) {
            $translated['hidden'] = ['customer[entity_id]' => $id] + ($legacyView
                ? [LegacySections::PROOF => $this->drafts->sectionProof($id, $view)]
                : [FormDraft::NEWSLETTER_PROOF => $this->drafts->newsletterProof($id)]);
            $translated['scope'] = $translated['dates'] = $translated['omitUntouched'] = [];
            $validateUrl = '';
        }
        // Magento's form posts the untouched fields of every tab with each save; some modules read them on every save.
        $translated['hidden'] += $carried;
        $translated['providerValues'] = [];
        if ($view === 'account') {
            $providerValues = $this->fields->providerValues($source, $translated, $form);
            if ($providerValues === null) {
                return null;
            }
            $translated['providerValues'] = $providerValues;
        }

        return [
            'id' => $id,
            'title' => $creating ? __('New Customer') : $customer['firstname'] . ' ' . $customer['lastname'],
            'locale' => str_replace('_', '-', $this->locale->getLocale()),
            'saveUrl' => $view === 'newsletter' || $legacyView
                ? $this->url->getUrl('customer/index/save', [Activity::VIEW => $view]) : $saveUrl,
            'validateUrl' => $validateUrl,
            'backUrl' => $this->url->getUrl('customer/index/index'),
            // Opens the form again without the edits; with a refused save's draft shown, it also drops that draft
            // (kept in the session until a save holds). A saved customer has the address only then.
            'resetUrl' => match (true) {
                $creating => $this->url->getUrl('customer/index/new', $draft ? ['_query' => [FormDraft::DISCARD => '1']] : []),
                $view === 'account' && $draft !== [] => $this->url->getUrl('customer/index/edit', ['id' => $id, '_query' => [FormDraft::DISCARD => '1']]),
                default => '',
            },
            'view' => $view,
            // Entered values Magento returned with a rejected save: the editor opens with unsaved changes.
            'restoredDraft' => $view === 'account' && $draft !== [],
            'tabs' => $tabs,
            'actions' => $actions,
            'newsletterBlock' => $newsletter,
            // On every tab of a saved customer, as Magento's own OrderButton offers it.
            'createOrderUrl' => !$creating && $this->authorization->isAllowed('Magento_Sales::create')
                && isset($declaration['arguments']['data']['buttons']['order'])
                ? $this->url->getUrl('sales/order_create/start', ['customer_id' => $id]) : '',
            'addresses' => [
                'billing' => $this->addressLines($source['default_billing_address'] ?? []),
                'shipping' => $this->addressLines($source['default_shipping_address'] ?? []),
            ],
        ] + $translated;
    }

    private function overviewLabel(array $declaration): ?string
    {
        $content = $declaration['children']['customer_edit_tab_view_content'] ?? [];
        if (($content['attributes']['class'] ?? null) !== HtmlContent::class || !empty($content['children'])
            || ($content['arguments']['data']['config'] ?? null) !== ['component' => 'Magento_Ui/js/form/components/html']
        ) {
            return null;
        }

        $tab = $this->tabBlock($declaration, 'customer_edit_tab_view', ViewTab::class, '');
        if (!$tab || count($tab->attributes()) !== 3 || (string) $tab['template'] !== 'Magento_Customer::tab/view.phtml'
            || count($tab->children()) !== 2 || count($tab->arguments) !== 1
            || count($tab->arguments->children()) !== 2 || count($tab->block) !== 1
        ) {
            return null;
        }
        $info = $tab->block;
        $labels = $tab->xpath('./arguments/argument[@name="tab_label"]');
        if (count($info->attributes()) !== 3 || count($info->children())
            || (string) $info['name'] !== 'personal_info' || (string) $info['class'] !== PersonalInfo::class
            || (string) $info['template'] !== 'Magento_Customer::tab/view/personal_info.phtml'
            || count($labels) !== 1 || trim((string) $labels[0]) === ''
        ) {
            return null;
        }

        return (string) __((string) $labels[0]);
    }

    private function tab(array $declaration, string $name, string $class, string $resource): ?string
    {
        return $this->tabBlock($declaration, $name, $class, $resource)?->asXML() ?: null;
    }

    private function tabBlock(array $declaration, string $name, string $class, string $resource): ?\SimpleXMLElement
    {
        $block = $declaration['children'][$name . '_content']['arguments']['block'] ?? [];
        if (($block['name'] ?? null) !== $name || !is_string($block['layout'] ?? null)
            || ($resource !== '' && !$this->authorization->isAllowed($resource))
        ) {
            return null;
        }
        $layout = simplexml_load_string($block['layout'], options: LIBXML_NONET);
        $element = $layout ? $layout->xpath('./block') : [];
        if (count($element) !== 1 || (string) $element[0]['class'] !== $class
            || (string) $element[0]['name'] !== $name || (string) $element[0]['acl'] !== $resource
        ) {
            return null;
        }

        return $element[0];
    }

    private function supportsDeclaration(array $declaration): bool
    {
        if (array_diff(array_keys($declaration['children'] ?? []), self::TABS, $this->legacySections?->contents() ?? [])) {
            return false;
        }

        $buttons = $declaration['arguments']['data']['buttons'] ?? [];
        $core = 'Magento\\Customer\\Block\\Adminhtml\\Edit\\';
        $known = [
            'save_and_continue' => $core . 'SaveAndContinueButton',
            'save' => $core . 'SaveButton',
            'reset' => $core . 'ResetButton',
            'order' => $core . 'OrderButton',
            'resetPassword' => $core . 'ResetPasswordButton',
            'unlock' => $core . 'UnlockButton',
            'invalidateToken' => $core . 'InvalidateTokenButton',
            'delete' => $core . 'DeleteButton',
            'back' => $core . 'BackButton',
            'login_as_customer' => LoginAsCustomerButton::class,
        ] + $this->actions->navigationButtons();
        foreach ($buttons as $name => $class) {
            if (($known[$name] ?? null) !== $class) {
                return false;
            }
        }

        return isset($buttons['save']);
    }

    private function addressLines(array $address): array
    {
        $join = static fn (array $keys): string => implode(' ', array_filter(array_map(
            static fn (string $key): string => is_scalar($address[$key] ?? null) ? (string) $address[$key] : '',
            $keys
        )));
        $street = array_filter((array) ($address['street'] ?? []), 'is_string');

        return array_filter([
            $join(['prefix', 'firstname', 'middlename', 'lastname', 'suffix']),
            $join(['company']),
            ...$street,
            $join(['city', 'region', 'postcode']),
            $join(['country']),
            $join(['telephone']),
        ], static fn (string $line): bool => trim($line) !== '');
    }
}
