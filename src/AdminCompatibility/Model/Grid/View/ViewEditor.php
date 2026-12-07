<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\View;

use Magento\Backend\Model\Auth\Session;
use Magento\Framework\Exception\AuthorizationException;
use Magento\Framework\Exception\LocalizedException;

/**
 * Changes a listing's views for the signed-in administrator. Anyone can keep personal views and choose their default
 * and hidden views; creating, changing or deleting what the team sees needs GridViews::SHARE_RESOURCE.
 *
 * "Make personal" never removes the team's view: it copies it into the administrator's personal views and hides the
 * team's view for them alone. Deleting a shared view for everyone is its own, confirmed action.
 */
class ViewEditor
{
    public const ACTIONS = [
        'create', 'update', 'rename', 'duplicate', 'share', 'personal', 'default', 'hide', 'show', 'reset', 'delete',
        'reorder',
    ];

    public function __construct(
        private readonly GridViews $views,
        private readonly SharedViews $shared,
        private readonly Snapshot $snapshots,
        private readonly Session $session
    ) {
    }

    /**
     * @param array{ref?: string, label?: string, snapshot?: mixed, share?: bool, refs?: string[]} $params
     * @return array{ref: string, message: string}
     * @throws LocalizedException When the change is invalid.
     * @throws AuthorizationException When it needs the share permission.
     */
    public function run(string $namespace, string $action, array $params): array
    {
        if (!preg_match(PersonalViewsSanitiser::LISTING, $namespace) || !in_array($action, self::ACTIONS, true)) {
            throw new LocalizedException(__('This view action isn’t available.'));
        }
        if ($action === 'create') {
            return $this->create($namespace, $this->label($params), $this->snapshot($params), !empty($params['share']));
        }
        if ($action === 'reorder') {
            $this->requireShare();
            $ids = [];
            foreach ((array) ($params['refs'] ?? []) as $ref) {
                if (is_string($ref) && str_starts_with($ref, 's.')) {
                    $ids[] = (int) substr($ref, 2);
                }
            }
            $this->shared->reorder($namespace, $ids);
            $this->views->reset($namespace);
            return ['ref' => '', 'message' => (string) __('Views reordered.')];
        }

        $ref = (string) ($params['ref'] ?? '');
        $view = $this->views->find($namespace, $ref);
        if ($view === null) {
            throw new LocalizedException(__('This view no longer exists. Reload the page and try again.'));
        }
        $result = match ($action) {
            'update' => $this->update($namespace, $view, $view['label'], $this->snapshot($params), (string) __('“%1” updated.', $view['label'])),
            'rename' => $this->update($namespace, $view, $this->label($params), $view['snapshot'], (string) __('Renamed to “%1”.', $this->label($params))),
            'duplicate' => $this->duplicate($namespace, $view),
            'share' => $this->share($namespace, $view),
            'personal' => $this->makePersonal($namespace, $view),
            'default' => $this->setDefault($namespace, $view),
            'hide', 'show' => $this->setHidden($namespace, $view, $action === 'hide'),
            'reset' => $this->resetView($namespace, $view),
            'delete' => $this->delete($namespace, $view),
        };
        $this->views->reset($namespace);

        return $result;
    }

    private function create(string $namespace, string $label, array $snapshot, bool $share): array
    {
        if ($share) {
            $this->requireShare();
            $this->checkSharedRoom($namespace);
            $id = $this->shared->create($namespace, null, $label, $snapshot, $this->userId());
            $this->views->reset($namespace);
            return ['ref' => 's.' . $id, 'message' => (string) __('View “%1” saved for the team.', $label)];
        }
        $ref = $this->addPersonal($namespace, $label, $snapshot);
        $this->views->reset($namespace);

        return ['ref' => $ref, 'message' => (string) __('View “%1” saved.', $label)];
    }

