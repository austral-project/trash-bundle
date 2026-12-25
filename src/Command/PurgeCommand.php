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

namespace Austral\TrashBundle\Command;

use Austral\TrashBundle\Purge\TrashPurger;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Austral Purge Command: austral:trash:purge.
 *
 * Deletes permanently the objects put in the trash more than "austral_trash.purge.after_days" days ago. To run every
 * day (cron or Symfony Scheduler):
 *
 *   php bin/console austral:trash:purge
 *   php bin/console austral:trash:purge --days=7 --dry-run
 *
 * An object that cannot be deleted stays in the trash and is listed, the others are deleted; the command then fails
 * (exit code 1).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class PurgeCommand extends Command
{
  /**
   * PurgeCommand constructor
   *
   * @param TrashPurger $purger
   * @param int         $afterDays 0: no purge without --days
   */
  public function __construct(
    private readonly TrashPurger $purger,
    private readonly int $afterDays,
  ) {
    parent::__construct();
  }

  /**
   * {@inheritDoc}
   */
  protected function configure(): void
  {
    $this
      ->setDescription('Deletes permanently the objects put in the trash more than X days ago')
      ->addOption('days', null, InputOption::VALUE_REQUIRED, 'Days since the deletion (default: austral_trash.purge.after_days)')
      ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Counts the objects to delete, deletes nothing');
  }

  /**
   * {@inheritDoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int
  {
    $io = new SymfonyStyle($input, $output);

    $option = $input->getOption('days');
    if (null !== $option && (!\is_string($option) || 1 !== preg_match('/^[1-9]\d{0,5}$/D', $option)))
    {
      $io->error('--days must be a number of days, from 1 to 999999.');

      return Command::INVALID;
    }
    $days = null === $option ? $this->afterDays : (int) $option;
    if (0 === $days)
    {
      $io->note('The purge is disabled (austral_trash.purge.after_days: 0).');

      return Command::SUCCESS;
    }

    if ($input->getOption('dry-run'))
    {
      $io->success(\sprintf('%d object(s) in the trash for more than %d day(s) would be deleted.', $this->purger->count($days), $days));

      return Command::SUCCESS;
    }
    $result = $this->purger->purge($days);
    $io->success(\sprintf('%d object(s) in the trash for more than %d day(s) deleted.', $result->purged, $days));
    if ([] === $result->failures)
    {
      return Command::SUCCESS;
    }
    $io->error(\sprintf('%d object(s) stay in the trash:', \count($result->failures)));
    $io->listing(array_values($result->failures));

    return Command::FAILURE;
  }
}
