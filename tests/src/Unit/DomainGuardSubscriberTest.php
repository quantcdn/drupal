<?php

namespace Drupal\Tests\quant\Unit;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\quant\Event\QuantEvent;
use Drupal\quant\Event\QuantRedirectEvent;
use Drupal\quant\EventSubscriber\DomainGuardSubscriber;
use Drupal\quant_api\EventSubscriber\QuantApi;
use Drupal\Tests\UnitTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Ensures content is not published from a host with no domain record.
 *
 * @coversDefaultClass \Drupal\quant\EventSubscriber\DomainGuardSubscriber
 *
 * @group quant
 */
class DomainGuardSubscriberTest extends UnitTestCase {

  /**
   * Builds a container and returns the subscriber under test.
   *
   * @param bool $domainEnabled
   *   Whether the Domain module is installed.
   * @param array $domains
   *   Domain records that exist, keyed by id.
   * @param string|null $matchedHost
   *   The host that resolves to a domain, or NULL for none.
   * @param string $requestHost
   *   The host the request arrived on.
   *
   * @return \Drupal\quant\EventSubscriber\DomainGuardSubscriber
   *   The subscriber.
   */
  protected function subscriber(bool $domainEnabled, array $domains = [], ?string $matchedHost = NULL, string $requestHost = 'clientb.example') : DomainGuardSubscriber {
    $moduleHandler = $this->createMock(ModuleHandlerInterface::class);
    $moduleHandler->method('moduleExists')->willReturnCallback(
      fn($name) => $name === 'domain' ? $domainEnabled : FALSE
    );

    // loadByHostname() belongs to the Domain module's storage handler, which
    // is not present here, so the double uses an interface that declares it.
    $storage = $this->createMock(DomainStorageDoubleInterface::class);

    $storage->method('loadMultiple')->willReturn($domains);
    $storage->method('loadByHostname')->willReturnCallback(
      fn($host) => $host === $matchedHost ? (object) ['id' => 'matched'] : NULL
    );

    $entityTypeManager = $this->createMock(EntityTypeManagerInterface::class);
    $entityTypeManager->method('getStorage')->willReturn($storage);

    $config = $this->createMock(ImmutableConfig::class);
    $config->method('get')->willReturn('project-default');
    $configFactory = $this->createMock(ConfigFactoryInterface::class);
    $configFactory->method('get')->willReturn($config);

    $loggerFactory = $this->createMock(LoggerChannelFactoryInterface::class);
    $loggerFactory->method('get')->willReturn($this->createMock(LoggerChannelInterface::class));

    $container = new ContainerBuilder();
    $container->set('module_handler', $moduleHandler);
    $container->set('entity_type.manager', $entityTypeManager);
    $container->set('config.factory', $configFactory);
    $container->set('logger.factory', $loggerFactory);
    $container->set('string_translation', $this->getStringTranslationStub());
    \Drupal::setContainer($container);

    $stack = new RequestStack();
    $stack->push(Request::create('http://' . $requestHost . '/node/1'));

    return new DomainGuardSubscriber($stack);
  }

  /**
   * Builds an output event for a page.
   *
   * @return \Drupal\quant\Event\QuantEvent
   *   The event.
   */
  protected function event() : QuantEvent {
    return new QuantEvent('<html></html>', '/node/1', [], NULL);
  }

  /**
   * Redirects are guarded as well as content.
   *
   * A redirect is written to the same project by the same route, so guarding
   * only content would still let a misdirected run rewrite another client's
   * redirect map.
   *
   * @covers ::getSubscribedEvents
   * @covers ::onOutput
   */
  public function testRedirectsAreGuarded() {
    $events = DomainGuardSubscriber::getSubscribedEvents();
    $this->assertArrayHasKey(QuantRedirectEvent::UPDATE, $events);

    $event = new QuantRedirectEvent('/old', '/new', 301);
    $this->subscriber(TRUE, ['clienta' => 'x', 'clientb' => 'y'], 'clienta.example', 'unregistered.example')
      ->onOutput($event);

    $this->assertTrue($event->isPropagationStopped());
  }

  /**
   * A redirect on a recognised host is left alone.
   *
   * @covers ::onOutput
   */
  public function testRedirectPassesOnKnownHost() {
    $event = new QuantRedirectEvent('/old', '/new', 301);
    $this->subscriber(TRUE, ['clienta' => 'x', 'clientb' => 'y'], 'clientb.example', 'clientb.example')
      ->onOutput($event);

    $this->assertFalse($event->isPropagationStopped());
  }

