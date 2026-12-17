<?php

namespace Drupal\Tests\islandora\Kernel;

use Drupal\flysystem\Exception\AdapterConfigurationException;
use Drupal\islandora\Flysystem\Adapter\FedoraAdapter;
use Islandora\Chullo\IFedoraApi;
use PHPUnit\Framework\Attributes\Group;
use Drupal\Core\Site\Settings;
use Drupal\islandora\PathProcessor\FedoraPathProcessor;
use Symfony\Component\HttpFoundation\Request;

/**
 * Verifies discovery and construction through Flysystem 3's plugin manager.
 */
#[Group('islandora')]
class FedoraPluginTest extends IslandoraKernelTestBase {

  /**
   * {@inheritdoc}
   */
  public function setUp(): void {
    if (!interface_exists(IFedoraApi::class)) {
      $this->markTestSkipped('Install the optional islandora Composer dependencies.');
    }
    parent::setUp();
  }

  /**
   * Builds a Fedora adapter without making a network request.
   */
  public function testPluginDiscovery(): void {
    $driver = $this->container->get('plugin.manager.flysystem.adapter_driver')->createInstance('fedora');
    $this->assertInstanceOf(FedoraAdapter::class, $driver->buildAdapter(['root' => 'http://fedora:8080/fcrepo/rest/']));
  }

  /**
   * An invalid root produces a configuration error.
   */
  public function testInvalidRoot(): void {
    $driver = $this->container->get('plugin.manager.flysystem.adapter_driver')->createInstance('fedora');
    $this->expectException(AdapterConfigurationException::class);
    $driver->buildAdapter([]);
  }

  /**
   * Fedora URLs retain their path form and route through Drupal downloads.
   */
  public function testLegacyDownloadUrls(): void {
    new Settings(['flysystem' => ['fcrepo' => ['driver' => 'fedora', 'config' => ['root' => 'http://fedora/rest/']]]]);
    $this->container->get('router.builder')->rebuild();
    $uri = 'fcrepo://nested/file.txt';
    islandora_file_url_alter($uri);
    $this->assertStringEndsWith('/_flysystem/fcrepo/nested/file.txt', $uri);
    $request = Request::create($uri);
    $processor = new FedoraPathProcessor();
    $this->assertSame('/_flysystem/fcrepo', $processor->processInbound('/_flysystem/fcrepo/nested/file.txt', $request));
    $this->assertSame('nested/file.txt', $request->query->get('file'));
    $this->assertSame('/_flysystem/unrelated/file.txt', $processor->processInbound('/_flysystem/unrelated/file.txt', $request));
  }

}
