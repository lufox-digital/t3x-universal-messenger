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

namespace Netresearch\UniversalMessenger\Service;

use Netresearch\UniversalMessenger\Configuration;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Crypto\HashAlgo;
use TYPO3\CMS\Core\Crypto\HashService;
use TYPO3\CMS\Core\SingletonInterface;

/**
 * The token that authorises one newsletter preview request.
 *
 * The backend module builds every preview URL (the iframe in the module and the URL
 * createAction() fetches to build the mail body) with a token for the page it shows:
 * the end of its lifetime and an HMAC of the page UID and that end, keyed with the
 * installation's encryption key. The frontend preview plugin renders a page only with the
 * token for that page, so only URLs the backend issued make the server fetch and render a
 * newsletter page.
 *
 * Both URLs are used right after they are built. The mailing service gets the rendered
 * content and never the URL, so the lifetime (Configuration::getNewsletterPreviewLifetime())
 * does not limit a planned dispatch.
 */
class NewsletterPreviewToken implements SingletonInterface
{
    /**
     * Scope of the HMAC, so the token cannot be reused for another purpose of the same key.
     *
     * @var string
     */
    private const HMAC_SCOPE = 'universal_messenger_newsletter_preview';

    /**
     * One algorithm for issuing and for checking a token.
     *
     * @var HashAlgo
     */
    private const HMAC_ALGORITHM = HashAlgo::SHA3_256;

    /**
     * @var HashService
     */
    private readonly HashService $hashService;

    /**
     * @var Configuration
     */
    private readonly Configuration $configuration;

    /**
     * @var Context
     */
    private readonly Context $context;

    /**
     * Constructor.
     *
     * @param HashService   $hashService
     * @param Configuration $configuration
     * @param Context       $context
     */
    public function __construct(HashService $hashService, Configuration $configuration, Context $context)
    {
        $this->hashService   = $hashService;
        $this->configuration = $configuration;
        $this->context       = $context;
    }

    /**
     * Returns the token for the preview of the given page.
     *
     * @param int $pageId
     *
     * @return string
     */
    public function create(int $pageId): string
    {
        $end = $this->now() + $this->configuration->getNewsletterPreviewLifetime();

        return $end . '.' . $this->hashService->hmac($this->signedText($pageId, $end), self::HMAC_SCOPE, self::HMAC_ALGORITHM);
    }

    /**
     * Whether create() issued the token for the given page and its lifetime has not ended.
     *
     * @param int    $pageId
     * @param string $token
     *
     * @return bool
     */
    public function isValid(int $pageId, string $token): bool
    {
        $end = $this->endOfIssuedToken($pageId, $token);

        return ($end !== null) && ($end > $this->now());
    }

    /**
     * Whether create() issued the token for the given page and its lifetime has ended.
     *
     * @param int    $pageId
     * @param string $token
     *
     * @return bool
     */
    public function isExpired(int $pageId, string $token): bool
    {
        $end = $this->endOfIssuedToken($pageId, $token);

        return ($end !== null) && ($end <= $this->now());
    }

    /**
     * The end of the token's lifetime, or NULL when create() did not issue it for the page.
     *
     * @param int    $pageId
     * @param string $token
     *
     * @return int|null
     */
    private function endOfIssuedToken(int $pageId, string $token): ?int
    {
        if (($pageId < 1) || (preg_match('/^(\d{1,12})\.([0-9a-f]+)$/D', $token, $matches) !== 1)) {
            return null;
        }

        $end = (int) $matches[1];

        return $this->hashService->validateHmac($this->signedText($pageId, $end), self::HMAC_SCOPE, $matches[2], self::HMAC_ALGORITHM)
            ? $end
            : null;
    }

    /**
     * @param int $pageId
     * @param int $end
     *
     * @return string
     */
    private function signedText(int $pageId, int $end): string
    {
        return $pageId . '|' . $end;
    }

    /**
     * @return int
     */
    private function now(): int
    {
        return $this->context->getAspect('date')->get('timestamp');
    }
}
