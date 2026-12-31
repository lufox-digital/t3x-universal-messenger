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

use GuzzleHttp\Exception\ConnectException;
use Netresearch\Sdk\UniversalMessenger\Exception\ServiceException;
use Netresearch\UniversalMessenger\Constants;
use Netresearch\UniversalMessenger\Controller\NewsletterPreviewController;
use Netresearch\UniversalMessenger\Controller\UniversalMessengerController;
use Netresearch\UniversalMessenger\Frontend\EventListener\FailOnBrokenNewsletterContentEventListener;
use Netresearch\UniversalMessenger\Frontend\EventListener\SeparateNewsletterPageCacheEventListener;
use Netresearch\UniversalMessenger\Middleware\NewsletterProofMiddleware;
use Netresearch\UniversalMessenger\Repository\EventFileRepository;
use Netresearch\UniversalMessenger\Repository\NewsletterRepository;
use Netresearch\UniversalMessenger\Service\NewsletterRenderService;
use Netresearch\UniversalMessenger\Utility\NewsletterProofUtility;
use Netresearch\UniversalMessenger\ViewHelpers\Html\ColumnViewHelper;
use Netresearch\UniversalMessenger\ViewHelpers\Html\ContainerViewHelper;
use Netresearch\UniversalMessenger\ViewHelpers\Html\RowViewHelper;
use Netresearch\UniversalMessenger\ViewHelpers\Html\SpacerViewHelper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\DependencyInjection\ContainerInterface as SymfonyContainerInterface;
use Throwable;
use TYPO3\CMS\Backend\Module\ModuleData;
use TYPO3\CMS\Backend\Module\ModuleProvider;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Core\Cache\Backend\Typo3DatabaseBackend;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Configuration\SiteWriter;
use TYPO3\CMS\Core\Core\ApplicationContext;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\HtmlResponse;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Http\Request;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Core\Bootstrap;
use TYPO3\CMS\Frontend\Event\BeforePageCacheIdentifierIsHashedEvent;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Sends a newsletter from the backend module through the real frontend, in the production
 * context: there TYPO3 hides an exception of a content object behind an error text and answers
 * with status 200. Only the network is replaced, by SelfRequestDouble, and the repositories
 * that talk to the Universal Messenger.
 *
 * A sending makes two requests. The module requests the preview page (outer), and that page
 * requests the contents of the newsletter page (inner).
 *
 * The view helpers of the mail layout are listed because Fluid asks each of them for its
 * arguments once per process, and this test is the first one that renders them.
 *
 * @license LicenseRef-Netresearch-Restricted-Use
 *
 * @see    https://www.lufox.de
 */
#[CoversClass(UniversalMessengerController::class)]
#[CoversClass(NewsletterPreviewController::class)]
#[CoversClass(NewsletterRenderService::class)]
#[CoversClass(NewsletterProofUtility::class)]
#[CoversClass(NewsletterProofMiddleware::class)]
#[CoversClass(FailOnBrokenNewsletterContentEventListener::class)]
#[CoversClass(SeparateNewsletterPageCacheEventListener::class)]
#[CoversClass(ColumnViewHelper::class)]
#[CoversClass(ContainerViewHelper::class)]
#[CoversClass(RowViewHelper::class)]
#[CoversClass(SpacerViewHelper::class)]
final class NewsletterDeliveryTest extends FunctionalTestCase
{
    /**
     * @var int
     */
    private const ROOT_PAGE_ID = 1;

    /**
     * @var int
     */
    private const NEWSLETTER_PAGE_ID = 2;

    /**
     * @var int
     */
    private const CHANNEL_UID = 1;

    /**
     * @var string
     */
    private const INNER = 'inner';

    /**
     * @var string
     */
    private const OUTER = 'outer';

    /**
     * @var string
     */
    private const LOGIN_PAGE = 'https://example.org/login';

    private const SITE_URL = 'https://example.org/';

    private const NEWSLETTER_URL = self::SITE_URL . 'newsletter';

    private const TEXT = 'Camino opens on Monday';

    private const ERROR_TEXT = 'Oops, an error occurred!';

    private const NOT_FOUND_TEXT = 'Page not found';

    private const LOGIN_TEXT = 'Please log in';

