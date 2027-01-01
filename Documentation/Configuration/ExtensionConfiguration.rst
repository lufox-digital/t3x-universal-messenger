..  SPDX-FileCopyrightText: Lufox Digital GmbH
..  SPDX-License-Identifier: LicenseRef-Netresearch-Restricted-Use

..  include:: /Includes.rst.txt

..  _configuration-extension-configuration:

=======================
Extension configuration
=======================

Open :guilabel:`Admin Tools > Settings > Extension Configuration` and
switch to the ``universal_messenger`` extension.

..  _configuration-extension-configuration-general:

General
=======

..  figure:: /ExtensionConfiguration1.png
    :alt: Extension configuration tab General, showing the Storage page ID
        and Page type fields
    :class: with-border with-shadow
    :zoom: lightbox

    Extension configuration tab :guilabel:`General`

..  confval:: storagePageId

    :type: int
    :Default: 0
    :Path: General > Storage page ID

    The page ID used to store the Universal Messenger newsletter channel
    records.

..  confval:: newsletterPageDokType

    :type: int
    :Default: 20
    :Path: General > Page type

    The page type (``doktype``) used for Universal Messenger newsletter
    pages. Change this if the default value already selects a different
    page type in your installation.

..  _configuration-extension-configuration-webservice:

Webservice
==========

..  figure:: /ExtensionConfiguration2.png
    :alt: Extension configuration tab Webservice, showing the Enable
        logging checkbox
    :class: with-border with-shadow
    :zoom: lightbox

    Extension configuration tab :guilabel:`Webservice`

..  confval:: enableLogging

    :type: boolean
    :Default: false
    :Path: Webservice > Enable logging

    Log all Universal Messenger API requests and responses to a log file,
    see :ref:`configuration-webservice-logging`.

..  _configuration-extension-configuration-expert:

Expert
======

..  figure:: /ExtensionConfiguration3.png
    :alt: Extension configuration tab Expert, showing the test and live
        newsletter channel suffix fields
    :class: with-border with-shadow
    :zoom: lightbox

    Extension configuration tab :guilabel:`Expert`

..  confval:: newsletter.testChannelSuffix

    :type: string
    :Default: _Test
    :Path: Expert > Test newsletter channel suffix

    The suffix that marks a Universal Messenger channel as a TEST channel,
    see :ref:`configuration-extension-configuration-test-live-channels`.

..  confval:: newsletter.liveChannelSuffix

    :type: string
    :Default: _Live
    :Path: Expert > Live newsletter channel suffix

    The suffix that marks a Universal Messenger channel as a LIVE channel.

..  confval:: newsletter.previewLifetime

    :type: int
    :Default: 3600
    :Path: Expert > Preview link lifetime

    How long the link to a newsletter preview works, in seconds. The shortest
    time is 60 seconds, the longest is 30 days (2592000). The module builds a
    new link each time you open a newsletter page, and a dispatch builds its own. Universal Messenger gets
    the finished content and never the link, so this time does not limit a
    planned dispatch.

..  confval:: newsletter.renderTimeout

    :type: int
    :Default: empty
    :Path: Expert > Render timeout

    The time in seconds that a newsletter page may take to render. TYPO3
    requests the page over HTTP for the preview and for a delivery, and
    stops the request after this time. A delivery waits up to twice as
    long, because it requests the preview page, which in turn requests the
    newsletter page. ``0`` means no limit. An empty field means: the general
    limit ``HTTP/timeout`` of TYPO3 if it is above 0, otherwise 60 seconds.

..  _configuration-extension-configuration-test-live-channels:

Test and live channels
-----------------------

To test a newsletter before it goes out, set up a separate test channel
in Universal Messenger and give it the configured suffix, for example:

Test operation
    Channel ``Newsletter_TEST``, sent to a defined recipient list used to
    validate the newsletter before the real dispatch.

Live operation
    Channel ``Newsletter_LIVE``, sent to the recipient list with actual
    customer addresses.

:confval:`newsletter.testChannelSuffix` and
:confval:`newsletter.liveChannelSuffix` adapt this convention to whatever
suffix your Universal Messenger setup actually uses. The extension strips
the suffix when it imports channels, see :ref:`usage-basic`.
