<?php

declare(strict_types=1);

namespace Drupal\voting\Service;

/** Assina e valida os registros imutáveis do histórico de auditoria. */
final class AuditIntegrityService {
  public function __construct(private readonly ?string $testKey = NULL) {}

  /** Produz a assinatura HMAC-SHA256 hexadecimal de um envelope. */
  public function sign(array $envelope): string {
    return hash_hmac('sha256', $this->canonicalJson($envelope), $this->key());
  }

  /** Confere uma assinatura sem expor a chave usada na comparação. */
  public function verify(array $envelope, string $signature): bool {
    return preg_match('/^[a-f0-9]{64}$/D', $signature) === 1
      && hash_equals($signature, $this->sign($envelope));
  }

  /** Serializa dados associativos sempre na mesma ordem. */
  public function canonicalJson(array $value): string {
    return json_encode($this->canonicalize($value), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
  }

  /** Ordena chaves associativas de modo recursivo, sem reordenar listas. */
  private function canonicalize(mixed $value): mixed {
    if (!is_array($value)) {
      return $value;
    }
    if (array_is_list($value)) {
      return array_map($this->canonicalize(...), $value);
    }
    ksort($value, SORT_STRING);
    foreach ($value as $key => $item) {
      $value[$key] = $this->canonicalize($item);
    }
    return $value;
  }

  /** Obtém a chave somente do ambiente de execução. */
  private function key(): string {
    $key = $this->testKey ?? getenv('VOTING_AUDIT_HMAC_KEY');
    if (!is_string($key) || trim($key) === '') {
      throw new \RuntimeException('VOTING_AUDIT_HMAC_KEY não está configurada.');
    }
    return $key;
  }
}