    private const BROKEN_ELEMENT = 'tt_content.text = USER' . "\n"
        . 'tt_content.text.userFunc = ' . BrokenContentElement::class . '->render';

    protected array $testExtensionsToLoad = [
        'netresearch/universal-messenger',
    ];

    protected array $configurationToUseInTestInstance = [
        'SYS' => [
            'encryptionKey' => 'functional-test-encryption-key-not-secret',
            'caching'       => [
                'cacheConfigurations' => [
                    'pages' => [
                        'backend' => Typo3DatabaseBackend::class,
                    ],
                ],
            ],
        ],
        // The strictest setting for query parameters: a parameter that counts for the cHash
        // and comes without one gives a 404.
        'FE' => [
            'cacheHash' => [
                'enforceValidation'                  => true,
                'requireCacheHashPresenceParameters' => ['tx_other_plugin[id]'],
            ],
        ],
        'HTTP' => [
            'handler' => [
                'self-request-double' => [SelfRequestDouble::class, 'middleware'],
            ],
        ],
        'EXTENSIONS' => [
            'universal_messenger' => [
                'storagePageId' => '0',
            ],
        ],
    ];

    private ApplicationContext $applicationContext;

    /**
     * How often the Universal Messenger was asked to send, and the HTML of the last mail.
     */
    private int $sentMails = 0;

    private string $sentHtml = '';

    /**
     * @var string[]
     */
    private array $requestedUrls = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->applicationContext = Environment::getContext();
        $this->switchContext(new ApplicationContext('Production'));

