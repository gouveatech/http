# GT-FRAMEWORK-002-REAUDIT-002: reauditoria das correções HTTP

## Decisão final

**APROVADO PARA RELEASE**

Candidato: `d03cf15b0613ad18da3171621b201f7501c78298`.

Os três bloqueantes (B1, B2 e B3) estão resolvidos e não encontrei bloqueante novo. Há uma ressalva que o relatório das correções não registra: **N1 não está corrigido no servidor embutido do PHP 8.2 a 8.5** (500 em vez de 400). É não bloqueante; a correção de uma linha está descrita adiante.

## SHA e integridade

| Item | Valor |
|---|---|
| Candidato | `d03cf15b0613ad18da3171621b201f7501c78298` |
| Árvore do candidato | `48776c899bd7de3445716b897d2fd259a48e5984` |
| Árvore de `src/` no candidato e em `531e249` | `082afc98923ecab7e209c026a6ec258619885a2f` |
| Commit documental `531e249` | adiciona somente `docs/mission/GT-FRAMEWORK-002-FIX.md` |
| Base reprovada | `bd4d563` |

Dependências pelo Packagist: `gouveatech/core 0.1.0`, `nyholm/psr7 1.8.3`, `nyholm/psr7-server 1.1.0`. Sem tag, sem release e sem pacote `gouveatech/http` no Packagist. Nenhum código foi alterado nesta auditoria; as sondas rodaram em cópias descartáveis extraídas com `git archive`.

## Ambiente e método

Windows 11; PHP 8.1.25, 8.2.30, 8.3.30, 8.4.20 e 8.5; `php -S` e instância própria do Apache 2.4.58 (mod_php 8.5) em `127.0.0.1`, encerrada ao final, sem tocar na configuração do XAMPP. As sondas são próprias (streams adversariais, cliente por socket sem seguir redirecionamento, fuzz) e rodaram também contra o código reprovado para confirmar que detectam os defeitos.

## Bloqueantes anteriores

| ID | Resultado | Evidência |
|---|---|---|
| B1 | **Resolvido** | Corpo vazio em 200, 201, 202, 302, 303 e 401; 0, 1, 8191, 8192, 8193, 16384, 204800 e 1048576 bytes, por string e arquivo. Stream truncado e sem progresso lançam exceção, sem laço. `popen`, socket e `compress.zlib` íntegros. Resultado idêntico no PHP 8.1 a 8.5 |
| B2 | **Resolvido** | Stream lido, convertido em string, escrito diretamente, com cursor no início, meio e fim: bytes íntegros. Stream sem busca é emitido do cursor atual, sem `rewind()` |
| B3 | **Resolvido** | 43 de 43 casos corretos no `php -S` (o código antigo falha em 32): `Location` de 200 a 503, `WWW-Authenticate` com 200, 401 e 403, cabeçalhos múltiplos, `HEAD`, 204 e 304 |

No Apache, 41 dos mesmos 43 casos passaram. Os dois restantes (status 299 e 418) viram 500 **também em PHP puro, sem a biblioteca**: é comportamento do Apache com códigos que ele não conhece.

## Achados N1 a N12

| ID | Resultado | Observação |
|---|---|---|
| N1 | **Parcial** | Apache e PHP 8.1: 400. `php -S` no PHP 8.2 a 8.5: continua 500. Ver abaixo |
| N2 | Resolvido | `redirect()` aceita o que `url()` gera com `/`, `?`, `#` e CRLF codificados na query |
| N3 | Documentado | Subdiretório não suportado, declarado no README e no exemplo |
| N4 | Resolvido | Corpo JSON vazio vira "sem corpo"; espaço, `null` e escalares continuam 400 |
| N5 | Documentado | `HEAD /{a}` vence `GET /login`, conforme `docs/ROUTING.md` |
| N6 | Resolvido | `/login//` dá 400; `/login/` continua válido |
| N7 | Resolvido | URI em origin-form. O esquema `https` também saiu da URI; continua em `getServerParams()['HTTPS']` |
| N8 | Documentado | README corrigido; `POST` 201 seguido de `GET` 404 confirmado |
| N9 | **Confirmação do proprietário** | O Capivara não alterou a configuração. A API pública agora responde `enabled: true` (antes `false`). Também não alterei nada. Não é defeito do código |
| N10 | Resolvido | Fila global congelada no boot; requisição não consegue alterá-la. Provider que tente `append()` no próprio `boot()` recebe `LogicException`, conforme documentado |
| N11 | Documentado | `docs/MIDDLEWARE.md` |
| N12 | Resolvido | `GET /` responde 200 no Apache isolado sem `DirectoryIndex` global |

### N1: detalhe

