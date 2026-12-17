# GT-FRAMEWORK-002-REAUDIT-003: conferência final antes da release

## Decisão final

**APROVADO PARA RELEASE**

SHA auditado: `8ecd2cfa65b200aa2904da49baa5f27952a72e40`. Nenhum bloqueante e nenhuma regressão. Recomendo autorizar a missão de publicação do `gouveatech/http` v0.1.0.

## Integridade do candidato

| Item | Valor |
|---|---|
| Árvore do candidato | `ffc4b5a7b4ea359a88db9aea9ab8cbf3d1c5cdd7` |
| `src/` no candidato e em `a9bff6b` | `0edb3bddea56377be402b1d4caa7089afd2d5984` |
| `tests/` no candidato e em `a9bff6b` | `47ff3b3dc056b51dab58f8dfda48f991e52a05f3` |
| `8ecd2cf..a9bff6b` | somente `docs/mission/GT-FRAMEWORK-002-FIX-002.md` |

De `d03cf15` para `8ecd2cf`, a mudança de produção é `ResponseFactory.php` (fragmentos) e uma linha de `SapiRequestFactory.php` (cabeçalhos numéricos). `composer.json`, `composer.lock`, workflows, exemplo e o emitter não mudaram. O restante são testes e documentação.

## N1: cabeçalhos numéricos — resolvido

Bytes crus por socket em SAPI real, com `123`, `0`, `-1`, `1` e os extremos de `int64`, sozinhos, antes e depois de outros cabeçalhos:

| Ambiente | `8ecd2cf` | `d03cf15` (controle) |
|---|---|---|
| `php -S` 8.1.25 | 400 | 400 |
| `php -S` 8.2.30, 8.3.30, 8.4.20, 8.5 | 400 | **500** |
| Apache 2.4.58, mod_php 8.5 | 400 | não repetido |

Nenhum caso produziu 500. Dezesseis nomes válidos parecidos com números (`007`, `-0`, `+1`, `1e3`, `0x1`, `1.5`, `99999999999999999999`, `-`, entre outros) e nomes comuns foram aceitos e chegaram à requisição.

## R1: redirecionamentos com fragmento — resolvido

- `/docs#secao`, `/docs?lang=pt#introducao` e `/account#profile` aceitos; `Location` recebido byte a byte igual, com 303 e corpo vazio, no `php -S` (8.1 a 8.5) e no Apache.
- Teste diferencial com 600.000 entradas aleatórias: 34.230 aceitas pelo novo código e 23.350 pelo anterior. **Todas as 10.880 a mais contêm `#` e têm a parte anterior ao `#` já aceita pelo código antigo.** Nada que era aceito passou a ser recusado, nenhuma saída foi alterada e nenhuma aceita é externa, traz controle cru, barra invertida ou segmento `.`/`..`.
- 32 casos dirigidos conforme o esperado: externo, `//host`, `/\host`, CRLF, NUL, escapes inválidos, controles codificados, travessia, `%2F`, `%5c`, `//`, `##`, dois `#`, espaço e limite de 2048 bytes.

Observação sem impacto: byte não ASCII literal no fragmento (`/a#é`) é aceito, como já ocorria na query.

## Regressões B1, B2 e B3 — nenhuma

- Testes existentes do emitter (`SapiEmitterTest` e `EmitterRegressionTest`): 32 testes, 118 asserções.
- Meus 43 casos por socket no `php -S`: 43 corretos (corpos vazios, múltiplos de 8192, stream já lido ou escrito, status com `Location` e `WWW-Authenticate`, `HEAD`, 204, 304).
- No Apache: 41 de 43. Os dois restantes (299 e 418 virando 500) são do próprio Apache, comprovado com PHP puro na REAUDIT-002.

## Limitações aceitas

| ID | Situação |
|---|---|
| R2: 206 parcial | Documentado em `docs/HTTP.md`: a aplicação entrega um stream contendo só a faixa. Comportamento reconfirmado |
| R3: falha no `rewind()` | Documentado em `docs/HTTP.md`: pode ocorrer após status e cabeçalhos |
| R4: middleware por rota mutável | Documentado em `docs/ROUTING.md` |
| N3: caminho base | Sem suporte a subdiretório, documentado |
| N9: relato privado | **Encerrado.** Confirmado pelo proprietário; a API pública responde `enabled: true` |

## Qualidade, Core e CI

- `composer check`, `composer validate --strict` e `composer audit --locked`: aprovados; PHPStan sem erros.
- PHPUnit: 66 testes e 234 asserções no PHP 8.1.25 a 8.5.
- Core `0.1.0` público, sem mudança de dependências; os testes de integração passam.
- Actions [50125126252](https://github.com/gouveatech/http/actions/runs/50125126252), [50125930871](https://github.com/gouveatech/http/actions/runs/50125930871) e [50126428751](https://github.com/gouveatech/http/actions/runs/50126428751): 11 de 11 jobs cada.
- GouveaTech Code Audit: 58 arquivos, nenhum achado. Autoria dos três commits novos sem achado.
- Sem tag, release ou pacote no Packagist. Nenhum código foi alterado nesta conferência.

## Fora desta conferência

Fuzzing de travessia do roteador, demonstração e integração detalhada com o Core não foram repetidos (código inalterado desde a REAUDIT-002). PHP-FPM, carga e Linux local não foram testados; Linux é coberto pela CI.

## Para a missão de publicação

A tag deve apontar para um commit cujo `src/` tenha a árvore `0edb3bdd`. O `CHANGELOG.md` ainda traz a versão como `Unreleased`.
