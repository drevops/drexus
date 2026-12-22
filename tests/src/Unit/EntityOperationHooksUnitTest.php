<?php

declare(strict_types=1);

namespace Drupal\Tests\drexus\Unit;

use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Cache\Context\CacheContextsManager;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\drexus\Hook\EntityOperationHooks;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the operation that links a bundle to its diagram.
 */
#[CoversClass(EntityOperationHooks::class)]
#[Group('drexus')]
class EntityOperationHooksUnitTest extends UnitTestCase {

  /**
   * Tests which entities get the operation.
   *
   * @param string|null $bundle_of
   *   The entity type that the entity is a bundle of.
   * @param bool $permitted
   *   Whether the user has the permission.
   * @param bool $linked
   *   Whether the operation is expected.
   */
  #[DataProvider('dataProviderEntityOperation')]
  public function testEntityOperation(?string $bundle_of, bool $permitted, bool $linked): void {
    $cache_contexts_manager = $this->createMock(CacheContextsManager::class);
    $cache_contexts_manager->method('assertValidTokens')->willReturn(TRUE);
    $container = new ContainerBuilder();
    $container->set('cache_contexts_manager', $cache_contexts_manager);
    \Drupal::setContainer($container);

    $account = $this->createMock(AccountInterface::class);
    $account->method('hasPermission')->willReturnCallback(fn(string $permission): bool => $permitted && $permission === 'view nexus content model');

    $entity_type = $this->createMock(EntityTypeInterface::class);
    $entity_type->method('getBundleOf')->willReturn($bundle_of);
    $entity = $this->createMock(EntityInterface::class);
    $entity->method('getEntityType')->willReturn($entity_type);
    $entity->method('id')->willReturn('example');
    $entity->method('label')->willReturn('Example');

    $hooks = new EntityOperationHooks($account);
    $hooks->setStringTranslation($this->getStringTranslationStub());

    $cacheability = new CacheableMetadata();
    $operations = $hooks->entityOperation($entity, $cacheability);

    // Some list builders call the hook without the cacheability.
    $this->assertSame(array_keys($operations), array_keys($hooks->entityOperation($entity)));
    $this->assertSame($linked ? ['drexus-diagram'] : [], array_keys($operations));
    $this->assertSame($linked || !$permitted ? ['user.permissions'] : [], $cacheability->getCacheContexts());

    if ($linked) {
      $url = $operations['drexus-diagram']['url'];
      $this->assertSame('drexus.bundle_diagram', $url->getRouteName());
      $this->assertSame(['entity_type' => $bundle_of, 'bundle' => 'example'], $url->getRouteParameters());
      $this->assertSame('Content model of Example', (string) $url->getOption('attributes')['aria-label']);
    }
  }

  /**
   * Provides data for testing the operation.
   */
  public static function dataProviderEntityOperation(): array {
    return [
      'content type' => ['node', TRUE, TRUE],
      'vocabulary' => ['taxonomy_term', TRUE, TRUE],
      'media type' => ['media', TRUE, TRUE],
      'paragraph type' => ['paragraph', TRUE, TRUE],
      'block type' => ['block_content', TRUE, TRUE],
      'content type without the permission' => ['node', FALSE, FALSE],
      'comment type' => ['comment', TRUE, FALSE],
      'not a bundle' => [NULL, TRUE, FALSE],
    ];
  }

}