  /**
   * Unpublishing is guarded, on the same terms as publishing.
   *
   * This is the irreversible one: a delete on an unrecognised host withdraws
   * the matching URL from whichever project the fallback landed on, taking a
   * live page down on another client's site.
   *
   * @covers ::getSubscribedEvents
   * @covers ::onOutput
   */
  public function testUnpublishIsGuarded() {
    $events = DomainGuardSubscriber::getSubscribedEvents();
    $this->assertArrayHasKey(QuantEvent::UNPUBLISH, $events);

    $event = new QuantEvent('', '/node/1', [], NULL);
    $this->subscriber(TRUE, ['clienta' => 'x', 'clientb' => 'y'], 'clienta.example', 'unregistered.example')
      ->onOutput($event);

    $this->assertTrue($event->isPropagationStopped());
  }

  /**
   * An unpublish on a recognised host proceeds.
   *
   * @covers ::onOutput
   */
  public function testUnpublishPassesOnKnownHost() {
    $event = new QuantEvent('', '/node/1', [], NULL);
    $this->subscriber(TRUE, ['clienta' => 'x', 'clientb' => 'y'], 'clientb.example', 'clientb.example')
      ->onOutput($event);

    $this->assertFalse($event->isPropagationStopped());
  }

  /**
   * The guard covers every event the API publisher listens to.
   *
   * Each of these was unguarded until a test exercised that verb. A fourth
   * would go unguarded too, and nothing would fail loudly, so this asserts
   * the two sets stay in step.
   *
   * @covers ::getSubscribedEvents
   */
  public function testGuardCoversEveryPublishingEvent() {
    $guarded = array_keys(DomainGuardSubscriber::getSubscribedEvents());
    $published = array_keys(QuantApi::getSubscribedEvents());

    $this->assertEmpty(
      array_diff($published, $guarded),
      'Every event QuantApi publishes on must also be guarded.'
    );
  }

  /**
   * The guard runs ahead of the search and publish subscribers.
   *
   * Stopping propagation only prevents the push if this runs first.
   *
   * @covers ::getSubscribedEvents
   */
  public function testGuardRunsBeforePublishing() {
    $events = DomainGuardSubscriber::getSubscribedEvents();

    $this->assertGreaterThan(1, $events[QuantEvent::OUTPUT][1]);
  }

  /**
   * A site without the Domain module publishes as normal.
   *
   * @covers ::onOutput
   */
  public function testPublishesWithoutDomainModule() {
    $event = $this->event();
    $this->subscriber(FALSE)->onOutput($event);

    $this->assertFalse($event->isPropagationStopped());
  }

  /**
   * A site with the module but no domains configured publishes as normal.
   *
   * @covers ::onOutput
   */
  public function testPublishesWhenNoDomainsConfigured() {
    $event = $this->event();
    $this->subscriber(TRUE, [])->onOutput($event);

    $this->assertFalse($event->isPropagationStopped());
  }

  /**
   * A single-domain site publishes even when the host does not resolve.
   *
   * There is only one project to reach, so the fallback cannot misdirect
   * anything. Plenty of such sites run cron and seeds without a --uri, and
   * blocking those would stop publishing for no safety gain.
   *
   * @covers ::hostIsUnknown
   */
  public function testPublishesOnSingleDomainSiteWithUnknownHost() {
    $event = $this->event();
    $this->subscriber(TRUE, ['clienta' => 'x'], 'clienta.example', 'unregistered.example')
      ->onOutput($event);

    $this->assertFalse($event->isPropagationStopped());
  }

  /**
   * A host that resolves to a domain publishes as normal.
   *
   * @covers ::onOutput
   */
  public function testPublishesWhenHostResolves() {
    $event = $this->event();
    $this->subscriber(TRUE, ['clienta' => 'x', 'clientb' => 'y'], 'clientb.example', 'clientb.example')
      ->onOutput($event);

    $this->assertFalse($event->isPropagationStopped());
  }

  /**
   * A host with no domain record stops the push.
   *
   * This is the case where the Domain module silently falls back to the
   * default domain and the content would reach another client's project.
   *
   * @covers ::onOutput
   * @covers ::hostIsUnknown
   */
  public function testStopsWhenHostHasNoDomain() {
    $event = $this->event();
    $this->subscriber(TRUE, ['clienta' => 'x', 'clientb' => 'y'], 'clienta.example', 'unregistered.example')
      ->onOutput($event);

    $this->assertTrue($event->isPropagationStopped());
  }

  /**
   * The port is part of the host, so a port mismatch also stops the push.
   *
   * @covers ::hostIsUnknown
   */
  public function testPortMismatchStopsPush() {
    $event = $this->event();
    $this->subscriber(TRUE, ['clienta' => 'x', 'clientb' => 'y'], 'clientb.example:8080', 'clientb.example')
      ->onOutput($event);

    $this->assertTrue($event->isPropagationStopped());
  }

}

/**
 * The Domain module's storage handler, as far as the guard uses it.
 */
interface DomainStorageDoubleInterface extends EntityStorageInterface {

  /**
   * Loads the domain record that serves a host name.
   */
  public function loadByHostname($hostname);

}
