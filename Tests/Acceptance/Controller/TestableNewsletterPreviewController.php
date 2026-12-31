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

namespace Netresearch\UniversalMessenger\Tests\Acceptance\Controller;

use Netresearch\UniversalMessenger\Configuration;
use Netresearch\UniversalMessenger\Controller\NewsletterPreviewController;
use Netresearch\UniversalMessenger\Service\NewsletterPreviewToken;
use Netresearch\UniversalMessenger\Service\NewsletterRenderService;
use TYPO3\CMS\Core\Crypto\HashService;
use TYPO3\CMS\Core\Http\ResponseFactory;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\StreamFactory;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Extbase\Mvc\ExtbaseRequestParameters;
use TYPO3\CMS\Extbase\Mvc\Request;
use TYPO3\CMS\Extbase\Mvc\RequestInterface;

/**
 * Widens visibility so the test can inject a real Extbase request without a full
 * Extbase dispatch cycle (processRequest()), which needs a bootstrapped TYPO3
 * container this Acceptance tier deliberately does not provide.
 *
 * @author  Rico Sonntag <rico.sonntag@lufox.de>
 * @license LicenseRef-Netresearch-Restricted-Use
 *
 * @see    https://www.lufox.de
 */
final class TestableNewsletterPreviewController extends NewsletterPreviewController
{
    /**
     * The time at which the instances check a token.
     *
     * @var int
     */
    private const NOW = 1800000000;

    /**
     * Injects a real Extbase request, bypassing processRequest().
     *
     * @param RequestInterface $request
     *
     * @return void
     */
    private function setRequestForTesting(RequestInterface $request): void
    {
        $this->request = $request;
    }

    /**
     * Builds an instance with its response/stream factories and a real Extbase
     * request already injected, ready to call previewAction() on directly.
     * Shared by both the Acceptance and Functional tier tests of this controller.
     * The request is routed to $routedPageId, as the frontend routing would do.
     *
     * Needs $GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] (the token's HMAC key).
     *
     * @param NewsletterRenderService $newsletterRenderService
     * @param int                     $routedPageId
     *
     * @return self a ready-to-use instance for calling previewAction() on directly
     */
    public static function createReady(NewsletterRenderService $newsletterRenderService, int $routedPageId = 10): self
    {
        $subject = new self($newsletterRenderService, self::token(self::NOW));
        $subject->injectResponseFactory(new ResponseFactory());
        $subject->injectStreamFactory(new StreamFactory());

        $psrRequest = (new ServerRequest())
            ->withAttribute('extbase', new ExtbaseRequestParameters())
            ->withAttribute('routing', new PageArguments($routedPageId, '0', []));

        $subject->setRequestForTesting(new Request($psrRequest));

        return $subject;
    }

    /**
     * The token the backend module issues for the preview of the given page.
     *
     * @param int $pageId
     *
     * @return string
     */
    public static function tokenFor(int $pageId): string
    {
        return self::token(self::NOW)->create($pageId);
    }

    /**
     * A token of the page whose lifetime has ended when createReady()'s instance checks it.
     *
     * @param int $pageId
     *
     * @return string
     */
    public static function expiredTokenFor(int $pageId): string
    {
        return self::token(self::NOW - 86400)->create($pageId);
    }

    /**
     * The token service at the given time.
     *
     * @param int $now
     *
     * @return NewsletterPreviewToken
     */
    private static function token(int $now): NewsletterPreviewToken
    {
        // The real class asks TYPO3's container for the setting, which this tier has not.
        $configuration = new class extends Configuration {
            public function getNewsletterPreviewLifetime(): int
            {
                return 3600;
            }
        };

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
}
