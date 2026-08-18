# Sistema de votação para Drupal

Módulo Drupal 11 para cadastrar perguntas e opções de resposta, receber um
voto por usuário em cada pergunta e disponibilizar resultados no CMS e por API
REST. O sistema usa entidades de conteúdo próprias; não utiliza `node`.

## Requisitos e inicialização

O ambiente do projeto utiliza Lando, PHP 8.3, MySQL, Composer e Drush.

```bash
lando start
lando composer install
lando drush cr
lando info
```

O endereço principal é informado por `lando info`. No ambiente padrão, é
`https://drupal-voting-poc.lndo.site`.

Se o projeto já tiver sido instalado, basta iniciar o ambiente:

```bash
lando start
```

## Administração e interface do CMS

| Função | Caminho |
|---|---|
| Perguntas | `/admin/content/voting/questions` |
| Nova pergunta | `/admin/content/voting/questions/add` |
| Opções de resposta | `/admin/content/voting/options` |
| Nova opção | `/admin/content/voting/options/add` |
| Configuração geral | `/admin/config/voting/settings` |
| Perguntas disponíveis para votar | `/voting` |

Para cadastrar uma votação:

1. Crie uma pergunta em **Perguntas**. Defina título, descrição, status e se
   os resultados podem ser exibidos.
2. Crie as opções em **Opções de resposta** e associe cada uma à pergunta.
   Cada opção aceita título, descrição curta, imagem, status e ordem.
3. Conceda aos usuários as permissões `access voting`, `cast vote` e, quando
   necessário, `view voting results`.
4. O usuário acessa `/voting`, escolhe a pergunta e envia o formulário.

A opção **Enable voting** em `/admin/config/voting/settings` é o bloqueio
global de votação. Quando desativada, o formulário não permite votar e a API
de votação responde `503`.

## Arquitetura

```text
CMS ou cliente da API
          |
          v
VotingBallotForm / VotingApiController
          |
          v
VoteService::castVote()
          |
          +--- transação no MySQL ---+
          |                          |
          v                          v
  voting_vote               voting_outbox_event
          |                          |
          +-------- commit ----------+
                                     |
                                     v
                  OutboxProcessor (cron)
                                     |
                                     v
                   LocalEventPublisher
                                     |
                                     v
                   AuditEventConsumer
                                     |
                                     v
     AuditLedgerService + AuditIntegrityService
                                      |
                                      v
                 voting_audit_ledger (payload + assinatura HMAC)
```

### Entidades e persistência

| Entidade | Tabela | Uso |
|---|---|---|
| `VotingQuestion` | `voting_question` | Pergunta, status e visibilidade dos resultados. |
| `VotingOption` | `voting_option` | Opção vinculada à pergunta. |
| `Vote` | `voting_vote` | Registro do voto aceito. |
| `OutboxEvent` | `voting_outbox_event` | Evento pendente de processamento assíncrono. |
| `AuditLedger` | `voting_audit_ledger` | Histórico append-only dos eventos consumidos e assinatura HMAC. |

Ao votar, `VoteService::castVote()` valida a configuração global, usuário,
pergunta e opção. Em uma única transação, grava o voto e um evento
`vote.cast` na Outbox. Se qualquer uma das duas gravações falhar, a transação
é revertida.

O cron do Drupal chama `OutboxProcessor::processBatch()`. O processador faz o
claim atômico do evento, publica o payload localmente e o consumer grava o
Ledger. Falhas são reagendadas com backoff de 30 segundos, 2 minutos, 10
minutos e 10 minutos. Depois da quinta falha, o evento é marcado como `failed`.

### Fluxo de auditoria assinada

1. `VoteService::castVote()` confirma o voto e o evento `vote.cast` na mesma
   transação; nenhuma assinatura é calculada nessa etapa.
2. No cron, `OutboxProcessor::processBatch()` faz o claim do evento e chama
   `LocalEventPublisher::publish()`.
3. `AuditEventConsumer::consume()` encaminha o evento para
   `AuditLedgerService::appendFromEvent()`.
4. Antes de salvar, `AuditLedgerService` acrescenta `occurred_at`, monta o
   envelope de auditoria e delega a assinatura a `AuditIntegrityService`.
5. O Ledger persiste payload, metadados e `signature`. Reentregas com o mesmo
   `event_id` são ignoradas pela chave única; uma falha de assinatura mantém o
   evento na Outbox para retry, sem desfazer o voto já confirmado.

Execute o cron manualmente quando precisar processar eventos pendentes:

```bash
lando drush cron
```

## Regras de integridade

- O usuário precisa estar autenticado para votar.
- Uma opção só pode receber voto se estiver ativa e vinculada à pergunta da
  rota.
- A restrição única de banco para pergunta e eleitor impede mais de um voto do
  mesmo usuário na mesma pergunta, inclusive sob concorrência.
- `Idempotency-Key` trata o retry técnico de uma mesma chamada HTTP. A mesma
  chave com o mesmo payload retorna o resultado anterior; com payload
  diferente, retorna conflito.
- O Ledger usa `event_id` único. O mesmo evento pode ser entregue mais de uma
  vez sem criar registros duplicados.
- Cada registro novo do Ledger recebe uma assinatura HMAC-SHA256. Ela cobre o
  `event_id`, tipo e agregado do evento, usuário, `request_id`,
  `occurred_at`, instante de criação e o payload completo. O envelope é
  serializado em JSON canônico: chaves associativas são ordenadas
  recursivamente e a ordem de listas é preservada.

### Chave de integridade do Ledger

Defina `VOTING_AUDIT_HMAC_KEY` no ambiente do processo PHP/Drupal antes de
processar a Outbox. A chave não é uma configuração do Drupal e não deve ser
incluída em `settings.php`, banco de dados, repositório ou Collection do
Postman.

