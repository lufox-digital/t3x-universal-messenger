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

use Netresearch\UniversalMessenger\Configuration;
use Netresearch\UniversalMessenger\Service\NewsletterRenderService;
use Netresearch\UniversalMessenger\Tests\Unit\TrustedServerRequestTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Routing\RouterInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\View\ViewFactoryInterface;
use TYPO3\CMS\Core\View\ViewInterface;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * A delivery fetches the preview page, and the preview page fetches the newsletter page.
 * Both requests have a time limit. The outer limit has to be the longer one: otherwise the
 * outer request ends first and hides that the newsletter page itself is what takes too long.
 *
 * @license LicenseRef-Netresearch-Restricted-Use
 *
 * @see    https://www.lufox.de
 */
#[CoversClass(NewsletterRenderService::class)]
final class NewsletterRenderServiceTimeoutTest extends UnitTestCase
{
    use NewsletterContentResponseTrait;
    use TrustedServerRequestTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] = 'unit-test-encryption-key-not-secret';
    }

    /**
     * The configured limit, the limit of the newsletter page request (inner) and the limit
     * of the preview page request (outer).
     *
     * @return array<string, array{int, int, int}>
     */
    public static function timeouts(): array
    {
        return [
            'a limit'  => [45, 45, 90],
            'no limit' => [0, 0, 0],
        ];
    }

    #[Test]
    #[DataProvider('timeouts')]
    public function limitsTheOuterRequestToTwiceTheTimeOfTheInnerOne(int $configured, int $inner, int $outer): void
    {
        $capturedTimeouts = [];

        $requestFactoryStub = self::createStub(RequestFactory::class);
        $requestFactoryStub
            ->method('request')
            ->willReturnCallback(
                function (string $url, string $method, array $options) use (&$capturedTimeouts): ResponseInterface {
                    $capturedTimeouts[explode('?', $url)[0]] = $options['timeout'] ?? null;

                    return $this->createProvenContentResponse($url, 42);
                },
            );

        $subject = $this->createSubject($requestFactoryStub, $configured);

        $subject->renderNewsletterPreviewPage(
            $this->createTrustedServerRequest('https://example.com/preview'),
            42,
        );

        try {
            $subject->renderNewsletterForDelivery('https://example.com/preview', 42, 0);
        } catch (RuntimeException) {
            // The answer has the proof of the inner page. Only the time limit counts here.
        }

        self::assertSame(
            [
                'https://example.com/newsletter' => $inner,
                'https://example.com/preview'    => $outer,
            ],
            $capturedTimeouts,
        );
    }

    private function createSubject(RequestFactory $requestFactory, int $configuredTimeout): NewsletterRenderService
    {
        $routerStub = self::createStub(RouterInterface::class);
        $routerStub
            ->method('generateUri')
            ->willReturn(new Uri('https://example.com/newsletter'));

        $siteStub = self::createStub(Site::class);
        $siteStub
            ->method('getRouter')
            ->willReturn($routerStub);

        $siteFinderStub = self::createStub(SiteFinder::class);
        $siteFinderStub
            ->method('getSiteByPageId')
            ->willReturn($siteStub);

        $viewStub = self::createStub(ViewInterface::class);
        $viewStub
            ->method('assign')
            ->willReturnSelf();
        $viewStub
            ->method('render')
            ->willReturn('rendered container');

        $viewFactoryStub = self::createStub(ViewFactoryInterface::class);
        $viewFactoryStub
            ->method('create')
            ->willReturn($viewStub);

        $configurationStub = self::createStub(Configuration::class);
        $configurationStub
            ->method('getNewsletterRenderTimeout')
            ->willReturn($configuredTimeout);

        return new NewsletterRenderService(
            $requestFactory,
            $siteFinderStub,
            $viewFactoryStub,
            $configurationStub,
        );
    }
}
