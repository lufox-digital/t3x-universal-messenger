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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\View\ViewFactoryInterface;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * The self-fetch performed by NewsletterRenderService::getContentFromUrl() (used both by the
 * unauthenticated frontend preview and the authenticated backend dispatch path) must not follow
 * HTTP redirects (GH-174). The fetched URL is built from the current request's own scheme/host/
 * port (see UriUtility::resolveAbsoluteUri()); a redirect-following self-fetch lets a
 * compromised or attacker-controlled first hop pivot the request to an entirely different,
 * attacker-chosen target, widening the SSRF surface beyond the initial host.
 *
 * @author  Rico Sonntag <rico.sonntag@lufox.de>
 * @license LicenseRef-Netresearch-Restricted-Use
 *
 * @see    https://www.lufox.de
 */
#[CoversClass(NewsletterRenderService::class)]
final class NewsletterRenderServiceSelfFetchTest extends UnitTestCase
{
    use NewsletterContentResponseTrait;

    private const URL = 'https://example.com/newsletter-page?type=1&token=not-for-the-log';

    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] = 'unit-test-encryption-key-not-secret';
    }

    /**
     * The self-fetch must disable HTTP redirect following. The deprecated method returns any
     * content with status 200, as the test response has no proof.
     *
     * @deprecated together with NewsletterRenderService::renderNewsletterPage()
     */
    #[Test]
    public function doesNotFollowRedirectsWhenFetchingTheNewsletterContent(): void
    {
        $capturedOptions = null;

        $requestFactoryStub = self::createStub(RequestFactory::class);
        $requestFactoryStub
            ->method('request')
            ->willReturnCallback(
                function (string $url, string $method, array $options) use (&$capturedOptions): Response {
                    $capturedOptions = $options;

                    return $this->createNewsletterContentResponse();
                },
            );

        $configurationStub = self::createStub(Configuration::class);
        $configurationStub
            ->method('getTypoScriptSetting')
            ->willReturn(null);

        $subject = new NewsletterRenderService(
            $requestFactoryStub,
            self::createStub(SiteFinder::class),
            self::createStub(ViewFactoryInterface::class),
            $configurationStub,
        );

        self::assertSame('newsletter content', $subject->renderNewsletterPage(self::URL));

        self::assertIsArray($capturedOptions);
        self::assertArrayHasKey(
            'allow_redirects',
            $capturedOptions,
        );
        self::assertFalse($capturedOptions['allow_redirects']);
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function refusedAnswers(): array
    {
        return [
            'status 200 without the proof' => [200, 'status code 200'],
            'redirect'                     => [302, 'status code 302'],
            'error'                        => [503, 'status code 503'],
        ];
    }

    /**
     * The exception ends up in the log. It describes the answer, and holds neither its content
     * nor the query of the address, which carries the preview token.
     */
    #[Test]
    #[DataProvider('refusedAnswers')]
    public function describesARefusedAnswerWithoutItsContent(int $statusCode, string $expected): void
    {
        $response           = $this->createNewsletterContentResponse()->withStatus($statusCode)->withHeader('Content-Type', 'text/html');
        $requestFactoryStub = self::createStub(RequestFactory::class);
        $requestFactoryStub
            ->method('request')
            ->willReturn($response);

        $subject = new NewsletterRenderService(
            $requestFactoryStub,
            self::createStub(SiteFinder::class),
            self::createStub(ViewFactoryInterface::class),
            self::createStub(Configuration::class),
        );

        $this->expectExceptionObject(new RuntimeException(
            'Failed to load https://example.com/newsletter-page: ' . $expected
            . ', content type "text/html", 18 bytes, no valid response header X-Universal-Messenger-Newsletter',
        ));

        $subject->renderNewsletterForDelivery(self::URL, 10, 0);
    }
}
