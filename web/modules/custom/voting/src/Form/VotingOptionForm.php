<?php

declare(strict_types=1);

namespace Drupal\voting\Form;

use Drupal\Core\Entity\ContentEntityForm;
use Drupal\Core\Form\FormStateInterface;

/** Preseleciona a pergunta ao criar uma opção a partir do detalhe dela. */
final class VotingOptionForm extends ContentEntityForm {

  public function form(array $form, FormStateInterface $form_state): array {
    if ($this->entity->isNew() && $this->entity->get('question_id')->isEmpty()) {
      $question_id = $this->getRequest()->query->getInt('question_id');
      if ($question_id > 0 && $question = $this->entityTypeManager->getStorage('voting_question')->load($question_id)) {
        $this->entity->set('question_id', $question->id());
      }
    }
    return parent::form($form, $form_state);
  }

}
