..  SPDX-FileCopyrightText: Lufox Digital GmbH
..  SPDX-License-Identifier: LicenseRef-Netresearch-Restricted-Use

..  include:: /Includes.rst.txt

..  _usage-backend-module:

==============
Backend module
==============

Open the backend module by clicking :guilabel:`Universal Messenger` under
the :guilabel:`Content` group in the left-hand navigation.

..  figure:: /Module-Step1.png
    :alt: Backend module navigation entry "Universal Messenger" under the
        Content group
    :class: with-border with-shadow
    :zoom: lightbox

    Open the :guilabel:`Universal Messenger` backend module

Select the newsletter page you want to send. If you have the appropriate
access rights (see :ref:`configuration-backend-user`), a preview of the
newsletter is shown exactly as it would be transferred to Universal
Messenger and sent. A language switcher appears above the preview when
the newsletter exists in multiple languages.

..  note::
    The language switcher only appears if the newsletter **page itself** has
    been localized (for example via the page tree context menu or the
    language column in the :guilabel:`Page` module), translating individual
    content elements alone is not sufficient. This mirrors TYPO3 core's own
    page-translation detection and applies regardless of how many languages
    are configured for the site.

..  figure:: /Module-Step2.png
    :alt: Backend module showing a newsletter preview with a language
        switcher above it
    :class: with-border with-shadow
    :zoom: lightbox

    Newsletter preview

The link of the preview works for one hour (:confval:`newsletter.previewLifetime`).
When the preview says that it has expired, open the page again in the module.

Below the preview, two buttons trigger a TEST dispatch and the final LIVE
dispatch, see :ref:`usage-basic` for how the target channel is derived.
The LIVE dispatch must be confirmed again in a dialog before it is sent.

..  note::
    Once a newsletter page has been sent LIVE, the module keeps showing a
    status banner ("The newsletter has been sent out: ...") every time it is
    opened for that page and language, not just once right after sending.
    This is not a stale flash message, the module derives a deterministic
    event ID from the site, page and language, and queries Universal
    Messenger for that exact ID's status on every request. Once that ID has
    been sent, its status stays "finished" in Universal Messenger, so the
    banner keeps reappearing. This is the visible counterpart of the "Skip
    used ID" channel setting, which cancels a resend of an already-used
    event ID, the banner is a reminder that this newsletter/language
    combination has already gone out, not a report of a send that just
    happened.

..  _usage-backend-module-not-sent:

The newsletter was NOT sent
===========================

The module sends a newsletter only when its page was rendered completely.
Otherwise it says that the newsletter was NOT sent, and Universal Messenger
gets nothing. You can send it again when the cause is removed. The TYPO3 log
names the cause:

-   A status code other than 200, for example 404, 302 or 503: the page
    cannot be reached without a login, redirects, or fails. When a single
    content element fails, the whole newsletter fails, and the log also
    contains the error of the element.
-   ``no valid response header X-Universal-Messenger-Newsletter`` together
    with status code 200: another page answered, for example a login or
    maintenance page, or a proxy or firewall in front of TYPO3 removes this
    header, or it removes the unknown query parameter
    ``tx_universalmessenger_request`` from the request, so that TYPO3 adds
    no header. Allow the header and the parameter there.
-   ``the exception handler for content objects is still on``: TYPO3 uses
    cached TypoScript from before an update of this extension. Clear ALL
    caches, with :guilabel:`Flush all caches` in the backend or with
    ``vendor/bin/typo3 cache:flush``. The group ``system`` is not enough. If
    the message comes back, another extension sets
    ``config.contentObjectExceptionHandler`` for the page types of the
    newsletter. The log contains the value.

A content element with its own TypoScript setting ``exceptionHandler = 1``
is an exception: TYPO3 then puts an error text in place of the element.
Remove this setting from elements that you use in a newsletter.
