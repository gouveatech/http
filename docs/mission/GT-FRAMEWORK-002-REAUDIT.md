# GT-FRAMEWORK-002-REAUDIT: auditoria independente da camada HTTP

## Decisão final

**REPROVADO — CORREÇÕES NECESSÁRIAS**

Há três defeitos bloqueantes, todos em `src/Emitter/SapiResponseEmitter.php`, reproduzidos em SAPI real (`php -S` e Apache com mod_php). O principal: **todo redirecionamento e toda resposta de corpo vazio (fora 204, 205, 304 e HEAD) termina em exceção não tratada**.

## SHA auditado e integridade

| Item | Valor |
|---|---|
| Commit candidato | `bd4d5634e18e4888536e23ca430c18f962bdb4f0` |
| Árvore do candidato | `3cb84b40453d13bd304ef2abfb469cb8abf45df8` |
| Árvore de `src/` no candidato e em `bf8146c` | `1fefe17bd1f68f08ba556871c978511f9db001f1` (idêntica) |
| `bd4d563..bf8146c` | apenas `docs/mission/GT-FRAMEWORK-002.md` |

- Dependências resolvidas pelo Packagist: `gouveatech/core 0.1.0` (`e03116a6`), `nyholm/psr7 1.8.3`, `nyholm/psr7-server 1.1.0`, interfaces PSR.
- Não há repositório `path` nem código do Core copiado; `src/` apenas importa o namespace do Core.
- Sem tag e sem release; `gouveatech/http` não existe no Packagist (HTTP 404).
- O candidato foi auditado em cópia isolada (`git archive`). Nenhum arquivo de código, teste, dependência ou workflow do repositório foi alterado.

## Ambiente

- Windows 11; PHP 8.1.25, 8.2.30, 8.3.30, 8.4.20 e 8.5 (CLI); Composer 2.9.5.
- `composer check` na cópia limpa (PHP 8.5.13): aprovado, 25 testes e 65 asserções, PHPStan sem erros, auditoria sem avisos. A suíte também passou no PHP 8.1 a 8.5.
- GitHub Actions: execuções `50102455129` (`bd4d563`) e `50103380213` (`bf8146c`) concluídas com sucesso.
- SAPI real: `php -S` e uma instância própria do Apache do XAMPP (PHP 8.5), em `127.0.0.1`, com configuração temporária, encerrada ao final. O Apache global não foi alterado.

A CI aprovada não detecta os bloqueantes porque os testes do emitter injetam funções no lugar de `http_response_code()` e `header()` e não cobrem corpo vazio, corpo de 8192 bytes nem stream já lido.

## Achados bloqueantes

### B1. Fim de stream tratado como truncamento

- **Arquivo:** `src/Emitter/SapiResponseEmitter.php`, linhas 71-74.
- **Entradas:** `redirect('/account', 303)`, `empty(200)`, `empty(201)`, `empty(202)`, `text('')`, `createResponse(401)` sem corpo; qualquer corpo com múltiplo exato de 8192 bytes (testados 8192, 16384 e 204800; 8191, 8193 e 200000 funcionam).
- **Obtido:** `RuntimeException: The response body stream stopped before reaching EOF`. Via `handleGlobalsAndEmit()` a exceção não é capturada. Com `display_errors` ligado, o cliente recebe o status original seguido do Fatal error, com caminhos absolutos do servidor. Com o corpo múltiplo de 8192, os bytes são enviados e a exceção vem depois.
- **Esperado:** emissão concluída sem erro.
- **Causa:** `feof()` só passa a verdadeiro depois de uma leitura além do fim. Essa leitura devolve `''`, e o código lança sem consultar `eof()` de novo.
- **Alcance:** idêntico no PHP 8.1 a 8.5.
- **Severidade:** crítica. Quebra o fluxo Post/Redirect/Get inteiro.

### B2. Corpo descartado em silêncio

- **Arquivo:** mesmo, linhas 70-83 (não há `rewind()`).
- **Entradas:** (a) middleware que faz `(string) $response->getBody()` para log ou cache e devolve a mesma resposta; (b) `createResponse()` seguido de `getBody()->write('hello')`, idioma comum em PSR-7/PSR-15.
- **Obtido:** em (a), status 200, `Content-Length` correto e **zero bytes** no corpo, sem erro. Em (b), a exceção de B1 e nenhum byte.
- **Esperado:** o corpo completo, a partir do início quando o stream permite busca.
- **Severidade:** crítica. Corrupção silenciosa de resposta.

