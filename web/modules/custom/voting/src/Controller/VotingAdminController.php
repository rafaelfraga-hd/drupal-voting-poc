<?php

declare(strict_types=1);

namespace Drupal\voting\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Link;

/** Exibe os atalhos administrativos do sistema de votação. */
final class VotingAdminController extends ControllerBase {

  public function overview(): array {
    return [
      '#theme' => 'item_list',
      '#title' => $this->t('Voting administration'),
      '#items' => [
        Link::createFromRoute($this->t('Manage questions'), 'voting.questions_collection')->toRenderable(),
        Link::createFromRoute($this->t('Manage options'), 'voting.options_collection')->toRenderable(),
        Link::createFromRoute($this->t('Voting settings'), 'voting.settings')->toRenderable(),
      ],
      '#cache' => ['contexts' => ['user.permissions']],
    ];
  }

}
