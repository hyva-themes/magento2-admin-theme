<?php
/**
 * Dispatches the real Linked Products controllers in the disposable installation.
 * Usage inside the sandbox: php verify.php <variant> <scenario> [group id]
 */
declare(strict_types=1);

use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Hyva\LinkedProducts\Controller\Adminhtml\Group\Edit;
use Hyva\LinkedProducts\Controller\Adminhtml\Group\NewAction;
use Hyva\LinkedProducts\Controller\Adminhtml\Group\Save;
use Magento\Backend\App\Request\BackendValidator;
use Magento\Backend\Model\Auth;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Area;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\Response\Http as Response;
use Magento\Framework\App\State;
use Magento\Framework\App\View;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Message\ManagerInterface as Messages;
use Magento\Framework\Module\Manager;
use Magento\Framework\ObjectManager\ConfigLoaderInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Store\Model\StoreManagerInterface;

[, $variant, $scenario] = $argv + [null, '', ''];
$groupId = (int) ($argv[3] ?? 1);
$site = getcwd();
if (!preg_match('~^/tmp/hyva-admin-prototype\.[a-zA-Z0-9]+$~D', $site) || realpath($site) !== $site
    || is_link("$site/app/etc/env.php")) {
    throw new RuntimeException('Run in the disposable installation.');
}
// phpcs:ignore Magento2.Security.IncludeFile.FoundIncludeFile -- a CLI script loads Magento's bootstrap or its own helper.
$database = (require "$site/app/etc/env.php")['db']['connection']['default'];
if ($database['dbname'] !== 'prototype' || !str_starts_with($database['host'], 'hyva-admin-demo-')) {
    throw new RuntimeException('Unexpected Magento database.');
}
$_SERVER += ['HTTP_HOST' => 'next.test', 'SERVER_NAME' => 'next.test', 'SERVER_PORT' => 443,
    'HTTPS' => 'on', 'REMOTE_ADDR' => '127.0.0.1', 'SCRIPT_NAME' => '/index.php', 'REQUEST_METHOD' => 'GET'];
// phpcs:ignore Magento2.Security.IncludeFile.FoundIncludeFile -- a CLI script loads Magento's bootstrap or its own helper.
require "$site/app/bootstrap.php";
$objects = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$objects->get(State::class)->setAreaCode(Area::AREA_ADMINHTML);
$objects->configure($objects->get(ConfigLoaderInterface::class)->load(Area::AREA_ADMINHTML));
$objects->get(StoreManagerInterface::class)->setCurrentStore('admin');

$expect = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};
$fixtures = [
    'base' => [],
    'field' => ['Prototype_GroupNote'],
    'rules' => ['Prototype_GroupNote', 'Prototype_RuleMixin'],
    'mixin' => ['Prototype_FieldMixin'],
    'mixin-compat' => ['Prototype_FieldMixin', 'HyvaPrototype_FieldMixinCompat'],
    'original' => ['Prototype_KeepOriginal'],
];
$expect(isset($fixtures[$variant]), 'Unknown variant.');
$modules = $objects->get(Manager::class);
foreach (array_unique(array_merge(...array_values($fixtures))) as $module) {
    $expect($modules->isEnabled($module) === in_array($module, $fixtures[$variant], true), "Module $module does not match the variant.");
}
$objects->get(Auth::class)->login('sections-probe', file_get_contents("$site/var/sections/password"));
if ($modules->isEnabled('Magento_TwoFactorAuth')) {
    $objects->get(Magento\TwoFactorAuth\Model\TfaSession::class)->grantAccess();
}

