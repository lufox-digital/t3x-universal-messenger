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

namespace Netresearch\UniversalMessenger\Tests\Functional\Configuration;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * TYPO3 creates a database column for a field that only the TCA defines. A field that no form
 * shows would therefore give every installation an unused column.
 *
 * @license LicenseRef-Netresearch-Restricted-Use
 *
 * @see    https://www.lufox.de
 */
final class NewsletterChannelTcaTest extends FunctionalTestCase
{
    /**
     * @var string
     */
    private const TABLE = 'tx_universalmessenger_domain_model_newsletterchannel';

    /**
     * @var non-empty-string[]
     */
    protected array $testExtensionsToLoad = [
        'netresearch/universal-messenger',
    ];

    #[Test]
    public function everyFieldIsShownInTheFormOrMaintainedByTypo3(): void
    {
        $tca = $GLOBALS['TCA'] ?? null;
        self::assertIsArray($tca);
        self::assertIsArray($tca[self::TABLE] ?? null);

        $columns = $tca[self::TABLE]['columns'] ?? null;
        self::assertIsArray($columns);

        $types = $tca[self::TABLE]['types'] ?? null;
        self::assertIsArray($types);
        self::assertIsArray($types[0] ?? null);

        $showItem = $types[0]['showitem'] ?? null;
        self::assertIsString($showItem);

        self::assertEqualsCanonicalizing(
            ['pid', 'crdate', 'tstamp', ...GeneralUtility::trimExplode(',', $showItem, true)],
            array_keys($columns),
        );
    }
}
