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

namespace Netresearch\UniversalMessenger\Tests\Unit\Utility;

use Netresearch\UniversalMessenger\Configuration;
use Netresearch\UniversalMessenger\Service\NewsletterPreviewToken;
use Netresearch\UniversalMessenger\Utility\NewsletterProofUtility;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Crypto\HashAlgo;
use TYPO3\CMS\Core\Crypto\HashService;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Log\Logger;
use TYPO3\CMS\Core\Log\LogManager;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\TypoScript\AST\Node\RootNode;
use TYPO3\CMS\Core\TypoScript\FrontendTypoScript;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * A proof holds for one page type, one page, one language and one request, and for nothing else.
 *
 * @license LicenseRef-Netresearch-Restricted-Use
 *
 * @see    https://www.lufox.de
 */
#[CoversClass(NewsletterProofUtility::class)]
final class NewsletterProofUtilityTest extends UnitTestCase
{
    private const REQUEST_ID = '0123456789abcdef0123456789abcdef';

    protected bool $resetSingletonInstances = true;

    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] = 'unit-test-encryption-key-not-secret';
    }

    /**
     * The answer to a request for page 10, page type 1, in language 2.
     *
     * @param array<string, mixed>|null $config the TypoScript below "config.", NULL when TYPO3 has not read it
     */
    private function answer(
        mixed $requestId = self::REQUEST_ID,
        ?array $config = ['contentObjectExceptionHandler' => '0'],
    ): ResponseInterface {
        $typoScript = new FrontendTypoScript(new RootNode(), [], [], []);

        if ($config !== null) {
            $typoScript->setConfigArray($config);
        }

        $serverRequest = (new ServerRequest('https://example.com/newsletter'))
            ->withQueryParams([NewsletterProofUtility::QUERY_PARAMETER => $requestId])
            ->withAttribute('frontend.typoscript', $typoScript)
            ->withAttribute('language', new SiteLanguage(2, 'de_DE.UTF-8', new Uri('/de/'), []));

        return NewsletterProofUtility::addTo(new Response(), $serverRequest, 1, 10);
    }

    #[Test]
    public function provesTheRequestedPage(): void
    {
        self::assertTrue(NewsletterProofUtility::isIn($this->answer(), 1, 10, 2, self::REQUEST_ID));
    }

    /**
     * @return array<string, array{int, int, int, string}>
     */
    public static function otherRequests(): array
    {
        return [
            'another page type' => [2, 10, 2, self::REQUEST_ID],
            'another page'      => [1, 11, 2, self::REQUEST_ID],
            'another language'  => [1, 10, 0, self::REQUEST_ID],
            'another request'   => [1, 10, 2, 'ffffffffffffffffffffffffffffffff'],
        ];
    }

    #[Test]
    #[DataProvider('otherRequests')]
    public function provesNothingElse(int $pageType, int $pageId, int $languageId, string $requestId): void
    {
        self::assertFalse(NewsletterProofUtility::isIn($this->answer(), $pageType, $pageId, $languageId, $requestId));
    }

    #[Test]
    public function anAnswerWithoutTheHeaderProvesNothing(): void
    {
        self::assertFalse(NewsletterProofUtility::isIn(new Response(), 1, 10, 2, self::REQUEST_ID));
    }

    #[Test]
    public function createsADifferentIdForEachRequest(): void
    {
        $requestId = NewsletterProofUtility::createRequestId();

        self::assertTrue($this->answer($requestId)->hasHeader(NewsletterProofUtility::HEADER));
        self::assertNotSame($requestId, NewsletterProofUtility::createRequestId());
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function valuesThatAreNoRequestId(): array
    {
        return [
            'none'              => [null],
            'empty'             => [''],
            'too short'         => [substr(self::REQUEST_ID, 1)],
            'too long'          => [self::REQUEST_ID . '0'],
            'upper case'        => [strtoupper(self::REQUEST_ID)],
            'text of a token'   => ['10|1800003600'],
            'line break at end' => [self::REQUEST_ID . "\n"],
            'a list'            => [[self::REQUEST_ID]],
        ];
    }

    /**
     * Every visitor can send an ID, so only the form that createRequestId() makes gets a proof.
     */
    #[Test]
    #[DataProvider('valuesThatAreNoRequestId')]
    public function signsNothingButARequestId(mixed $value): void
    {
        self::assertFalse($this->answer($value)->hasHeader(NewsletterProofUtility::HEADER));
    }

    /**
     * @return array<string, array{array<string, mixed>|null, string}>
     */
    public static function configurationsWithAnExceptionHandler(): array
    {
        return [
            'not read'                       => [null, 'not set'],
            'not set'                        => [[], 'not set'],
            'switched on'                    => [['contentObjectExceptionHandler' => '1'], '"1"'],
            'handler of another extension'   => [['contentObjectExceptionHandler' => 'Vendor\\Tracking\\Handler'], '"Vendor\\Tracking\\Handler"'],
            'options of the handler, no "0"' => [['contentObjectExceptionHandler.' => ['errorMessage' => 'Oops']], 'not set'],
        ];
    }

    /**
     * The log names the value that is in the way, and what to do.
     *
     * @param array<string, mixed>|null $config
     */
    #[Test]
    #[DataProvider('configurationsWithAnExceptionHandler')]
    public function givesNoProofWhileAnErrorTextCanReplaceAContentElement(?array $config, string $loggedValue): void
    {
        $logger = $this->createMock(Logger::class);
        $logger
            ->expects($this->once())
            ->method('error')
            ->with(self::stringContains('Clear ALL caches'), ['pageId' => 10, 'pageType' => 1, 'exceptionHandler' => $loggedValue]);
        $logManager = self::createStub(LogManager::class);
        $logManager->method('getLogger')->willReturn($logger);
        GeneralUtility::setSingletonInstance(LogManager::class, $logManager);

        self::assertFalse($this->answer(config: $config)->hasHeader(NewsletterProofUtility::HEADER));
    }

    #[Test]
    public function aProofIsNoPreviewTokenAndAPreviewTokenIsNoProof(): void
    {
        $configuration = self::createStub(Configuration::class);
        $configuration->method('getNewsletterPreviewLifetime')->willReturn(3600);
        $previewToken = new NewsletterPreviewToken(new HashService(), $configuration);

        $proof = $this->answer()->getHeaderLine(NewsletterProofUtility::HEADER);
        self::assertFalse($previewToken->isValid(10, $proof));
        self::assertFalse($previewToken->isValid(10, (time() + 60) . '.' . $proof));

        $token = $previewToken->create(10);
        self::assertTrue($previewToken->isValid(10, $token));

        foreach ([$token, explode('.', $token)[1]] as $value) {
            self::assertFalse(NewsletterProofUtility::isIn(
                (new Response())->withHeader(NewsletterProofUtility::HEADER, $value),
                1,
                10,
                2,
                self::REQUEST_ID,
            ));
        }
    }

    /**
     * The same text signed for the preview token gives another value: the scopes differ.
     */
    #[Test]
    public function theProofHasAScopeOfItsOwn(): void
    {
        $hashService = new HashService();
        $text        = '1|10|2|' . self::REQUEST_ID;
        $proof       = $this->answer()->getHeaderLine(NewsletterProofUtility::HEADER);

        self::assertSame($hashService->hmac($text, 'universal_messenger_newsletter_proof', HashAlgo::SHA3_256), $proof);
        self::assertNotSame($hashService->hmac($text, 'universal_messenger_newsletter_preview', HashAlgo::SHA3_256), $proof);
    }
}
