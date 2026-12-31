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
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\TypoScript\AST\Node\ChildNode;
use TYPO3\CMS\Frontend\Event\ModifyTypoScriptConfigEvent;

use function in_array;

/**
 * Lets a newsletter fail as a whole when one of its content elements cannot be rendered.
 *
 * In production TYPO3 replaces such an element by the text "Oops, an error occurred!" and
 * answers with status 200. For the two page types of a newsletter this listener switches that
 * exception handler off, also where the TypoScript of the site switches it on, so the text
 * does not get into a mail.
 *
 * @author  Sebastian Mendel <info@sebastianmendel.de>
 * @license LicenseRef-Netresearch-Restricted-Use
 *
 * @see    https://www.lufox.de/
 */
final class FailOnBrokenNewsletterContentEventListener
{
    /**
     * @param ModifyTypoScriptConfigEvent $event
     *
     * @return void
     */
    public function __invoke(ModifyTypoScriptConfigEvent $event): void
    {
        $pageArguments = $event->getRequest()->getAttribute('routing');

        if (!$pageArguments instanceof PageArguments
            || !in_array(
                (int) $pageArguments->getPageType(),
                [Constants::NEWSLETTER_PREVIEW_TYPENUM, NewsletterRenderService::VIEW_TYPE_NUMBER],
                true,
            )
        ) {
            return;
        }

        $exceptionHandler = new ChildNode('contentObjectExceptionHandler');
        $exceptionHandler->setValue('0');

        $config = $event->getConfigTree();
        $config->removeChildByName('contentObjectExceptionHandler');
        $config->addChild($exceptionHandler);
    }
}
