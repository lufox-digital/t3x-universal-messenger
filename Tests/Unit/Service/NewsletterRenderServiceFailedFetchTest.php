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

use Closure;
use GuzzleHttp\Exception\ConnectException;
use Netresearch\UniversalMessenger\Configuration;
use Netresearch\UniversalMessenger\Service\NewsletterRenderService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use TYPO3\CMS\Core\Http\Request;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Routing\RouterInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\View\ViewFactoryInterface;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * The exception of a failed fetch ends up in the log. It names the address without its query,
 * and it does not carry the exception of the HTTP client, which names the whole address.
 *
 * @license LicenseRef-Netresearch-Restricted-Use
 *
 * @see    https://www.lufox.de
 */
#[CoversClass(NewsletterRenderService::class)]
final class NewsletterRenderServiceFailedFetchTest extends UnitTestCase
{
    /**
     * @var string
     */
    private const QUERY_VALUE = 'not-for-the-log';

    /**
     * @var string
     */
    private const URL = 'https://example.com/newsletter?type=1&token=' . self::QUERY_VALUE;

    #[Test]
    public function replacesAConnectionErrorOfTheHttpClient(): void
    {
        $requestFactoryStub = self::createStub(RequestFactory::class);
        $requestFactoryStub
            ->method('request')
            ->willThrowException(
                new ConnectException(
                    'cURL error 7: Failed to connect for ' . self::URL,
                    new Request(self::URL),
                ),
            );

        $exception = $this->fetchAndCatch($requestFactoryStub);

        self::assertSame(
            'Failed to load https://example.com/newsletter: ' . ConnectException::class . ', code 0',
            $exception->getMessage(),
        );
        self::assertSame(0, $exception->getCode());
        $this->assertHoldsNoQuery($exception);
    }

    /**
     * A page URL without a host is refused before the fetch.
     */
    #[Test]
    public function namesAnInvalidPreviewUrlWithoutItsQuery(): void
    {
        $routerStub = self::createStub(RouterInterface::class);
        $routerStub
            ->method('generateUri')
            ->willReturn(new Uri('/newsletter?token=' . self::QUERY_VALUE));

        $siteStub = self::createStub(Site::class);
        $siteStub
            ->method('getRouter')
            ->willReturn($routerStub);

        $siteFinderStub = self::createStub(SiteFinder::class);
        $siteFinderStub
            ->method('getSiteByPageId')
            ->willReturn($siteStub);

        $subject = $this->createSubject(self::createStub(RequestFactory::class), $siteFinderStub);

        $exception = $this->catchRenderException(
            static fn (): string => $subject->renderNewsletterPreviewPage(new ServerRequest('https://example.com/'), 42),
        );

        self::assertSame('Preview URL is invalid: /newsletter', $exception->getMessage());
        $this->assertHoldsNoQuery($exception);
    }

    private function fetchAndCatch(RequestFactory $requestFactory): RuntimeException
    {
        $subject = $this->createSubject($requestFactory, self::createStub(SiteFinder::class));

        return $this->catchRenderException(
            static fn (): string => $subject->renderNewsletterForDelivery(self::URL, 42, 0),
        );
    }

    /**
     * @param Closure(): string $render
     */
    private function catchRenderException(Closure $render): RuntimeException
    {
        try {
            $render();
        } catch (RuntimeException $exception) {
            return $exception;
        }

        self::fail('The failure must throw.');
    }

    /**
     * The log writers of TYPO3 write the exception as a string, with all previous ones.
     */
    private function assertHoldsNoQuery(RuntimeException $exception): void
    {
        self::assertStringNotContainsString(self::QUERY_VALUE, (string) $exception);
        self::assertNull($exception->getPrevious());
    }

    private function createSubject(RequestFactory $requestFactory, SiteFinder $siteFinder): NewsletterRenderService
    {
        return new NewsletterRenderService(
            $requestFactory,
            $siteFinder,
            self::createStub(ViewFactoryInterface::class),
            self::createStub(Configuration::class),
        );
    }
}