- **Entrada:** requisição com cabeçalho `123: x` (também `0: x` e `-1: x`) servida por `php -S` no PHP 8.2+.
- **Esperado:** 400. **Obtido:** 500, `TypeError: strtolower(): Argument #1 ($string) must be of type string, int given` em `SapiRequestFactory.php:221`.
- **Causa:** nesse SAPI, `getallheaders()` devolve a chave `"123"` como string. Ela passa pelo `is_string()` (linha 178) e a atribuição `$safe[$name]` a converte em `int`. O teste do projeto usa um array literal, em que a chave já nasce `int`, e por isso não exercita o caminho.
- **Severidade:** não bloqueante. Resposta genérica, sem vazamento e sem efeito entre requisições. O servidor embutido é de desenvolvimento; PHP-FPM não foi testado.
- **Correção validada em cópia** (61 testes passam e os casos acima viram 400):

```php
// SapiRequestFactory::normalizeHeaders()
if (!is_string($name) || $name === (string) (int) $name) {
    throw new BadRequestException();
}
```

O teste de regressão precisa passar por SAPI real (`php -S`), porque um array literal de PHP não consegue reproduzir a chave string.

## Novos achados, todos não bloqueantes

| ID | Entrada | Obtido | Observação |
|---|---|---|---|
| R1 | `redirect('/docs#secao')` | `InvalidArgumentException` | **Regressão de comportamento**: o código anterior aceitava fragmento. Agora está documentado como recusado, mas nenhum achado pedia a mudança, e o relatório das correções diz que fragmentos "continuam" recusados. Âncora em redirecionamento é uso comum. Recomendo aceitar o fragmento (validando o caminho) ou confirmar a restrição antes da tag. Também passaram a ser recusados `/café` literal, `/a/../b` e `/a//b`, o que é coerente com as rotas |
| R2 | Resposta 206 com o stream posicionado no início da faixa | Envia o corpo inteiro (10 bytes para `Content-Range: bytes 5-9/10`) | Efeito do `rewind`, que a auditoria anterior recomendou. O pacote não oferece suporte a faixas; documentar que a aplicação deve entregar um stream contendo só a faixa |
| R3 | Stream que se declara pesquisável e falha no `rewind()` | Exceção depois de status e cabeçalhos enviados | Chamar `rewind()` antes dos cabeçalhos permitiria responder 500 |
| R4 | Handler que chama `Router::routes()[0]->middleware(...)` | O middleware persiste nas requisições seguintes | Anterior às correções. O congelamento cobre só a fila global |

## Testes adversariais

- **Redirecionamento:** 400.000 entradas aleatórias; 47.368 aceitas, nenhuma externa, com controle, barra invertida ou segmento `.`/`..`.
- **Travessia:** 400.000 alvos; 87.171 aceitos, nenhum com segmento vazio, `.`, `..`, separador ou controle decodificado.
- **Injeção:** CR, LF e NUL em cabeçalhos e nome de download recusados.
- Cabeçalhos duplicados comuns preservados.

## Integração com o Core

Core `0.1.0` público. **Aprovada.** Escopo `HTTP_REQUEST` por despacho; limpeza após exceção de rota e de emissão; despacho reentrante com escopo próprio; 50 requisições intercaladas em Fibers sem troca de contexto; 62 instâncias `scoped` criadas e 62 destruídas.

## Demonstração

`GET /`, `GET /hello/{name}`, `GET /api/health`, `GET /api/products/{id}` e `POST /api/products` corretos no `php -S` e no Apache, além de 404, 405, `OPTIONS`, 400 e 422.

## Qualidade e CI

- `composer check`, lint, PHPStan, `composer validate --strict` e `composer audit --locked`: aprovados.
- PHPUnit: 61 testes e 215 asserções no PHP 8.1 a 8.5.
- Os testes novos contra o `src/` reprovado: 7 erros e 17 falhas, como esperado.
- Actions [50116921820](https://github.com/gouveatech/http/actions/runs/50116921820) (`d03cf15`) e [50118046991](https://github.com/gouveatech/http/actions/runs/50118046991) (`531e249`): 11 de 11 jobs cada.
- GouveaTech Code Audit: 56 arquivos, nenhum achado.

## Riscos residuais e limitações

- PHP-FPM/FastCGI e Linux não testados localmente (Linux apenas pela CI).
- Sem teste de carga ou de servidor persistente (RoadRunner, Swoole, FrankenPHP).
- Falha durante a emissão não gera segunda resposta; manter `display_errors` desligado.
- Host, proxies, autenticação, CSRF e limite de taxa seguem com a aplicação.

## Antes da tag

A aprovação vale para o `src/` de `d03cf15`. Recomendo decidir sobre N1 e R1; se o código mudar, o novo SHA pede uma conferência curta dos pontos alterados.