$dispatch = static function (string $action, array $route = [], ?array $post = null) use ($objects): array {
    $request = $objects->get(Http::class);
    $design = $objects->get(DesignInterface::class);
    $design->setArea(Area::AREA_ADMINHTML)->setDesignTheme('Magento/backend');
    $run = static function (string $class, ?string $action) use ($objects, $request, $route, $post): mixed {
        if ($action !== null) {
            $request->setMethod($post === null ? 'GET' : 'POST');
            $request->setRouteName('hyva_linkedproducts')->setModuleName('hyva_linkedproducts')->setControllerName('group')
                ->setActionName($action)->setParams($route);
            if ($post !== null) {
                $request->setPostValue($post + ['form_key' => $objects->get(FormKey::class)->getFormKey()]);
            } else {
                $request->setParam('key', $objects->get(UrlInterface::class)->getSecretKey('hyva_linkedproducts', 'group', $action));
            }
        }
        $request->setDispatched(true);
        $controller = $objects->create($class);
        $objects->get(BackendValidator::class)->validate($request, $controller);
        $objects->get(ManagerInterface::class)->dispatch('controller_action_predispatch', [
            'request' => $request, 'controller_action' => $controller,
        ]);
        return $controller->dispatch($request);
    };
    $response = $objects->get(Response::class);
    if ($action === 'new') {
        // Magento's front controller repeats the dispatch loop after a forward. Do the same here.
        $forward = $run(NewAction::class, 'new');
        $forward->renderResult($response);
        if ($request->getActionName() !== 'edit' || !$request->getBeforeForwardInfo()) {
            throw new RuntimeException('New did not forward to Edit.');
        }
        $result = $run(Edit::class, null);
    } else {
        $result = $run($action === 'save' ? Save::class : Edit::class, $action);
    }
    if ($result instanceof ResultInterface) {
        $result->renderResult($response);
    }
    $html = (string) $response->getBody();
    $handles = $objects->get(View::class)->getLayout()->getUpdate()->getHandles();
    $theme = $design->getDesignTheme()->getFullPath();
    $location = $response->getHeader('Location');
    return [
        'html' => $html,
        'handles' => $handles,
        'theme' => $theme,
        'status' => $response->getHttpResponseCode(),
        'location' => $location ? $location->getFieldValue() : null,
        'diagnostics' => $objects->get(FallbackDiagnostics::class)->getReport(),
        'native' => $theme === 'adminhtml/Hyva/admin' && in_array('hyva_admin_discovered_form', $handles, true),
    ];
};

$connection = $objects->get(ResourceConnection::class);
$stored = static function (int $groupId) use ($connection): array {
    $db = $connection->getConnection();
    $name = $db->fetchOne(
        $db->select()->from($connection->getTableName('hyva_commerce_linked_group'), 'group_name')->where('group_id = ?', $groupId)
    );
    $products = $db->fetchCol(
        $db->select()->from($connection->getTableName('hyva_commerce_linked_group_product'), 'product_id')
            ->where('group_id = ?', $groupId)->order('product_id')
    );
    return ['name' => $name === false ? null : (string) $name, 'products' => array_map('intval', $products)];
};

