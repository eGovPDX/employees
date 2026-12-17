<?php

namespace Drupal\anonymous_login_extranet\EventSubscriber;

use Symfony\Component\HttpKernel\Event\RequestEvent;
use Drupal\anonymous_login_extranet\ConfiguredPaths;
use Drupal\Component\Utility\UrlHelper;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Messenger\MessengerTrait;
use Drupal\Core\Path\CurrentPathStack;
use Drupal\Core\Path\PathMatcherInterface;
use Drupal\Core\Path\PathValidatorInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\State\StateInterface;
use Drupal\Core\Url;
use Drupal\language\ConfigurableLanguageManagerInterface;
use Drupal\language\Plugin\LanguageNegotiation\LanguageNegotiationUrl;
use Drupal\path_alias\AliasManagerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
// *** Begin Anonymous Login Extranet change
use Symfony\Component\HttpFoundation\RequestStack;    
// *** End Anonymous Login Extranet change
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Event Subscriber for redirecting to login page for anonymous users.
 *
 * @package Drupal\anonymous_login_extranet
 */
class AnonymousLoginExtranetSubscriber implements EventSubscriberInterface {

  use MessengerTrait;

  /**
   * The configuration object factory.
   *
   * @var \Drupal\Core\Config\ConfigFactory
   */
  protected $configFactory;

  /**
   * The state system.
   *
   * @var \Drupal\Core\State\StateInterface
   */
  protected $state;

  /**
   * The instantiated account.
   *
   * @var \Drupal\Core\Session\AccountProxy
   */
  protected $currentUser;

  /**
   * The path matcher.
   *
   * @var \Drupal\Core\Path\PathMatcher
   */
  protected $pathMatcher;

  /**
   * The path alias manager.
   *
   * @var \Drupal\path_alias\AliasManagerInterface
   */
  protected $aliasManager;

  /**
   * The module handler.
   *
   * @var \Drupal\Core\Extension\ModuleHandlerInterface
   */
  protected $moduleHandler;

  /**
   * The path validator service.
   *
   * @var \Drupal\Core\Path\PathValidatorInterface
   */
  protected $pathValidator;

  /**
   * The current path.
   *
   * @var \Drupal\Core\Path\CurrentPathStack
   */
  protected $currentPath;

  /**
   * The language manager.
   *
   * @var \Drupal\Core\Language\LanguageManagerInterface|null
   */
  protected $languageManager;

  // *** Begin Anonymous Login Extranet change
  /**
   * @var \Symfony\Component\HttpFoundation\Request
   */
  protected $request;
  // *** End Anonymous Login Extranet change
  
  /**
   * The Server API for this build of PHP.
   *
   * @var string
   */
  protected $sapi;

