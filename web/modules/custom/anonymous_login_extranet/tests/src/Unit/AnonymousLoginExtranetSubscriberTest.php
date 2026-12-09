<?php

namespace Drupal\Tests\anonymous_login_extranet\Unit;

use Symfony\Component\HttpKernel\Event\RequestEvent;
use Drupal\anonymous_login_extranet\EventSubscriber\AnonymousLoginExtranetSubscriber;
use Drupal\Tests\UnitTestCase;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * Tests the redirect logic.
 *
 * @group anonymous_login_extranet
 *
 * @coversDefaultClass \Drupal\anonymous_login_extranet\EventSubscriber\AnonymousLoginExtranetSubscriber
 */
class AnonymousLoginExtranetSubscriberTest extends UnitTestCase {

  /**
   * @covers ::redirect
   * @dataProvider getRedirectData
   */
  public function testRedirectLogic($request_uri, $redirect_uri, $alias = '') {
    $event = $this->callOnKernelRequestCheckRedirect($request_uri);
    // This is for requests that slipped redirect to the login page.
    if (!$event->hasResponse()) {
      $event->setResponse(new RedirectResponse($request_uri));
    }
    else {
      $alias = empty($alias) ? $request_uri : $alias;
      $redirect_uri = $redirect_uri . '?destination=' . $alias;
    }
    $this->assertTrue($event->getResponse() instanceof RedirectResponse);
    $response = $event->getResponse();
    $this->assertEquals($redirect_uri, $response->getTargetUrl());
    $this->assertEquals(302, $response->getStatusCode());
  }

  /**
   * Data provider for test.
   */
  public static function getRedirectData(): array {
    return [
      ['/user/login', '/user/login'],
      // For $paths['exclude'][] = 'user/reset/*'.
      ['/user/reset/*', '/user/reset/*'],
      // For $paths['exclude'][] = 'cron/*'.
      ['/cron/*', '/cron/*'],
      // For $paths['exclude'][] = 'sites/default/files/*'.
      ['/sites/default/files/*', '/sites/default/files/*'],
      // node/2 is in exclude array.
      ['/node/2', '/node/2', '/node-2-alias'],
      ['/node-2-alias', '/node-2-alias'],
      // Include array contains '*' and node/1, node/test is not in
      // exclude array.
      ['/node/1', '/user/login', '/node/1'],
      ['/node-1-alias', '/user/login'],
      ['/node/test', '/user/login'],
    ];
  }

  /**
   * Tests preserving the requested path and safely encoding its query string.
   *
   * @covers ::redirect
   */
  public function testRedirectUsesRequestedPathAndQuery() {
    $event = $this->callOnKernelRequestCheckRedirect('/node/1?a=1&destination=/elsewhere&b=2');

    $this->assertSame(
      '/user/login?destination=/node/1%3Fa%3D1%26b%3D2',
      $event->getResponse()->getTargetUrl()
    );
  }

  /**
   * Tests optionally validating a path before redirecting.
   *
   * @covers ::redirect
   */
  public function testValidatePaths() {
    $valid_event = $this->callOnKernelRequestCheckRedirect('/node/1', ['*'], TRUE, TRUE);
    $this->assertTrue($valid_event->hasResponse());

    $invalid_event = $this->callOnKernelRequestCheckRedirect('/node/999', ['*'], TRUE, FALSE);
    $this->assertFalse($invalid_event->hasResponse());
  }

  /**
   * Tests matching a legacy pattern that includes a site's base path.
   *
   * @covers ::redirect
   */
  public function testLegacyBasePathPattern() {
    $event = $this->callOnKernelRequestCheckRedirect('/web/node/1', ['web/node/*'], FALSE, FALSE, '/web');

    $this->assertSame(
      '/web/user/login?destination=/web/node/1',
      $event->getResponse()->getTargetUrl()
    );
  }

  /**
   * Tests matching a legacy pattern that includes a URL language prefix.
   *
   * @covers ::redirect
   */
  public function testLegacyLanguagePrefixPattern() {
    $event = $this->callOnKernelRequestCheckRedirect('/uk/node/1', ['uk/node/*'], FALSE, FALSE, '', TRUE);

    $this->assertSame(
      '/user/login?destination=/uk/node/1',
      $event->getResponse()->getTargetUrl()
    );
  }