Exemplo para gerar uma chave nova, fora do repositório:

```bash
openssl rand -hex 32
```

No ambiente local, disponibilize o valor gerado somente na configuração local
do contêiner ou no terminal que executa o Drush. Em produção, use o gerenciador
de segredos da plataforma. Sem a variável, o consumidor lança erro; o voto já
confirmado permanece preservado e a Outbox faz o retry normal.

Para conferir os registros assinados:

```bash
lando drush voting:audit:verify
lando drush voting:audit:verify --event-id=ID_DO_EVENTO
```

O comando mostra quantos registros são válidos e inválidos, lista os
`event_id` inválidos e termina com código diferente de zero se encontrar
alguma inconsistência. Registros antigos criados antes desta melhoria não têm
assinatura e, até serem tratados por uma migração operacional específica, são
reportados como inválidos.

HMAC protege contra alteração não autorizada dos dados persistidos; não cifra
o payload e não protege contra um agente que controle simultaneamente o banco
e a chave. Rotação de chaves e encadeamento de hashes são evoluções futuras e
não fazem parte deste escopo.

## API REST

As rotas usam a autenticação e as permissões do Drupal. A API não define token
Bearer próprio nem habilita CORS. Para testar com `curl` ou Postman, autentique
um usuário Drupal e envie o cookie de sessão desse usuário. O usuário precisa
ter a permissão exigida por cada endpoint.

Defina a URL do ambiente:

```bash
SITE='https://drupal-voting-poc.lndo.site'
COOKIE='SESS...=cookie-da-sessao-do-drupal'
```

### Endpoints

| Método | Caminho | Permissão | Descrição |
|---|---|---|---|
| GET | `/api/v1/voting/questions` | `access voting` | Lista perguntas e opções ativas. |
| GET | `/api/v1/voting/questions/{id}` | `access voting` | Retorna uma pergunta ativa. |
| POST | `/api/v1/voting/questions/{id}/votes` | `cast vote` | Registra um voto. |
| GET | `/api/v1/voting/questions/{id}/results` | `view voting results` | Retorna os resultados quando a pergunta os permite. |

### Listar perguntas

```bash
curl -i -b "$COOKIE" "$SITE/api/v1/voting/questions"
```

Contrato de resposta:

```json
{
  "data": [
    {
      "id": 1,
      "title": "Qual opção você prefere?",
      "description": "Escolha apenas uma opção.",
      "options": [
        {
          "id": 10,
          "title": "Opção A",
          "description": "Descrição da opção.",
          "image_url": null
        }
      ]
    }
  ]
}
```

### Consultar uma pergunta

```bash
curl -i -b "$COOKIE" "$SITE/api/v1/voting/questions/1"
```

A resposta tem o mesmo modelo de uma pergunta da listagem. Uma pergunta
inativa retorna `404`.

### Registrar voto

```bash
curl -i -X POST \
  "$SITE/api/v1/voting/questions/1/votes" \
  -b "$COOKIE" \
  -H 'Content-Type: application/json' \
  -H 'X-Request-ID: portal-req-001' \
  -H 'Idempotency-Key: voto-pergunta-1-usuario-42' \
  --data '{"option_id":10}'
```

Contrato de requisição:

```json
{
  "option_id": 10
}
```

`X-Request-ID` e `Idempotency-Key` são opcionais. Se o primeiro não for
enviado, o sistema gera um UUID. A chave de idempotência aceita até 128
caracteres alfanuméricos, ponto, hífen e sublinhado.

Sucesso (`201 Created`):

```json
{
  "data": {
    "question_id": 1,
    "option_id": 10,
    "status": "accepted",
    "request_id": "portal-req-001"
  }
}
```

Erros seguem este formato:

```json
{
  "error": {
    "message": "Mensagem descritiva do erro."
  }
}
```

| Status | Situação |
|---:|---|
| `400` | JSON inválido ou `option_id` ausente/inválido. |
| `409` | Usuário já votou ou a mesma `Idempotency-Key` foi reutilizada com outro payload. |
| `422` | Pergunta/opção inválida, inativa ou sem vínculo entre si; usuário não autenticado. |
| `503` | Votação desabilitada na configuração global. |

### Consultar resultados

```bash
curl -i -b "$COOKIE" \
  "$SITE/api/v1/voting/questions/1/results"
```

Contrato de resposta:

```json
{
  "data": {
    "question_id": 1,
    "total_votes": 5,
    "options": [
      {"id": 10, "label": "Opção A", "votes": 3, "percentage": 60},
      {"id": 11, "label": "Opção B", "votes": 2, "percentage": 40}
    ]
  }
}
```

Se `show_results` estiver desabilitado na pergunta, este endpoint retorna
`403`. No CMS, os resultados ficam em
`/voting/{id}/results` e exigem também `access voting`.

## Postman

Importe [postman/Voting-API.postman_collection.json](postman/Voting-API.postman_collection.json).

1. Ajuste a variável `baseUrl` para a URL exibida por `lando info`.
2. Informe `questionId` e `optionId` de entidades cadastradas.
3. Configure a autenticação com a sessão de um usuário Drupal que tenha as
   permissões necessárias. No Postman, o cookie pode ser adicionado pelo
   gerenciador de cookies para o domínio do ambiente.
4. Execute primeiro **Listar perguntas** para obter IDs válidos, depois
   **Registrar voto** e **Resultados**.

## Operação e validação

```bash
# Reconstrói os caches após mudança de código/configuração.
lando drush cr

# Processa eventos pendentes da Outbox.
lando drush cron

# Verifica a integridade HMAC dos eventos de auditoria.
lando drush voting:audit:verify

# Confere a configuração do Composer.
lando composer validate
```