/** Reads the native form the way a browser would submit it, including the rows the picker script posts. */
$read = static function (string $html) use ($expect): array {
    $dom = new DOMDocument();
    $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($dom);
    $forms = $xpath->query('//form[@data-legacy-form]');
    $expect($forms->length === 1, 'Expected exactly one native form.');
    $form = $forms->item(0);
    $post = [];
    $order = [];
    $required = [];
    foreach ($xpath->query('.//input[@name] | .//select[@name] | .//textarea[@name]', $form) as $control) {
        $name = $control->getAttribute('name');
        if ($control->hasAttribute('disabled') || $xpath->query('ancestor::*[@data-collection-payload]', $control)->length) {
            continue;
        }
        $order[] = $name;
        if ($control->hasAttribute('required')) {
            $required[] = $name;
        }
        if ($control->nodeName === 'select') {
            $selected = [];
            foreach ($xpath->query('.//option[@selected]', $control) as $option) {
                $selected[] = $option->getAttribute('value');
            }
            if ($control->hasAttribute('multiple')) {
                $post[$name] = $selected;
            } else {
                $post[$name] = $selected[0] ?? '';
            }
        } elseif ($control->nodeName === 'textarea') {
            $post[$name] = $control->textContent;
        } elseif (!in_array($control->getAttribute('type'), ['checkbox', 'radio'], true) || $control->hasAttribute('checked')) {
            $post[$name] = $control->getAttribute('value');
        }
    }
    $collections = $xpath->query('.//*[@data-product-collection]', $form);
    $expect($collections->length === 1, 'Expected exactly one linked-products picker inside the form.');
    $spec = json_decode($collections->item(0)->getAttribute('data-collection-spec'), true, flags: JSON_THROW_ON_ERROR);
    $expect(count($spec['collections']) === 1 && $spec['collections'][0]['name'] === 'links[linked]', 'Unexpected picker collection.');
    $rows = $spec['collections'][0]['rows'];
    return [
        'action' => $form->getAttribute('action'),
        'post' => $post,
        'order' => $order,
        'required' => $required,
        'collection' => $spec['collections'][0],
        'rows' => array_map(static fn (array $row): int => (int) $row['id'], $rows),
        'buttons' => array_map(
            static fn (DOMNode $node): string => trim(preg_replace('/\s+/', ' ', $node->textContent)),
            iterator_to_array($xpath->query(
                '//form[@data-legacy-form]//button[@type="submit"] | //dialog[.//form[contains(@action, "/group/delete/")]]//button[@type="submit"]'
            ))
        ),
        'deleteAction' => $xpath->evaluate('string(//dialog//form[contains(@action, "/group/delete/")]/@action)'),
    ];
};
/** The request body a browser sends: PHP parses "a[]" and "a[b][0][c]" names into arrays. */
$body = static function (array $form): array {
    $pairs = [];
    foreach ($form['post'] as $name => $value) {
        foreach ((array) $value as $item) {
            $pairs[] = rawurlencode($name) . '=' . rawurlencode((string) $item);
        }
    }
    foreach ($form['rows'] as $index => $id) {
        $pairs[] = rawurlencode("links[linked][$index][id]") . '=' . $id;
    }
    parse_str(implode('&', $pairs), $post);
    unset($post['form_key']);
    return $post;
};
$usesMagentoUi = static fn (string $html): bool => str_contains($html, '"Magento_Ui/js/core/app"')
    && str_contains($html, 'hyva_linked_group_form');
$state = "$site/var/sections/group-$groupId.json";