    private function update(string $namespace, array $view, string $label, array $snapshot, string $message): array
    {
        switch ($view['kind']) {
            case 'personal':
                $personal = $this->views->personal($namespace);
                $personal['views'][$view['id']] = ['label' => $label, 'snapshot' => $snapshot];
                $this->views->savePersonal($namespace, $personal);
                break;
            case 'premade':
                $this->requireShare();
                // The team's version of a pre-made view is a shared row with its code; Reset removes it again.
                if ($view['overridden']) {
                    $this->shared->update($namespace, $view['id'], $label, $snapshot);
                } else {
                    $this->shared->create($namespace, $view['code'], $label, $snapshot, $this->userId());
                }
                break;
            case 'shared':
                $this->requireShare();
                $this->shared->update($namespace, $view['id'], $label, $snapshot);
                break;
            default:
                throw new LocalizedException(__('All can’t be changed. Save it as a new view instead.'));
        }

        return ['ref' => $view['ref'], 'message' => $message];
    }

    private function duplicate(string $namespace, array $view): array
    {
        $label = $this->copyLabel($view['label']);
        return [
            'ref' => $this->addPersonal($namespace, $label, $view['snapshot']),
            'message' => (string) __('Duplicated as “%1”.', $label),
        ];
    }

    private function share(string $namespace, array $view): array
    {
        if ($view['kind'] !== 'personal') {
            throw new LocalizedException(__('This view is already shared with the team.'));
        }
        $this->requireShare();
        $this->checkSharedRoom($namespace);
        $id = $this->shared->create($namespace, null, $view['label'], $view['snapshot'], $this->userId());
        $ref = 's.' . $id;
        $personal = $this->views->personal($namespace);
        unset($personal['views'][$view['id']]);
        $personal = $this->replaceRef($personal, $view['ref'], $ref);
        $this->views->savePersonal($namespace, $personal);

        return ['ref' => $ref, 'message' => (string) __('“%1” shared with the team.', $view['label'])];
    }

    private function makePersonal(string $namespace, array $view): array
    {
        if (!in_array($view['kind'], ['premade', 'shared'], true)) {
            throw new LocalizedException(__('This view is already personal.'));
        }
        $ref = $this->addPersonal($namespace, $view['label'], $view['snapshot']);
        $personal = $this->replaceRef($this->views->personal($namespace), $view['ref'], $ref);
        $personal['hidden'] = array_values(array_unique([...($personal['hidden'] ?? []), $view['ref']]));
        $this->views->savePersonal($namespace, $personal);

        return [
            'ref' => $ref,
            'message' => (string) __('“%1” is personal now. The team’s view is hidden for you.', $view['label']),
        ];
    }

    private function setDefault(string $namespace, array $view): array
    {
        $personal = $this->views->personal($namespace);
        $personal['default'] = $view['ref'];
        $personal['hidden'] = array_values(array_diff($personal['hidden'] ?? [], [$view['ref']]));
        $this->views->savePersonal($namespace, $personal);

        return ['ref' => $view['ref'], 'message' => (string) __('“%1” opens first.', $view['label'])];
    }

    private function setHidden(string $namespace, array $view, bool $hide): array
    {
        if (!in_array($view['kind'], ['premade', 'shared'], true)) {
            throw new LocalizedException(__('Only team views can be hidden.'));
        }
        $personal = $this->views->personal($namespace);
        $hidden = array_values(array_diff($personal['hidden'] ?? [], [$view['ref']]));
        if ($hide) {
            $hidden[] = $view['ref'];
            if (($personal['default'] ?? null) === $view['ref']) {
                unset($personal['default']);
            }
        }
        $personal['hidden'] = $hidden;
        $this->views->savePersonal($namespace, $personal);

        return [
            'ref' => $hide ? 'all' : $view['ref'],
            'message' => $hide ? (string) __('“%1” hidden.', $view['label']) : (string) __('“%1” shown.', $view['label']),
        ];
    }