  /**
   * Constructor of a new AnonymousLoginExtranetSubscriber.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   The configuration object factory.
   * @param \Drupal\Core\State\StateInterface $state
   *   The state system.
   * @param \Drupal\Core\Session\AccountProxyInterface $current_user
   *   The instantiated account.
   * @param \Drupal\Core\Path\PathMatcherInterface $path_matcher
   *   The path matcher.
   * @param \Drupal\path_alias\AliasManagerInterface $alias_manager
   *   The path alias manager.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $module_handler
   *   The module handler.
   * @param \Drupal\Core\Path\PathValidatorInterface $path_validator
   *   The path validator service.
   * @param \Drupal\Core\Path\CurrentPathStack $current_path
   *   The current path.
   * *** Begin Anonymous Login Extranet change
   * @param Symfony\Component\HttpFoundation\RequestStack $request_stack
   *   The request stack object.
   * *** End Anonymous Login Extranet change
   * @param \Drupal\Core\Language\LanguageManagerInterface|string|false|null $language_manager
   *   (Optional) The language manager. Until 8.x-2.2 the Server API was passed
   *   here, which is deprecated.
   * @param string|false $sapi
   *   (Optional) The Server API for this build of PHP.
   *   We need it to prevent skipping during tests.
   */
  // *** Begin Anonymous Login Extranet change
  public function __construct(ConfigFactoryInterface $config_factory, StateInterface $state, AccountProxyInterface $current_user, PathMatcherInterface $path_matcher, AliasManagerInterface $alias_manager, ModuleHandlerInterface $module_handler, PathValidatorInterface $path_validator, CurrentPathStack $current_path, RequestStack $request_stack, $language_manager = NULL, $sapi = PHP_SAPI) {
    // Until 8.x-2.2 the Server API was the ninth argument. Keep accepting it
    // there, so that code written for that signature does not break.
    if ($language_manager !== NULL && !$language_manager instanceof LanguageManagerInterface) {
      @trigger_error('Passing the Server API as the ninth argument to ' . __METHOD__ . '() is deprecated in anonymous_login:8.x-2.4 and is removed from anonymous_login:3.0.0. Pass the language manager as the ninth argument and the Server API as the tenth instead. See https://www.drupal.org/project/anonymous_login/issues/3607104', E_USER_DEPRECATED);
      $sapi = $language_manager;
      $language_manager = NULL;
    }
    $this->configFactory = $config_factory;
    $this->state = $state;
    $this->currentUser = $current_user;
    $this->pathMatcher = $path_matcher;
    $this->aliasManager = $alias_manager;
    $this->moduleHandler = $module_handler;
    $this->pathValidator = $path_validator;
    $this->currentPath = $current_path;
    $this->request = $request_stack->getCurrentRequest();
    $this->languageManager = $language_manager;
    $this->sapi = $sapi;
  }
  // *** End Anonymous Login Extranet change

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    $events[KernelEvents::REQUEST][] = ['redirect', 100];
    return $events;
  }

  /**
   * Perform the anonymous user redirection, if needed.
   *
   * This method is called whenever the KernelEvents::REQUEST event is
   * dispatched.
   *
   * @param \Symfony\Component\HttpKernel\Event\RequestEvent $event
   *   The Event to process.
   */
  public function redirect(RequestEvent $event) {
    // Skip if maintenance mode is enabled.
    if ($this->state->get('system.maintenance_mode')) {
      return;
    }

    // Skip if running from the command-line.
    if ($this->sapi === 'cli') {
      return;
    }

    // Skip if no paths are configured for redirecting.
    if (!($paths = $this->paths()) || empty($paths['include'])) {
      return;
    }

    // Skip if the user is not anonymous.
    if (!$this->currentUser->isAnonymous()) {
      return;
    }

	// *** Begin Anonymous Login Extranet change
    // Skip for internal IP addresses.
    $ip = $this->request->getClientIp();
    // drupal_set_message($ip);
    $ip_ranges = $this->ip_ranges();
    foreach ($ip_ranges['lower'] as $key => $value) { 
      if (ip2long($ip) >= ip2long($ip_ranges['lower'][$key]) && ip2long($ip) <= ip2long($ip_ranges['upper'][$key])) {
        // drupal_set_message(sprintf('Bypassing login redirect because %s is in the internal range %s - %s', $ip, $ip_ranges['lower'][$key], $ip_ranges['upper'][$key]));
        return;
      }
    }
    // *** End Anonymous Login Extranet change
	
    // Get current request.
    $request = $event->getRequest();

    // Base path. This is used if Drupal is installed in a subdirectory.
    $base_path = $request->getBasePath();

    // This subscriber runs before routing, so the current path still contains
    // the URL language prefix (e.g. "/uk/node/1"). Strip it, so path matching
    // and alias lookups work on the language-neutral path.
    $path = $this->currentPath->getPath($request);
    // Symfony versions released before November 2025 return a path without a
    // leading slash for requests such as "/index.phpfoo", which the alias
    // manager does not accept. Add the slash, as newer versions do.
    if (substr($path, 0, 1) !== '/') {
      $path = '/' . $path;
    }
    [$language_prefix, $request_path] = $this->splitLanguagePrefix($path);

    // Determine the current path and alias.
    $current_path = $this
      ->aliasManager
      ->getPathByAlias($request_path);
    // The front page is requested either as "/" or by its own path. Both are
    // matched by the "<front>" keyword in the configured paths.
    $front_page = $this->configFactory->get('system.site')->get('page.front');
    $is_front_page = $current_path === '/' || $current_path === $front_page;
    // Both paths are relative to the base path, so they can be matched
    // against the configured paths and looked up as aliases. The base path is
    // only added to the URLs built from them.
    $current = [
      'path' => $current_path,
      'alias' => $this->aliasManager->getAliasByPath($current_path),
    ];

    // Ignore PHP file requests.
    if (substr($current['path'], -4) == '.php') {
      return;
    }

    // The login page URL to redirect to.
    $login_page = $base_path . '/user/login';
    // The login page path without the base path and language prefix, used for
    // comparison with the current path.
    $login_path = '/user/login';

    // Validate path to prevent system error if path doesn't exist
    // or it was deleted for some reason.
    $valid_url = $this->pathValidator
      ->getUrlIfValidWithoutAccessCheck($this->configFactory->get('anonymous_login_extranet.settings')->get('login_path'));
    if ($valid_url) {
      // We use this method to get the path with current language prefix
      // if site is multilingual.
      $login_page = Url::fromUserInput('/' . $valid_url->getInternalPath())->toString();
      $login_path = '/' . $valid_url->getInternalPath();
    }

    // Ignore the user login page.
    if ($current['path'] == $login_path) {
      return;
    }

    // Match both the system path and the alias, without leading or trailing
    // slashes. Redirect if either is included, unless either is excluded.
    $checks = array_map([$this, 'pathSlashCut'], array_values($current));
    // Before 8.x-2.3 the paths were matched with their language prefix, so
    // sites can have patterns such as "fr/node/*". Keep matching those. This
    // also allows a pattern to apply to one language only.
    if ($language_prefix !== '') {
      foreach ($current as $check) {
        $checks[] = $this->pathSlashCut($this->addLanguagePrefix($check, $language_prefix));
      }
    }
    // Before 8.x-2.3 the paths were matched with the base path in front, so
    // sites installed in a subdirectory can have patterns such as
    // "subdirectory/node/*". Keep matching those. The path as requested is
    // included, as it was matched with its language prefix.
    if ($base_path !== '') {
      foreach (array_merge($checks, [$this->pathSlashCut($path)]) as $check) {
        $checks[] = $this->pathSlashCut($base_path . '/' . $check);
      }
    }
    $redirect = $this->matchPaths($checks, $paths['include'], $is_front_page)
      && !$this->matchPaths($checks, $paths['exclude'], $is_front_page);

    // Optionally leave paths that do not exist alone, so the user gets the
    // "Page not found" page instead of the login page. This is only checked
    // for paths that would be redirected, as it has to match a route.
    if ($redirect && $this->configFactory->get('anonymous_login_extranet.settings')->get('validate_paths')) {
      $redirect = (bool) $this->pathValidator->getUrlIfValidWithoutAccessCheck($current['path']);
    }

    // See if we're going to redirect.
    if ($redirect) {
      // See if we have a message to display.
      if ($message = $this->configFactory->get('anonymous_login_extranet.settings')->get('message')) {
        $this->messenger()->addStatus($message);
      }

      // Redirect to the login, keeping the path as it was requested as the
      // destination. The alias of a requested system path is not used: the
      // anonymous user may not have access to the page, and an alias can
      // reveal that the page exists and what it is about.
      // Keep the language prefix, so the user returns to the page in the
      // language they requested it in.
      $destination = $this->addLanguagePrefix($request_path, $language_prefix, $base_path);

      // Ensure the query is also passed along. Use the query string of the
      // request rather than the query parameters, which other code can change
      // without changing the query string. A destination in the query string
      // is dropped, as it would send the user elsewhere after logging in.
      $query_string = $this->removeDestination((string) $request->getQueryString());
      if ($query_string !== '') {
        $destination .= '?' . $query_string;
      }

      // Remove destination parameter from current request
      // to prevent double redirection.
      if ($request->query->has('destination')) {
        $request->query->remove('destination');
      }

      // Encode the destination as a single query parameter, so that its own
      // query string, including encoded characters, comes back unchanged.
      $query = UrlHelper::buildQuery(['destination' => $destination]);
      $event->setResponse(new RedirectResponse($login_page . '?' . $query));
    }
  }

  /**
   * Fetch the paths.
   *
   * That should be used when determining when to force
   * anonymous users to login.
   *
   * @return array
   *   An array of paths, keyed by "include", paths that should force a
   *   login, and "exclude", paths that should be ignored.
   */
  public function paths() {
    // Initialize the paths array.
    $paths = [
      'include' => [],
      'exclude' => [],
    ];

    // Fetch the stored paths set in the admin settings.
    $config_paths = ConfiguredPaths::normalize($this->configFactory->get('anonymous_login_extranet.settings')->get('paths'));
    if ($config_paths) {
      // Iterate each path and determine if the path should be included
      // or excluded.
      foreach ($config_paths as $path) {
        if (substr($path, 0, 1) == '~') {
          $path = substr($path, 1);
          $path = $this->pathSlashCut($path);
          $paths['exclude'][] = $path;
        }
        else {
          $path = $this->pathSlashCut($path);
          $paths['include'][] = $path;
        }
      }
    }

    // Always exclude certain paths.
    $paths['exclude'][] = 'user/reset/*';
    $paths['exclude'][] = 'cron/*';
    $paths['exclude'][] = 'sites/default/files/*';

    // Allow other modules to alter the paths.
    $this->moduleHandler->alter('anonymous_login_extranet_paths', $paths);

    return $paths;
  }

  /**
   * Removes destination parameters from a query string.
   *
   * Other parameters are kept exactly as they are, including their encoding,
   * order and repeated names.
   *
   * @param string $query_string
   *   The query string, without the leading question mark.
   *
   * @return string
   *   The query string without destination parameters.
   */
  protected function removeDestination(string $query_string): string {
    $parameters = array_filter(explode('&', $query_string), function ($parameter) {
      if ($parameter === '') {
        return FALSE;
      }
      $name = urldecode(explode('=', $parameter, 2)[0]);
      return $name !== 'destination' && strpos($name, 'destination[') !== 0;
    });
    return implode('&', $parameters);
  }

  /**
   * Splits the URL language prefix off a path.
   *
   * @param string $path
   *   A path, e.g. "/uk/node/1".
   *
   * @return array
   *   An array with two values: the language prefix ("uk", or an empty string
   *   when the path has no language prefix) and the path without the prefix
   *   ("/node/1").
   */
  protected function splitLanguagePrefix($path) {
    $prefixes = $this->getLanguagePrefixes();
    if ($prefixes) {
      $parts = explode('/', ltrim($path, '/'), 2);
      if (in_array($parts[0], $prefixes, TRUE)) {
        return [$parts[0], '/' . ($parts[1] ?? '')];
      }
    }
    return ['', $path];
  }

  /**
   * Builds a URL path from a path, the base path and a language prefix.
   *
   * @param string $path
   *   The path, relative to the base path.
   * @param string $prefix
   *   The language prefix. Nothing is added when empty.
   * @param string $base_path
   *   (Optional) The base path of the site.
   *
   * @return string
   *   The path with the base path and the language prefix.
   */
  protected function addLanguagePrefix($path, $prefix, $base_path = '') {
    if ($prefix === '') {
      return $base_path . $path;
    }
    $path = ltrim($path, '/');
    return $base_path . '/' . $prefix . ($path !== '' ? '/' . $path : '');
  }

  /**
   * Gets the URL language prefixes, if path prefix negotiation is used.
   *
   * @return string[]
   *   The non-empty language prefixes, keyed by language code. Empty when the
   *   site is not multilingual, does not use path prefixes or does not detect
   *   the language from the URL.
   */
  protected function getLanguagePrefixes() {
    if (!$this->languageManager instanceof ConfigurableLanguageManagerInterface || !$this->languageManager->isMultilingual()) {
      return [];
    }
    // Core only strips prefixes when URL detection is enabled for a
    // configurable language type.
    $types = $this->configFactory->get('language.types');
    $url_detection = FALSE;
    foreach ($types->get('configurable') ?? [] as $type) {
      $enabled = $types->get('negotiation')[$type]['enabled'] ?? [];
      if (isset($enabled[LanguageNegotiationUrl::METHOD_ID])) {
        $url_detection = TRUE;
        break;
      }
    }
    if (!$url_detection) {
      return [];
    }
    $config = $this->configFactory->get('language.negotiation')->get('url');
    if (($config['source'] ?? NULL) !== LanguageNegotiationUrl::CONFIG_PATH_PREFIX) {
      return [];
    }
    return array_filter($config['prefixes'] ?? [], 'strlen');
  }

  /**
   * Checks whether any of the given paths matches any of the patterns.
   *
   * @param string[] $checks
   *   The paths to check, without leading or trailing slashes.
   * @param string[] $patterns
   *   The patterns, without leading or trailing slashes.
   * @param bool $is_front_page
   *   Whether the current page is the front page.
   *
   * @return bool
   *   TRUE if a path matches a pattern, FALSE otherwise.
   */
  protected function matchPaths(array $checks, array $patterns, bool $is_front_page): bool {
    if (!$patterns) {
      return FALSE;
    }
    // The path matcher replaces "<front>" with the front page path including
    // its leading slash, which never matches the slash-less paths used here.
    // Handle the keyword directly instead.
    if ($is_front_page && in_array('<front>', $patterns, TRUE)) {
      return TRUE;
    }
    $patterns = implode(PHP_EOL, $patterns);
    foreach ($checks as $check) {
      if ($this->pathMatcher->matchPath($check, $patterns)) {
        return TRUE;
      }
    }
    return FALSE;
  }

  // *** Begin Anonymous Login Extranet change
  /**
   * Fetch the IP address ranges.
   *
   * That should be used when determining exceptions to when to force
   * anonymous users to login.
   *
   * @return array
   *   An array of IP address ranges, keyed by "lower" and "upper", 
   *   representing the bounds of an address range that should not 
   *   force a login.
   */
  public function ip_ranges() {
    // Initialize the ip_ranges array.
    $ip_ranges = [
      'lower' => [],
      'upper' => [],
    ];

    // Fetch the stored IP addresses set in the admin settings.
    if ($setting = $this->configFactory->get('anonymous_login_extranet.settings')->get('ip_exceptions')) {
      // Split by each newline.
      $setting = explode(PHP_EOL, $setting);

      // Iterate each line and separate the range into lower and upper IP address.
      foreach ($setting as $ip_range) {
        if (preg_match('/((2[0-4]\d|25[0-5]|1?\d?\d)(?:\.(?2)){3})\s*-\s*((?1))/', $ip_range, $matches)) {
          $ip_ranges['lower'][] = $matches[1];
          $ip_ranges['upper'][] = $matches[3];
        }
        else {
          // A single IP address is a range where the lower and upper limit is the same.
          $ip_ranges['lower'][] = trim($ip_range);
          $ip_ranges['upper'][] = trim($ip_range);
        }
      }
    }

    // Allow other modules to alter the IP address ranges.
    $this->moduleHandler->alter('anonymous_login_extranet_ip_ranges', $ip_ranges);

    return $ip_ranges;
  }
  // *** End  Anonymous Login Extranet change

  /**
   * Cut leading and trailer slashes, if needed.
   *
   * @param string $path_string
   *   String which contains page path.
   *
   * @return string
   *   String which contains clean page path.
   */
  public function pathSlashCut($path_string) {
    // Remove the leading slash.
    if (substr($path_string, 0, 1) == '/') {
      $path_string = substr($path_string, 1);
    }

    // Remove the trailer slash.
    if (substr($path_string, -1) == '/') {
      $path_string = substr($path_string, 0, strlen($path_string) - 1);
    }

    return $path_string;
  }

}