### B3. O status da resposta é reescrito pelo PHP

- **Arquivo:** mesmo, linhas 61-64 (status enviado antes dos cabeçalhos).
- **Obtido em SAPI real:**

| Resposta PSR-7 | Recebido pelo cliente |
|---|---|
| 202 com `Location` | **302 Found** |
| 200 com `Location` | **302 Found** |
| 403 com `WWW-Authenticate` | **401 Unauthorized** |
| 200 com `WWW-Authenticate` | **401 Unauthorized** |

- **Esperado:** o status definido na resposta.
- **Causa:** `header('Location: ...')` força 302 (salvo 201 ou 3xx) e `header('WWW-Authenticate: ...')` força 401.
- **Severidade:** alta. Viola o contrato da resposta; um `202 Accepted` vira redirecionamento e um `403` vira pedido de nova autenticação.

## Correção proposta (validada em cópia descartável, não aplicada)

1. Enviar os cabeçalhos primeiro e o status por último.
2. Chamar `rewind()` se o corpo permitir busca.
3. Se a leitura devolver `''`, encerrar quando `eof()` for verdadeiro e só então considerar truncamento.

Com essas três mudanças, os testes abaixo passam junto com os 25 originais (32 testes, 75 asserções).

## Testes de regressão propostos

No candidato: **32 testes, 3 erros e 4 falhas** (os 7 casos novos). Com a correção proposta: todos passam.

```php
<?php

declare(strict_types=1);

namespace GouveaTech\Http\Tests\Unit;

use GouveaTech\Http\Emitter\SapiResponseEmitter;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;

final class EmitterRegressionTest extends TestCase
{
    private function emitted(ResponseInterface $response): string
    {
        $out = '';
        (new SapiResponseEmitter(
            static fn (int $status) => null,
            static fn (string $line, bool $replace) => null,
            static function (string $chunk) use (&$out): void {
                $out .= $chunk;
            },
        ))->emit($response);

        return $out;
    }

    public function testEmptyBodyWithNonBodylessStatus(): void
    {
        self::assertSame('', $this->emitted(new Response(302, ['Location' => '/account'])));
    }

    public function testBodyOfExactlyOneChunk(): void
    {
        $body = str_repeat('a', 8192);
        self::assertSame($body, $this->emitted(new Response(200, [], $body)));
    }

    public function testBodyWrittenThroughPsr7IsNotLost(): void
    {
        $response = (new Psr17Factory())->createResponse(200);
        $response->getBody()->write('hello');
        self::assertSame('hello', $this->emitted($response));
    }

    public function testBodyReadByMiddlewareIsNotLost(): void
    {
        $response = new Response(200, [], 'hello');
        (string) $response->getBody();
        self::assertSame('hello', $this->emitted($response));
    }

    /** @return iterable<string, array{int, string}> */
    public static function statusRewrites(): iterable
    {
        yield '202 with Location' => [202, 'Location: /jobs/1'];
        yield '200 with Location' => [200, 'Location: /x'];
        yield '403 with WWW-Authenticate' => [403, 'WWW-Authenticate: Bearer'];
    }

    /** @dataProvider statusRewrites */
    public function testRealSapiKeepsTheResponseStatus(int $status, string $header): void
    {
        [$name, $value] = explode(': ', $header, 2);
        $router = tempnam(sys_get_temp_dir(), 'gt') . '.php';
        file_put_contents($router, '<?php require ' . var_export(dirname(__DIR__, 2) . '/vendor/autoload.php', true) . ';'
            . '(new \GouveaTech\Http\Emitter\SapiResponseEmitter())->emit(new \Nyholm\Psr7\Response('
            . $status . ', [' . var_export($name, true) . ' => ' . var_export($value, true) . '], "x"));');
        $process = proc_open([PHP_BINARY, '-n', '-S', '127.0.0.1:18439', $router], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        try {
            $context = stream_context_create(['http' => ['ignore_errors' => true, 'follow_location' => 0]]);
            $headers = false;
            for ($i = 0; $i < 50 && $headers === false; $i++) {
                usleep(100_000);
                $headers = @get_headers('http://127.0.0.1:18439/', false, $context);
            }
            self::assertIsArray($headers);
            self::assertStringContainsString(' ' . $status . ' ', $headers[0] . ' ');
        } finally {
            proc_terminate($process);
            proc_close($process);
            unlink($router);
        }
    }
}
```

