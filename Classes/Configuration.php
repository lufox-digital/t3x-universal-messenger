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

namespace Netresearch\UniversalMessenger;

use Exception;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Utility\ArrayUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManagerInterface;

/**
 * Extension configuration helper.
 *
 * @author  Rico Sonntag <rico.sonntag@lufox.de>
 * @license LicenseRef-Netresearch-Restricted-Use
 *
 * @see    https://www.lufox.de/
 */
class Configuration
{
    /**
     * The page type used for newsletter pages.
     *
     * @var int
     */
    private const PAGE_TYPE_NEWSLETTER = 20;

    /**
     * The default lifetime of a newsletter preview link in seconds.
     *
     * @var int
     */
    private const NEWSLETTER_PREVIEW_LIFETIME = 3600;

    /**
     * The shortest lifetime of a newsletter preview link in seconds. A dispatch requests
     * such a link too, so it must not end before the page is rendered.
     *
     * @var int
     */
    private const NEWSLETTER_PREVIEW_LIFETIME_MIN = 60;

    /**
     * The longest lifetime of a newsletter preview link in seconds, 30 days.
     *
     * @var int
     */
    private const NEWSLETTER_PREVIEW_LIFETIME_MAX = 2592000;

    /**
     * The time limit in seconds for the request that renders a newsletter page, where neither
     * the extension nor TYPO3 has a limit.
     *
     * @var int
     */
    private const NEWSLETTER_RENDER_TIMEOUT = 60;

    /**
     * @var ConfigurationManagerInterface|null
     */
    private ?ConfigurationManagerInterface $configurationManager = null;

    /**
     * @var ExtensionConfiguration|null
     */
    private ?ExtensionConfiguration $extensionConfiguration = null;

    /**
     * Returns the TypoScript configuration manager.
     *
     * @return ConfigurationManagerInterface
     */
    private function getConfigurationManager(): ConfigurationManagerInterface
    {
        // We can't use constructor injection here as this will not work together with "ext_localconf.php"
        if (!$this->configurationManager instanceof ConfigurationManagerInterface) {
            $this->configurationManager = GeneralUtility::makeInstance(ConfigurationManagerInterface::class);
        }

        return $this->configurationManager;
    }

    /**
     * Returns the TypoScript configuration.
     *
     * @return array<array-key, mixed>
     */
    private function getTypoScriptConfiguration(): array
    {
        return $this->getConfigurationManager()
            ->getConfiguration(
                ConfigurationManagerInterface::CONFIGURATION_TYPE_FRAMEWORK,
            );
    }

    /**
     * Returns the extension configuration.
     *
     * @return ExtensionConfiguration
     */
    private function getExtensionConfiguration(): ExtensionConfiguration
    {
        // We can't use constructor injection here as this will not work together with "ext_localconf.php"
        if (!$this->extensionConfiguration instanceof ExtensionConfiguration) {
            $this->extensionConfiguration = GeneralUtility::makeInstance(ExtensionConfiguration::class);
        }

        return $this->extensionConfiguration;
    }

    /**
     * Returns an extension setting by a given path.
     *
     * A scalar setting is returned as a string, also when settings.php
     * holds it as an int or bool. A path that leads to a group of settings
     * (an array) is no single setting and yields NULL.
     *
     * @param string $path Path to get the config for
     *
     * @return string|null
     */
    public function getExtensionSetting(string $path): ?string
    {
        try {
            $value = $this->getExtensionConfiguration()
                ->get('universal_messenger', $path);
        } catch (Exception) {
            return null;
        }

        return is_scalar($value) ? (string) $value : null;
    }

    /**
     * Returns TRUE if the specified TypoScript setting is available.
     *
     * @param string $path Path to get the config for
     *
     * @return bool
     */
    public function hasTypoScriptSetting(string $path): bool
    {
        return ArrayUtility::isValidPath($this->getTypoScriptConfiguration(), $path);
    }

    /**
     * Returns an extensions TypoScript setting.
     *
     * @param string $path Path to get the config for
     *
     * @return mixed|null
     */
    public function getTypoScriptSetting(string $path): mixed
    {
        try {
            return ArrayUtility::getValueByPath($this->getTypoScriptConfiguration(), $path);
        } catch (Exception) {
            return null;
        }
    }

    /**
     * @return int
     */
    public function getNewsletterPageDokType(): int
    {
        try {
            $pageType = (int) $this->getExtensionSetting('newsletterPageDokType');
        } catch (Exception) {
            $pageType = 0;
        }

        return ($pageType === 0) ? self::PAGE_TYPE_NEWSLETTER : $pageType;
    }

    /**
     * Returns the time in seconds that a newsletter preview link works.
     *
     * @return int
     */
    public function getNewsletterPreviewLifetime(): int
    {
        $lifetime = filter_var(
            $this->getExtensionSetting('newsletter/previewLifetime'),
            FILTER_VALIDATE_INT,
        );

        return is_int($lifetime)
            ? min(max(self::NEWSLETTER_PREVIEW_LIFETIME_MIN, $lifetime), self::NEWSLETTER_PREVIEW_LIFETIME_MAX)
            : self::NEWSLETTER_PREVIEW_LIFETIME;
    }

    /**
     * Returns the time limit in seconds for the request that renders a
     * newsletter page. 0 means no limit. Without a setting of its own the
     * general limit of TYPO3 for HTTP requests counts, if there is one.
     *
     * @return int
     */
    public function getNewsletterRenderTimeout(): int
    {
        $timeout = filter_var(
            $this->getExtensionSetting('newsletter/renderTimeout'),
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 0]],
        );

        if (is_int($timeout)) {
            return $timeout;
        }

        $typo3ConfVars  = $GLOBALS['TYPO3_CONF_VARS'] ?? [];
        $httpOptions    = is_array($typo3ConfVars) ? ($typo3ConfVars['HTTP'] ?? []) : [];
        $generalTimeout = is_array($httpOptions) ? ($httpOptions['timeout'] ?? 0) : 0;

        return (is_numeric($generalTimeout) && $generalTimeout > 0)
            ? (int) ceil((float) $generalTimeout)
            : self::NEWSLETTER_RENDER_TIMEOUT;
    }
}
