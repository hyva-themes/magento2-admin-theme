<?php

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Form;

use Hyva\AdminCompatibility\Model\Form\FieldExtensions;
use Hyva\AdminCompatibility\Model\Form\FieldValueAdapterInterface;
use Hyva\AdminCompatibility\Model\Form\UiDateTime;
use Hyva\AdminCompatibility\Model\Form\TextFieldPresentation;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\Template\File\Validator;
use Magento\Framework\View\FileSystem;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use PHPUnit\Framework\TestCase;

class UiDateTimeTest extends TestCase
{
    public function testPreservesUtcSecondsAndDeclinesUnsupportedPickerConfiguration(): void
    {
        $timezone = $this->createStub(TimezoneInterface::class);
        $timezone->method('getDateFormat')->willReturn('M/d/yy');
        $locale = $this->createStub(ResolverInterface::class);
        $locale->method('getLocale')->willReturn('en_US');
        $adapter = new UiDateTime($timezone, $locale);
        $config = ['component' => 'Magento_Ui/js/form/element/date', 'formElement' => 'date', 'dataType' => 'datetime',
            'storeTimeZone' => 'Europe/London', 'options' => ['dateFormat' => 'M/d/yy', 'storeLocale' => 'en_US', 'showsTime' => true]];

        $value = $adapter->prepare($config, '2026-07-10 09:35:18', true);
        self::assertSame('2026-07-10T09:35:18.000Z', $value?->value);
        self::assertSame('2026-07-10T10:35:18', $value?->parameters['local']);
        self::assertSame($value?->value, $adapter->prepare($config, '2026-07-10T09:35:18.000Z', true)?->value);
        self::assertSame('', $adapter->prepare($config, null, false)?->value);
        self::assertNull($adapter->prepare($config, ['nested' => 'date'], true));
        self::assertNull($adapter->prepare($config, '2026-02-30 09:35:18', true));
        self::assertNull($adapter->prepare($config + ['imports' => ['disabled' => 'other']], null, false));
        $config['options']['minDate'] = 'today';
        self::assertNull($adapter->prepare($config, null, false));
    }

    public function testCoreRegistrationSelectsOnlyDateTimeAndAllowsOverrides(): void
    {
        $xml = simplexml_load_file(dirname(__DIR__, 4) . '/etc/adminhtml/di.xml');
        $items = $xml->xpath('//type[@name="Hyva\AdminCompatibility\Model\Form\FieldExtensions"]//argument[@name="valueAdapters"]/item');
        $key = (string) $items[0]['name'];
        self::assertSame(UiDateTime::class, (string) $items[0]);
        $standard = $this->createStub(FieldValueAdapterInterface::class);
        $override = $this->createStub(FieldValueAdapterInterface::class);
        $extensions = new FieldExtensions(
            $this->createStub(FileSystem::class),
            $this->createStub(Validator::class),
            $this->createStub(TextFieldPresentation::class),
            $this->createStub(AuthorizationInterface::class),
            valueAdapters: [$key => $standard, 'custom_form.created' => $override]
        );
        $date = ['formElement' => 'date', 'dataType' => 'date'];
        $dateTime = ['formElement' => 'date', 'dataType' => 'datetime'];
        $js = 'Magento_Ui/js/form/element/date';
        self::assertSame($standard, $extensions->valueAdapter('other_form.created', $js, $dateTime));
        self::assertSame($override, $extensions->valueAdapter('custom_form.created', $js, $dateTime));
        self::assertNull($extensions->valueAdapter('other_form.created', $js, $date));
        self::assertNull($extensions->valueAdapter('other_form.created', 'Vendor/js/datetime', $dateTime));
    }
}
