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

namespace Austral\TrashBundle\Tests\Command;

use Austral\TrashBundle\Command\PurgeCommand;
use Austral\TrashBundle\Tests\Fixtures\Catalog\Article;
use Austral\TrashBundle\Tests\Fixtures\CoreKernel;
use Austral\TrashBundle\Tests\TrashTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class PurgeCommandTest extends TrashTestCase
{
  protected function setUp(): void
  {
    parent::setUp();
    foreach (['old' => '2026-10-01', 'recent' => '2026-11-25'] as $id => $date)
    {
      $this->now($date);
      $this->save($article = new Article($id));
      $this->trash->trash($article);
    }
    $this->now('2026-12-01');
  }

  public function testThePurgeOfTheConfiguration(): void
  {
    $tester = new CommandTester(new Application($this->kernel)->find('austral:trash:purge'));

    self::assertSame(Command::SUCCESS, $tester->execute([]));
    self::assertStringContainsString('1 object(s) in the trash for more than 30 day(s) deleted.', $this->display($tester));
    self::assertSame(['Recent'], array_keys($this->items()));
  }

  public function testTheDaysOfTheConfiguration(): void
  {
    $this->tearDown();
    $this->start(new CoreKernel(['purge' => ['after_days' => 90]]));

    $tester = new CommandTester(new Application($this->kernel)->find('austral:trash:purge'));
    $tester->execute([]);

    self::assertStringContainsString('90 day(s)', $this->display($tester));
  }

  public function testTheDryRunDeletesNothing(): void
  {
    $tester = $this->command(30);

    self::assertSame(Command::SUCCESS, $tester->execute(['--dry-run' => true]));
    self::assertStringContainsString('1 object(s) in the trash for more than 30 day(s) would be deleted.', $this->display($tester));
    self::assertCount(2, $this->items());
  }

  public function testTheOptionReplacesTheConfiguration(): void
  {
    $tester = $this->command(0);

    self::assertSame(Command::SUCCESS, $tester->execute(['--days' => '3']));
    self::assertStringContainsString('2 object(s) in the trash for more than 3 day(s) deleted.', $this->display($tester));
    self::assertSame([], $this->items());
  }

  public function testZeroDayIsNever(): void
  {
    $this->now('2036-12-01');
    $tester = $this->command(0);

    self::assertSame(Command::SUCCESS, $tester->execute([]));
    self::assertStringContainsString('The purge is disabled', $this->display($tester));
    self::assertCount(2, $this->items());
  }

  public function testTheInvalidDays(): void
  {
    $tester = $this->command(30);
    foreach (['0', '-1', 'ten', '1.5', ''] as $days)
    {
      self::assertSame(Command::INVALID, $tester->execute(['--days' => $days]), "--days={$days}");
    }
    self::assertCount(2, $this->items());
  }

  public function testTheObjectsThatStay(): void
  {
    $this->doctrine->getConnection()->executeStatement("CREATE TRIGGER refuse BEFORE DELETE ON article BEGIN SELECT RAISE(ABORT, 'used elsewhere'); END");
    $tester = $this->command(30);

    self::assertSame(Command::FAILURE, $tester->execute([]));
    self::assertStringContainsString('1 object(s) stay in the trash', $this->display($tester));
    self::assertStringContainsString('Old', $this->display($tester));
    self::assertCount(2, $this->items());
  }

  private function command(int $afterDays): CommandTester
  {
    return new CommandTester(new PurgeCommand($this->purger(), $afterDays));
  }

  private function display(CommandTester $tester): string
  {
    return (string) preg_replace('/\s+/', ' ', $tester->getDisplay());
  }
}
