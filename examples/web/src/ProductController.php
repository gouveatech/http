<?php

declare(strict_types=1);

namespace GouveaTech\Http\Examples\Web;

use GouveaTech\Core\Config\ConfigRepository;
use GouveaTech\Http\Exception\HttpException;
use GouveaTech\Http\Factory\ResponseFactory;
use GouveaTech\Http\Routing\Router;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class ProductController
{
    public function __construct(
        private readonly ProductCatalog $products,
        private readonly ResponseFactory $responses,
        private readonly Router $router,
        private readonly ConfigRepository $configuration,
    ) {
    }

    /** @param array<string, string> $parameters */
    public function show(ServerRequestInterface $request, array $parameters): ResponseInterface
    {
        $id = filter_var($parameters['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $product = $id === false ? null : $this->products->find($id);
        if ($product === null) {
            throw new HttpException(404, 'Product Not Found');
        }

        return $this->responses->json([
            'product' => $product,
            'request_id' => $request->getAttribute('demo.request_id'),
            'application' => $this->configuration->get('app.name'),
        ]);
    }

    /** @param array<string, string> $parameters */
    public function create(ServerRequestInterface $request, array $parameters): ResponseInterface
    {
        $input = $request->getParsedBody();
        if (!is_array($input)
            || !is_string($input['name'] ?? null)
            || trim($input['name']) === ''
            || strlen(trim($input['name'])) > 120
            || !is_int($input['price_cents'] ?? null)
            || $input['price_cents'] < 0
        ) {
            return $this->responses->json(['error' => 'name and non-negative integer price_cents are required'], 422);
        }

        $product = $this->products->create(trim($input['name']), $input['price_cents']);

        return $this->responses->json(['product' => $product], 201, [
            'Location' => $this->router->url('products.show', ['id' => (string) $product['id']]),
        ]);
    }
}
