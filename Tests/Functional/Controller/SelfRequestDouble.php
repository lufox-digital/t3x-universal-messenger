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

namespace Netresearch\UniversalMessenger\Tests\Functional\Controller;

use Closure;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Throwable;

/**
 * Answers the HTTP requests that TYPO3 sends to itself, in place of the network. It is
 * registered in $GLOBALS['TYPO3_CONF_VARS']['HTTP']['handler'] by its name, because every
 * frontend request of a test reads the configuration from its file again.
 *
 * @license LicenseRef-Netresearch-Restricted-Use
 *
 * @see    https://www.lufox.de
 */
final class SelfRequestDouble
{
    /**
     * @var (Closure(RequestInterface): ResponseInterface)|null
     */
    public static ?Closure $answer = null;

    /**
     * A middleware of the HTTP client that does not call the next handler.
     *
     * @return Closure(RequestInterface, array<string, mixed>): PromiseInterface
     */
    public static function middleware(): Closure
    {
        return static function (RequestInterface $request): PromiseInterface {
            try {
                return Create::promiseFor(self::$answer instanceof Closure ? (self::$answer)($request) : null);
            } catch (Throwable $throwable) {
                return Create::rejectionFor($throwable);
            }
        };
    }
}
