<?php

/*
 * This file is part of the Austral Trash Bundle package.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Austral\TrashBundle\Tests\Fixtures;

use Austral\Contracts\Entity\EntityInterface;
use Austral\ElasticSearchBundle\Services\ElasticSearch;
use Austral\TrashBundle\Entity\Interfaces\TrashItemInterface;

/**
 * The search index of the tests: what is sent to it is kept, nothing is connected.
 */
final class RecordingElasticSearch extends ElasticSearch
{
  /**
   * @var list<string> "index id" or "delete id"
   */
  public array $calls = [];

  public function __construct()
  {
  }

  public function createOrUpdateObject(EntityInterface $object): ElasticSearch
  {
    return $this->call('index', $object);
  }

  public function deleteObject(EntityInterface $object): ElasticSearch
  {
    return $this->call('delete', $object);
  }

  /**
   * The real service ignores the entities without a mapping, as the items of the trash.
   *
   * @param EntityInterface<object> $object
   */
  private function call(string $action, EntityInterface $object): self
  {
    if (!$object instanceof TrashItemInterface)
    {
      $this->calls[] = "{$action} {$object->getId()}";
    }

    return $this;
  }
}
