<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Ui;

use DOMDocument;
use DOMElement;
use Magento\Framework\App\Area;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\FileSystem;

class StaticTemplate
{
    public function __construct(private readonly FileSystem $files, private readonly File $reader)
    {
    }

    public function emptyElement(string $template, ?ThemeInterface $theme): ?DOMElement
    {
        if (!preg_match('~\A(ui|[A-Za-z][A-Za-z0-9]*_[A-Za-z][A-Za-z0-9_]*)/([\w-]+(?:/[\w-]+)*)(?:\.html)?\z~', $template, $match)) {
            return null;
        }
        $module = $match[1] === 'ui' ? 'Magento_Ui' : $match[1];
        $params = ['area' => Area::AREA_ADMINHTML];
        if ($theme !== null) {
            $params['themeModel'] = $theme;
        }
        $path = $this->files->getStaticFileName($module . ($match[1] === 'ui' ? '::templates/' : '::template/') . $match[2] . '.html', $params);
        if (!$path) {
            return null;
        }
        try {
            $html = $this->reader->fileGetContents($path);
        } catch (FileSystemException) {
            return null;
        }
        if ($html === '' || strlen($html) > 8192 || preg_match('~<!--\s*/?ko\b|<!DOCTYPE~i', $html)) {
            return null;
        }

        $doc = new DOMDocument();
        if (!$doc->loadXML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            return null;
        }
        $node = $doc->documentElement;
        if (trim($node->textContent) !== '') {
            return null;
        }
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMElement) {
                return null;
            }
        }
        return $node;
    }
}
