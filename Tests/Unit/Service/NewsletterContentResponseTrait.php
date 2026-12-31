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

use Netresearch\UniversalMessenger\Service\NewsletterRenderService;
use Netresearch\UniversalMessenger\Utility\NewsletterProofUtility;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\Stream;
use TYPO3\CMS\Core\TypoScript\AST\Node\RootNode;
use TYPO3\CMS\Core\TypoScript\FrontendTypoScript;

/**
 * NewsletterContentResponseTrait.
 *
 * @author  Rico Sonntag <rico.sonntag@lufox.de>
 * @license LicenseRef-Netresearch-Restricted-Use
 *
 * @see    https://www.lufox.de
 */
trait NewsletterContentResponseTrait
{
    /**
     * Builds a successful HTTP response carrying fixed newsletter content, for a stubbed
     * RequestFactory::request() to return. Uses a real Stream rather than a literal string
     * body, since TYPO3\CMS\Core\Http\Response's string constructor argument is a fopen()
     * stream identifier, not literal content.
     *
     * @return Response
     */
    private function createNewsletterContentResponse(): Response
    {
        $body = new Stream(
            'php://temp',
            'rw',
        );
        $body->write('newsletter content');
        $body->rewind();

        return new Response(
            $body,
            200,
        );
    }

    /**
     * The same response with the proof for the request to this URL, as NewsletterProofMiddleware
     * adds it to the contents of a newsletter page. Needs the encryption key.
     */
    private function createProvenContentResponse(string $url, int $pageId): ResponseInterface
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $queryParams);

        $typoScript = new FrontendTypoScript(new RootNode(), [], [], []);
        $typoScript->setConfigArray(['contentObjectExceptionHandler' => '0']);

        return NewsletterProofUtility::addTo(
            $this->createNewsletterContentResponse(),
            (new ServerRequest($url))
                ->withQueryParams($queryParams)
                ->withAttribute('frontend.typoscript', $typoScript),
            NewsletterRenderService::VIEW_TYPE_NUMBER,
            $pageId,
        );
    }
}
