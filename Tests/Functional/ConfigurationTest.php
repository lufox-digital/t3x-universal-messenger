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

namespace Netresearch\UniversalMessenger\Tests\Functional;

use Netresearch\UniversalMessenger\Configuration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Tests how the configuration helper reads the extension settings from the
 * real TYPO3 extension configuration and the extbase framework TypoScript
 * from the real configuration manager.
 *
 * @license LicenseRef-Netresearch-Restricted-Use
 *
 * @see    https://www.lufox.de
 */
#[CoversClass(Configuration::class)]
final class ConfigurationTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'netresearch/universal-messenger',
    ];

    protected array $configurationToUseInTestInstance = [
        'EXTENSIONS' => [
            'universal_messenger' => [
                'storagePageId' => '42',
                'newsletter'    => [
                    'testChannelSuffix' => '_Test',
                ],
            ],
        ],
    ];

    /**
     * Sets an extension setting the way settings.php does.
     *
     * @param array<string, int|string>|int|string $value
     */
    private function setExtensionSetting(string $name, array|int|string $value): void
    {
        /** @var array{EXTENSIONS: array{universal_messenger: array<string, mixed>, ...}, ...} $typo3ConfVars */
        $typo3ConfVars = &$GLOBALS['TYPO3_CONF_VARS'];

        $typo3ConfVars['EXTENSIONS']['universal_messenger'][$name] = $value;
    }

    protected function tearDown(): void
    {
        // Leave no request behind for the next test case: the extbase
        // configuration manager falls back to it.
        unset($GLOBALS['TYPO3_REQUEST']);

        parent::tearDown();
    }

    #[Test]
    public function returnsAConfiguredExtensionSetting(): void
    {
        $subject = new Configuration();

        self::assertSame('42', $subject->getExtensionSetting('storagePageId'));
        self::assertSame('_Test', $subject->getExtensionSetting('newsletter/testChannelSuffix'));
    }

    /**
     * settings.php may hold a setting as an int; it is returned as the
     * string the extension configuration module would have stored.
     */
    #[Test]
    public function returnsAnIntegerExtensionSettingAsString(): void
    {
        $this->setExtensionSetting('storagePageId', 42);

        self::assertSame('42', (new Configuration())->getExtensionSetting('storagePageId'));
    }

    /**
     * A path that leads to a group of settings is no single setting.
     */
    #[Test]
    public function returnsNullForAGroupOfExtensionSettings(): void
    {
        self::assertNull((new Configuration())->getExtensionSetting('newsletter'));
    }

    #[Test]
    public function returnsNullForAnExtensionSettingThatIsNotConfigured(): void
    {
        self::assertNull((new Configuration())->getExtensionSetting('newsletter/notDeclaredAnywhere'));
    }

    /**
     * @return array<string, array{int|string|null, int}>
     */
    public static function previewLifetimes(): array
    {
        return [
            'not set'                     => [null, 3600],
            'empty'                       => ['', 3600],
            'no number'                   => ['one hour', 3600],
            'as the module stores it'     => ['600', 600],
            'as settings.php may hold it' => [600, 600],
            'too short for a dispatch'    => [0, 60],
            'longer than 30 days'         => ['1000000000000', 2592000],
            'the largest number'          => [PHP_INT_MAX, 2592000],
        ];
    }

    #[Test]
    #[DataProvider('previewLifetimes')]
    public function returnsTheLifetimeOfAPreviewLink(int|string|null $setting, int $expected): void
    {
        if ($setting !== null) {
            /** @var array{EXTENSIONS: array{universal_messenger: array{newsletter: array<string, mixed>, ...}, ...}, ...} $typo3ConfVars */
            $typo3ConfVars = &$GLOBALS['TYPO3_CONF_VARS'];

            $typo3ConfVars['EXTENSIONS']['universal_messenger']['newsletter']['previewLifetime'] = $setting;
        }

        self::assertSame($expected, (new Configuration())->getNewsletterPreviewLifetime());
    }

    /**
     * An unset, empty or zero setting falls back to the extension's own
     * newsletter page type 20; any other value is used as configured.
     *
     * @return array<string, array{string|null, int}>
     */
    public static function newsletterPageDokTypes(): array
    {
        return [
            'not configured' => [null, 20],
            'empty'          => ['', 20],
            'zero'           => ['0', 20],
            'custom'         => ['116', 116],
        ];
    }

    #[Test]
    #[DataProvider('newsletterPageDokTypes')]
    public function returnsTheConfiguredNewsletterPageDokTypeOrTheDefault(?string $setting, int $expected): void
    {
        if ($setting !== null) {
            $this->setExtensionSetting('newsletterPageDokType', $setting);
        }

        self::assertSame($expected, (new Configuration())->getNewsletterPageDokType());
    }

    /**
     * An unset, empty or invalid setting falls back to the general limit of
     * TYPO3, and to 60 seconds without one; 0 switches the limit off.
     *
     * @return array<string, array{int|string|null, float|int|string, int}> the setting, HTTP/timeout, the limit
     */
    public static function newsletterRenderTimeouts(): array
    {
        return [
            'not configured, no general limit' => [null, 0, 60],
            'empty, no general limit'          => ['', 0, 60],
            'no number, no general limit'      => ['fast', 0, 60],
            'negative, no general limit'       => ['-5', 0, 60],
            'not configured, general limit'    => [null, 300, 300],
            'empty, general limit'             => ['', 300, 300],
            'empty, short general limit'       => ['', 5, 5],
            'empty, general limit as text'     => ['', '300', 300],
            'empty, part of a second'          => ['', 0.5, 1],
            'empty, invalid general limit'     => ['', -1, 60],
            'no limit'                         => ['0', 300, 0],
            'custom, general limit'            => ['60', 300, 60],
            'custom integer'                   => [180, 0, 180],
        ];
    }

    #[Test]
    #[DataProvider('newsletterRenderTimeouts')]
    public function returnsTheConfiguredNewsletterRenderTimeoutOrTheGeneralLimit(int|string|null $setting, float|int|string $generalTimeout, int $expected): void
    {
        /** @var array{HTTP: array<string, mixed>, ...} $typo3ConfVars */
        $typo3ConfVars                    = &$GLOBALS['TYPO3_CONF_VARS'];
        $typo3ConfVars['HTTP']['timeout'] = $generalTimeout;

        if ($setting !== null) {
            $this->setExtensionSetting('newsletter', ['renderTimeout' => $setting]);
        }

        self::assertSame($expected, (new Configuration())->getNewsletterRenderTimeout());
    }

    /**
     * The extbase framework configuration always carries a persistence
     * storage PID; a path below it is found, an unknown one is not.
     */
    #[Test]
    public function readsTheFrameworkTypoScriptOfTheCurrentBackendRequest(): void
    {
        $GLOBALS['TYPO3_REQUEST'] = (new ServerRequest('https://example.org/typo3/'))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);

        $subject = new Configuration();

        self::assertTrue($subject->hasTypoScriptSetting('persistence/storagePid'));
        self::assertIsArray($subject->getTypoScriptSetting('persistence'));
        self::assertFalse($subject->hasTypoScriptSetting('view/notConfiguredAnywhere'));
        self::assertNull($subject->getTypoScriptSetting('view/notConfiguredAnywhere'));
    }
}
