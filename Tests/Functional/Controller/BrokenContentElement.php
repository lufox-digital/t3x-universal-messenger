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

use RuntimeException;
use TYPO3\CMS\Core\Attribute\AsAllowedCallable;

/**
 * A content element that cannot be rendered.
 *
 * @license LicenseRef-Netresearch-Restricted-Use
 *
 * @see    https://www.lufox.de
 */
final class BrokenContentElement
{
    #[AsAllowedCallable]
    public function render(): string
    {
        throw new RuntimeException('Secret detail of the element');
    }
}
