<?php

declare(strict_types=1);

namespace Drupal\voting\Form;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\voting\Entity\VotingQuestion;
use Drupal\voting\Exception\DuplicateVoteException;
use Drupal\voting\Exception\InvalidVoteException;
use Drupal\voting\Exception\VotingDisabledException;
use Drupal\voting\Service\VoteService;
use Symfony\Component\DependencyInjection\ContainerInterface;

/** Monta e processa o formulário de voto de uma pergunta. */
final class VotingBallotForm extends FormBase {
  public function __construct(private readonly EntityTypeManagerInterface $entityManager, private readonly VoteService $voteService, private readonly ConfigFactoryInterface $votingConfigFactory, private readonly AccountInterface $currentUser) {}

  public static function create(ContainerInterface $container): self {
    return new self($container->get('entity_type.manager'), $container->get('voting.vote'), $container->get('config.factory'), $container->get('current_user'));
  }

  public function getFormId(): string {
    return 'voting_ballot_form';
  }

  public function buildForm(array $form, FormStateInterface $form_state, ?VotingQuestion $voting_question = NULL): array {
    if ($voting_question === NULL || !(bool) $voting_question->get('status')->value) {
      throw new \Symfony\Component\HttpKernel\Exception\NotFoundHttpException();
    }
    $form['question_id'] = ['#type' => 'hidden', '#value' => $voting_question->id()];
    if ($voting_question->get('description')->value) {
      $form['description'] = ['#markup' => '<p>' . $this->t('@description', ['@description' => $voting_question->get('description')->value]) . '</p>'];
    }
    if (!$this->votingConfigFactory->get('voting.settings')->get('enabled')) {
      $form['unavailable'] = ['#markup' => '<p>' . $this->t('Voting is temporarily unavailable.') . '</p>'];
      return $form;
    }
    $options = $this->activeOptions($voting_question);
    $form['option_id'] = ['#type' => 'radios', '#title' => $this->t('Choose one option'), '#options' => array_map(static fn ($option) => $option->label(), $options), '#required' => TRUE];
    $details = [];
    foreach ($options as $option) {
      $detail = ['#markup' => '<strong>' . $this->t('@label', ['@label' => $option->label()]) . '</strong>'];
      if ($option->get('description')->value) {
        $detail['#markup'] .= '<br>' . $this->t('@description', ['@description' => $option->get('description')->value]);
      }
      if (!$option->get('image')->isEmpty() && ($file = $option->get('image')->entity)) {
        $detail['image'] = ['#theme' => 'image', '#uri' => $file->getFileUri(), '#alt' => $option->label(), '#attributes' => ['style' => 'max-width: 180px; height: auto;']];
      }
      $details[] = $detail;
    }
    $form['option_details'] = ['#theme' => 'item_list', '#title' => $this->t('Option details'), '#items' => $details];
    if (!$this->currentUser->hasPermission('cast vote') || $this->currentUser->isAnonymous()) {
      $form['authentication'] = ['#markup' => '<p>' . $this->t('Sign in with an account permitted to cast votes.') . '</p>'];
      return $form;
    }
    $form['actions']['submit'] = ['#type' => 'submit', '#value' => $this->t('Vote')];
    return $form;
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $question = $this->entityManager->getStorage('voting_question')->load((int) $form_state->getValue('question_id'));
    if (!$question instanceof VotingQuestion) {
      $this->messenger()->addError($this->t('The voting question is no longer available.'));
      return;
    }
    try {
      $this->voteService->castVote($question, (int) $form_state->getValue('option_id'));
      $this->messenger()->addStatus($this->t('Your vote has been recorded.'));
      $form_state->setRedirect((bool) $question->get('show_results')->value && $this->currentUser->hasPermission('view voting results') ? 'voting.front.results' : 'voting.front.question', ['voting_question' => $question->id()]);
    }
    catch (DuplicateVoteException|InvalidVoteException|VotingDisabledException $exception) {
      $this->messenger()->addError($this->t('@message', ['@message' => $exception->getMessage()]));
    }
  }

  /** Carrega apenas as opções ativas que podem receber voto. */
  private function activeOptions(VotingQuestion $question): array {
    $ids = $this->entityManager->getStorage('voting_option')->getQuery()->accessCheck(FALSE)->condition('question_id', $question->id())->condition('status', 1)->sort('weight')->sort('id')->execute();
    return $this->entityManager->getStorage('voting_option')->loadMultiple($ids);
  }
}