  /**
   * Instantiates the subscriber and runs redirect().
   *
   * @param string $request_uri
   *   The URI of the request.
   *
   * @return \Symfony\Component\HttpKernel\Event\RequestEvent
   *   THe response event.
   */
  protected function callOnKernelRequestCheckRedirect($request_uri, ?array $config_paths = NULL, $validate_paths = FALSE, $path_exists = FALSE, $base_path = '', $language_prefixes = FALSE) {
    $config_paths = $config_paths ?? ['*', '~/node/2'];
    $event = $this->getGetResponseEventStub($request_uri, $base_path);
    $request = $event->getRequest();

    $state = $this->createMock('Drupal\Core\State\StateInterface');
    $state->expects($this->any())
      ->method('get')
      ->with('system.maintenance_mode')
      ->willReturn(FALSE);

    $current_user = $this->createMock('Drupal\Core\Session\AccountProxyInterface');
    $current_user->expects($this->any())
      ->method('isAnonymous')
      ->willReturn(TRUE);

    $alias_manager = $this->createMock('Drupal\path_alias\AliasManagerInterface');
    $alias_manager->expects($this->any())
      ->method('getPathByAlias')
      ->with($this->anything())
      ->willReturnCallback(function ($alias) {
        switch ($alias) {
          case '/node-1-alias':
            $path = '/node/1';
            break;

          case '/node-2-alias':
            $path = '/node/2';
            break;

          default:
            $path = $alias;
        }

        return $path;
      });
    $alias_manager->expects($this->any())
      ->method('getAliasByPath')
      ->with($this->anything())
      ->willReturnCallback(function ($path) {
        switch ($path) {
          case '/node/1':
            $alias = '/node-1-alias';
            break;

          case '/node/2':
            $alias = '/node-2-alias';
            break;

          default:
            $alias = $path;
        }

        return $alias;
      });

    $paths = [
      'include' => $config_paths,
      'exclude' => [
        'user/reset/*',
        'cron/*',
        'sites/default/files/*',
      ],
    ];
    $path_matcher = $this->createMock('Drupal\Core\Path\PathMatcherInterface');
    $path_matcher->expects($this->any())
      ->method('matchPath')
      ->with($this->anything(), $this->anything())
      ->willReturnCallback(function ($path, $patterns) {
          $to_replace = [
            '/(\r\n?|\n)/',
            '/\\\\\*/',
            '/(^|\|)\\\\<front\\\\>($|\|)/',
          ];
          $replacements = [
            '|',
            '.*',
            '\1' . preg_quote('<front>', '/') . '\2',
          ];
          $patterns_quoted = preg_quote($patterns, '/');
          $search = '/^(' . preg_replace($to_replace, $replacements, $patterns_quoted) . ')$/';

          return (bool) preg_match($search, $path);
      });
    $module_handler = $this->createMock('Drupal\Core\Extension\ModuleHandlerInterface');
    $module_handler->expects($this->any())
      ->method('alter')
      ->willReturn($paths);
    $valid_url = $this->createMock('Drupal\Core\Url');
    $valid_url->method('getInternalPath')->willReturn('user/login');
    $path_validator = $this->createMock('Drupal\Core\Path\PathValidatorInterface');
    $path_validator->expects($this->any())
      ->method('getUrlIfValidWithoutAccessCheck')
      ->willReturnCallback(function ($path) use ($validate_paths, $path_exists, $valid_url) {
        return $path !== '/user/login' && $validate_paths && $path_exists ? $valid_url : FALSE;
      });
    $current_path = $this->createMock('Drupal\Core\Path\CurrentPathStack');
    $current_path->expects($this->any())
      ->method('getPath')
      ->with($request)
      ->willReturn($request->getPathInfo());

    $config = [
      'anonymous_login_extranet.settings' => [
        'paths' => $config_paths,
        'login_path' => '/user/login',
        'validate_paths' => $validate_paths,
      ],
      'system.site' => ['page.front' => '<front>'],
    ];
    $language_manager = NULL;
    if ($language_prefixes) {
      $config['language.types'] = [
        'configurable' => ['language_interface'],
        'negotiation' => [
          'language_interface' => [
            'enabled' => ['language-url' => TRUE],
          ],
        ],
      ];
      $config['language.negotiation'] = [
        'url' => [
          'source' => 'path_prefix',
          'prefixes' => ['en' => '', 'uk' => 'uk'],
        ],
      ];
      $language_manager = $this->createMock('Drupal\language\ConfigurableLanguageManagerInterface');
      $language_manager->method('isMultilingual')->willReturn(TRUE);
    }

    $request_stack = new RequestStack();
    $request_stack->push($request);
    $subscriber = new AnonymousLoginExtranetSubscriber(
      $this->getConfigFactoryStub($config),
      $state,
      $current_user,
      $path_matcher,
      $alias_manager,
      $module_handler,
      $path_validator,
      $current_path,
      $request_stack,
      $language_manager,
      'cli-server'
    );

    // Run the main redirect method.
    $subscriber->redirect($event);

    return $event;
  }

  /**
   * Gets response event object.
   *
   * @param string $request_uri
   *   The URI of the request.
   *
   * @return \Symfony\Component\HttpKernel\Event\RequestEvent
   *   The get response event object.
   */
  protected function getGetResponseEventStub($request_uri, $base_path = '') {
    $request = Request::create($request_uri, 'GET', [], [], [], ['SCRIPT_NAME' => $base_path . '/index.php']);

    $http_kernel = $this->createMock('\Symfony\Component\HttpKernel\HttpKernelInterface');
    $request_type = defined('\Symfony\Component\HttpKernel\HttpKernelInterface::MAIN_REQUEST') ?
    HttpKernelInterface::MAIN_REQUEST :
    // @phpstan-ignore-next-line as it is deprecated onwards symfony 5.3 version.
    HttpKernelInterface::MASTER_REQUEST;
    return new RequestEvent($http_kernel, $request, $request_type);
  }

}