## Achados não bloqueantes

| ID | Entrada | Obtido | Esperado / observação | Local |
|---|---|---|---|---|
| N1 | Cabeçalho de requisição com nome numérico (`123: x`) | `TypeError` em `strtolower()`, resposta 500 | 200 ou 400. O PHP converte a chave em `int`. O mesmo ocorre no emitter com `withHeader('123', ...)`. **Recomendo corrigir junto com os bloqueantes**, pois qualquer cliente provoca 500 | `SapiRequestFactory.php:211,265`; `SapiResponseEmitter.php:47` |
| N2 | `redirect($router->url('login', [], ['next' => '/account']))` | `InvalidArgumentException` | `url()` codifica `/` como `%2F` na query e `redirect()` recusa `%2F` em qualquer posição. Uma query com quebra de linha (`%0A`) também é recusada. Limitar a recusa ao caminho | `ResponseFactory.php:88` |
| N3 | Demonstração sob prefixo de URL | 404 do roteador | Não há opção de caminho base. Ver a investigação abaixo | `Router.php` |
| N4 | `GET` ou `DELETE` com `Content-Type: application/json` e corpo vazio | 400 `Invalid JSON request body` | Tratar corpo vazio como ausente | `SapiRequestFactory.php:125` |
| N5 | `HEAD /{any}` explícito e `GET /login`; pedido `HEAD /login` | Atende a rota dinâmica | A precedência "estática vence" sugere o `GET /login`. O comportamento atual segue o texto "rota HEAD explícita primeiro" | `Router.php:215-217` |
| N6 | `/echo//` e `/echo///` | 200 | A documentação diz que separadores repetidos são recusados | `RoutePath.php:24,79` |
| N7 | `(string) $request->getUri()` | `http:/echo`, host vazio | O Host fica só no cabeçalho. Documentar ou montar uma URI válida | `SapiRequestFactory` |
| N8 | `POST /api/products` e depois `GET` no `Location` devolvido | 404 | O PHP recria o catálogo a cada requisição. `examples/web/README.md` afirma que o produto dura a vida do processo | `examples/web/` |
| N9 | Relato privado de vulnerabilidades | Desativado no repositório (`enabled: false`) | `SECURITY.md` aponta para esse canal. Ativar antes da release (decisão do proprietário) | GitHub |
| N10 | `$container->get(MiddlewareQueue::class)->append(...)` durante uma requisição | O middleware persiste nas requisições seguintes | Expor uma cópia ou congelar a fila após o boot | `HttpServiceProvider.php:111` |
| N11 | Erros de parsing (400/413) e `OPTIONS` automático | Os primeiros pulam os middlewares globais; o segundo pula os de grupo e rota | Documentar: cabeçalhos de segurança e CORS podem faltar nessas respostas | `HttpKernel.php`; `Router.php` |
| N12 | Apache sem `DirectoryIndex index.php` global | `GET /` dá 404 do Apache | Declarar `DirectoryIndex` no `.htaccess` do exemplo | `examples/web/public/.htaccess` |

## Não reproduzido

Entradas testadas, sem defeito encontrado:

- Travessia simples, codificada e dupla (`..`, `%2e%2e`, `%252e`, `%2f`, `%5c`, `%00`, UTF-8 sobrelongo, `//`, forma absoluta): recusadas com 400.
- CRLF em cabeçalhos e redirecionamento, `//evil`, `/\evil`, URL absoluta: recusados. `/..//evil` é aceito, mas permanece na mesma origem.
- `Forwarded` e `X-Forwarded-*` removidos; Host não é usado para gerar URLs.
- Método desconhecido ou em minúsculas: 501. Sem substituição de método por cabeçalho.
- Corpo acima do limite e cabeçalhos grandes: 413. JSON malformado: 400. Uploads múltiplos, aninhados, campo chamado `error` e arquivo vazio não enviado: aceitos corretamente.
- Mensagens de exceção não vazam com `debug: false`.
- Downloads: nomes acentuados, CJK, aspas e `../../` geram `Content-Disposition` seguro.

