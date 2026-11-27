<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Model;

use Hyva\AdminFoundation\Plugin\SelectTheme;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\Module\Manager;
use Magento\Framework\Session\Config\ConfigInterface;
use Magento\Framework\Stdlib\Cookie\CookieMetadataFactory;
use Magento\Framework\Stdlib\CookieManagerInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Psr\Log\LoggerInterface;

class SessionDeadline implements ArgumentInterface
{
    public const COOKIE = 'hyva_admin_session_deadline';

    public function __construct(
        private readonly Session $authSession,
        private readonly Manager $modules,
        private readonly ScopeConfigInterface $config,
        private readonly DeploymentConfig $deployment,
        private readonly ConfigInterface $sessionConfig,
        private readonly CookieManagerInterface $cookies,
        private readonly CookieMetadataFactory $metadata,
        private readonly LoggerInterface $logger
    ) {
    }

    public function get(int $lifetime, ?Session $session = null): array
    {
        $session ??= $this->authSession;
        if (!$this->modules->isEnabled('Aligent_Pci4Compatibility')
            || !$this->config->isSetFlag(SelectTheme::XML_PATH_ENABLED) || !$session->isLoggedIn()
        ) {
            return [];
        }

        $updated = (int) $session->getUpdatedAt();
        $id = $session->getSessionId();
        $key = $this->deployment->get('crypt/key');
        if ($lifetime <= 0 || $updated <= 0 || !$id || !is_string($key) || $key === '') {
            return [];
        }

        return [
            'scope' => hash_hmac('sha256', 'hyva-admin-session:' . $id, $key),
            'expires' => $updated + $lifetime,
        ];
    }

    public function afterProlong(Session $session, mixed $result): mixed
    {
        $lifetime = (int) $this->config->getValue(Session::XML_PATH_SESSION_LIFETIME);
        $deadline = $this->get($lifetime, $session);
        $remaining = ($deadline['expires'] ?? 0) - time();
        if ($remaining > 0) {
            try {
                $cookie = $this->metadata->createPublicCookieMetadata()
                    ->setPath($this->sessionConfig->getCookiePath())
                    ->setSecure($this->sessionConfig->getCookieSecure())
                    ->setHttpOnly(false)
                    ->setDuration($remaining);
                $this->cookies->setPublicCookie(self::COOKIE, $deadline['scope'] . '.' . $deadline['expires'], $cookie);
            } catch (\Exception $exception) {
                $this->logger->debug('Could not publish the Hyvä Admin session warning deadline.', ['exception' => $exception]);
            }
        }

        return $result;
    }
}
