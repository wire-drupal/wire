<?php

namespace Drupal\wire;

use Drupal\Core\Extension\ExtensionPathResolver;
use Drupal\Core\Template\TwigEnvironment;

class View {

  protected static ?WireComponentsRegistry $componentsRegistry;

  protected static ?ExtensionPathResolver $extensionPathResolver;

  protected static ?TwigEnvironment $twigEnvironment;

  final public function __construct(
    protected string $view = '',
    protected array $data = [],
  ) {}

  public static function fromTpl($tpl, $data = []): static {
    return new static(self::getViewFromTpl($tpl), $data);
  }

  public static function fromString($rawView, $data = []): static {
    return new static($rawView, $data);
  }

  public function render($mergeData = []): string {
    $view = $this->view
      . PHP_EOL . '{{ __wire_cache }}'
      . PHP_EOL . '{% if __wire_assets %}'
      . PHP_EOL . '{{ attach_library("wire/init") }}'
      . PHP_EOL . '{% endif %}';
    return $this->twigEnv()->renderInline(
      $view, $this->data + $mergeData
    );
  }

  private static function getViewFromTpl(string $tplPath): string {

    // Strict template loader.
    if ($tplPath[0] === '@') {
      $tplParts = \explode('/', $tplPath);
      $themeOrModulePath = self::extensionPathResolver()->getPath(\str_replace('@', '', $tplParts[0]), $tplParts[1]);
      $tplParts[0] = \Drupal::root();
      $tplParts[1] = $themeOrModulePath;
      $templateToUse = \implode('/', $tplParts);
    }
    // From registry.
    else {
      $templateToUse = self::componentsRegistry()->getTemplate($tplPath);
      \throw_if(!$templateToUse, new \Exception('Template not found: ' . $tplPath));
    }

    \throw_if(!\file_exists($templateToUse), new \Exception('Template file does not exist: ' . $tplPath));
    return \file_get_contents($templateToUse);
  }

  private static function extensionPathResolver(): ExtensionPathResolver {
    if (!isset(self::$extensionPathResolver)) {
      self::$extensionPathResolver = \Drupal::getContainer()->get('extension.path.resolver');
    }
    return self::$extensionPathResolver;
  }

  private static function componentsRegistry(): WireComponentsRegistry {
    if (!isset(self::$componentsRegistry)) {
      self::$componentsRegistry = \Drupal::getContainer()->get('wire.components.registry');
    }
    return self::$componentsRegistry;
  }

  public static function twigEnv() {
    if (!isset(self::$twigEnvironment)) {
      self::$twigEnvironment = \Drupal::service('twig');
    }
    return self::$twigEnvironment;
  }

}
