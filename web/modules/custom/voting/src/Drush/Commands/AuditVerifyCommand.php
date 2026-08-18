<?php

declare(strict_types=1);

namespace Drupal\voting\Drush\Commands;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\voting\Entity\AuditLedger;
use Drupal\voting\Service\AuditLedgerService;
use Drush\Attributes as CLI;
use Drush\Commands\AutowireTrait;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/** Confere a integridade dos registros de auditoria. */
#[AsCommand(name: 'voting:audit:verify', description: 'Verifica as assinaturas HMAC do ledger de auditoria.')]
final class AuditVerifyCommand extends Command {
  use AutowireTrait;

  public function __construct(private readonly EntityTypeManagerInterface $entityTypeManager, private readonly AuditLedgerService $auditLedger) {
    parent::__construct();
  }

  protected function configure(): void {
    $this->addOption('event-id', NULL, InputOption::VALUE_REQUIRED, 'Verifica somente o event_id informado.');
  }

  protected function execute(InputInterface $input, OutputInterface $output): int {
    $query = $this->entityTypeManager->getStorage('voting_audit_ledger')->getQuery()->accessCheck(FALSE);
    if ($eventId = $input->getOption('event-id')) {
      $query->condition('event_id', $eventId);
    }
    $ids = $query->sort('id')->execute();
    $valid = 0;
    $invalid = [];
    foreach ($this->entityTypeManager->getStorage('voting_audit_ledger')->loadMultiple($ids) as $ledger) {
      assert($ledger instanceof AuditLedger);
      if ($this->auditLedger->verify($ledger)) {
        $valid++;
      }
      else {
        $invalid[] = (string) $ledger->get('event_id')->value;
      }
    }
    $output->writeln(sprintf('Registros válidos: %d', $valid));
    $output->writeln(sprintf('Registros inválidos: %d', count($invalid)));
    if ($invalid !== []) {
      $output->writeln('Event IDs inválidos: ' . implode(', ', $invalid));
      return Command::FAILURE;
    }
    return Command::SUCCESS;
  }
}
