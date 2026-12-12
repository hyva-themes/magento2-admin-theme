<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model;

use InvalidArgumentException;
use Magento\Framework\App\State;
use Psr\Log\LoggerInterface;

/**
 * Reports a mistake in a module's declaration (a di.xml or layout argument the admin reads): it throws in developer
 * mode, so the developer sees it at once, and is logged once per request otherwise, where the page leaves out what it
 * cannot use.
 */
class DeclarationCheck
{
    /** @var array<string, true> Messages already logged in this request. */
    private array $reported = [];

    /**
     * @param State $appState
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly State $appState,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Report names that are not among the known ones, with the closest known name when one looks like a typo.
     *
     * @param string[] $names
     * @param string[] $known
     * @param string $what what a name is, such as 'grid option'
     * @param string $where where it was declared, such as 'the options of the "Products" grid'
     * @return void
     * @throws InvalidArgumentException in developer mode
     */
    public function names(array $names, array $known, string $what, string $where): void
    {
        foreach ($names as $name) {
            if (!in_array((string) $name, $known, true)) {
                $this->report(sprintf(
                    'Unknown %s "%s" in %s.%s Known: %s.',
                    $what,
                    $name,
                    $where,
                    $this->suggestion((string) $name, $known),
                    implode(', ', $known)
                ));
            }
        }
    }

    /**
     * Throw in developer mode, otherwise log the message once.
     *
     * @param string $message
     * @return void
     * @throws InvalidArgumentException in developer mode
     */
    public function report(string $message): void
    {
        $message = 'Hyvä Admin: ' . $message;
        if ($this->appState->getMode() === State::MODE_DEVELOPER) {
            throw new InvalidArgumentException($message);
        }
        if (!isset($this->reported[$message])) {
            $this->reported[$message] = true;
            $this->logger->warning($message);
        }
    }

    /**
     * The closest known name, as a sentence, when a name looks like a typo of one.
     *
     * @param string $name
     * @param string[] $known
     * @return string
     */
    public function suggestion(string $name, array $known): string
    {
        $best = null;
        $distance = 3;
        foreach ($known as $candidate) {
            $candidateDistance = levenshtein($name, $candidate);
            if ($candidateDistance < $distance) {
                [$best, $distance] = [$candidate, $candidateDistance];
            }
        }

        return $best === null ? '' : ' Did you mean "' . $best . '"?';
    }
}