## Roteamento e pipeline PSR-15

Conforme: os sete métodos, rotas estáticas e dinâmicas, restrições, precedência, grupos aninhados com prefixo e nome, ordem global → grupo → rota, retorno em ordem inversa, 404, 405 com `Allow`, `HEAD` sem corpo, `OPTIONS` e `OPTIONS *`. Valores aceitos por `url()` resolvem de volta ao mesmo parâmetro, inclusive com espaço, `?`, `#`, `%`, `:`, `@` e acentos. Exceção de limite: parâmetro que gere alvo acima de 8192 bytes é aceito por `url()` e recusado na resolução.

## PSR-7, PSR-17 e PSR-11

Mensagens, streams, URIs, uploads e factories são do Nyholm; o pacote não implementa interfaces de mensagem. O provider registra um único objeto para as seis factories e recusa registros conflitantes. A resolução de controladores usa o contêiner do Core apenas com identificadores declarados pela aplicação.

## Integração com o Core

Core `0.1.0` público. Resultado: **aprovado**.

- Um escopo `HTTP_REQUEST` por despacho; instâncias `scoped` distintas em requisições consecutivas e destruídas ao fim de cada uma, inclusive após exceção.
- Singletons preservados entre requisições.
- Duas requisições intercaladas em Fibers mantiveram cada uma o próprio contexto.
- Despacho reentrante (kernel chamado dentro de um handler) recebeu escopo próprio sem afetar o externo.
- Nenhum vazamento de estado pelo pacote, salvo a fila mutável descrita em N10, que exige ação da aplicação.

## Investigação do Apache

Reproduzido em instância isolada:

| Cenário | Resultado |
|---|---|
| `DocumentRoot` em `examples/web/public`, com `DirectoryIndex index.php` | Os cinco endpoints funcionam, além de 422, 404, 405 e `OPTIONS` |
| Mesmo código sob o prefixo `/examples/web/public/` | 404 do roteador em todas as rotas |

**Classificação: B (limitação de caminho base), coberta por A (configuração documentada).** O `.htaccess` entrega a requisição ao front controller; o roteador recebe o `REQUEST_URI` com o prefixo e não tem como removê-lo. `url()` também gera caminhos sem prefixo. Não é defeito de integração com o Apache (C). O README pede `DocumentRoot` em `public`; convém declarar que instalação em subdiretório não é suportada.

Os bloqueantes B1 e B3 também se reproduzem no Apache.

## Demonstração web

`GET /`, `GET /hello/{name}`, `GET /api/health`, `GET /api/products/{id}` e `POST /api/products` funcionam no `php -S` e no Apache com `DocumentRoot` correto. Abusos testados: slug inválido (404), produto ausente (404), JSON truncado (400), dados inválidos (422), corpo de 3 MB (413), cabeçalho de 20 KB (413), método errado (405). A demonstração não usa redirecionamento, por isso não expõe B1.

## Limitações desta auditoria

- PHP-FPM/FastCGI e Linux não foram testados localmente (Linux apenas pela CI).
- `basename()` com nomes não ASCII sob locale C não foi testado.
- Sem teste de carga, fuzzing amplo, servidor persistente real (RoadRunner, Swoole) ou falha de stream no meio da emissão.

## Riscos residuais (após correção)

- Uma exceção durante a emissão continua sem tratamento; aplicações devem manter `display_errors` desligado.
- Host e proxies confiáveis, autenticação, CSRF e limite de taxa seguem sob responsabilidade da aplicação.
- Os helpers fixam `Content-Length`; um middleware que troque o corpo precisa atualizar o cabeçalho.

## Condições para nova auditoria

1. Corrigir B1, B2 e B3 com os testes de regressão, incluindo ao menos um teste em SAPI real.
2. Recomendado no mesmo ciclo: N1, N2, N8 e N9.
3. Não publicar tag, release ou Packagist antes da reauditoria.