    private function resetView(string $namespace, array $view): array
    {
        if ($view['kind'] !== 'premade' || !$view['overridden']) {
            throw new LocalizedException(__('This view is already as it was made.'));
        }
        $this->requireShare();
        $this->shared->delete($namespace, $view['id']);

        return ['ref' => $view['ref'], 'message' => (string) __('“%1” reset for the team.', $view['original']['label'])];
    }

    private function delete(string $namespace, array $view): array
    {
        if ($view['kind'] === 'shared') {
            $this->requireShare();
            $this->shared->delete($namespace, $view['id']);
            $personal = $this->views->personal($namespace);
        } elseif ($view['kind'] === 'personal') {
            $personal = $this->views->personal($namespace);
            unset($personal['views'][$view['id']]);
        } else {
            throw new LocalizedException(__('This view can’t be deleted. Hide it instead.'));
        }
        $personal = $this->replaceRef($personal, $view['ref'], null);
        $this->views->savePersonal($namespace, $personal);

        return [
            'ref' => 'all',
            'message' => $view['kind'] === 'shared'
                ? (string) __('“%1” deleted for everyone.', $view['label'])
                : (string) __('“%1” deleted.', $view['label']),
        ];
    }

    private function addPersonal(string $namespace, string $label, array $snapshot): string
    {
        $personal = $this->views->personal($namespace);
        if (count($personal['views'] ?? []) >= PersonalViewsSanitiser::MAX_VIEWS) {
            throw new LocalizedException(__('You have %1 views for this list. Delete one to save another.', PersonalViewsSanitiser::MAX_VIEWS));
        }
        // Starts with a letter, so PHP never turns the key into an integer.
        $id = 'v' . substr(bin2hex(random_bytes(8)), 0, 11);
        $personal['views'][$id] = ['label' => $label, 'snapshot' => $snapshot];
        $this->views->savePersonal($namespace, $personal);

        return 'u.' . $id;
    }

    /** Points the default and hidden lists at another view, or drops the reference. */
    private function replaceRef(array $personal, string $from, ?string $to): array
    {
        if (($personal['default'] ?? null) === $from) {
            if ($to === null) {
                unset($personal['default']);
            } else {
                $personal['default'] = $to;
            }
        }
        if (isset($personal['hidden'])) {
            $personal['hidden'] = array_values(array_diff($personal['hidden'], [$from]));
        }

        return $personal;
    }

    private function checkSharedRoom(string $namespace): void
    {
        if (count($this->shared->forListing($namespace)) >= SharedViews::MAX_PER_LISTING) {
            throw new LocalizedException(__('This list has %1 team views. Delete one to share another.', SharedViews::MAX_PER_LISTING));
        }
    }

    private function requireShare(): void
    {
        if (!$this->views->canShare()) {
            throw new AuthorizationException(__('You don’t have permission to change the team’s views.'));
        }
    }

    private function label(array $params): string
    {
        $label = trim(preg_replace('/\s+/u', ' ', (string) ($params['label'] ?? '')) ?? '');
        if ($label === '' || mb_strlen($label) > PersonalViewsSanitiser::MAX_LABEL) {
            throw new LocalizedException(__('Give the view a name of up to %1 characters.', PersonalViewsSanitiser::MAX_LABEL));
        }
        return $label;
    }

    private function copyLabel(string $label): string
    {
        $suffix = ' ' . __('(copy)');
        return mb_substr($label, 0, PersonalViewsSanitiser::MAX_LABEL - mb_strlen($suffix)) . $suffix;
    }

    private function snapshot(array $params): array
    {
        $snapshot = $this->snapshots->normalise($params['snapshot'] ?? null);
        if ($snapshot === null) {
            throw new LocalizedException(__('The view’s filters and columns couldn’t be read. Reload the page and try again.'));
        }
        return $snapshot;
    }

    private function userId(): ?int
    {
        $id = $this->session->getUser()?->getId();
        return $id ? (int) $id : null;
    }
}