        $this->get(CacheManager::class)->flushCaches();
        $this->createPages();
        $this->createTypoScript('');
        $this->createSite();
        $this->createChannelAndEditor();
        $this->replaceWebserviceRepositories();
        $this->answerSelfRequests();
    }

    protected function tearDown(): void
    {
        SelfRequestDouble::$answer = null;
        $this->switchContext($this->applicationContext);

        parent::tearDown();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function channels(): array
    {
        return [
            'test' => ['test'],
            'live' => ['live'],
        ];
    }

    #[Test]
    #[DataProvider('channels')]
    public function deliversARenderedNewsletterOnce(string $send): void
    {
        $html = $this->send($send);
        self::assertSame(1, $this->sentMails);
        self::assertStringContainsString(self::TEXT, $this->sentHtml);
        self::assertStringNotContainsString(NewsletterProofUtility::HEADER, $this->sentHtml);
        self::assertStringNotContainsString(NewsletterProofUtility::QUERY_PARAMETER, $this->sentHtml);
        self::assertStringNotContainsString('NOT sent', $html);
        self::assertCount(2, $this->requestedUrls);
    }

    /**
     * @return iterable<string, array{string, string, string}> the request, its answer, the channel
     */
    public static function answersThatAreNotTheNewsletter(): iterable
    {
        foreach ([self::INNER, self::OUTER] as $request) {
            foreach (['404', '500', 'redirect to a login page', 'login page with status 200', 'too slow'] as $answer) {
                foreach (['test', 'live'] as $send) {
                    yield $request . ' request: ' . $answer . ', ' . $send => [$request, $answer, $send];
                }
            }
        }
    }

    #[Test]
    #[DataProvider('answersThatAreNotTheNewsletter')]
    public function sendsNothingWhenTheAnswerIsNotTheNewsletter(string $request, string $answer, string $send): void
    {
        $this->answerSelfRequests([
            $request => static fn (RequestInterface $selfRequest): ResponseInterface => match ($answer) {
                '404'                        => new HtmlResponse(self::NOT_FOUND_TEXT, 404),
                '500'                        => new HtmlResponse(self::ERROR_TEXT, 500),
                'redirect to a login page'   => new RedirectResponse(self::LOGIN_PAGE, 302),
                'login page with status 200' => new HtmlResponse(self::LOGIN_TEXT),
                default                      => throw new ConnectException('Operation timed out', $selfRequest),
            },
        ]);

        $this->assertNothingIsSent($this->send($send));
        self::assertNotContains(self::LOGIN_PAGE, $this->requestedUrls);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function brokenNewsletters(): array
    {
        $broken = BrokenContentElement::class . '->render';

        return [
            'a content element' => [
                self::BROKEN_ELEMENT,
                'test',
            ],
            'a content element, live channel' => [
                self::BROKEN_ELEMENT,
                'live',
            ],
            'an uncached content element' => [
                'tt_content.text = USER_INT' . "\n" . 'tt_content.text.userFunc = ' . $broken,
                'test',
            ],
            'a content element, exception handler switched on by the site' => [
                'config.contentObjectExceptionHandler = 1' . "\n"
                . self::BROKEN_ELEMENT,
                'test',
            ],
            'an object of the container template' => [
                'lib.universalMessengerContent >' . "\n"
                . 'lib.universalMessengerContent = USER' . "\n" . 'lib.universalMessengerContent.userFunc = ' . $broken . "\n"
                . 'plugin.tx_universalmessenger.view.templatePathAndFilename = EXT:universal_messenger/Tests/Functional/Fixtures/Templates/ContainerWithContentObject.html',
                'test',
            ],
        ];
    }

    #[Test]
    #[DataProvider('brokenNewsletters')]
    public function sendsNothingWhenAPartOfTheNewsletterCannotBeRendered(string $typoScript, string $send): void
    {
        $this->createTypoScript($typoScript);

        $this->assertNothingIsSent($this->send($send));
    }

    /**
     * An own container template of a site knows nothing of the proof.
     */
    #[Test]
    public function deliversANewsletterWithAnOwnContainerTemplate(): void
    {
        $this->createTypoScript('plugin.tx_universalmessenger.view.templatePathAndFilename = EXT:universal_messenger/Tests/Functional/Fixtures/Templates/ContainerWithContentObject.html');

        $this->send('live');

        self::assertSame(1, $this->sentMails);
        self::assertStringContainsString('Own container', $this->sentHtml);
        self::assertStringContainsString(self::TEXT, $this->sentHtml);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function requests(): array
    {
        return [
            'inner request' => [self::INNER],
            'outer request' => [self::OUTER],
        ];
    }

    #[Test]
    #[DataProvider('requests')]
    public function sendsNothingWhenAnAnswerToAnEarlierRequestIsRepeated(string $request): void
    {
        $stored = null;

        $this->answerSelfRequests([
            $request => function (RequestInterface $selfRequest) use (&$stored): ResponseInterface {
                return $stored ??= $this->requestFrontend($selfRequest);
            },
        ]);

        $this->send('test');
        self::assertSame(1, $this->sentMails);

        $this->sentMails = 0;
        $this->assertNothingIsSent($this->send('test'));
    }

    /**
     * The proof is added after the page cache: the cached page does not hold it, and an ID
     * that the cache does not know gets the cached page. The changed text shows that the
     * later answers come from the cache.
     */
    #[Test]
    public function addsAProofForEachRequestToAPageFromThePageCache(): void
    {
        $proofs = [];

        $this->requestFrontend(new Request($this->newsletterContentUrl(), 'GET'));
        $this->getConnectionPool()->getConnectionForTable('tt_content')->update('tt_content', ['bodytext' => 'Not in the cache'], ['pid' => self::NEWSLETTER_PAGE_ID]);

        foreach ([str_repeat('a', 32), str_repeat('b', 32), null] as $requestId) {
            $url      = $this->newsletterContentUrl() . ($requestId === null ? '' : '&' . NewsletterProofUtility::QUERY_PARAMETER . '=' . $requestId);
            $response = $this->requestFrontend(new Request($url, 'GET'));

            self::assertStringContainsString(self::TEXT, (string) $response->getBody());
            self::assertSame(
                $requestId !== null,
                NewsletterProofUtility::isIn($response, NewsletterRenderService::VIEW_TYPE_NUMBER, self::NEWSLETTER_PAGE_ID, 0, (string) $requestId),
            );
            $proofs[] = $response->getHeaderLine(NewsletterProofUtility::HEADER);
        }

        self::assertCount(3, array_unique($proofs));
        self::assertSame('', $proofs[2]);
    }

    /**
     * @return iterable<string, array{string, string, string}> the request, the channel, the TypoScript of the site
     */
    public static function typoScriptStoredBeforeAnUpdate(): iterable
    {
        foreach ([self::INNER, self::OUTER] as $request) {
            foreach (['test', 'live'] as $send) {
                yield $request . ' request, ' . $send => [$request, $send, ''];
            }

            yield $request . ' request, handler switched on by the site' => [$request, 'live', 'config.contentObjectExceptionHandler = 1'];
            yield $request . ' request, handler of the site' => [$request, 'live', 'config.contentObjectExceptionHandler = ' . SiteExceptionHandler::class];
        }
    }

    /**
     * TYPO3 asks the listener only when it reads the TypoScript anew. Until then it can put an
     * error text in place of an element, so nothing is sent. One flush of all caches is enough,
     * also for a site with a handler of its own, and the first sending works without a preview.
     */
    #[Test]
    #[DataProvider('typoScriptStoredBeforeAnUpdate')]
    public function sendsNothingUntilTheTypoScriptStoredBeforeAnUpdateIsFlushed(string $request, string $send, string $typoScript): void
    {
        $this->createTypoScript($typoScript);
        $this->storeTypoScriptAsBeforeAnUpdate($request);

        $html = $this->send($send);
        $this->assertNothingIsSent($html);
        self::assertStringContainsString('clear ALL caches', $html);

        $this->get(CacheManager::class)->flushCaches();
        $this->send($send);

        self::assertSame(1, $this->sentMails);
        self::assertStringContainsString(self::TEXT, $this->sentHtml);
    }

    /**
     * Some versions of TYPO3 store a page with the error text. The two page types of a
     * newsletter do not use a page that was stored without the own part of the identifier.
     */
    #[Test]
    public function onlyTheNewsletterPagesHaveAnOwnPartInTheIdentifierOfThePageCache(): void
    {
        $identifierParametersOf = function (int $pageType): array {
            $serverRequest = (new ServerRequest(self::NEWSLETTER_URL))
                ->withAttribute('routing', new PageArguments(self::NEWSLETTER_PAGE_ID, (string) $pageType, []));

            $event = $this->get(EventDispatcherInterface::class)->dispatch(
                new BeforePageCacheIdentifierIsHashedEvent($serverRequest, ['id' => self::NEWSLETTER_PAGE_ID]),
            );
            self::assertInstanceOf(BeforePageCacheIdentifierIsHashedEvent::class, $event);

            return $event->getPageCacheIdentifierParameters();
        };

        $newsletter = ['id' => self::NEWSLETTER_PAGE_ID, 'tx_universalmessenger' => 'fails-as-a-whole'];

        self::assertSame($newsletter, $identifierParametersOf(NewsletterRenderService::VIEW_TYPE_NUMBER));
        self::assertSame($newsletter, $identifierParametersOf(Constants::NEWSLETTER_PREVIEW_TYPENUM));
        self::assertSame(['id' => self::NEWSLETTER_PAGE_ID], $identifierParametersOf(0));
    }

    #[Test]
    public function doesNotStoreANewsletterPageThatCannotBeRendered(): void
    {
        $this->createTypoScript(self::BROKEN_ELEMENT);

        self::assertSame(500, $this->requestFrontend(new Request($this->newsletterContentUrl(), 'GET'))->getStatusCode());
        self::assertSame(0, $this->getConnectionPool()->getConnectionForTable('cache_pages')->count('*', 'cache_pages', []));

        $this->createTypoScript('');
        $this->get(CacheManager::class)->flushCaches();

        self::assertSame(200, $this->requestFrontend(new Request($this->newsletterContentUrl(), 'GET'))->getStatusCode());
        self::assertSame(1, $this->getConnectionPool()->getConnectionForTable('cache_pages')->count('*', 'cache_pages', []));
    }

    /**
     * With cached TypoScript from before an update a page can hold an error text. It is not
     * stored, so it is not used either when only the TypoScript is read anew later.
     */
    #[Test]
    public function doesNotStoreANewsletterPageWhileAnErrorTextCanReplaceAnElement(): void
    {
        $this->storeTypoScriptAsBeforeAnUpdate(self::INNER);
        $this->get(CacheManager::class)->getCache('pages')->flush();

        self::assertSame(200, $this->requestFrontend(new Request($this->newsletterContentUrl(), 'GET'))->getStatusCode());
        self::assertSame(0, $this->getConnectionPool()->getConnectionForTable('cache_pages')->count('*', 'cache_pages', []));
    }

    /**
     * The website itself keeps the exception handler of TYPO3.
     */
    #[Test]
    public function aBrokenContentElementDoesNotBreakTheWebsite(): void
    {
        $this->createTypoScript(self::BROKEN_ELEMENT);

        $response = $this->executeFrontendSubRequest(
            (new InternalRequest(self::SITE_URL))->withQueryParameters(['id' => (string) self::NEWSLETTER_PAGE_ID]),
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString(self::ERROR_TEXT, (string) $response->getBody());
    }

    #[Test]
    public function tellsAGermanEditorThatNothingWasSent(): void
    {
        $this->getConnectionPool()->getConnectionForTable('be_users')->update('be_users', ['lang' => 'de'], ['uid' => 1]);
        $this->logIn();
        $this->answerSelfRequests([self::INNER => static fn (): ResponseInterface => new HtmlResponse(self::NOT_FOUND_TEXT, 404)]);

        self::assertStringContainsString('Der Newsletter wurde NICHT versendet', $this->send('test'));
    }

    /**
     * The frame in the module shows a sentence when the page fails, and no detail of the cause.
     */
    #[Test]
    public function thePreviewOfABrokenNewsletterSaysThatThereIsNone(): void
    {
        $this->send('test');
        $previewUrl = $this->requestedUrls[0];
        self::assertStringContainsString(self::TEXT, (string) $this->requestFrontend(new Request($previewUrl, 'GET'))->getBody());

        $this->createTypoScript(self::BROKEN_ELEMENT);
        $response = $this->requestFrontend(new Request($previewUrl, 'GET'));

        self::assertSame(503, $response->getStatusCode());
        self::assertStringContainsString('The newsletter page could not be rendered, so there is no preview', (string) $response->getBody());
        self::assertStringNotContainsString('Secret detail', (string) $response->getBody());
    }

    #[Test]
    public function deliversTheSelectedTranslation(): void
    {
        $this->createTranslation();

        $this->send('test', 1);

        self::assertSame(1, $this->sentMails);
        self::assertStringContainsString('Camino startet am Montag', $this->sentHtml);
    }

    #[Test]
    #[DataProvider('requests')]
    public function sendsNothingWhenThePageAnswersInAnotherLanguage(string $request): void
    {
        $this->createTranslation();
        $this->answerSelfRequests([
            $request => fn (RequestInterface $selfRequest): ResponseInterface => $this->requestFrontend(
                new Request(str_replace('/de/', '/', (string) $selfRequest->getUri()), 'GET'),
            ),
        ]);

        $this->assertNothingIsSent($this->send('test', 1));
    }

    /**
     * Stores the TypoScript of one page type without the setting of the listener, as a version
     * without the listener stored it. The other key has the same length, so the file stays valid.
     */
    private function storeTypoScriptAsBeforeAnUpdate(string $request): void
    {
        $this->requestFrontend(new Request(
            $request === self::INNER
                ? $this->newsletterContentUrl()
                : self::NEWSLETTER_URL . '?type=' . Constants::NEWSLETTER_PREVIEW_TYPENUM,
            'GET',
        ));

        $changedFiles = 0;
        $files        = glob(Environment::getVarPath() . '/cache/code/typoscript/*.php');
        self::assertIsArray($files);

        foreach ($files as $file) {
            $stored  = (string) file_get_contents($file);
            $changed = str_replace(
                's:29:"contentObjectExceptionHandler";s:1:"0";',
                's:29:"unknownObjectExceptionHandler";s:1:"0";',
                $stored,
            );

            if ($changed !== $stored) {
                file_put_contents($file, $changed);
                ++$changedFiles;
            }
        }

        self::assertSame(1, $changedFiles);
    }

    private function newsletterContentUrl(): string
    {
        return self::NEWSLETTER_URL . '?type=' . NewsletterRenderService::VIEW_TYPE_NUMBER;
    }

    private function assertNothingIsSent(string $html): void
    {
        self::assertSame(0, $this->sentMails);
        self::assertStringContainsString('The newsletter was NOT sent', $html);
        self::assertStringContainsString(NewsletterProofUtility::HEADER, $html);
        self::assertStringNotContainsString('has been sent to Universal Messenger', $html);
    }

    /**
     * Submits the form of the module.
     */
    private function send(string $send, int $language = 0): string
    {
        $this->requestedUrls = [];

        $module = $this->get(ModuleProvider::class)->getModule('netresearch_universal_messenger', $GLOBALS['BE_USER']);
        self::assertNotNull($module);

        $body          = ['action' => 'create', 'newsletterChannel' => (string) self::CHANNEL_UID, 'send' => $send];
        $serverRequest = (new ServerRequest(
            'https://example.org/typo3/module/netresearch/universal-messenger?id=' . self::NEWSLETTER_PAGE_ID,
            'POST',
        ))
            ->withQueryParams(['id' => (string) self::NEWSLETTER_PAGE_ID])
            ->withParsedBody($body)
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('module', $module)
            ->withAttribute('route', new Route('/module/netresearch/universal-messenger', ['_identifier' => 'netresearch_universal_messenger', 'packageName' => 'netresearch/universal-messenger']))
            ->withAttribute('moduleData', ModuleData::createFromModule($module, ['language' => $language]))
            ->withAttribute('site', $this->get(SiteFinder::class)->getSiteByPageId(self::NEWSLETTER_PAGE_ID));

        $serverRequest = $serverRequest->withAttribute('normalizedParams', NormalizedParams::createFromRequest($serverRequest));

        $GLOBALS['TYPO3_REQUEST'] = $serverRequest;

        return (string) $this->get(Bootstrap::class)->handleBackendRequest($serverRequest)->getBody();
    }

    /**
     * Answers with the real frontend, except for the given requests.
     *
     * @param array<string, callable(RequestInterface): ResponseInterface> $answers
     */
    private function answerSelfRequests(array $answers = []): void
    {
        SelfRequestDouble::$answer = function (RequestInterface $request) use ($answers): ResponseInterface {
            $url                   = (string) $request->getUri();
            $this->requestedUrls[] = $url;

            // Whoever follows the redirect gets the login page.
            if ($url === self::LOGIN_PAGE) {
                return new HtmlResponse(self::LOGIN_TEXT);
            }

            $kind = str_contains($url, 'type=' . Constants::NEWSLETTER_PREVIEW_TYPENUM) ? self::OUTER : self::INNER;

            return isset($answers[$kind]) ? $answers[$kind]($request) : $this->requestFrontend($request);
        };
    }

    /**
     * An exception that leaves the frontend is status 500, as TYPO3 answers on a web server.
     * The inner request runs within the outer one here, not in a process of its own, so the
     * container of the outer one is put back.
     */
    private function requestFrontend(RequestInterface $request): ResponseInterface
    {
        $container = GeneralUtility::getContainer();

        try {
            return $this->executeFrontendSubRequest(new InternalRequest((string) $request->getUri()));
        } catch (Throwable) {
            return new HtmlResponse(self::ERROR_TEXT, 500);
        } finally {
            GeneralUtility::setContainer($container);
        }
    }

    private function switchContext(ApplicationContext $applicationContext): void
    {
        Environment::initialize(
            $applicationContext,
            Environment::isCli(),
            Environment::isComposerMode(),
            Environment::getProjectPath(),
            Environment::getPublicPath(),
            Environment::getVarPath(),
            Environment::getConfigPath(),
            Environment::getCurrentScript(),
            Environment::isWindows() ? 'WINDOWS' : 'UNIX',
        );
    }

    private function createPages(): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable('pages');

        $connection->insert('pages', [
            'uid'             => self::ROOT_PAGE_ID,
            'pid'             => 0,
            'doktype'         => 1,
            'is_siteroot'     => 1,
            'title'           => 'Camino',
            'slug'            => '/',
            'perms_everybody' => 31,
        ]);
        $connection->insert('pages', [
            'uid'                         => self::NEWSLETTER_PAGE_ID,
            'pid'                         => self::ROOT_PAGE_ID,
            'doktype'                     => 20,
            'title'                       => 'Camino Demo Newsletter',
            'slug'                        => '/newsletter',
            'universal_messenger_channel' => self::CHANNEL_UID,
        ]);
        $this->getConnectionPool()->getConnectionForTable('tt_content')->insert('tt_content', [
            'pid'      => self::NEWSLETTER_PAGE_ID,
            'CType'    => 'text',
            'bodytext' => self::TEXT,
        ]);
    }

    private function createTranslation(): void
    {
        $this->getConnectionPool()->getConnectionForTable('pages')->insert('pages', [
            'pid'                         => self::ROOT_PAGE_ID,
            'doktype'                     => 20,
            'title'                       => 'Camino Demo Newsletter DE',
            'slug'                        => '/newsletter',
            'universal_messenger_channel' => self::CHANNEL_UID,
            'sys_language_uid'            => 1,
            'l10n_parent'                 => self::NEWSLETTER_PAGE_ID,
        ]);
        $this->getConnectionPool()->getConnectionForTable('tt_content')->insert('tt_content', [
            'pid'              => self::NEWSLETTER_PAGE_ID,
            'CType'            => 'text',
            'bodytext'         => 'Camino startet am Montag',
            'sys_language_uid' => 1,
        ]);
    }

    private function createTypoScript(string $typoScript): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable('sys_template');
        $connection->truncate('sys_template');
        $connection->insert('sys_template', [
            'pid'                 => self::ROOT_PAGE_ID,
            'root'                => 1,
            'clear'               => 3,
            'title'               => 'Camino',
            'include_static_file' => 'EXT:universal_messenger/Configuration/TypoScript/ExampleNewsletter/',
            'config'              => implode("\n", [
                'tt_content = CASE',
                'tt_content.key.field = CType',
                'tt_content.text = TEXT',
                'tt_content.text.field = bodytext',
                'page = PAGE',
                'page.10 = CONTENT',
                'page.10.table = tt_content',
                'newsletterContent = PAGE',
                'newsletterContent.typeNum = ' . NewsletterRenderService::VIEW_TYPE_NUMBER,
                'newsletterContent.10 < page.10',
                $typoScript,
            ]),
        ]);
    }

    private function createSite(): void
    {
        $this->get(SiteWriter::class)->write('camino', [
            'rootPageId' => self::ROOT_PAGE_ID,
            'base'       => self::SITE_URL,
            'languages'  => [
                [
                    'title'      => 'English',
                    'enabled'    => true,
                    'languageId' => 0,
                    'base'       => '/',
                    'locale'     => 'en_US.UTF-8',
                ],
                [
                    'title'        => 'Deutsch',
                    'enabled'      => true,
                    'languageId'   => 1,
                    'base'         => '/de/',
                    'locale'       => 'de_DE.UTF-8',
                    'fallbackType' => 'strict',
                ],
            ],
        ]);
    }

    private function createChannelAndEditor(): void
    {
        $this->getConnectionPool()
            ->getConnectionForTable('tx_universalmessenger_domain_model_newsletterchannel')
            ->insert('tx_universalmessenger_domain_model_newsletterchannel', [
                'uid'        => self::CHANNEL_UID,
                'pid'        => 0,
                'channel_id' => 'crmDemoChannel',
                'title'      => 'Camino CRM Demo Channel',
            ]);
        $this->getConnectionPool()->getConnectionForTable('be_users')->insert('be_users', [
            'uid'                          => 1,
            'pid'                          => 0,
            'username'                     => 'editor',
            'password'                     => 'not-a-real-password-hash',
            'admin'                        => 1,
            'universal_messenger_channels' => (string) self::CHANNEL_UID,
        ]);
        $this->logIn();
    }

    private function logIn(): void
    {
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($this->setUpBackendUser(1));
    }

    private function replaceWebserviceRepositories(): void
    {
        $newsletterRepository = self::createStub(NewsletterRepository::class);
        $newsletterRepository
            ->method('getStatus')
            ->willThrowException(new ServiceException('No status known'));

        $eventFileRepository = self::createStub(EventFileRepository::class);
        $eventFileRepository
            ->method('sendEventFile')
            ->willReturnCallback(function (object $event): bool {
                ++$this->sentMails;
                $this->sentHtml = print_r($event, true);

                return true;
            });

        $container = $this->getContainer();
        self::assertInstanceOf(SymfonyContainerInterface::class, $container);

        $container->set(NewsletterRepository::class, $newsletterRepository);
        $container->set(EventFileRepository::class, $eventFileRepository);
    }
}