$outcome = match ($scenario) {
    'view' => (function () use ($dispatch, $read, $expect, $stored, $groupId, $variant, $state, $usesMagentoUi): array {
        $page = $dispatch('edit', ['group_id' => $groupId]);
        $expect($page['native'], 'Expected the native form: ' . json_encode($page['diagnostics']));
        $expect(in_array('hyva_hyva_linked_group_form', $page['handles'], true), 'The component handle is missing.');
        $expect(!$usesMagentoUi($page['html']) && !str_contains($page['html'], 'requirejs/require'), 'Magento UI still initializes.');
        $expect(str_contains($page['html'], 'js/product-collections.js'), 'The picker script is not loaded.');
        $form = $read($page['html']);
        $db = $stored($groupId);
        $expect(str_contains($form['action'], '/hyva_linkedproducts/group/save/'), 'The form does not post to the original save action.');
        $expect(($form['post']['group_id'] ?? null) === (string) $groupId, 'The hidden group id is missing.');
        $expect(($form['post']['group_name'] ?? null) === $db['name'], 'The group name does not come from the provider.');
        $expect(in_array('group_name', $form['required'], true), 'Magento\'s required rule was lost.');
        $expect(isset($form['post']['link_attributes[]']) && $form['post']['link_attributes[]'] !== [], 'Link attributes are missing.');
        $expect(!array_filter(array_keys($form['post']), static fn (string $name): bool => str_starts_with($name, 'links')),
            'The provider\'s link rows were posted twice.');
        $sorted = $form['rows'];
        sort($sorted);
        $expect($sorted === $db['products'] && count($sorted) >= 2, 'The picker does not list the stored members.');
        $expect(($form['collection']['picker']['namespace'] ?? '') === 'hyva_linked_group_product_listing'
            && ($form['collection']['reachability']['url'] ?? '') !== '', 'The picker lost its listing or reachability source.');
        $expect(str_contains($form['deleteAction'], "/group_id/$groupId/"), 'Delete does not target this group.');
        $hasNote = in_array('merchant_note', $form['order'], true);
        $expect($hasNote === in_array($variant, ['field', 'rules'], true), 'The contributed field does not match the enabled modules.');
        if ($hasNote) {
            $names = array_values(array_intersect($form['order'], ['group_name', 'merchant_note', 'link_attributes[]']));
            $expect($names === ['group_name', 'merchant_note', 'link_attributes[]'], 'Magento\'s sort order was not kept.');
            $expect(in_array('merchant_note', $form['required'], true), 'The contributed field lost its required rule.');
        }
        file_put_contents($state, json_encode($form + ['name' => $db['name']], JSON_THROW_ON_ERROR));
        return [
            'native' => true,
            'fields' => array_values(array_diff($form['order'], ['form_key'])),
            'members' => $form['rows'],
            'attributes' => $form['post']['link_attributes[]'],
            'buttons' => $form['buttons'],
        ];
    })(),
    'save', 'restore' => (function () use ($dispatch, $body, $expect, $stored, $groupId, $state, $scenario): array {
        $form = json_decode(file_get_contents($state), true, flags: JSON_THROW_ON_ERROR);
        $before = $stored($groupId);
        $post = $body($form);
        $post['group_name'] = $scenario === 'save' ? $form['name'] . ' (renamed)' : preg_replace('/ \(renamed\)$/', '', $before['name']);
        if (array_key_exists('merchant_note', $post)) {
            $post['merchant_note'] = 'Spring window';
        }
        $page = $dispatch('save', [], $post + ['back' => 'edit']);
        $after = $stored($groupId);
        $expect(str_contains((string) $page['location'], "/group/edit/group_id/$groupId/"), 'Save did not return to the group: ' . $page['location']);
        $expect($after['name'] === $post['group_name'], 'The new name was not stored.');
        $expect($after['products'] === $before['products'], 'Saving changed the group\'s members.');
        return ['stored_name' => $after['name'], 'members_kept' => $after['products'], 'posted' => array_keys($post)];
    })(),
    'reject' => (function () use ($dispatch, $body, $expect, $stored, $groupId, $state, $objects): array {
        $form = json_decode(file_get_contents($state), true, flags: JSON_THROW_ON_ERROR);
        $before = $stored($groupId);
        $page = $dispatch('save', [], ['group_name' => ''] + $body($form));
        $messages = array_map(
            static fn ($message): string => (string) $message->getText(),
            $objects->get(Messages::class)->getMessages()->getErrors()
        );
        $expect($stored($groupId) === $before, 'A refused save changed the group.');
        $expect(str_contains((string) $page['location'], "/group/edit/group_id/$groupId/") && $messages !== [], 'The refusal did not return to the form.');
        return ['unchanged' => true, 'message' => $messages[0]];
    })(),
    'retry' => (function () use ($dispatch, $read, $body, $expect, $groupId, $state, $objects): array {
        // Save::rejectWithError() stores the refused submission in the session. A fresh process starts a new one.
        $form = json_decode(file_get_contents($state), true, flags: JSON_THROW_ON_ERROR);
        $objects->get(DataPersistorInterface::class)->set('hyva_linked_group', ['group_name' => 'Unsaved name'] + $body($form));
        $page = $dispatch('edit', ['group_id' => $groupId]);
        $expect($page['native'], 'The retry did not render natively: ' . json_encode($page['diagnostics']));
        $retry = $read($page['html']);
        $expect($retry['post']['group_name'] === 'Unsaved name', 'The typed name was lost.');
        $expect($retry['rows'] === $form['rows'], 'The selected products were lost.');
        $named = array_filter($retry['collection']['rows'], static fn (array $row): bool => ($row['name'] ?? '') !== '');
        $expect(count($named) === count($form['rows']), 'Retry rows have no product names.');
        return ['kept_name' => true, 'kept_members' => $retry['rows']];
    })(),
    'fallback' => (function () use ($dispatch, $expect, $groupId, $usesMagentoUi): array {
        $page = $dispatch('edit', ['group_id' => $groupId]);
        $expect(!$page['native'] && !str_contains($page['html'], 'data-legacy-form'), 'Expected the original Magento form.');
        $expect($usesMagentoUi($page['html']), 'The original UI form was not rendered.');
        return ['native' => false, 'theme' => $page['theme'], 'reasons' => $page['diagnostics']['reasons'] ?? null];
    })(),
    'new' => (function () use ($dispatch, $read, $expect, $usesMagentoUi): array {
        $page = $dispatch('new');
        $expect($page['native'] && !$usesMagentoUi($page['html']), 'New did not render natively: ' . json_encode($page['diagnostics']));
        $form = $read($page['html']);
        $expect(($form['post']['group_id'] ?? null) === '' && $form['post']['group_name'] === '' && $form['rows'] === [],
            'A new group is not empty.');
        $expect(in_array('group_name', $form['required'], true) && $form['deleteAction'] === '', 'A new group has the wrong controls.');
        return ['native' => true, 'empty' => true, 'buttons' => $form['buttons']];
    })(),
    'time' => (function () use ($dispatch, $groupId, $usesMagentoUi): array {
        // Request validation, predispatch, the controller and the complete response. Bootstrap and login are outside.
        $start = hrtime(true);
        $page = $dispatch('edit', ['group_id' => $groupId]);
        $ms = round((hrtime(true) - $start) / 1e6, 1);
        $renderer = match (true) {
            str_contains($page['html'], 'id="hyva-admin-linked-product-group"') => 'dedicated',
            $page['native'] => 'section',
            $usesMagentoUi($page['html']) => 'original',
            default => 'unknown',
        };
        return ['ms' => $ms, 'renderer' => $renderer, 'bytes' => strlen($page['html'])];
    })(),
    'profile' => (function () use ($objects, $groupId): array {
        // Translation alone, as the discovery plugin calls it, split into its main steps.
        $request = $objects->get(Http::class);
        $request->setMethod('GET');
        $request->setRouteName('hyva_linkedproducts')->setModuleName('hyva_linkedproducts')->setControllerName('group')
            ->setActionName('edit')->setParams(['group_id' => $groupId]);
        $objects->get(DesignInterface::class)->setArea(Area::AREA_ADMINHTML)->setDesignTheme('Magento/backend');
        $selector = $objects->get(Hyva\AdminFoundation\Plugin\SelectTheme::class);
        $theme = $selector->getCandidateTheme();
        $ms = static fn (int $start): float => round((hrtime(true) - $start) / 1e6, 1);
        $start = hrtime(true);
        $context = $objects->get(Magento\Framework\View\Element\UiComponent\ContextFactory::class)->create([
            'namespace' => 'hyva_linked_group_form',
            'pageLayout' => $objects->get(Magento\Framework\View\LayoutFactory::class)->create(),
        ]);
        $form = $objects->get(Magento\Framework\View\Element\UiComponentFactory::class)->create('hyva_linked_group_form', null, [
            'context' => $context, 'structure' => $objects->get(Magento\Framework\View\Layout\Data\StructureFactory::class)->create(),
        ]);
        $create = $ms($start);
        $start = hrtime(true);
        $prepare = static function ($component) use (&$prepare): void {
            foreach ($component->getChildComponents() as $child) {
                $prepare($child);
            }
            $component->prepare();
        };
        $prepare($form);
        $prepared = $ms($start);
        $start = hrtime(true);
        $conflicts = $objects->get(Hyva\AdminCompatibility\Model\Ui\JsOverrides::class)->conflicts($form, $theme);
        $javascript = $ms($start);
        $start = hrtime(true);
        $form->getDataSourceData();
        $data = $ms($start);
        $start = hrtime(true);
        $translated = $selector->duringRoutePreparation(fn () => $objects->create(Hyva\AdminCompatibility\Model\Form\UiForm::class)
            ->prepare('hyva_linked_group_form', 'Hyva_LinkedProducts::group_view', $request, null, $theme));
        return ['create_form_ms' => $create, 'prepare_children_ms' => $prepared, 'javascript_check_ms' => $javascript,
            'provider_data_ms' => $data, 'whole_translation_again_ms' => $ms($start), 'translated' => $translated !== null,
            'conflicts' => count($conflicts)];
    })(),
    default => throw new InvalidArgumentException('Unknown scenario.'),
};
// phpcs:ignore Magento2.Security.LanguageConstruct.DirectOutput -- a CLI script prints its report.
echo json_encode(['variant' => $variant, 'scenario' => $scenario, 'result' => $outcome], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), PHP_EOL;
