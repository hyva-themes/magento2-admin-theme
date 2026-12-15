<?php

declare(strict_types=1);

return static function (string $site): void {
    if (!preg_match('~^/tmp/hyva-admin-prototype\.[a-zA-Z0-9]+$~D', $site) || realpath($site) !== $site
        // phpcs:ignore Magento2.Security.IncludeFile.FoundIncludeFile -- a CLI script loads Magento's bootstrap or its own helper.
        || (require $site . '/app/etc/env.php')['db']['connection']['default']['dbname'] !== 'prototype'
        || realpath($site . '/app/code') !== $site . '/app/code' || is_link($site . '/app/code/HyvaPrototype')
        || is_link($site . '/app/etc/config.php')
    ) {
        throw new RuntimeException('Expected the isolated Magento clone.');
    }

    $target = $site . '/app/code/HyvaPrototype/Placement';
    $write = static function (string $relative, string $contents) use ($target): void {
        $path = $target . '/' . $relative;
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0700, true);
        }
        if (realpath(dirname($path)) !== dirname($path) || is_link($path) || file_put_contents($path, $contents) === false) {
            throw new RuntimeException('Cannot write fixture ' . $relative);
        }
    };
    $source = __DIR__ . '/module/';
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS)) as $file) {
        $write(substr($file->getPathname(), strlen($source)), file_get_contents($file->getPathname()));
    }

    $vendor = $site . '/vendor/hyva-themes/commerce-module-linked-products/src/view/adminhtml/ui_component';
    $original = file_get_contents($vendor . '/hyva_linked_group_form.xml');
    $layout = file_get_contents(__DIR__ . '/form-layout.xml');
    foreach (['supported', 'unsupported'] as $scenario) {
        $namespace = 'prototype_' . $scenario . '_group_form';
        $form = new DOMDocument();
        $form->loadXML(str_replace('hyva_linked_group_form', $namespace, $original), LIBXML_NONET);
        $xpath = new DOMXPath($form);
        $required = $xpath->query('/form/fieldset[@name="general"]/field[@name="group_name"]/settings/validation/rule[@name="required-entry"]');
        $save = $xpath->query('/form/settings/buttons/button[@name="save"]');
        if ($required->length !== 1 || $save->length !== 1) {
            throw new RuntimeException('The Linked Products form fixture source has changed.');
        }
        $remove = '/form/fieldset[@name!="general"] | /form/fieldset/field[@name!="group_id" and @name!="group_name"]'
            . ' | /form/settings/buttons/button[@name!="save"]';
        foreach ($xpath->query($remove) as $node) {
            $node->parentNode->removeChild($node);
        }
        $xpath->query('/form/dataSource/dataProvider')->item(0)->setAttribute(
            'class',
            'HyvaPrototype\Placement\Ui\GeneralGroupDataProvider'
        );
        if ($scenario === 'unsupported') {
            $field = $xpath->query('/form/fieldset/field[@name="group_name"]')->item(0);
            $zip = $field->cloneNode(true);
            $zip->setAttribute('name', 'prototype_zip');
            $zip->setAttribute('sortOrder', '20');
            $zip->getElementsByTagName('label')->item(0)->nodeValue = 'Postal code';
            $rule = $zip->getElementsByTagName('rule')->item(0)->cloneNode(true);
            $rule->setAttribute('name', 'validate-zip-us');
            $zip->getElementsByTagName('validation')->item(0)->appendChild($rule);
            $field->parentNode->appendChild($zip);
        }
        $write('view/adminhtml/ui_component/' . $namespace . '.xml', $form->saveXML());
        $write('view/adminhtml/layout/hyvaproto_placement_form_' . $scenario . '.xml', str_replace('FIXTURE_COMPONENT', $namespace, $layout));
    }

    $file = $site . '/app/etc/config.php';
    // phpcs:ignore Magento2.Security.IncludeFile.FoundIncludeFile -- a CLI script loads Magento's bootstrap or its own helper.
    $config = require $file;
    $config['modules']['HyvaPrototype_Placement'] = 1;
    file_put_contents($file, "<?php\nreturn " . var_export($config, true) . ";\n");
};
