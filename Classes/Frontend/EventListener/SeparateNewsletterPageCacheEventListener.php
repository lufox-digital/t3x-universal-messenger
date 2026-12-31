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

namespace Netresearch\UniversalMessenger\Frontend\EventListener;

use Netresearch\UniversalMessenger\Constants;
use Netresearch\UniversalMessenger\Service\NewsletterRenderService;
use Netresearch\UniversalMessenger\Utility\NewsletterProofUtility;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Frontend\Event\AfterCacheableContentIsGeneratedEvent;
use TYPO3\CMS\Frontend\Event\BeforePageCacheIdentifierIsHashedEvent;

use function in_array;

/**
 * Gives the two page types of a newsletter an entry of their own in the page cache.
 *
 * TYPO3 14.3.0 to 14.3.12 store a page in which a content element was replaced by an error
 * text. With FailOnBrokenNewsletterContentEventListener such a newsletter page is not
 * rendered and not stored. The own part of the identifier keeps out a page that was stored
 * without that listener, for example before an update of this extension.
 *
 * @author  Sebastian Mendel <info@sebastianmendel.de>
 * @license LicenseRef-Netresearch-Restricted-Use
 *
 * @see    https://www.lufox.de/
 */
final class SeparateNewsletterPageCacheEventListener
{
    /**
     * @param BeforePageCacheIdentifierIsHashedEvent $event
     *
     * @return void
     */
    public function __invoke(BeforePageCacheIdentifierIsHashedEvent $event): void
    {
        if (!$this->isNewsletterPage($event->getRequest())) {
            return;
        }

        $event->setPageCacheIdentifierParameters([
            ...$event->getPageCacheIdentifierParameters(),
            'tx_universalmessenger' => 'fails-as-a-whole',
        ]);
    }

    /**
     * Keeps a page out of these entries while TYPO3 can put an error text into it, as with
     * cached TypoScript from before an update.
     *
     * @param AfterCacheableContentIsGeneratedEvent $event
     *
     * @return void
     */
    public function storeOnlyPagesThatFailAsAWhole(AfterCacheableContentIsGeneratedEvent $event): void
    {
        if ($this->isNewsletterPage($event->getRequest())
            && !NewsletterProofUtility::failsAsAWhole($event->getRequest())
        ) {
            $event->disableCaching();
        }
    }

    /**
     * @param ServerRequestInterface $serverRequest
     *
     * @return bool
     */
    private function isNewsletterPage(ServerRequestInterface $serverRequest): bool
    {
        $pageArguments = $serverRequest->getAttribute('routing');

        return ($pageArguments instanceof PageArguments)
            && in_array(
                (int) $pageArguments->getPageType(),
                [Constants::NEWSLETTER_PREVIEW_TYPENUM, NewsletterRenderService::VIEW_TYPE_NUMBER],
                true,
            );
    }
}
