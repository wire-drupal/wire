<?php

namespace Drupal\wire\StackMiddleware\HydrationMiddleware;

use Drupal\wire\Exceptions\DirectlyCallingLifecycleHooksNotAllowedException;
use Drupal\wire\Features\SupportComponentTraits;
use Drupal\wire\Wire;
use Illuminate\Support\Str;

class PerformActionCalls implements HydrationMiddleware {

  public const PROTECTED_METHODS = [
    'boot',
    'booted',
    'mount',
    'rendering',
    'rendered',
    'hydrate*',
    'dehydrate*',
    'updating*',
    'updated*',
  ];

  public static function hydrate($unHydratedInstance, $request) {
    foreach ($request->updates as $update) {
      if ($update['type'] !== 'callMethod') {
        continue;
      }

      $id = $update['payload']['id'];
      $method = $update['payload']['method'];
      $params = $update['payload']['params'];

      \throw_if(
        static::isLifecycleHook($unHydratedInstance, $method),
        new DirectlyCallingLifecycleHooksNotAllowedException($method, $unHydratedInstance->getId())
      );

      $unHydratedInstance->callMethod($method, $params, function ($returned) use ($unHydratedInstance, $method, $id) {
        Wire::dispatch('action.returned', $unHydratedInstance, $method, $returned, $id);
      });
    }
  }

  /**
   * Checks if the method is a component hook or a trait hook.
   *
   * Trait hooks use exact names, so actions like "mountainView" still work.
   * PHP method names are case-insensitive, so the match is too.
   */
  public static function isLifecycleHook(object $component, string $method): bool {
    $patterns = static::PROTECTED_METHODS;

    foreach (\class_uses_recursive($component) as $trait) {
      // WireComponentBase::initializeTraits() calls "initialize<Trait>".
      foreach ([...SupportComponentTraits::HOOKS, 'initialize'] as $hook) {
        $patterns[] = $hook . \class_basename($trait);
      }
    }

    return Str::is($patterns, \trim($method), TRUE);
  }

  public static function dehydrate($instance, $response) {
    //
  }

}
