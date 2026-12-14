<?php

declare(strict_types=1);

namespace Drupal\Tests\wire\Unit;

use Drupal\Core\Access\CsrfTokenGenerator;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Site\Settings;
use Drupal\wire\CsrfTokenLazyBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Yaml\Yaml;

/**
 * Tests that the CSRF token meta tag is filled in per request.
 */
#[CoversClass(CsrfTokenLazyBuilder::class)]
#[Group('wire')]
final class CsrfTokenLazyBuilderTest extends TestCase {

  protected function setUp(): void {
    parent::setUp();
    new Settings(['hash_salt' => 'site-one']);
  }

  protected function tearDown(): void {
    \Drupal::unsetContainer();
    parent::tearDown();
  }

  public function testTokenIsForTheCurrentPath(): void {
    $csrfToken = $this->createMock(CsrfTokenGenerator::class);
    $csrfToken->expects($this->once())->method('get')->with('/some/page')->willReturn('the-token');
    $requestStack = new RequestStack();
    $requestStack->push(Request::create('https://example.com/some/page?page=2'));

    $build = (new CsrfTokenLazyBuilder($csrfToken, $requestStack))->renderToken();

    $this->assertSame('the-token', $build['#markup']);
    $this->assertSame(['session', 'url.path'], $build['#cache']['contexts']);
  }

  public function testRenderTokenIsTrusted(): void {
    $this->assertContains('renderToken', CsrfTokenLazyBuilder::trustedCallbacks());
  }

  public function testMetaTagHoldsThePlaceholderNotAToken(): void {
    [$element, $key] = CsrfTokenLazyBuilder::metaTag();

    $this->assertSame('wire-csrf-token', $key);
    $this->assertSame('w-csrf-token', $element['#attributes']['name']);
    $this->assertSame(CsrfTokenLazyBuilder::placeholder(), $element['#attributes']['content']);
    $this->assertSame(
      ['wire.csrf_token_lazy_builder:renderToken', []],
      $element['#attached']['placeholders'][CsrfTokenLazyBuilder::placeholder()]['#lazy_builder'],
    );
  }

  public function testPlaceholderDependsOnTheHashSalt(): void {
    $placeholder = CsrfTokenLazyBuilder::placeholder();
    $this->assertStringNotContainsString('site-one', $placeholder);
    $this->assertSame($placeholder, CsrfTokenLazyBuilder::placeholder());

    new Settings(['hash_salt' => 'site-two']);
    $this->assertNotSame($placeholder, CsrfTokenLazyBuilder::placeholder());
  }

  public function testLazyBuilderServiceIsRegistered(): void {
    $services = Yaml::parseFile(\dirname(__DIR__, 3) . '/wire.services.yml')['services'];

    $this->assertSame(CsrfTokenLazyBuilder::class, $services['wire.csrf_token_lazy_builder']['class']);
  }

  public function testAuthenticatedPageGetsTheMetaTag(): void {
    $this->assertSame([CsrfTokenLazyBuilder::metaTag()], $this->pageAttachments(FALSE)['html_head']);
  }

  public function testAnonymousPageGetsNoMetaTag(): void {
    $this->assertArrayNotHasKey('html_head', $this->pageAttachments(TRUE));
  }

  private function pageAttachments(bool $anonymous): array {
    require_once \dirname(__DIR__, 3) . '/wire.module';
    $account = $this->createMock(AccountInterface::class);
    $account->method('isAnonymous')->willReturn($anonymous);
    $container = new ContainerBuilder();
    $container->set('current_user', $account);
    \Drupal::setContainer($container);

    $page = ['#attached' => []];
    wire_page_attachments($page);

    return $page['#attached'];
  }

}
