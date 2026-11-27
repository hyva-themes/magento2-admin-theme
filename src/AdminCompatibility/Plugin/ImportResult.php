<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Form\CheckedImport;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\View\Result\Layout;
use Magento\ImportExport\Block\Adminhtml\Import\Frame\Result;
use Magento\ImportExport\Model\Import as ImportModel;
use Psr\Log\LoggerInterface;

class ImportResult
{
    public function __construct(
        private readonly JsonFactory $results,
        private readonly CheckedImport $checked,
        private readonly LoggerInterface $logger
    ) {
    }

    public function render(Layout $result, bool $isValidation, Http $request): ResultInterface
    {
        $response = $this->results->create()->setHeader('Cache-Control', 'private, no-store', true);
        try {
            $block = $result->getLayout()->getBlock('import.frame.result');
            if ($block instanceof Result && in_array($block::class, [Result::class, Result::class . '\\Interceptor'], true)) {
                $actions = json_decode($block->getResponseJson(), true, 512, JSON_THROW_ON_ERROR);
                $ids = $actions['value'][ImportModel::FIELD_IMPORT_IDS] ?? [];
                $history = $actions['value'][CheckedImport::HISTORY] ?? null;
                $button = $isValidation ? $block->getImportButtonHtml() : null;
                [$messages, $start, $report] = $this->readMessages($block->getMessages(), $button);
                $validated = $isValidation && $start && is_array($ids) && $ids
                    && count(array_filter($ids, static fn ($id) => ctype_digit((string) $id))) === count($ids)
                    && ($history === null || ctype_digit((string) $history));
                return $response->setHeader('X-Hyva-Admin-Import', 'result', true)->setData([
                    'messages' => $messages,
                    'validated' => $validated ? $this->checked->remember($request, [
                        ImportModel::FIELD_IMPORT_IDS => implode(',', $ids), CheckedImport::HISTORY => (string) $history,
                    ]) : null,
                    'report' => $report,
                ]);
            }
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot translate the import result.', ['exception' => $error]);
        }
        return $response->setHttpResponseCode(422)->setData([]);
    }

    private function readMessages(array $messageGroups, ?string $button): array
    {
        $start = false;
        $messages = [];
        $report = null;
        foreach ($messageGroups as $type => $items) {
            foreach ($items as $item) {
                $item = (string) $item;
                if ($button !== null && str_ends_with($item, $button)) {
                    $start = true;
                    $item = substr($item, 0, -strlen($button));
                }
                if ($type === 'notice') {
                    if (preg_match('~<a href="([^"]+/history/download/[^"]+)">[^<]*</a>~i', $item, $matches)) {
                        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Recover the original report URL from Magento’s rendered href.
                        $report = html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                        $item = str_replace($matches[0], '', $item);
                    }
                    [$item, $rows] = $this->errorRows($item);
                } else {
                    $rows = [];
                }
                $text = $this->text($item);
                if ($text !== '') {
                    $messages[] = ['type' => $type, 'text' => $text] + ($rows ? ['rows' => $rows] : []);
                }
            }
        }

        return [$messages, $start, $report];
    }

    private function errorRows(string $item): array
    {
        if (!str_contains($item, '<div class="import-error-wrapper">')
            || !preg_match('~<div class="import-error-list">(.*)</div></div>\s*\z~s', $item, $list, PREG_OFFSET_CAPTURE)
        ) {
            return [$item, []];
        }

        $rows = [];
        foreach (explode('<br>', $list[1][0]) as $entry) {
            $row = [];
            if (preg_match('~\A(.*?)<a href="#" onclick="[^"]*">([^<]*)</a><div style="display:none;">(.*)</div>\z~s', $entry, $details)) {
                $entry = $details[1];
                $row = ['detailLabel' => $this->text($details[2]), 'details' => $this->text($details[3])];
            }
            $text = $this->text($entry);
            if ($text !== '') {
                $rows[] = ['text' => $text] + $row;
            }
        }

        return [substr($item, 0, $list[0][1]), $rows];
    }

    private function text(string $markup): string
    {
        $markup = str_replace(['<br>', '<br/>', '<br />'], ' ', $markup);

        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Decode the import report text before returning it as JSON.
        return trim(html_entity_decode(strip_tags($markup), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
