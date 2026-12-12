<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Customer;

use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Encryption\EncryptorInterface;

class FormDraft
{
    public const PROOF = 'hyva_admin_customer_draft';
    public const DISCARD = 'hyva_admin_customer_discard';
    public const SCOPE_PROOF = 'hyva_admin_customer_scope';
    public const ATTACHMENTS = 'hyva_admin_customer_attachments';
    public const ATTACHMENT_PROOF = 'hyva_admin_customer_attachment_proof';
    public const NEWSLETTER_PROOF = 'hyva_admin_customer_newsletter';

    /** Account data the editor posts in its own way, never as a record value without a field. */
    private const RECORD_DATA = ['entity_id', 'id', 'custom_attributes', 'addresses'];

    public function __construct(
        private readonly FormKey $formKey,
        private readonly EncryptorInterface $encryptor,
        private readonly ?LegacySections $sections = null
    ) {
    }

    public function sectionProof(int $id, string $view): string
    {
        return $this->encryptor->hash(implode(':', [LegacySections::PROOF, $view, $id, $this->formKey->getFormKey()]));
    }

    public function proof(int $id): string
    {
        return $this->encryptor->hash(self::PROOF . ':' . $id . ':' . $this->formKey->getFormKey());
    }

    public function newsletterProof(int $id): string
    {
        return $this->encryptor->hash(self::NEWSLETTER_PROOF . ':' . $id . ':' . $this->formKey->getFormKey());
    }

    public function scopeProof(int $id, int $website, ?int $store): string
    {
        return $this->encryptor->hash(implode(':', [self::SCOPE_PROOF, $id, $website, $store, $this->formKey->getFormKey()]));
    }

    public function attachmentProof(int $id, array $paths): string
    {
        ksort($paths);
        return $this->encryptor->hash(self::ATTACHMENT_PROOF . ':' . $id . ':'
            . json_encode($paths, JSON_THROW_ON_ERROR) . ':' . $this->formKey->getFormKey());
    }

    public function trusted(mixed $data): ?array
    {
        if (!is_array($data) || !is_array($data['customer'] ?? null)
            || !is_string($data[self::PROOF] ?? null) || !is_string($data['form_key'] ?? null)
            || !hash_equals($this->formKey->getFormKey(), $data['form_key'])
            || array_diff(array_keys($data), [
                'customer', 'customer_id', 'form_key', 'key', 'back', self::PROOF, self::SCOPE_PROOF,
                self::ATTACHMENTS, self::ATTACHMENT_PROOF, ...($this->sections?->groups() ?? []),
            ])
        ) {
            return null;
        }
        $id = $data['customer']['entity_id'] ?? 0;
        if ((!is_string($id) && !is_int($id)) || !preg_match('/\A(?:0|[1-9][0-9]{0,9})\z/', (string) $id)
            || (string) ($data['customer_id'] ?? 0) !== (string) $id
            || !hash_equals($this->proof((int) $id), $data[self::PROOF])
        ) {
            return null;
        }

        return ['id' => (int) $id, 'data' => $data, 'customer' => $data['customer']];
    }

    public function overlay(array $source, array $form, array $draft): ?array
    {
        foreach ($draft as $name => $value) {
            if ($name === 'extension_attributes') {
                if (!is_array($value) || array_keys($value) !== ['assistance_allowed']
                    || !isset($form['fields']['extension_attributes.assistance_allowed'])
                    || !is_scalar($value['assistance_allowed'])
                ) {
                    return null;
                }
                $source[$name] = $value + (array) ($source[$name] ?? []);
                continue;
            }
            if (($form['fields'][$name]['type'] ?? null) === AttachmentField::TYPE) {
                $path = AttachmentField::postedPath($value);
                if ($path === null) {
                    return null;
                }
                if ($path === '') {
                    $source[$name] = [];
                } elseif ($path !== ($form['fields'][$name]['attachment']['file']['file'] ?? '')) {
                    $source[$name] = ['reselect' => true, 'existing' => $source[$name] ?? []];
                }
                continue;
            }
            $hidden = 'customer[' . $name . ']';
            if (!isset($form['fields'][$name]) && !array_key_exists($hidden, $form['hidden'])
                && !in_array($name, self::RECORD_DATA, true)
            ) {
                // A value the editor shows no field for. It posts those as Magento's form does, from the record
                // (ProviderRemainder), and Magento returns them in rejected Save data with the ones it adds itself
                // (sendemail_store_id). Nobody typed them: the reopened editor posts the record's values again.
                continue;
            }
            if (!is_scalar($value) && $value !== null
                && (!is_array($value) || ($form['fields'][$name]['type'] ?? null) !== 'multiselect')
            ) {
                return null;
            }
            // Magento records the new welcome-email store in rejected Save data.
            $destination = $draft['sendemail_store_id'] ?? null;
            if ($name === 'store_id' && isset($form['fields']['sendemail_store_id'])
                && is_scalar($destination) && (string) $destination === (string) $value
            ) {
                continue;
            }
            if (array_key_exists($hidden, $form['hidden'])) {
                if ((string) $form['hidden'][$hidden] !== (string) $value) {
                    return null;
                }
            } elseif (isset($form['fields'][$name])) {
                $field = $form['fields'][$name];
                if (empty($field['displayText']) && empty($field['readOnly']) && empty($field['disabled'])) {
                    $source[$name] = $value;
                }
            } else {
                return null;
            }
        }

        return $source;
    }
}
