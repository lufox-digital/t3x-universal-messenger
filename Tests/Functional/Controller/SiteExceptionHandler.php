<?php

/*
 * This file is part of the package netresearch/universal-messenger.
 *
 * SPDX-FileCopyrightText: Lufox Digital GmbH
 * SPDX-License-Identifier: LicenseRef-Netresearch-Restricted-Use
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Netresearch\UniversalMessenger\Tests\Functional\Controller;

use Exception;
use TYPO3\CMS\Frontend\ContentObject\AbstractContentObject;
use TYPO3\CMS\Frontend\ContentObject\Exception\ExceptionHandlerInterface;

/**
 * An exception handler for content objects that a site registers itself, as an extension for
 * error tracking does.
 *
 * @license LicenseRef-Netresearch-Restricted-Use
 *
 * @see    https://www.lufox.de
 */
final class SiteExceptionHandler implements ExceptionHandlerInterface
{
    /**
     * @param mixed[] $contentObjectConfiguration
     */
    public function handle(
        Exception $exception,
        ?AbstractContentObject $contentObject = null,
        $contentObjectConfiguration = [],
    ): string {
        return 'Tracked error';
    }

    /**
     * @param mixed[] $configuration
     */
    public function setConfiguration(array $configuration): void {}
}
