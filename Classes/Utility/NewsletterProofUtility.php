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

namespace Netresearch\UniversalMessenger\Utility;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Crypto\HashAlgo;
use TYPO3\CMS\Core\Crypto\HashService;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * The proof that an answer is the rendered newsletter.
 *
 * NewsletterRenderService fetches a newsletter over HTTP. A login page, a maintenance page or
 * the page of a proxy can answer with status 200 too, so the status does not tell that the
 * answer is the newsletter. The request therefore carries a random ID, and only a completely
 * rendered newsletter page answers with a header that holds an HMAC of the page type, the
 * page, the language and this ID. A stored answer holds the HMAC of another ID.
 *
 * The proof is a header, so neither the newsletter nor a template contains it. It is added
 * after the page cache of TYPO3, and only to a request that carries an ID.
 *
 * @author  Sebastian Mendel <info@sebastianmendel.de>
 * @license LicenseRef-Netresearch-Restricted-Use
 *
 * @see    https://www.lufox.de/
 */
final class NewsletterProofUtility
{
    /**
     * @var string
     */
    public const HEADER = 'X-Universal-Messenger-Newsletter';

    /**
     * The query parameter with the request ID. In the query it also makes the address unique,
     * so a cache in front of TYPO3 does not answer the request.
     *
     * @var string
     */
    public const QUERY_PARAMETER = 'tx_universalmessenger_request';

    /**
     * Scope of the HMAC. Every visitor can request a page with an ID and gets a proof, so a
     * proof must be of no use for another purpose of the same key.
     *
     * @var string
     */
    private const HMAC_SCOPE = 'universal_messenger_newsletter_proof';

    /**
     * Static-only class.
     */
    private function __construct() {}

    /**
     * @return string
     */
    public static function createRequestId(): string
    {
        return bin2hex(random_bytes(16));
    }

    /**
     * Adds the proof for the rendered page in the language of the request, if the request
     * carries an ID as createRequestId() makes it.
     *
     * @param ResponseInterface      $response
     * @param ServerRequestInterface $serverRequest
     * @param int                    $pageType
     * @param int                    $pageId
     *
     * @return ResponseInterface
     */
    public static function addTo(
        ResponseInterface $response,
        ServerRequestInterface $serverRequest,
        int $pageType,
        int $pageId,
    ): ResponseInterface {
        $requestId = $serverRequest->getQueryParams()[self::QUERY_PARAMETER] ?? null;

        if (!is_string($requestId) || (preg_match('/^[0-9a-f]{32}$/D', $requestId) !== 1)) {
            return $response;
        }

        $language   = $serverRequest->getAttribute('language');
        $languageId = $language instanceof SiteLanguage ? $language->getLanguageId() : 0;

        return $response->withHeader(self::HEADER, self::proof($pageType, $pageId, $languageId, $requestId));
    }

    /**
     * Whether the answer to the request with this ID is the rendered page.
     *
     * @param ResponseInterface $response
     * @param int               $pageType
     * @param int               $pageId
     * @param int               $languageId
     * @param string            $requestId
     *
     * @return bool
     */
    public static function isIn(
        ResponseInterface $response,
        int $pageType,
        int $pageId,
        int $languageId,
        string $requestId,
    ): bool {
        return hash_equals(
            self::proof($pageType, $pageId, $languageId, $requestId),
            $response->getHeaderLine(self::HEADER),
        );
    }

    /**
     * @param int    $pageType
     * @param int    $pageId
     * @param int    $languageId
     * @param string $requestId
     *
     * @return string
     */
    private static function proof(int $pageType, int $pageId, int $languageId, string $requestId): string
    {
        return GeneralUtility::makeInstance(HashService::class)->hmac(
            implode('|', [$pageType, $pageId, $languageId, $requestId]),
            self::HMAC_SCOPE,
            HashAlgo::SHA3_256,
        );
    }
}
