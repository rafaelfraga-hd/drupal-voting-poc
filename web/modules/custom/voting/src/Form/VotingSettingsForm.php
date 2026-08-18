<?php

declare(strict_types=1);

namespace Drupal\voting\Form;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\voting\Service\AuditLedgerService;
use Symfony\Component\DependencyInjection\ContainerInterface;

/** Formulário da configuração geral que habilita ou bloqueia votos. */
final class VotingSettingsForm extends ConfigFormBase {
  public function __construct(ConfigFactoryInterface $config_factory, private readonly AuditLedgerService $auditLedger) { parent::__construct($config_factory); }
  public static function create(ContainerInterface $container): self { return new self($container->get('config.factory'), $container->get('voting.audit_ledger')); }
  public function getFormId(): string { return 'voting_settings_form'; }
  protected function getEditableConfigNames(): array { return ['voting.settings']; }
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['enabled'] = ['#type' => 'checkbox', '#title' => $this->t('Enable voting'), '#description' => $this->t('When disabled, vote submission returns HTTP 503 while reads and administration remain available.'), '#default_value' => $this->config('voting.settings')->get('enabled')];
    return parent::buildForm($form, $form_state);
  }
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $previous = (bool) $this->config('voting.settings')->get('enabled');
    $enabled = (bool) $form_state->getValue('enabled');
    $this->configFactory->getEditable('voting.settings')->set('enabled', $enabled)->save();
    if ($previous !== $enabled) {
      $this->auditLedger->append($enabled ? 'voting.globally_enabled' : 'voting.globally_disabled', 'voting.settings', 0, 'settings-' . $this->time()->getRequestTime(), ['enabled' => $enabled]);
    }
    parent::submitForm($form, $form_state);
  }
}
