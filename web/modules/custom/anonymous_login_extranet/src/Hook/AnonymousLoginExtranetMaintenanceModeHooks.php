<?php

declare(strict_types=1);

namespace Drupal\anonymous_login_extranet\Hook;

use Drupal\Core\Cache\Cache;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;

/**
 * Maintenance mode hook implementations for anonymous_login_extranet.
 */
final class AnonymousLoginExtranetMaintenanceModeHooks {

  /**
   * Implements hook_form_FORM_ID_alter() for system_site_maintenance_mode.
   */
  #[Hook('form_system_site_maintenance_mode_alter')]
  public function formSystemSiteMaintenanceModeAlter(array &$form, FormStateInterface $form_state, $form_id): void {
    $form['#submit'][] = [self::class, 'maintenanceModeSubmit'];
  }

  /**
   * Invalidates cached anonymous responses when maintenance mode changes.
   */
  public static function maintenanceModeSubmit(array &$form, FormStateInterface $form_state): void {
    if ((bool) $form['maintenance_mode']['#default_value'] !== (bool) $form_state->getValue('maintenance_mode')) {
      Cache::invalidateTags(['http_response']);
    }
  }

}
