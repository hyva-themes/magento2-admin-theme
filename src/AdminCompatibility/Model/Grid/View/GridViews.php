<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\View;

use Hyva\AdminShell\Api\UserSettingsInterface;
use Magento\Framework\AuthorizationInterface;
use Psr\Log\LoggerInterface;

/**
 * The views of one listing for the signed-in administrator, in tab order: All, the pre-made views (or the team's
 * redefinition of them), the views shared with the team and the administrator's personal views.
 *
 * A view is addressed by a reference: "all", "p.<code>" (pre-made), "s.<id>" (shared) or "u.<id>" (personal).
 * Personal views, the administrator's default view and the views they hid live in their hyva_admin_user document
 * "grid_views", keyed by listing namespace; shared views live in hyva_admin_grid_view.
 */
class GridViews
{
    public const PARAM = 'grid_view';
    public const SETTINGS = 'grid_views';
    public const SHARE_RESOURCE = 'Hyva_AdminCompatibility::grid_views_share';

    private array $resolved = [];

    public function __construct(
        private readonly ViewPool $pool,
        private readonly SharedViews $shared,
        private readonly UserSettingsInterface $settings,
        private readonly AuthorizationInterface $authorization,
        private readonly LoggerInterface $logger
    ) {
    }

    public function canShare(): bool
    {
        return $this->authorization->isAllowed(self::SHARE_RESOURCE);
    }

    /**
     * Every view of the listing, hidden ones included (flagged), keyed by reference.
     *
     * @return array<string, array{ref: string, kind: string, label: string, snapshot: array, code: ?string,
     *                              id: int|string|null, shared: bool, overridden: bool, hidden: bool, default: bool,
     *                              countProvider: ?ViewCountProviderInterface}>
     */
    public function all(string $namespace): array
    {
        if (isset($this->resolved[$namespace])) {
            return $this->resolved[$namespace];
        }
        $personal = $this->personal($namespace);
        $hidden = array_flip($personal['hidden'] ?? []);
        $views = ['all' => $this->view('all', 'all', (string) __('All'), [], [
            'countProvider' => $this->pool->allCounts($namespace),
        ])];
        try {
            $shared = $this->shared->forListing($namespace);
        } catch (\Throwable $error) {
            // Before setup:upgrade has created the table, the grid still opens with personal views.
            $this->logger->debug('Cannot read shared grid views.', ['exception' => $error]);
            $shared = [];
        }
        foreach ($this->pool->get($namespace) as $code => $premade) {
            $override = null;
            foreach ($shared as $row) {
                if ($row['code'] === $code) {
                    $override = $row;
                    break;
                }
            }
            $views['p.' . $code] = $this->view('p.' . $code, 'premade', $override['label'] ?? $premade['label'], $override['snapshot'] ?? $premade['snapshot'], [
                'code' => $code,
                'id' => $override['id'] ?? null,
                'shared' => true,
                'overridden' => $override !== null,
                'original' => $premade,
                'countProvider' => $premade['countProvider'],
            ]);
        }
        foreach ($shared as $id => $row) {
            if ($row['code'] === null) {
                $views['s.' . $id] = $this->view('s.' . $id, 'shared', $row['label'], $row['snapshot'], ['id' => $id, 'shared' => true]);
            }
        }
        foreach ($personal['views'] ?? [] as $id => $view) {
            $views['u.' . $id] = $this->view('u.' . $id, 'personal', $view['label'], $view['snapshot'], ['id' => (string) $id]);
        }
        $default = $personal['default'] ?? null;
        foreach ($views as $ref => &$view) {
            $view['hidden'] = isset($hidden[$ref]);
            $view['default'] = $ref === $default;
        }
        unset($view);

        return $this->resolved[$namespace] = $views;
    }

    public function find(string $namespace, string $ref): ?array
    {
        return $this->all($namespace)[$ref] ?? null;
    }

    /**
     * The view this administrator opens the listing with, if they chose one and it still exists.
     */
    public function defaultView(string $namespace): ?array
    {
        $ref = $this->personal($namespace)['default'] ?? null;
        return is_string($ref) ? $this->find($namespace, $ref) : null;
    }

    /**
     * What a view's menu offers this administrator: true, or the reason it is unavailable (shown, disabled).
     *
     * @return array<string, true|string>
     */
    public function actions(array $view): array
    {
        $share = $this->canShare();
        $teamOnly = (string) __('Only administrators who can share views can change team views.');
        $actions = ['duplicate' => true, 'default' => true];
        switch ($view['kind']) {
            case 'premade':
                $actions += [
                    'rename' => $share ?: $teamOnly,
                    'update' => $share ?: $teamOnly,
                    'personal' => true,
                    'hide' => true,
                ];
                if ($view['overridden']) {
                    $actions['reset'] = $share ?: $teamOnly;
                }
                break;
            case 'shared':
                $actions += [
                    'rename' => $share ?: $teamOnly,
                    'update' => $share ?: $teamOnly,
                    'personal' => true,
                    'hide' => true,
                    'delete' => $share ?: $teamOnly,
                ];
                break;
            case 'personal':
                $actions += [
                    'rename' => true,
                    'update' => true,
                    'share' => $share ?: (string) __('You don’t have permission to share views with the team.'),
                    'delete' => true,
                ];
                break;
        }
        if ($view['hidden']) {
            unset($actions['hide']);
            $actions['show'] = true;
        }

        return $actions;
    }

    /**
     * The administrator's part of the grid_views document for one listing.
     *
     * @return array{views?: array<string, array{label: string, snapshot: array}>, default?: string, hidden?: string[],
     *               imported?: bool}
     */
    public function personal(string $namespace): array
    {
        try {
            $listing = $this->settings->get(self::SETTINGS)[$namespace] ?? [];
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot read personal grid views.', ['exception' => $error]);
            $listing = [];
        }

        return is_array($listing) ? $listing : [];
    }

    /**
     * Replaces the administrator's part of the grid_views document for one listing.
     */
    public function savePersonal(string $namespace, array $listing): void
    {
        $document = $this->settings->get(self::SETTINGS);
        $listing = array_filter($listing, static fn ($value): bool => $value !== [] && $value !== null);
        if ($listing) {
            $document[$namespace] = $listing;
        } else {
            unset($document[$namespace]);
        }
        $document ? $this->settings->set(self::SETTINGS, $document) : $this->settings->delete(self::SETTINGS);
        unset($this->resolved[$namespace]);
    }

    /** Forgets what this request has read, after a change. */
    public function reset(?string $namespace = null): void
    {
        if ($namespace === null) {
            $this->resolved = [];
        } else {
            unset($this->resolved[$namespace]);
        }
    }

    private function view(string $ref, string $kind, string $label, array $snapshot, array $extra = []): array
    {
        return $extra + [
            'ref' => $ref,
            'kind' => $kind,
            'label' => $label,
            'snapshot' => $snapshot,
            'code' => null,
            'id' => null,
            'shared' => false,
            'overridden' => false,
            'hidden' => false,
            'default' => false,
            'countProvider' => null,
        ];
    }
}
