<?php
declare(strict_types=1);
namespace ClaudeTmp\Extension\Plugin;

use ClaudeTmp\Extension\Model\Values;

/** Adds the extension value to the category and CMS page form data. */
class FormValues
{
    public function __construct(private readonly Values $values)
    {
    }

    public function afterGetData($subject, $result)
    {
        $type = $subject instanceof \Magento\Cms\Model\Page\DataProvider ? 'cms_page' : 'category';
        foreach ((array) $result as $id => $row) {
            if (is_numeric($id) && is_array($row)) {
                $result[$id]['claude_tmp_text'] = $this->values->load($type, (int) $id)['claude_tmp_text'] ?? '';
            }
        }
        return $result;
    }
}
