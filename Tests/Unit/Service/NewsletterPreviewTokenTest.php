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

namespace Netresearch\UniversalMessenger\Tests\Unit\Service;

use DateTimeImmutable;
use Netresearch\UniversalMessenger\Configuration;
use Netresearch\UniversalMessenger\Service\NewsletterPreviewToken;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\DateTimeAspect;
use TYPO3\CMS\Core\Crypto\HashService;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * A preview token is accepted only for the page it was issued for, with the key it was issued
 * with, and until the end of its lifetime.
 */
#[CoversClass(NewsletterPreviewToken::class)]
final class NewsletterPreviewTokenTest extends UnitTestCase
{
    private const NOW = 1800000000;

    protected bool $resetSingletonInstances = true;

    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] = 'unit-test-encryption-key-not-secret';
    }

    private function subject(int $now = self::NOW, int $lifetime = 3600): NewsletterPreviewToken
    {
        $configuration = self::createStub(Configuration::class);
        $configuration->method('getNewsletterPreviewLifetime')->willReturn($lifetime);

        return new class (new HashService(), $configuration, $now) extends NewsletterPreviewToken {
            public function __construct(HashService $hashService, Configuration $configuration, private readonly int $time)
            {
                parent::__construct($hashService, $configuration);
            }

            protected function now(): int
            {
                return $this->time;
            }
        };
    }

    #[Test]
    public function acceptsATokenUntilTheEndOfItsLifetime(): void
    {
        $token = $this->subject(lifetime: 600)->create(10);

        self::assertTrue($this->subject(self::NOW + 599)->isValid(10, $token));
        self::assertFalse($this->subject(self::NOW + 599)->isExpired(10, $token));
        self::assertFalse($this->subject(self::NOW + 600)->isValid(10, $token));
        self::assertTrue($this->subject(self::NOW + 600)->isExpired(10, $token));
    }

    /**
     * The backend adds a simulated date to the preview of a page with a start date, and TYPO3
     * renders the page as on that day. A link that was issued a moment ago still works.
     */
    #[Test]
    public function aSimulatedDateDoesNotEndATokenEarly(): void
    {
        $configuration = self::createStub(Configuration::class);
        $configuration->method('getNewsletterPreviewLifetime')->willReturn(3600);

        $subject = new NewsletterPreviewToken(new HashService(), $configuration);
        $token   = $subject->create(10);

        GeneralUtility::makeInstance(Context::class)->setAspect('date', new DateTimeAspect(new DateTimeImmutable('+1 week')));

        self::assertTrue($subject->isValid(10, $token));
        self::assertFalse($subject->isExpired(10, $token));
    }

    #[Test]
    public function refusesATokenWithAnAlteredEnd(): void
    {
        [$end, $hmac] = explode('.', $this->subject()->create(10));
        $altered      = ((int) $end + 86400) . '.' . $hmac;

        self::assertFalse($this->subject()->isValid(10, $altered));
        self::assertFalse($this->subject(self::NOW + 200000)->isExpired(10, $altered));
    }

    #[Test]
    public function onlyATokenOfThePageCanBeExpired(): void
    {
        $token = $this->subject()->create(10);
        $later = $this->subject(self::NOW + 7200);

        self::assertTrue($later->isExpired(10, $token));
        self::assertFalse($later->isExpired(11, $token));
        self::assertFalse($later->isExpired(10, ''));
        self::assertFalse($later->isExpired(10, 'not-a-token'));
    }

    #[Test]
    public function refusesATokenWithoutAnEnd(): void
    {
        $hmac = explode('.', $this->subject()->create(10))[1];

        self::assertFalse($this->subject()->isValid(10, $hmac));
        self::assertFalse($this->subject()->isValid(10, '.' . $hmac));
    }

    #[Test]
    public function acceptsTheTokenItIssuedForThePage(): void
    {
        self::assertTrue($this->subject()->isValid(10, $this->subject()->create(10)));
    }

    #[Test]
    public function refusesTheTokenOfAnotherPage(): void
    {
        self::assertFalse($this->subject()->isValid(11, $this->subject()->create(10)));
    }

    #[Test]
    public function refusesAnEmptyOrAlteredToken(): void
    {
        $token = $this->subject()->create(10);

        self::assertFalse($this->subject()->isValid(10, ''));
        self::assertFalse($this->subject()->isValid(10, substr($token, 0, -1) . ($token[-1] === '0' ? '1' : '0')));
    }

    #[Test]
    public function refusesAPageIdBelowOne(): void
    {
        self::assertFalse($this->subject()->isValid(0, $this->subject()->create(0)));
    }

    #[Test]
    public function aTokenIssuedWithAnotherEncryptionKeyIsRefused(): void
    {
        $token                                              = $this->subject()->create(10);
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] = 'another-installation-key';

        self::assertFalse($this->subject()->isValid(10, $token));
    }
}
