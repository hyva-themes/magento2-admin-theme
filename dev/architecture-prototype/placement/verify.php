<?php

declare(strict_types=1);

use Hyva\AdminCompatibility\Model\Grid\PreparedAdminAction;
use Hyva\LinkedProducts\Controller\Adminhtml\Group\Save;
use HyvaPrototype\Placement\Controller\Adminhtml\Form\Supported;
use HyvaPrototype\Placement\Controller\Adminhtml\Form\Unsupported;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Element\Text\ListText;
use Magento\Framework\View\Element\UiComponent\ContainerInterface;

return static function (ObjectManagerInterface $objects, callable $render, string $scenario): array {
    $controller = match ($scenario) {
        'placement-supported' => Supported::class,
        'placement-unsupported' => Unsupported::class,
        default => throw new InvalidArgumentException('Unknown placement fixture.'),
    };
    $action = substr($scenario, strlen('placement-'));
    $namespace = 'prototype_' . $action . '_group_form';
    $result = $render('hyvaproto_placement', 'hyvaproto_placement', 'form', $action, $controller);
    ['html' => $html, 'layout' => $layout, 'handles' => $handles, 'diagnostics' => $diagnostics] = $result;
    $check = static function (bool $ok, string $message) use ($handles, $diagnostics): void {
        if (!$ok) {
            throw new RuntimeException($message . ' ' . json_encode(compact('handles', 'diagnostics'), JSON_UNESCAPED_SLASHES));
        }
    };
    $check(in_array('hyvaproto_placement_form_' . $action, $handles, true), 'The route handle was missing.');

    $before = strpos($html, 'Before linked group editor');
    $after = strpos($html, 'After linked group editor');
    $check($before !== false && $after !== false && $before < $after
        && substr_count($html, 'Before linked group editor') === 1 && substr_count($html, 'After linked group editor') === 1,
        'Expected both original siblings, once each, in declaration-independent order.');
    $check($layout->getChildName('content', 'group_editor') === $namespace, 'Lost the original component alias.');
    $dom = new DOMDocument();
    $dom->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($dom);
    $native = $xpath->query('//form[@data-legacy-form]');
    if ($action === 'supported') {
        $check(in_array('hyva_admin_form_in_place', $handles, true) && in_array('hyva_admin_discovered_form', $handles, true)
            && in_array('hyva_admin_native_form_' . $namespace, $handles, true), 'Expected the placement and form handles.');
        $check($layout->getBlock($namespace) instanceof ListText
            && $layout->getParentName('hyva.admin.discovered.form') === $namespace, 'Lost the original ordering anchor.');
        $start = strpos($html, '<form ');
        $end = strpos($html, '</form>');
        $check($native->length === 1 && $start > $before && $end > $start && $end < $after
            && !str_contains($html, 'Magento_Ui/js/core/app'), 'Expected one translated form between the original siblings.');
        $form = $native->item(0);
        $check($xpath->query('.//input[@name="group_name" and @required]', $form)->length === 1
            && $xpath->query('.//input[@name="group_id" and @type="hidden"]', $form)->length === 1,
            'Original fields or required validation were missing.');
        $check($xpath->query('.//button[@type="submit" and normalize-space()="Save"]', $form)->length === 1
            && $xpath->query('.//input[@name="form_key" and string-length(@value)>0]', $form)->length === 1
            && strtolower($form->getAttribute('method')) === 'post'
            && $objects->get(PreparedAdminAction::class)->getResource($form->getAttribute('action'), 'POST') === Save::ADMIN_RESOURCE,
            'The original Save action, form key or button was missing.');
        return ['scenario' => $scenario, 'route' => 'hyvaproto_placement_form_' . $action, 'theme' => $result['theme'],
            'verified' => ['before/form/after', 'original alias', 'one renderer', 'original fields', 'Save resource and form key']];
    }

    $check($native->length === 0 && !in_array('hyva_admin_discovered_form', $handles, true)
        && $layout->getBlock($namespace) instanceof ContainerInterface, 'Expected the original Magento UI component.');
    $binding = strpos($html, 'data-component="' . $namespace . '.' . $namespace . '"');
    $check($binding !== false && $binding > $before && $binding < $after, 'The original form moved away from its siblings.');
    $configs = [];
    foreach ($xpath->query('//script[@type="text/x-magento-init"]') as $script) {
        $json = json_decode(str_replace(['<![CDATA[', ']]>'], '', $script->textContent), true);
        $config = $json['*']['Magento_Ui/js/core/app']['components'][$namespace] ?? null;
        if (is_array($config)) {
            $configs[] = $config;
        }
    }
    $check(count($configs) === 1, 'Expected one original UI component initialization.');
    $find = static function (array $items, string $name) use (&$find): ?array {
        if (isset($items[$name]) && is_array($items[$name])) {
            return $items[$name];
        }
        foreach ($items as $item) {
            if (is_array($item) && ($found = $find($item, $name)) !== null) {
                return $found;
            }
        }
        return null;
    };
    $zip = $find($configs[0], 'prototype_zip')['config']['validation'] ?? [];
    $name = $find($configs[0], 'group_name')['config']['validation'] ?? [];
    $check(($zip['validate-zip-us'] ?? null) === true && ($zip['required-entry'] ?? null) === true
        && ($name['required-entry'] ?? null) === true, 'Original postal code and name rules were missing.');
    $provider = $configs[0]['children'][$namespace . '_data_source']['config'] ?? [];
    $check(isset($provider['submit_url'])
        && $objects->get(PreparedAdminAction::class)->getResource($provider['submit_url'], 'POST') === Save::ADMIN_RESOURCE,
        'The Magento form lost the original save endpoint.');
    $check(in_array('prototype_zip', array_column($diagnostics['reasons'] ?? [], 'control'), true),
        'Expected the fallback diagnostic to identify the unsupported active field.');
    return ['scenario' => $scenario, 'route' => 'hyvaproto_placement_form_' . $action, 'theme' => $result['theme'],
        'verified' => ['before/form/after', 'original alias', 'one Magento UI initialization', 'required postal rule',
            'Save resource', 'field diagnostic']];
};
