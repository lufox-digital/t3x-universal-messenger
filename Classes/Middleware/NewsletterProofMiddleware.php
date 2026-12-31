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

namespace Netresearch\UniversalMessenger\Middleware;

use Netresearch\UniversalMessenger\Service\NewsletterRenderService;
use Netresearch\UniversalMessenger\Utility\NewsletterProofUtility;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Routing\PageArguments;

/**
 * Adds the proof (NewsletterProofUtility) to the page with the contents of a newsletter, which
 * NewsletterRenderService puts into the container template. The page itself is TypoScript of
 * the site, so this is the place that every site has in common.
 *
 * @author  Sebastian Mendel <info@sebastianmendel.de>
 * @license LicenseRef-Netresearch-Restricted-Use
 *
 * @see    https://www.lufox.de/
 */
final class NewsletterProofMiddleware implements MiddlewareInterface
{
    /**
     * @param ServerRequestInterface  $serverRequest
     * @param RequestHandlerInterface $requestHandler
     *
     * @return ResponseInterface
     */
    public function process(
        ServerRequestInterface $serverRequest,
        RequestHandlerInterface $requestHandler,
    ): ResponseInterface {
        $response      = $requestHandler->handle($serverRequest);
        $pageArguments = $serverRequest->getAttribute('routing');

        if (!$pageArguments instanceof PageArguments
            || ((int) $pageArguments->getPageType() !== NewsletterRenderService::VIEW_TYPE_NUMBER)
            || ($response->getStatusCode() !== 200)
        ) {
            return $response;
        }

        return NewsletterProofUtility::addTo(
            $response,
            $serverRequest,
            NewsletterRenderService::VIEW_TYPE_NUMBER,
            $pageArguments->getPageId(),
        );
    }
}
